<?php
$pageTitle = 'My Barangay Youth Registry';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/Notification.php';
require_once __DIR__ . '/../Classes/Reference.php';

requireLogin();
requireRole('sk_chairman');

$userBarangay = $_SESSION['barangay'] ?? '';
if (!$userBarangay) {
    die("Error: No barangay assigned to your account.");
}

$osyProfile = new OSYProfile($database);
$userClass = new User($database);
$userClass->ensureYouthVerificationSchema();
$auditLog   = new AuditLog($database);
$notif      = new Notification($database);
$ref        = new Reference($database);
$eduLevels  = $ref->getEducationLevels();
$govtIdTypes = $ref->getGovtIdTypes();

$message     = '';
$messageType = 'success';

// ── Handle inline Approve / Reject from this page ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_youth'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message     = 'Duplicate or expired form submission. Please try again.';
        $messageType = 'error';
    } else {
        $profileId = intval($_POST['profile_id'] ?? 0);
        $actionRaw = strtolower(trim($_POST['action'] ?? ''));
        $remark    = trim($_POST['remark'] ?? '');
        $validationError = $actionRaw === 'reject' && $remark === ''
            ? 'A reviewer note is required when returning a youth registration for correction.'
            : null;

        // Security: ensure this profile belongs to the SK's own barangay
        $checkProfile = $osyProfile->getById($profileId);
        if (!$checkProfile || $checkProfile['barangay'] !== $userBarangay) {
            die("Access Denied: You can only act on youth from your barangay.");
        }

        $newStatus = ($actionRaw === 'approve') ? 'Verified' : 'Action Required';
        $result    = $validationError !== null
            ? ['success' => false, 'message' => $validationError]
            : $osyProfile->setVerificationStatus($profileId, $newStatus, $remark, $_SESSION['user_id']);

        if ($result['success']) {
            // IMPORTANT: Activate, or flag for correction, the linked user account.
            // 'Active' = full access. 'Action Required' = youth CAN still log in, but only
            // to fix and resubmit their profile (see User::login() and my-profile.php).
            $updateSuccess = false;
            if (!empty($checkProfile['linked_user_id'])) {
                $userStatus = ($newStatus === 'Verified') ? 'Active' : 'Action Required';
                try {
                    $updateResult = $database->execute(
                        "UPDATE users SET status = ? WHERE id = ? AND role = 'youth'",
                        [$userStatus, $checkProfile['linked_user_id']],
                        "si"
                    );

                    // Verify the update succeeded
                    if ($updateResult === 1 || $updateResult > 0) {
                        $updateSuccess = true;
                    } else {
                        // Log warning but don't fail the approval
                        error_log("WARNING: Users table update returned {$updateResult} affected rows. User ID: " . $checkProfile['linked_user_id'] . ", Status: {$userStatus}");
                    }
                } catch (Exception $e) {
                    error_log("ERROR: Failed to update user status. Exception: " . $e->getMessage());
                }
            } else {
                error_log("WARNING: Profile has no linked youth account. Profile ID: {$profileId}");
            }

            // Notify the youth
            if (!empty($checkProfile['linked_user_id'])) {

            $notif->sendToUser(
                    $checkProfile['linked_user_id'],
                    'Profile Verification ' . ($newStatus === 'Verified' ? 'Approved ✅' : 'Needs Action ⚠️'),
                    $newStatus === 'Verified'
                        ? "Your registration in Barangay {$userBarangay} has been approved by your SK Chairman. You can now log in to your account."
                        : "Your registration was reviewed. Reason: " . ($remark ?: 'Please update your submitted documents.'),
                    'System'
                );
            }

            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                $newStatus === 'Verified' ? 'Approved youth from barangay portal' : 'Flagged youth for action from barangay portal',
                'OSYProfile',
                $profileId,
                json_encode(['remark' => $remark, 'user_update_success' => $updateSuccess])
            );

            (new Cache(30))->forgetPrefix('verify_youth_');
            (new Cache(60))->forgetPrefix('dashboard_');
            (new Cache(60))->forgetPrefix('profiles_');

            $message     = 'Youth profile has been ' . ($newStatus === 'Verified' ? 'approved' : 'returned for action') . '.';
            $messageType = 'success';
        } else {
            $message     = $result['message'];
            $messageType = 'error';
        }
    }
}

// ── Handle receiving-barangay transfer review ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_transfer'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or expired form submission. Please try again.';
        $messageType = 'error';
    } else {
        $approved = ($_POST['action'] ?? '') === 'approve';
        $result = $osyProfile->reviewBarangayTransfer(
            (int) ($_POST['transfer_id'] ?? 0),
            $userBarangay,
            $approved,
            $_SESSION['user_id'],
            trim($_POST['remark'] ?? '')
        );
        $message = $result['message'];
        $messageType = $result['success'] ? 'success' : 'error';
        if ($result['success'] && !empty($result['transfer']['requested_by'])) {
            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                $approved ? 'Approved youth barangay transfer' : 'Declined youth barangay transfer',
                'OSYProfile',
                $result['transfer']['profile_id'],
                json_encode([
                    'transfer_id' => (int) ($_POST['transfer_id'] ?? 0),
                    'from_barangay' => $result['transfer']['from_barangay'],
                    'to_barangay' => $userBarangay,
                    'remark' => trim($_POST['remark'] ?? '')
                ])
            );
            (new Cache(30))->forgetPrefix('verify_youth_');
            (new Cache(60))->forgetPrefix('dashboard_');
            (new Cache(60))->forgetPrefix('profiles_');
            $notif->sendToUser(
                $result['transfer']['requested_by'],
                $approved ? 'Barangay Transfer Approved' : 'Barangay Transfer Declined',
                $approved ? "Your profile has been verified and transferred to Barangay {$userBarangay}." : "Your transfer request to Barangay {$userBarangay} was declined. " . (trim($_POST['remark'] ?? '') ?: ''),
                'System'
            );
        }
    }
}

// ── Fetch pending youth awaiting SK approval ───────────────────────────────
$pendingYouthCount = $database->fetchOne(
    "SELECT COUNT(*) AS total
     FROM osy_profiles
     WHERE barangay = ? AND verification_status IN ('Pending', 'Drafting', 'Action Required')",
    [$userBarangay],
    's'
);
$pendingYouthCount = (int) ($pendingYouthCount['total'] ?? 0);
$pendingTransfers = $osyProfile->getPendingTransfersToBarangay($userBarangay);

// ── Fetch all (approved + others) for the full registry ───────────────────


$countRes   = $database->fetchOne(
    "SELECT COUNT(*) as total FROM osy_profiles
     WHERE barangay = ? AND verification_status = 'Verified'
       AND status IN ('Active', 'Employed', 'In Training')",
    [$userBarangay],
    "s"
);
$totalYouth = $countRes['total'] ?? 0;


require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-8">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                Barangay Registry: <span class="text-blue-900 dark:text-blue-400"><?= htmlspecialchars($userBarangay) ?></span>
            </h1>
            <p class="text-slate-500 dark:text-slate-400 mt-1 font-medium">Approve new youth registrations and view all registered members in your barangay.</p>
        </div>
        <div class="flex items-center gap-3 flex-wrap">
            <?php if (!empty($pendingTransfers)): ?>
                <span class="bg-violet-100 dark:bg-violet-900/40 text-violet-800 dark:text-violet-200 px-4 py-2 rounded-xl flex items-center gap-2 text-sm font-bold border border-violet-200 dark:border-violet-800">
                    <span class="material-symbols-outlined text-base">swap_horiz</span>
                    <?= count($pendingTransfers) ?> Transfer <?= count($pendingTransfers) === 1 ? 'Request' : 'Requests' ?>
                </span>
            <?php endif; ?>
            <?php if ($pendingYouthCount > 0): ?>
                <a href="verify-youth.php" class="bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-200 px-4 py-2 rounded-xl flex items-center gap-2 text-sm font-bold border border-amber-200 dark:border-amber-800 hover:bg-amber-200 dark:hover:bg-amber-900/60 transition-colors">
                    <span class="material-symbols-outlined text-base">pending_actions</span>
                    <?= $pendingYouthCount ?> Awaiting Verification
                </a>
            <?php endif; ?>
            <div class="bg-blue-100 dark:bg-blue-900/30 text-blue-900 dark:text-blue-200 px-4 py-2 rounded-xl flex items-center gap-2 border border-blue-200 dark:border-blue-800">
                <span class="material-symbols-outlined text-base">groups</span>
                <span class="font-black text-xl"><?= $totalYouth ?></span>
                <span class="text-sm font-bold opacity-70">Verified Members</span>
            </div>
        </div>
    </div>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 rounded-xl flex items-center gap-3 <?= $messageType === 'error' ? 'bg-red-50 border border-red-200 text-red-800' : 'bg-green-50 border border-green-200 text-green-800' ?>">
        <span class="material-symbols-outlined"><?= $messageType === 'error' ? 'error' : 'check_circle' ?></span>
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<?php if (!empty($pendingTransfers)): ?>
    <div class="mb-8 rounded-2xl border border-violet-200 dark:border-violet-800 bg-violet-50/60 dark:bg-violet-900/10 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="material-symbols-outlined text-violet-700 dark:text-violet-300 text-2xl">swap_horiz</span>
            <div>
                <p class="font-bold text-slate-900 dark:text-white">You have <?= count($pendingTransfers) ?> incoming transfer <?= count($pendingTransfers) === 1 ? 'request' : 'requests' ?></p>
                <p class="text-xs text-slate-600 dark:text-slate-400">Review and verify youth transfer requests on the Youth Verification page.</p>
            </div>
        </div>
        <a href="verify-youth.php" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-violet-700 hover:bg-violet-800 text-white text-xs font-bold shrink-0">
            Go to Verification Page <span class="material-symbols-outlined text-sm">arrow_forward</span>
        </a>
    </div>
<?php endif; ?>

<?php /* Dead pending-approval block removed from runtime; verification is handled on verify-youth.php.
    <!-- ══ PENDING APPROVALS SECTION ══════════════════════════════════════════ -->
    <div class="mb-10 hidden">
        <div class="flex items-center gap-3 mb-5">
            <span class="material-symbols-outlined text-amber-600 text-2xl">pending_actions</span>
            <h2 class="text-xl font-extrabold text-slate-900 dark:text-white">Pending Approval <span class="ml-2 bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300 text-sm font-bold px-2 py-0.5 rounded-full"><?= count($pendingYouth) ?></span></h2>
        </div>
        <p class="text-sm text-slate-500 dark:text-slate-400 mb-5">These youth have self-registered and selected your barangay. Review their info and approve or return for correction.</p>

        <div class="space-y-5">
            <?php foreach ($pendingYouth as $p): ?>
                <div class="bg-white dark:bg-slate-800 rounded-2xl border border-amber-200 dark:border-amber-800 shadow-sm overflow-hidden">
                    <!-- Profile Header -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-6 bg-amber-50 dark:bg-amber-900/10 border-b border-amber-100 dark:border-amber-900/30">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-full bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center">
                                <span class="material-symbols-outlined text-amber-700 dark:text-amber-400">person</span>
                            </div>
                            <div>
                                <p class="font-extrabold text-slate-900 dark:text-white text-lg"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    Registered <?= htmlspecialchars(date('M j, Y', strtotime($p['created_at']))) ?>
                                    &nbsp;·&nbsp; <?= htmlspecialchars($p['gender'] ?? '') ?>
                                    &nbsp;·&nbsp; <?= htmlspecialchars($p['age'] ?? '-') ?> yrs
                                </p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 text-xs font-bold uppercase tracking-wide">
                            <span class="material-symbols-outlined text-xs">hourglass_empty</span>
                            Pending
                        </span>
                    </div>

                    <!-- Profile Details Grid -->
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-px bg-slate-100 dark:bg-slate-700">
                        <div class="bg-white dark:bg-slate-800 p-4">
                            <p class="text-[10px] font-bold uppercase text-slate-400 tracking-widest mb-1">Educational Attainment</p>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?= htmlspecialchars($p['education_level'] ?? '—') ?></p>
                        </div>
                        <div class="bg-white dark:bg-slate-800 p-4">
                            <p class="text-[10px] font-bold uppercase text-slate-400 tracking-widest mb-1">Primary Skill</p>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?= htmlspecialchars($p['primary_skill'] ?? '—') ?></p>
                        </div>
                        <div class="bg-white dark:bg-slate-800 p-4">
                            <p class="text-[10px] font-bold uppercase text-slate-400 tracking-widest mb-1">Contact</p>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?= htmlspecialchars($p['phone'] ?? '—') ?></p>
                        </div>
                        <div class="bg-white dark:bg-slate-800 p-4">
                            <p class="text-[10px] font-bold uppercase text-slate-400 tracking-widest mb-1">Civil Status</p>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200"><?= htmlspecialchars($p['civil_status'] ?? '—') ?></p>
                        </div>
                    </div>

                    <?php if (!empty($p['reason_for_not_in_school'])): ?>
                        <div class="px-6 py-3 bg-slate-50 dark:bg-slate-900/30 border-t border-slate-100 dark:border-slate-700">
                            <p class="text-xs text-slate-500 dark:text-slate-400"><strong>Reason not in school:</strong> <?= htmlspecialchars($p['reason_for_not_in_school']) ?></p>
                        </div>
                    <?php endif; ?>

                    <?php
                    $pendingProfileRaw = !empty($p['image_path']) ? ltrim($p['image_path'], '/') : '';
                    $pendingProfileImage = $pendingProfileRaw ? '../api/thumb.php?w=480&src=' . rawurlencode($pendingProfileRaw) : '';
                    $pendingProfileFull = $pendingProfileRaw ? '../' . $pendingProfileRaw : '';
                    $pendingGovtIdImage = !empty($p['govt_id_image']) ? 'youth-document.php?type=govt_id&profile_id=' . intval($p['id']) : '';
                    $pendingCertificate = !empty($p['certificate_document_path']) ? 'youth-document.php?type=certificate&profile_id=' . intval($p['id']) : '';
                    $pendingDocs = [
                        ['label' => 'Profile Photo', 'path' => $pendingProfileImage, 'full' => $pendingProfileFull, 'isImage' => true],
                        ['label' => 'Government ID', 'path' => $pendingGovtIdImage ? $pendingGovtIdImage . '&w=480' : '', 'full' => $pendingGovtIdImage, 'isImage' => !empty($p['govt_id_image']) && (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', (string) $p['govt_id_image'])],
                        ['label' => 'Certificate of Residency / Indigency', 'path' => $pendingCertificate ? $pendingCertificate . '&w=480' : '', 'full' => $pendingCertificate, 'isImage' => !empty($p['certificate_document_path']) && (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', (string) $p['certificate_document_path'])],
                    ];
                    if (!empty($p['identity_document_path'])) {
                        $storedCertificationPaths = json_decode((string) $p['identity_document_path'], true);
                        $certificationPaths = is_array($storedCertificationPaths)
                            ? array_values(array_filter($storedCertificationPaths, static fn($path) => is_string($path) && $path !== ''))
                            : [(string) $p['identity_document_path']];
                        foreach ($certificationPaths as $index => $certificationPath) {
                            $certFull = 'youth-document.php?type=certification&profile_id=' . intval($p['id']) . '&index=' . $index;
                            $pendingDocs[] = [
                                'label' => 'Certification / Document ' . ($index + 1),
                                'path' => $certFull . '&w=480',
                                'full' => $certFull,
                                'isImage' => (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', $certificationPath),
                            ];
                        }
                    }
                    $pendingDocs = array_filter($pendingDocs, static fn($doc) => !empty($doc['path']));
                    ?>
                    <?php if (!empty($pendingDocs) || !empty($p['govt_id_type']) || !empty($p['govt_id_number'])): ?>
                        <div class="px-6 py-4 bg-slate-50 dark:bg-slate-900/30 border-t border-slate-100 dark:border-slate-700">
                            <?php if (!empty($p['govt_id_type']) || !empty($p['govt_id_number'])): ?>
                                <div class="mb-4 flex flex-wrap items-center gap-2">
                                    <span class="material-symbols-outlined text-slate-400 text-base">badge</span>
                                    <p class="text-xs text-slate-600 dark:text-slate-400">
                                        <strong><?= htmlspecialchars($p['govt_id_type'] ?? 'ID') ?>:</strong> <?= htmlspecialchars($p['govt_id_number'] ?? 'N/A') ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($pendingDocs)): ?>
                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400 mb-3">Submitted documents</p>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <?php foreach ($pendingDocs as $doc): ?>
                                        <div class="rounded-xl border border-slate-200 bg-white dark:bg-slate-800 p-3">
                                            <p class="mb-2 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400"><?= htmlspecialchars($doc['label']) ?></p>
                                            <?php if ($doc['isImage']): ?>
                                                <img src="<?= htmlspecialchars($doc['path']) ?>" data-full-src="<?= htmlspecialchars($doc['full']) ?>" alt="<?= htmlspecialchars($doc['label']) ?>" loading="lazy" decoding="async" data-approval-image role="button" tabindex="0" class="h-28 w-full cursor-zoom-in rounded-lg border border-slate-200 bg-white object-contain dark:border-slate-700">
                                            <?php else: ?>
                                                <a href="<?= htmlspecialchars($doc['full']) ?>" target="_blank" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-700 dark:text-blue-400 hover:underline">
                                                    <span class="material-symbols-outlined text-base">description</span>
                                                    Open file
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Approve / Reject Form -->
                    <div class="p-6 border-t border-slate-100 dark:border-slate-700">
                        <form method="POST" class="space-y-3">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(getCsrfToken()) ?>">
                            <input type="hidden" name="verify_youth" value="1">
                            <input type="hidden" name="profile_id" value="<?= intval($p['id']) ?>">
                            <div>
                                <label class="text-xs font-semibold text-slate-500 dark:text-slate-400 block mb-1">
                                    Remark / reason (optional — shown to youth if returned)
                                </label>
                                <textarea name="remark" rows="2"
                                    class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 px-4 py-2 text-sm text-slate-800 dark:text-white resize-none focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    placeholder="e.g. Please re-upload a clearer photo of your ID..."></textarea>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="submit" name="action" value="approve"
                                    class="flex items-center gap-2 rounded-xl bg-emerald-700 hover:bg-emerald-600 text-white px-6 py-2.5 text-sm font-bold transition-all shadow-sm">
                                    <span class="material-symbols-outlined text-base">check_circle</span>
                                    Approve — This youth lives in my barangay
                                </button>
                                <button type="submit" name="action" value="reject"
                                    class="flex items-center gap-2 rounded-xl bg-slate-200 dark:bg-slate-700 hover:bg-rose-100 dark:hover:bg-rose-900/30 text-slate-700 dark:text-slate-300 hover:text-rose-700 dark:hover:text-rose-400 px-5 py-2.5 text-sm font-bold transition-all">
                                    <span class="material-symbols-outlined text-base">undo</span>
                                    Return for Correction
                                </button>
                                <a href="profile-detail.php?id=<?= intval($p['id']) ?>"
                                    class="ml-auto text-xs text-blue-700 dark:text-blue-400 font-bold hover:underline flex items-center gap-1">
                                    <span class="material-symbols-outlined text-xs">open_in_new</span>Full Profile
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
*/ ?>

<!-- ══ FULL REGISTRY TABLE ═══════════════════════════════════════════════ -->
<div class="mb-4 flex items-center justify-between gap-3 flex-wrap">
    <div class="flex items-center gap-3">
        <span class="material-symbols-outlined text-slate-500 text-xl">list_alt</span>
        <h2 class="text-xl font-extrabold text-slate-900 dark:text-white">Verified Registry</h2>
        <span id="registryMemberCount" class="text-sm text-slate-500 dark:text-slate-400 font-medium">(<?= $totalYouth ?> members)</span>
    </div>
</div>

<!-- Realtime Filter & Search -->
<div class="bg-white dark:bg-slate-800 p-5 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm space-y-4 mb-6">
    <div class="relative mb-2">
        <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">search</span>
        <input type="text" id="filter_search" placeholder="Search profiles by name, email, or skill..." class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 pl-12 pr-4 text-sm focus:ring-2 focus:ring-blue-900 transition-all text-slate-900 dark:text-white" />
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Profile Type</label>
            <select id="filter_type" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="All Types">All Types</option>
                <option value="OSY">OSY</option>
                <option value="Regular">Regular</option>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Sex</label>
            <select id="filter_gender" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="All Genders">All Sex</option>
                <?php foreach (Location::genders() as $gOpt): ?>
                    <option value="<?= htmlspecialchars($gOpt) ?>"><?= htmlspecialchars($gOpt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Educational Attainment</label>
            <select id="filter_education" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="Any Level">Any Level</option>
                <?php foreach ($eduLevels as $e): ?>
                    <option value="<?= htmlspecialchars($e) ?>"><?= htmlspecialchars($e) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Youth Status</label>
            <select id="filter_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="All Status">All Status</option>
                <option value="Pending">Pending</option>
                <option value="Verified Youth">Verified Youth</option>
                <option value="deactivated">Deactivated</option>
                <option value="Employed">Employed</option>
                <option value="In Training">In Training</option>
            </select>
        </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100 dark:border-slate-700">
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Youth Classification</label>
            <select id="filter_classification" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="All Classifications">All Classifications</option>
                <?php foreach (Location::youthClassifications() as $ycOpt): ?>
                    <option value="<?= htmlspecialchars($ycOpt) ?>"><?= htmlspecialchars($ycOpt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Work Status</label>
            <select id="filter_work_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="All Work Status">All Work Status</option>
                <?php foreach (Location::workStatuses() as $wsOpt): ?>
                    <option value="<?= htmlspecialchars($wsOpt) ?>"><?= htmlspecialchars($wsOpt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Youth Age Group</label>
            <select id="filter_age_group" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 cursor-pointer">
                <option value="All Age Groups">All Age Groups</option>
                <option value="Child Youth (15-17 yrs old)">Child Youth (15-17 yrs old)</option>
                <option value="Core Youth (18-24 yrs old)">Core Youth (18-24 yrs old)</option>
                <option value="Young Adult (25-30 yrs old)">Young Adult (25-30 yrs old)</option>
            </select>
        </div>
    </div>
</div>

<div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="responsive-table w-full text-left">
            <thead>
                <tr class="bg-slate-50 dark:bg-slate-700/50">
                    <th class="px-6 py-4 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Full Name</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Type</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Contact</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Skill</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Verification</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-right">Status &amp; Actions</th>
                </tr>
            </thead>
            <tbody id="registryTableBody" class="divide-y divide-slate-100 dark:divide-slate-700">
    <?php for ($i=0; $i<5; $i++): ?>
    <tr class="bg-white dark:bg-slate-800">
        <td class="px-6 py-4"><div class="flex gap-3"><div class="skeleton-pulse w-9 h-9 rounded-full"></div><div><div class="skeleton-pulse h-4 w-32 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></div></div></td>
        <td class="px-6 py-4"><div class="skeleton-pulse h-5 w-16 rounded"></div></td>
        <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></td>
        <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
        <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-20 rounded-full"></div></td>
        <td class="px-6 py-4"><div class="skeleton-pulse h-8 w-24 rounded float-right"></div></td>
    </tr>
    <?php endfor; ?>
</tbody>
        </table>
    </div>

    <div id="paginationContainer" class="p-6 border-t border-slate-200 dark:border-slate-700 flex justify-center hidden"></div>
</div>

<?php require __DIR__ . '/../includes/profile-deactivation-modal.php'; ?>

<script>
(function() {
    document.addEventListener('submit', function(event) {
        const submitter = event.submitter;
        if (!submitter || submitter.name !== 'action' || submitter.value !== 'reject') {
            return;
        }

        const remark = event.target.elements.namedItem('remark');
        if (!remark || remark.value.trim() !== '') {
            return;
        }

        event.preventDefault();
        alert('A reviewer note is required when returning a youth registration for correction.');
        remark.focus();
    });

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }

    function statusBadgeHtml(status) {
        const isActive = ['Active', 'Employed', 'In Training'].includes(status);
        const isDeactivated = ['Deactivated', 'Inactive'].includes(status);
        if (status === 'Pending') {
            return `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Pending
            </span>`;
        }
        if (isActive) {
            return `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Active
            </span>`;
        } else if (isDeactivated) {
            return `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Deactivated
            </span>`;
        }
        return `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">${escapeHtml(status || 'Unknown')}</span>`;
    }

    function statusButtonHtml(id, status) {
        const isActive = ['Active', 'Employed', 'In Training'].includes(status);
        const isDeactivated = ['Deactivated', 'Inactive'].includes(status);
        if (!isActive && !isDeactivated) return '';
        if (isActive) {
            return `<button type="button" onclick="setProfileStatus(${Number(id)}, 'Deactivated')" class="inline-flex items-center gap-1 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/20 dark:hover:bg-rose-900/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 px-2.5 py-1 text-xs font-bold transition-all shadow-sm">
                <span class="material-symbols-outlined text-[13px]">block</span> Deactivate
            </button>`;
        } else {
            return `<button type="button" onclick="setProfileStatus(${Number(id)}, 'Active')" class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/20 dark:hover:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 px-2.5 py-1 text-xs font-bold transition-all shadow-sm">
                <span class="material-symbols-outlined text-[13px]">check_circle</span> Activate
            </button>`;
        }
    }

    let currentPage = 1;
    let searchDebounceTimer = null;
    let registryRequestController = null;

    function getFilterParams() {
        const search = encodeURIComponent(document.getElementById('filter_search')?.value?.trim() || '');
        const pType  = encodeURIComponent(document.getElementById('filter_type')?.value || 'All Types');
        const gender = encodeURIComponent(document.getElementById('filter_gender')?.value || 'All Genders');
        const edu    = encodeURIComponent(document.getElementById('filter_education')?.value || 'Any Level');
        const status = encodeURIComponent(document.getElementById('filter_status')?.value || 'All Status');
        const yClass = encodeURIComponent(document.getElementById('filter_classification')?.value || 'All Classifications');
        const workStatus = encodeURIComponent(document.getElementById('filter_work_status')?.value || 'All Work Status');
        const ageGroup = encodeURIComponent(document.getElementById('filter_age_group')?.value || 'All Age Groups');
        return `&search=${search}&profile_type=${pType}&gender=${gender}&education=${edu}&status=${status}&youth_classification=${yClass}&work_status=${workStatus}&youth_age_group=${ageGroup}`;
    }
    
    function handleRegistryData(res, page, tbody) {
        try {
            if (!res || !res.success) {
                const message = (res && res.message) ? res.message : 'Unable to load youth registry.';
                tbody.innerHTML = `<tr><td colspan="6" class="px-6 py-16 text-center text-rose-500"><p class="font-medium">${escapeHtml(message)}</p></td></tr>`;
                document.getElementById('paginationContainer')?.classList.add('hidden');
                return;
            }
            const countEl = document.getElementById('registryMemberCount');
            if (countEl && typeof res.total !== 'undefined') {
                countEl.textContent = `(${res.total} member${res.total === 1 ? '' : 's'})`;
            }

            if (!res.profiles || res.profiles.length === 0) {
                tbody.innerHTML = `<tr><td colspan="6" class="px-6 py-16 text-center text-slate-400"><span class="material-symbols-outlined text-4xl opacity-20 block mb-3">groups_3</span><p class="font-medium">No youth found matching criteria.</p></td></tr>`;
                document.getElementById('paginationContainer')?.classList.add('hidden');
                return;
            }

            tbody.innerHTML = res.profiles.map(person => {
            const vStatus = person.verification_status || 'Drafting';
            let badgeClass = 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300';
            if (vStatus === 'Verified') badgeClass = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400';
            else if (vStatus === 'Action Required') badgeClass = 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400';

            const typeClass = person.profile_type === 'OSY' ? 'bg-orange-100 text-orange-700' : 'bg-blue-100 text-blue-700';
            const profilePhoto = person.image_path
                ? `<img src="../api/thumb.php?w=96&src=${encodeURIComponent(String(person.image_path).replace(/^\/+/, ''))}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">`
                : '';

            return `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors">
                <td data-label="Full Name" class="px-6 py-4">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 shrink-0 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700 flex items-center justify-center">
                            ${profilePhoto}
                            <span class="material-symbols-outlined text-slate-400 text-sm ${profilePhoto ? 'hidden' : ''}">person</span>
                        </div>
                        <div>
                            <p class="font-bold text-slate-900 dark:text-white">${escapeHtml([person.last_name ? person.last_name + ',' : '', person.first_name, person.middle_name, person.suffix].filter(v => v && String(v).trim()).join(' '))}</p>
                            <p class="text-xs text-slate-400">${escapeHtml(person.age || '-')} yrs · ${escapeHtml(person.gender || '-')}</p>
                        </div>
                    </div>
                </td>
                <td data-label="Type" class="px-6 py-4">
                    <span class="px-2 py-1 rounded-md text-[10px] font-black uppercase tracking-widest ${typeClass}">${escapeHtml(person.profile_type || 'OSY')}</span>
                </td>
                <td data-label="Contact" class="px-6 py-4 text-sm">
                    <p class="text-slate-700 dark:text-slate-300 break-all">${escapeHtml(person.email || '—')}</p>
                    <p class="text-xs text-slate-400">${escapeHtml(person.phone || '—')}</p>
                </td>
                <td data-label="Skill" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-300">${escapeHtml(person.primary_skill || '—')}</td>
                <td data-label="Verification" class="px-6 py-4">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold ${badgeClass}">
                        <span class="material-symbols-outlined text-[11px]">${vStatus === 'Verified' ? 'verified' : 'info'}</span>
                        ${escapeHtml(vStatus)}
                    </span>
                </td>
                <td data-label="Status & Actions" class="table-actions px-6 py-4 text-right">
                    <div class="flex flex-col sm:items-end gap-2 w-full">
                        <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2 w-full">
                            <span id="status-badge-${Number(person.id)}">${statusBadgeHtml(person.display_status || person.status)}</span>
                            <span id="status-btn-wrap-${Number(person.id)}">${statusButtonHtml(Number(person.id), person.display_status || person.status)}</span>
                        </div>
                        <div class="flex items-center justify-end gap-2 w-full">
                            <button type="button" onclick="openYouthModal(${Number(person.id)}, 'view')" class="text-blue-700 dark:text-blue-400 text-xs font-bold hover:underline inline-flex items-center gap-1"><span class="material-symbols-outlined text-[13px]">visibility</span> View</button>
                            <button type="button" onclick="openYouthModal(${Number(person.id)}, 'edit')" class="inline-flex items-center gap-1 rounded-lg bg-amber-500 hover:bg-amber-600 text-white px-2.5 py-1 text-xs font-bold shadow-sm transition-colors"><span class="material-symbols-outlined text-[13px]">edit</span> Edit</button>
                        </div>
                    </div>
                </td>
            </tr>`;
        }).join('');

        // Pagination
        const pag = document.getElementById('paginationContainer');
        if (res.totalPages > 1) {
            pag.classList.remove('hidden');
            let pagHtml = `<nav class="flex gap-2">`;
            for (let i = 1; i <= res.totalPages; i++) {
                pagHtml += `<button onclick="window.loadRegistryPage(${i})" class="w-10 h-10 flex items-center justify-center rounded-lg font-bold transition-all ${i === page ? 'bg-blue-900 text-white shadow-md' : 'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-200'}">${i}</button>`;
            }
            pagHtml += `</nav>`;
            pag.innerHTML = pagHtml;
        } else {
            pag.classList.add('hidden');
        }
        } catch (err) {
            console.error('Error rendering youth registry:', err);
            tbody.innerHTML = `<tr><td colspan="6" class="px-6 py-16 text-center text-rose-500"><p class="font-medium">Failed to display youth registry. Please refresh.</p></td></tr>`;
            document.getElementById('paginationContainer')?.classList.add('hidden');
        }
    }

    function loadRegistry(page = 1) {
        currentPage = page;
        const tbody = document.getElementById('registryTableBody');
        if (registryRequestController) registryRequestController.abort();
        registryRequestController = new AbortController();

        const filterParams = getFilterParams();
        const url = `../api/get_profiles_data.php?limit=10&page=${page}&verification_status=verified${filterParams}`;
        const cacheKey = `sk_registry_p${page}${filterParams}`;

        if (window.swr) {
            if (!window.swr.get(cacheKey)) {
                tbody.innerHTML = Array(5).fill(0).map(() => `
                    <tr class="bg-white dark:bg-slate-800">
                        <td class="px-6 py-4"><div class="flex gap-3"><div class="skeleton-pulse w-9 h-9 rounded-full"></div><div><div class="skeleton-pulse h-4 w-32 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></div></div></td>
                        <td class="px-6 py-4"><div class="skeleton-pulse h-5 w-16 rounded"></div></td>
                        <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></td>
                        <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                        <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-20 rounded-full"></div></td>
                        <td class="px-6 py-4"><div class="skeleton-pulse h-8 w-24 rounded float-right"></div></td>
                    </tr>
                `).join('');
            }
            window.swr.fetch(url, {
                cacheKey,
                onCacheHit: (res) => { try { handleRegistryData(res, page, tbody); } catch(e) {} },
                onFreshData: (res) => { try { handleRegistryData(res, page, tbody); } catch(e) {} },
                onError: (err) => {
                    if (err && err.name === 'AbortError') return;
                    tbody.innerHTML = `<tr><td colspan="6" class="px-6 py-16 text-center text-rose-500"><p class="font-medium">${escapeHtml(err ? err.message : 'Unable to load youth registry. Please refresh.')}</p></td></tr>`;
                    document.getElementById('paginationContainer')?.classList.add('hidden');
                }
            });
        } else {
            tbody.innerHTML = Array(5).fill(0).map(() => `
                <tr class="bg-white dark:bg-slate-800">
                    <td class="px-6 py-4"><div class="flex gap-3"><div class="skeleton-pulse w-9 h-9 rounded-full"></div><div><div class="skeleton-pulse h-4 w-32 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></div></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-5 w-16 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-20 rounded-full"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-8 w-24 rounded float-right"></div></td>
                </tr>
            `).join('');
            fetch(url, { signal: registryRequestController.signal })
                .then(response => {
                    if (!response.ok) throw new Error('The server could not load youth records.');
                    return response.json();
                })
                .then(res => handleRegistryData(res, page, tbody))
                .catch(err => {
                    if (err.name === 'AbortError') return;
                    tbody.innerHTML = `<tr><td colspan="6" class="px-6 py-16 text-center text-rose-500"><p class="font-medium">${escapeHtml(err.message || 'Unable to load youth registry. Please refresh.')}</p></td></tr>`;
                    document.getElementById('paginationContainer')?.classList.add('hidden');
                });
        }
    }

    // Bind realtime search and filters
    const searchInput = document.getElementById('filter_search');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(() => loadRegistry(1), 300);
        });
    }

    ['filter_type', 'filter_gender', 'filter_education', 'filter_status', 'filter_classification', 'filter_work_status', 'filter_age_group'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => loadRegistry(1));
        }
    });

    // Expose to global for pagination buttons
    window.loadRegistryPage = loadRegistry;
    document.addEventListener('profile-status-updated', () => loadRegistry(1));
    
    // Initialize
    loadRegistry(1);
})();
</script>
<style>
.skeleton-pulse { background: linear-gradient(90deg,#e2e8f0 25%,#f1f5f9 50%,#e2e8f0 75%); background-size: 200% 100%; animation: skeleton-shimmer 1.4s ease-in-out infinite; display: block; }
.dark .skeleton-pulse { background: linear-gradient(90deg,#1e293b 25%,#334155 50%,#1e293b 75%); background-size: 200% 100%; }
@keyframes skeleton-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}
</style>

<script src="../assets/js/approval-image-viewer.js"></script>

<!-- ══ YOUTH PROFILE / EDIT MODAL ═══════════════════════════════════════════ -->
<div id="youthModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="youthModalTitle">
    <!-- Backdrop -->
    <div id="youthModalBackdrop" class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closeYouthModal()"></div>

    <!-- Modal Panel -->
    <div class="relative z-10 w-full max-w-3xl max-h-[90vh] overflow-y-auto bg-white dark:bg-slate-800 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 flex flex-col">

        <!-- Modal Header -->
        <div class="flex items-center justify-between gap-4 px-6 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 sticky top-0 z-10">
            <div class="flex items-center gap-3">
                <span id="youthModalIcon" class="material-symbols-outlined text-blue-700 dark:text-blue-400 text-2xl">person</span>
                <div>
                    <h2 id="youthModalTitle" class="text-lg font-extrabold text-slate-900 dark:text-white"></h2>
                    <p id="youthModalSubtitle" class="text-xs text-slate-500 dark:text-slate-400"></p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a id="youthModalFullLink" href="#" class="hidden sm:inline-flex px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-100 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300 hover:bg-blue-200 transition-colors items-center gap-1">
                    <span class="material-symbols-outlined text-xs">open_in_new</span> Full Profile
                </a>
                <button id="youthModalToggleBtn" type="button" class="hidden px-3 py-1.5 rounded-lg text-xs font-bold bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-400 hover:bg-amber-200 transition-colors inline-flex items-center gap-1">
                    <span class="material-symbols-outlined text-xs">edit</span> Edit
                </button>
                <button type="button" onclick="closeYouthModal()" class="p-2 rounded-lg hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors text-slate-500">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
        </div>

        <!-- Loading State -->
        <div id="youthModalLoading" class="p-8 flex flex-col items-center justify-center gap-4">
            <div class="w-10 h-10 rounded-full border-4 border-blue-200 border-t-blue-700 animate-spin"></div>
            <p class="text-sm text-slate-500">Loading profile...</p>
        </div>

        <!-- Error State -->
        <div id="youthModalError" class="hidden p-8 text-center">
            <span class="material-symbols-outlined text-4xl text-rose-400 mb-3 block">error</span>
            <p class="text-slate-600 dark:text-slate-300 font-medium">Failed to load profile.</p>
        </div>

        <!-- VIEW CONTENT -->
        <div id="youthModalView" class="hidden p-6 space-y-6">
            <!-- Profile Header -->
            <div class="flex items-start gap-5">
                <div id="modalPhotoWrap" class="w-20 h-20 shrink-0 rounded-full overflow-hidden bg-slate-100 dark:bg-slate-700 flex items-center justify-center text-2xl font-bold text-slate-400 uppercase"></div>
                <div class="flex-1 min-w-0">
                    <h3 id="modalViewName" class="text-2xl font-extrabold text-slate-900 dark:text-white break-words"></h3>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <span id="modalViewType" class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-widest"></span>
                        <span id="modalViewVerifBadge" class="px-2 py-0.5 rounded-full text-xs font-bold"></span>
                    </div>
                    <p id="modalViewAgeSex" class="text-sm text-slate-500 dark:text-slate-400 mt-1"></p>
                </div>
            </div>

            <!-- Info Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div class="bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4 space-y-3">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Personal Info</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Date of Birth:</span> <span id="modalViewDob" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Civil Status:</span> <span id="modalViewCivil" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Email:</span> <span id="modalViewEmail" class="font-semibold text-slate-900 dark:text-white break-all"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Phone:</span> <span id="modalViewPhone" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </div>
                <div class="bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4 space-y-3">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Address</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Region:</span> <span id="modalViewRegion" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Purok:</span> <span id="modalViewPurok" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Barangay:</span> <span id="modalViewBarangay" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Municipality:</span> <span id="modalViewMunicipality" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Province:</span> <span id="modalViewProvince" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </div>
                <div class="bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4 space-y-3">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Education &amp; Employment</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Education:</span> <span id="modalViewEdu" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Course:</span> <span id="modalViewCourse" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Experience:</span> <span id="modalViewExperience" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Occupation:</span> <span id="modalViewOccupation" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Work Status:</span> <span id="modalViewWorkStatus" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Engagement Status:</span> <span id="modalViewEngagement" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Primary Skill:</span> <span id="modalViewSkill" class="font-semibold text-blue-700 dark:text-blue-400"></span></div>
                </div>
                <div class="bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4 space-y-3">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Status</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Profile Status:</span> <span id="modalViewStatus" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div id="modalViewDeactivationReasonWrap" class="hidden"><span class="text-slate-500 dark:text-slate-400">Deactivation reason:</span> <span id="modalViewDeactivationReason" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Verification:</span> <span id="modalViewVerif" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">ID Type:</span> <span id="modalViewGovtId" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registered:</span> <span id="modalViewRegistered" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </div>
            </div>

            <div class="bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4 text-sm space-y-3">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">KK Survey Demographics (Annex 3)</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div><span class="text-slate-500 dark:text-slate-400">Youth Age Group:</span> <span id="modalViewAgeGroup" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Youth Classification:</span> <span id="modalViewClassification" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div id="modalViewNeedsWrap" class="hidden sm:col-span-2"><span class="text-slate-500 dark:text-slate-400">Specific Needs:</span> <span id="modalViewNeeds" class="font-semibold text-amber-700 dark:text-amber-300"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registered SK Voter:</span> <span id="modalViewSkVoter" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registered National Voter:</span> <span id="modalViewNationalVoter" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Voted Last SK Election:</span> <span id="modalViewVotedSk" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Attended KK Assembly:</span> <span id="modalViewAssembly" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </div>
            </div>

            <div id="modalViewReasonWrap" class="hidden bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-amber-600 dark:text-amber-400 mb-1">Reason Not in School</p>
                <p id="modalViewReason" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="modalViewSkillsWrap" class="hidden bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Additional Skills</p>
                <p id="modalViewSkills" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="modalViewCertificatesWrap" class="hidden bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Certifications</p>
                <p id="modalViewCertificates" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="modalViewInterestsWrap" class="hidden bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Interests</p>
                <p id="modalViewInterests" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div class="bg-slate-50 dark:bg-slate-700/40 rounded-xl p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">Uploaded Documents</p>
                <div id="modalViewDocs" class="flex flex-wrap gap-2 text-xs"></div>
            </div>
        </div>

        <!-- EDIT CONTENT -->
        <div id="youthModalEdit" class="hidden p-6">
            <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Edit details for <strong id="modalEditName"></strong>. Changes save immediately.</p>
            <form id="youthModalEditForm" method="POST" action="edit-profile.php" class="space-y-5">
                <input type="hidden" name="form_nonce" id="modalEditNonce">
                <input type="hidden" name="update_profile" value="1">
                <input type="hidden" name="_redirect_to" value="sk-barangay-youth.php">
                <input type="hidden" id="modalEditProfileId" name="_profile_id">

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">First Name</label>
                        <input type="text" name="first_name" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Middle Name</label>
                        <input type="text" name="middle_name" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Last Name</label>
                        <input type="text" name="last_name" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Suffix</label>
                        <select name="suffix" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <option value="">None</option>
                            <?php foreach (Location::suffixes() as $sfx): ?>
                                <option value="<?= htmlspecialchars($sfx) ?>"><?= htmlspecialchars($sfx) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Phone Number</label>
                        <input type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Date of Birth</label>
                        <input type="date" name="date_of_birth" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Age</label>
                        <input type="number" name="age" min="15" max="30" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Sex</label>
                        <select name="gender" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <?php foreach (Location::genders() as $gOpt): ?>
                                <option value="<?= htmlspecialchars($gOpt) ?>"><?= htmlspecialchars($gOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Civil Status</label>
                        <select name="civil_status" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <?php foreach (Location::civilStatuses() as $csOpt): ?>
                                <option value="<?= htmlspecialchars($csOpt) ?>"><?= htmlspecialchars($csOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Occupation</label>
                        <input type="text" name="occupation" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white" placeholder="e.g., Farmer, Student, Vendor">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Region</label>
                        <input type="text" name="region" value="<?= htmlspecialchars(Location::DEFAULT_REGION) ?>" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Province</label>
                        <input type="text" name="province" value="<?= htmlspecialchars(Location::DEFAULT_PROVINCE) ?>" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Municipality</label>
                        <input type="text" name="municipality" value="<?= htmlspecialchars(Location::DEFAULT_MUNICIPALITY) ?>" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Purok</label>
                        <input type="text" name="purok" placeholder="Enter purok (e.g. Purok 1)" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Barangay <span class="text-slate-400 font-normal">(locked)</span></label>
                        <input type="text" name="barangay" readonly class="w-full bg-slate-200 dark:bg-slate-600 border-none rounded-xl py-2.5 px-3 text-sm text-slate-500 dark:text-slate-400 cursor-not-allowed">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Educational Attainment</label>
                        <select name="education_level" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white" id="modalEditEduLevel">
                            <option value="">Select level</option>
                            <?php foreach ($eduLevels as $lvl): ?>
                                <option value="<?= htmlspecialchars($lvl) ?>"><?= htmlspecialchars($lvl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Course / Field of Study</label>
                        <input type="text" name="course" maxlength="255" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Years of Experience</label>
                        <input type="number" name="experience_years" min="0" step="1" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Primary Skill</label>
                        <input type="text" name="primary_skill" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Work Status (KK Survey)</label>
                        <select name="work_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <option value="">Select work status</option>
                            <?php foreach (Location::workStatuses() as $wsOpt): ?>
                                <option value="<?= htmlspecialchars($wsOpt) ?>"><?= htmlspecialchars($wsOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Engagement Status</label>
                        <select name="engagement_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <option value="">Select status</option>
                            <?php foreach (Location::engagementStatuses() as $engOpt): ?>
                                <option value="<?= htmlspecialchars($engOpt) ?>"><?= htmlspecialchars($engOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Additional Skills</label>
                        <textarea name="skills" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Certifications</label>
                        <textarea name="certificates" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white"></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Interests</label>
                        <textarea name="interests" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Reason Not in School</label>
                        <textarea name="reason_for_not_in_school" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white"></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Youth Classification</label>
                        <select name="youth_classification" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <option value="">Select classification</option>
                            <?php foreach (Location::youthClassifications() as $ycOpt): ?>
                                <option value="<?= htmlspecialchars($ycOpt) ?>"><?= htmlspecialchars($ycOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Government ID Type</label>
                        <select name="govt_id_type" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 px-3 text-sm focus:ring-2 focus:ring-blue-500 text-slate-900 dark:text-white">
                            <option value="">None</option>
                            <?php foreach ($govtIdTypes as $idTypeOpt): ?>
                                <option value="<?= htmlspecialchars($idTypeOpt) ?>"><?= htmlspecialchars($idTypeOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <button type="button" onclick="switchModalMode('view')" class="px-5 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2.5 bg-blue-900 hover:bg-blue-800 text-white rounded-xl font-bold text-sm shadow-lg shadow-blue-900/20 transition-all">Save Changes</button>
                </div>
            </form>
        </div>

    </div>
</div>

<script>
(function() {
    var currentProfileId = null;
    var currentMode = 'view';

    function escHtml(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[c]);
    }

    function fmt(v) { return v !== null && v !== undefined && String(v).trim() ? String(v).trim() : '—'; }

    function fmtDate(v) {
        if (!v) return '—';
        try { return new Date(v).toLocaleDateString('en-US', {month:'short',day:'numeric',year:'numeric'}); }
        catch(e) { return String(v); }
    }

    window.openYouthModal = function(id, mode) {
        currentProfileId = id;
        var modal = document.getElementById('youthModal');
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
        document.getElementById('youthModalView').classList.add('hidden');
        document.getElementById('youthModalEdit').classList.add('hidden');
        document.getElementById('youthModalLoading').classList.remove('hidden');
        document.getElementById('youthModalError').classList.add('hidden');

        fetch('../api/get_profile_detail.php?id=' + id)
            .then(r => r.json())
            .then(data => {
                document.getElementById('youthModalLoading').classList.add('hidden');
                if (data.error) {
                    document.getElementById('youthModalError').classList.remove('hidden');
                    return;
                }
                populateModal(data.profile);
                // Fill nonce for edit form
                fetch('../api/get_form_nonce.php')
                    .then(r => r.json())
                    .then(nd => {
                        if (nd.form_nonce) document.getElementById('modalEditNonce').value = nd.form_nonce;
                    }).catch(() => {});

                switchModalMode(mode);
            })
            .catch(() => {
                document.getElementById('youthModalLoading').classList.add('hidden');
                document.getElementById('youthModalError').classList.remove('hidden');
            });
    };

    function populateModal(p) {
        var fullName = [p.first_name, p.middle_name, p.last_name, p.suffix].filter(v => v && String(v).trim()).join(' ').trim();

        var fullLink = document.getElementById('youthModalFullLink');
        if (fullLink) fullLink.href = 'profile-detail.php?id=' + encodeURIComponent(p.id);
        document.getElementById('youthModalTitle').textContent = fullName;
        document.getElementById('youthModalSubtitle').textContent = (p.profile_type || 'Youth') + ' · ' + (p.barangay || '');
        document.getElementById('modalEditName').textContent = fullName;

        // Profile photo
        var photoWrap = document.getElementById('modalPhotoWrap');
        if (p.image_path) {
            photoWrap.innerHTML = '<img src="../api/thumb.php?w=160&src=' + encodeURIComponent(String(p.image_path).replace(/^\/+/,'')) + '" alt="" decoding="async" class="w-full h-full object-cover">';
        } else {
            var ini = ((p.first_name||'').charAt(0) + (p.last_name||'').charAt(0)).toUpperCase();
            photoWrap.textContent = ini || '?';
        }

        // Type badge
        var typeEl = document.getElementById('modalViewType');
        typeEl.textContent = p.profile_type || 'OSY';
        typeEl.className = 'px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-widest ' + (p.profile_type === 'OSY' ? 'bg-orange-100 text-orange-700' : 'bg-blue-100 text-blue-700');

        // Verification badge
        var vStatus = p.verification_status || 'Pending';
        var verifEl = document.getElementById('modalViewVerifBadge');
        verifEl.textContent = vStatus;
        var vClass = 'px-2 py-0.5 rounded-full text-xs font-bold ';
        if (vStatus === 'Verified') vClass += 'bg-emerald-100 text-emerald-700';
        else if (vStatus === 'Action Required') vClass += 'bg-rose-100 text-rose-700';
        else if (vStatus === 'Pending') vClass += 'bg-amber-100 text-amber-700';
        else vClass += 'bg-slate-100 text-slate-600';
        verifEl.className = vClass;

        document.getElementById('modalViewAgeSex').textContent = fmt(p.age) + ' yrs old · ' + fmt(p.gender);
        document.getElementById('modalViewDob').textContent = fmtDate(p.date_of_birth);
        document.getElementById('modalViewCivil').textContent = fmt(p.civil_status);
        document.getElementById('modalViewEmail').textContent = fmt(p.email);
        document.getElementById('modalViewPhone').textContent = fmt(p.phone);
        document.getElementById('modalViewRegion').textContent = fmt(p.region);
        document.getElementById('modalViewPurok').textContent = fmt(p.purok || p.address);
        document.getElementById('modalViewBarangay').textContent = fmt(p.barangay);
        document.getElementById('modalViewMunicipality').textContent = fmt(p.municipality);
        document.getElementById('modalViewProvince').textContent = fmt(p.province);
        document.getElementById('modalViewEdu').textContent = fmt(p.education_level);
        document.getElementById('modalViewCourse').textContent = fmt(p.course);
        document.getElementById('modalViewExperience').textContent =
            (p.experience_years !== null && p.experience_years !== undefined && p.experience_years !== '')
                ? p.experience_years + ' yr(s)'
                : '—';
        document.getElementById('modalViewOccupation').textContent = fmt(p.occupation);
        document.getElementById('modalViewWorkStatus').textContent = fmt(p.work_status);
        document.getElementById('modalViewEngagement').textContent = fmt(p.engagement_status);
        document.getElementById('modalViewSkill').textContent = fmt(p.primary_skill);
        document.getElementById('modalViewStatus').textContent = fmt(p.display_status || p.status);
        const deactivationReasonWrap = document.getElementById('modalViewDeactivationReasonWrap');
        if (p.deactivation_reason) {
            document.getElementById('modalViewDeactivationReason').textContent = p.deactivation_reason;
            deactivationReasonWrap.classList.remove('hidden');
        } else {
            deactivationReasonWrap.classList.add('hidden');
        }
        document.getElementById('modalViewVerif').textContent = fmt(p.verification_status);
        document.getElementById('modalViewGovtId').textContent = fmt(p.govt_id_type);
        document.getElementById('modalViewRegistered').textContent = fmtDate(p.created_at);

        document.getElementById('modalViewAgeGroup').textContent = fmt(p.youth_age_group);
        document.getElementById('modalViewClassification').textContent = fmt(p.youth_classification);
        document.getElementById('modalViewNeedsWrap').classList.toggle('hidden', !p.specific_needs);
        document.getElementById('modalViewNeeds').textContent = fmt(p.specific_needs);
        document.getElementById('modalViewSkVoter').textContent = fmt(p.is_sk_voter);
        document.getElementById('modalViewNationalVoter').textContent = fmt(p.is_national_voter);
        document.getElementById('modalViewVotedSk').textContent = fmt(p.voted_last_sk_election);
        let assemblyText = fmt(p.attended_kk_assembly);
        if (p.attended_kk_assembly === 'Yes' && p.kk_assembly_attendance_count) {
            assemblyText += ' (' + p.kk_assembly_attendance_count + ')';
        } else if (p.attended_kk_assembly === 'No' && p.kk_assembly_absence_reason) {
            assemblyText += ' (' + p.kk_assembly_absence_reason + ')';
        }
        document.getElementById('modalViewAssembly').textContent = assemblyText;

        if (p.reason_for_not_in_school) {
            document.getElementById('modalViewReasonWrap').classList.remove('hidden');
            document.getElementById('modalViewReason').textContent = p.reason_for_not_in_school;
        } else {
            document.getElementById('modalViewReasonWrap').classList.add('hidden');
        }
        if (p.skills) {
            document.getElementById('modalViewSkillsWrap').classList.remove('hidden');
            document.getElementById('modalViewSkills').textContent = p.skills;
        } else {
            document.getElementById('modalViewSkillsWrap').classList.add('hidden');
        }
        if (p.certificates) {
            document.getElementById('modalViewCertificatesWrap').classList.remove('hidden');
            document.getElementById('modalViewCertificates').textContent = p.certificates;
        } else {
            document.getElementById('modalViewCertificatesWrap').classList.add('hidden');
        }
        if (p.interests) {
            document.getElementById('modalViewInterestsWrap').classList.remove('hidden');
            document.getElementById('modalViewInterests').textContent = p.interests;
        } else {
            document.getElementById('modalViewInterestsWrap').classList.add('hidden');
        }

        const docsWrap = document.getElementById('modalViewDocs');
        const docLinks = [];
        if (p.has_govt_id_document) {
            docLinks.push('<a href="youth-document.php?type=govt_id&profile_id=' + encodeURIComponent(p.id) + '" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-blue-100 px-3 py-1.5 font-semibold text-blue-900 hover:bg-blue-200">Government ID</a>');
        }
        if (p.has_certificate_document) {
            docLinks.push('<a href="youth-document.php?type=certificate&profile_id=' + encodeURIComponent(p.id) + '" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-emerald-100 px-3 py-1.5 font-semibold text-emerald-900 hover:bg-emerald-200">Certificate of Residency</a>');
        }
        const supCount = parseInt(p.supporting_document_count || 0, 10);
        for (let i = 0; i < supCount; i++) {
            docLinks.push('<a href="youth-document.php?type=certification&profile_id=' + encodeURIComponent(p.id) + '&index=' + i + '" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-slate-200 px-3 py-1.5 font-semibold text-slate-800 hover:bg-slate-300">Supporting Doc ' + (i + 1) + '</a>');
        }
        docsWrap.innerHTML = docLinks.length ? docLinks.join('') : '<span class="text-slate-400">No documents uploaded.</span>';

        // Populate edit form
        var form = document.getElementById('youthModalEditForm');
        form.action = 'edit-profile.php?id=' + p.id;
        document.getElementById('modalEditProfileId').value = p.id;
        setVal(form, 'first_name', p.first_name);
        setVal(form, 'middle_name', p.middle_name);
        setVal(form, 'last_name', p.last_name);
        setSelectVal(form, 'suffix', p.suffix);
        setVal(form, 'email', p.email);
        setVal(form, 'phone', p.phone);
        setVal(form, 'date_of_birth', p.date_of_birth);
        setVal(form, 'age', p.age);
        setSelectVal(form, 'gender', p.gender);
        setSelectVal(form, 'civil_status', p.civil_status || 'Single');
        setVal(form, 'occupation', p.occupation);
        setVal(form, 'region', p.region || 'Region X (Northern Mindanao)');
        setVal(form, 'province', p.province || 'Misamis Occidental');
        setVal(form, 'municipality', p.municipality || 'Panaon');
        setVal(form, 'purok', p.purok || p.address);
        setVal(form, 'barangay', p.barangay);
        setSelectVal(form, 'education_level', p.education_level);
        setVal(form, 'course', p.course);
        setVal(form, 'experience_years', (p.experience_years ?? '') !== '' ? p.experience_years : '');
        setVal(form, 'primary_skill', p.primary_skill);
        setSelectVal(form, 'work_status', p.work_status);
        setSelectVal(form, 'engagement_status', p.engagement_status);
        setVal(form, 'skills', p.skills);
        setVal(form, 'certificates', p.certificates);
        setVal(form, 'interests', p.interests);
        setVal(form, 'reason_for_not_in_school', p.reason_for_not_in_school);
        setSelectVal(form, 'youth_classification', p.youth_classification);
        setSelectVal(form, 'govt_id_type', p.govt_id_type);
    }

    function setVal(form, name, val) {
        var el = form.querySelector('[name="' + name + '"]');
        if (el) el.value = (val !== null && val !== undefined) ? val : '';
    }

    function setSelectVal(form, name, val) {
        var el = form.querySelector('[name="' + name + '"]');
        if (!el) return;
        var target = (val !== null && val !== undefined && String(val).trim() !== '') ? String(val).trim() : '';
        if (target && !Array.from(el.options).some(opt => opt.value === target)) {
            var opt = document.createElement('option');
            opt.value = target;
            opt.textContent = target;
            el.appendChild(opt);
        }
        el.value = target;
    }

    window.switchModalMode = function(mode) {
        currentMode = mode;
        var viewEl = document.getElementById('youthModalView');
        var editEl = document.getElementById('youthModalEdit');
        var toggleBtn = document.getElementById('youthModalToggleBtn');
        var icon = document.getElementById('youthModalIcon');

        if (mode === 'view') {
            viewEl.classList.remove('hidden');
            editEl.classList.add('hidden');
            toggleBtn.classList.remove('hidden');
            toggleBtn.innerHTML = '<span class="material-symbols-outlined text-xs">edit</span> Edit';
            toggleBtn.onclick = function() { switchModalMode('edit'); };
            icon.textContent = 'person';
        } else {
            viewEl.classList.add('hidden');
            editEl.classList.remove('hidden');
            toggleBtn.classList.remove('hidden');
            toggleBtn.innerHTML = '<span class="material-symbols-outlined text-xs">visibility</span> View Details';
            toggleBtn.onclick = function() { switchModalMode('view'); };
            icon.textContent = 'edit';
        }
    };

    window.closeYouthModal = function() {
        document.getElementById('youthModal').classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        currentProfileId = null;
    };

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeYouthModal();
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
