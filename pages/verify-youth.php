<?php
$pageTitle = 'Youth Verification';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/OSYProfile.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/Notification.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../Classes/Cache.php';
require_once __DIR__ . '/../Classes/SmsService.php';
require_once __DIR__ . '/../Classes/EmailService.php';

// Bug 8 fix: Youth verification is SK Chairman only — LYDO uses the full profiles admin panel
requireLogin();
requireRole(['sk_chairman']);

$osyProfile = new OSYProfile($database);
$auditLog = new AuditLog($database);
$notification = new Notification($database);
$userClass = new User($database);
$userClass->ensureYouthVerificationSchema();

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_transfer'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '') && !consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
        $messageType = 'error';
    } else {
        $approved = ($_POST['action'] ?? '') === 'approve';
        $result = $osyProfile->reviewBarangayTransfer(
            (int) ($_POST['transfer_id'] ?? 0),
            $_SESSION['barangay'],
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
                    'to_barangay' => $_SESSION['barangay'],
                    'remark' => trim($_POST['remark'] ?? '')
                ])
            );
            $notification->sendToUser(
                $result['transfer']['requested_by'],
                $approved ? 'Barangay Transfer Approved' : 'Barangay Transfer Declined',
                $approved ? "Your profile has been verified and transferred to Barangay {$_SESSION['barangay']}." : "Your transfer request to Barangay {$_SESSION['barangay']} was declined. " . (trim($_POST['remark'] ?? '') ?: ''),
                'System'
            );
            (new Cache(30))->forgetPrefix('verify_youth_');
            (new Cache(60))->forgetPrefix('dashboard_');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_youth'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '') && !validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
        $messageType = 'error';
    } else {
        $profileId = intval($_POST['profile_id']);

        // Barangay scoping: SK Chairman can only verify youth from their barangay
        $checkProfile = $osyProfile->getById($profileId);
        if (!$checkProfile || $checkProfile['barangay'] !== $_SESSION['barangay']) {
            die("Access Denied: Cannot verify youth from another barangay.");
        }

        // Bug 3 fix: three distinct action states
        $rawAction = $_POST['action'] ?? '';
        if ($rawAction === 'approve') {
            $action = 'Verified';
        } elseif ($rawAction === 'reject') {
            $action = 'Rejected';
        } else {
            $action = 'Action Required'; // "Return for Correction"
        }

        $remark = trim($_POST['remark'] ?? '');
        if (in_array($action, ['Rejected', 'Action Required'], true) && $remark === '') {
            $result = ['success' => false, 'message' => $action === 'Rejected'
                ? 'A reviewer note is required when rejecting a youth registration.'
                : 'A reviewer note is required when returning a youth registration for correction.'];
        } else {
            $result = $osyProfile->setVerificationStatus($profileId, $action, $remark, $_SESSION['user_id']);
        }

        if ($result['success']) {
            $profile = $osyProfile->getById($profileId);

            if ($profile && !empty($profile['linked_user_id'])) {
                $userId = $profile['linked_user_id'];

                // Bug 4 fix: set user status based on action and CHECK the result
                if ($action === 'Verified') {
                    $newUserStatus = 'Active';
                } elseif ($action === 'Rejected') {
                    $newUserStatus = 'Declined'; // block login, allow re-registration with new account
                } else {
                    $newUserStatus = 'Action Required'; // returned for correction, allow login to fix & resubmit
                }

                $updateResult = $database->execute(
                    "UPDATE users SET status = ? WHERE id = ?",
                    [$newUserStatus, $userId],
                    "si"
                );

                if (!$updateResult) {
                    $message = 'Profile status was updated, but the user account status could not be updated. Please contact a system administrator.';
                    $messageType = 'error';
                } else {
                    // Send notification to the youth with appropriate message
                    if ($action === 'Verified') {
                        $notifTitle   = 'Registration Approved ✅';
                        $notifBody    = 'Your youth registration has been approved by your SK Chairman. You can now log in and access job opportunities and training programs.';
                    } elseif ($action === 'Rejected') {
                        $notifTitle   = 'Registration Rejected ❌';
                        $notifBody    = 'Your youth registration has been rejected by your SK Chairman.'
                            . ($remark ? ' Reason: ' . $remark : '')
                            . ' You may re-register with a new account or contact your SK Chairman for further guidance.';
                    } else {
                        $notifTitle   = 'Registration Needs Correction ⚠️';
                        $notifBody    = 'Your youth registration needs corrections before it can be approved.'
                            . ($remark ? ' Reason: ' . $remark : ' Please review and update your profile.');
                    }

                    $notification->sendToUser($userId, $notifTitle, $notifBody, 'System');
                    if ($remark !== '') {
                        $smsService = new SmsService($database);
                        $emailService = new EmailService($database);
                        if (!empty($profile['phone'])) {
                            $smsResult = $smsService->send($profile['phone'], $remark, $notifTitle);
                            if (empty($smsResult['success'])) {
                                error_log('Youth verification SMS failed: ' . ($smsResult['message'] ?? 'unknown error'));
                            }
                        }
                        if (!empty($profile['email'])) {
                            $emailResult = $emailService->send(
                                $profile['email'],
                                $notifTitle,
                                '<p>' . htmlspecialchars($notifBody) . '</p>'
                            );
                            if (empty($emailResult['success'])) {
                                error_log('Youth verification email failed: ' . ($emailResult['message'] ?? 'unknown error'));
                            }
                        }
                    }

                    if ($action === 'Rejected') {
                        $deleteResult = $osyProfile->deleteRejectedYouthRegistration($profileId, $userId);
                        if (!$deleteResult['success']) {
                            $message = 'The rejected youth account could not be deleted completely: ' . $deleteResult['message'];
                            $messageType = 'error';
                        } else {
                            $message = 'Youth profile and account have been permanently deleted.';
                            $messageType = 'success';
                        }
                    }
                    if ($action !== 'Rejected') {
                        $actionLabel = $action === 'Verified' ? 'approved' : 'returned for correction';
                        $message = 'Youth profile has been ' . $actionLabel . '.';
                        $messageType = 'success';
                    }
                }
            }

            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                'SK Chairman ' . ($action === 'Verified' ? 'approved' : ($action === 'Rejected' ? 'rejected' : 'returned')) . ' youth verification',
                'OSYProfile',
                $profileId,
                json_encode(['action' => $action, 'remark' => $remark])
            );

            (new Cache(30))->forgetPrefix('verify_youth_');
            (new Cache(60))->forgetPrefix('dashboard_');
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }
}


?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-10">
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-600 tracking-wider uppercase mb-4">
        <span>Verification</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-blue-900 font-bold">Youth Verification</span>
    </nav>
    <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight">Review Youth Registrations</h1>
    <p class="text-slate-600 mt-2 max-w-2xl">Approve or reject youth registration submissions from your barangay before they enter the matching pipeline.</p>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 <?php echo $messageType === 'error' ? 'bg-red-50 border border-red-200' : 'bg-green-50 border border-green-200'; ?> rounded-xl">
        <p class="<?php echo $messageType === 'error' ? 'text-red-800' : 'text-green-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'error' ? 'error' : 'check_circle'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<div id="verifyContainer" class="space-y-6">
    <?php for ($i = 0; $i < 3; $i++): ?>
        <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-6">
                <div>
                    <div class="skeleton-pulse h-6 w-48 rounded mb-2"></div>
                    <div class="skeleton-pulse h-4 w-32 rounded mb-1"></div>
                    <div class="skeleton-pulse h-4 w-24 rounded"></div>
                </div>
                <div class="skeleton-pulse h-8 w-32 rounded-full"></div>
            </div>
            <div class="grid gap-4 mt-6 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded-3xl bg-slate-50 dark:bg-slate-900 p-4">
                    <div class="skeleton-pulse h-3 w-16 rounded mb-2"></div>
                    <div class="skeleton-pulse h-6 w-12 rounded"></div>
                </div>
                <div class="rounded-3xl bg-slate-50 dark:bg-slate-900 p-4">
                    <div class="skeleton-pulse h-3 w-32 rounded mb-2"></div>
                    <div class="skeleton-pulse h-6 w-24 rounded"></div>
                </div>
                <div class="rounded-3xl bg-slate-50 dark:bg-slate-900 p-4">
                    <div class="skeleton-pulse h-3 w-16 rounded mb-2"></div>
                    <div class="skeleton-pulse h-6 w-32 rounded"></div>
                </div>
            </div>
        </div>
    <?php endfor; ?>
</div>


<script>
    (function() {
        function escapeHtml(value) { return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[c]); }
        window.loadPendingYouth = loadPendingYouth;

        function renderPendingYouth(res) {
            const container = document.getElementById('verifyContainer');
            if (!res.success) {
                container.innerHTML = `<div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-rose-200 dark:border-rose-900/50 p-8 text-center text-rose-500"><span class="material-symbols-outlined text-4xl mb-2">error</span><p class="font-medium">${escapeHtml(res.message || 'Unable to load pending youth profiles. Please try again.')}</p><button onclick="window.loadPendingYouth()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 transition">Try Again</button></div>`;
                return;
            }
            if (!res.profiles || res.profiles.length === 0) {
                container.innerHTML = `<div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-700 p-8"><h2 class="text-xl font-bold text-slate-900 dark:text-white">No pending youth profiles</h2><p class="text-sm text-slate-500 mt-3">There are no youth profiles awaiting verification for your barangay at the moment.</p></div>`;
                return;
            }

                    const csrfToken = '<?php echo htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>';
                    const reviewProfiles = [...res.profiles].sort((a, b) => {
                        const aReturned = a.verification_status === 'Action Required' ? 1 : 0;
                        const bReturned = b.verification_status === 'Action Required' ? 1 : 0;
                        return aReturned - bReturned;
                    });

                    container.innerHTML = reviewProfiles.map((profile, profileIndex) => {
                        const isReturnedForCorrection = profile.verification_status === 'Action Required';
                        const previousProfile = reviewProfiles[profileIndex - 1];
                        const sectionHeading = isReturnedForCorrection && (!previousProfile || previousProfile.verification_status !== 'Action Required')
                            ? `<div id="returned-for-correction" class="pt-6"><h2 class="text-xl font-bold text-amber-800 dark:text-amber-300">Returned for Correction</h2><p class="mt-1 text-sm text-amber-700 dark:text-amber-400">These youth profiles were returned with notes and are ready for another review.</p></div>`
                            : (!isReturnedForCorrection && profileIndex === 0
                                ? `<div><h2 class="text-xl font-bold text-slate-900 dark:text-white">Awaiting Verification</h2><p class="mt-1 text-sm text-slate-500">Review newly submitted youth registrations below.</p></div>`
                                : '');
                        const profImg = profile.image_path ? `youth-document.php?type=profile&profile_id=${profile.id}` : '';
                        const govtIdImage = profile.govt_id_image || '';
                        const idDocument = govtIdImage ? `youth-document.php?type=govt_id&profile_id=${profile.id}` : '';
                        const idIsImage = /\.(jpe?g|png|gif|webp)$/i.test(govtIdImage);
                        const certificateDocument = profile.certificate_document_path ? `youth-document.php?type=certificate&profile_id=${profile.id}` : '';
                        const certificateIsImage = /\.(jpe?g|png|gif|webp)$/i.test(profile.certificate_document_path || '');
                        let certificationPaths = [];
                        if (profile.identity_document_path) {
                            try {
                                const storedPaths = JSON.parse(profile.identity_document_path);
                                certificationPaths = (Array.isArray(storedPaths) ? storedPaths : [profile.identity_document_path]).filter(p => typeof p === 'string' && p.trim() !== '');
                            } catch (error) {
                                if (typeof profile.identity_document_path === 'string' && profile.identity_document_path.trim() !== '') {
                                    certificationPaths = [profile.identity_document_path];
                                }
                            }
                        }

                        let docsHtml = '';
                        if (profImg || idDocument || certificateDocument || certificationPaths.length) {
                            docsHtml = `<div class="rounded-3xl border border-slate-200 bg-slate-50 dark:bg-slate-900 p-4"><p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Uploaded files</p><div class="mt-4 space-y-4">`;

                            if (profImg) {
                                docsHtml += `<div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 p-3">
                                    <div class="flex items-center justify-between mb-2">
                                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Profile Photo</p>
                                        <a href="${profImg}" target="_blank" rel="noopener noreferrer" class="text-xs text-blue-600 dark:text-blue-400 hover:underline inline-flex items-center gap-1">Open <span class="material-symbols-outlined text-xs">open_in_new</span></a>
                                    </div>
                                    <img src="${profImg}&w=480" data-full-src="${profImg}" alt="Youth profile photo" loading="lazy" decoding="async" data-approval-image role="button" tabindex="0" class="max-h-48 w-full cursor-zoom-in rounded-xl border border-slate-200 dark:border-slate-700 object-contain" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
                                    <div class="hidden p-2 rounded-lg bg-amber-50 dark:bg-amber-900/30 text-xs text-amber-800 dark:text-amber-200">Photo preview unavailable. <a href="${profImg}" target="_blank" class="underline font-semibold">Open directly</a></div>
                                </div>`;
                            }
                            if (idDocument) {
                                const idLabel = profile.govt_id_type ? `Government ID (${escapeHtml(profile.govt_id_type)})` : 'Government ID';
                                docsHtml += `<div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 p-3">
                                    <div class="flex items-center justify-between mb-2">
                                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">${idLabel}</p>
                                        <a href="${idDocument}" target="_blank" rel="noopener noreferrer" class="text-xs text-blue-600 dark:text-blue-400 hover:underline inline-flex items-center gap-1">Open <span class="material-symbols-outlined text-xs">open_in_new</span></a>
                                    </div>`;
                                if (profile.govt_id_number) {
                                    docsHtml += `<p class="text-xs text-slate-500 dark:text-slate-400 mb-2">ID Number: <span class="font-mono font-semibold text-slate-700 dark:text-slate-200">${escapeHtml(profile.govt_id_number)}</span></p>`;
                                }
                                docsHtml += idIsImage
                                    ? `<img src="${idDocument}&w=480" data-full-src="${idDocument}" alt="Government ID document" loading="lazy" decoding="async" data-approval-image role="button" tabindex="0" class="max-h-48 w-full cursor-zoom-in rounded-xl border border-slate-200 dark:border-slate-700 object-contain" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
                                       <div class="hidden p-2 rounded-lg bg-amber-50 dark:bg-amber-900/30 text-xs text-amber-800 dark:text-amber-200">ID preview unavailable. <a href="${idDocument}" target="_blank" class="underline font-semibold">Open directly</a></div>`
                                    : `<a href="${idDocument}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-700 dark:text-blue-400 hover:underline p-3 rounded-xl bg-slate-50 dark:bg-slate-900 w-full"><span class="material-symbols-outlined text-base">description</span> Open PDF Document</a>`;
                                docsHtml += `</div>`;
                            }
                            if (certificateDocument) {
                                docsHtml += `<div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 p-3">
                                    <div class="flex items-center justify-between mb-2">
                                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Certificate of Residency / Indigency</p>
                                        <a href="${certificateDocument}" target="_blank" rel="noopener noreferrer" class="text-xs text-blue-600 dark:text-blue-400 hover:underline inline-flex items-center gap-1">Open <span class="material-symbols-outlined text-xs">open_in_new</span></a>
                                    </div>`;
                                docsHtml += certificateIsImage
                                    ? `<img src="${certificateDocument}&w=480" data-full-src="${certificateDocument}" alt="Certificate of Residency or Indigency" loading="lazy" decoding="async" data-approval-image role="button" tabindex="0" class="max-h-48 w-full cursor-zoom-in rounded-xl border border-slate-200 dark:border-slate-700 object-contain" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
                                       <div class="hidden p-2 rounded-lg bg-amber-50 dark:bg-amber-900/30 text-xs text-amber-800 dark:text-amber-200">Certificate preview unavailable. <a href="${certificateDocument}" target="_blank" class="underline font-semibold">Open directly</a></div>`
                                    : `<a href="${certificateDocument}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-700 dark:text-blue-400 hover:underline p-3 rounded-xl bg-slate-50 dark:bg-slate-900 w-full"><span class="material-symbols-outlined text-base">description</span> Open certificate document</a>`;
                                docsHtml += `</div>`;
                            }
                            if (certificationPaths.length) {
                                docsHtml += `<div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 p-3">
                                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Certification / Supporting Documents (${certificationPaths.length})</p>
                                    <div class="grid gap-3 sm:grid-cols-2">`;
                                certificationPaths.forEach((certPath, index) => {
                                    const documentUrl = `youth-document.php?type=certification&profile_id=${profile.id}&index=${index}`;
                                    const isImage = /\.(jpe?g|png|gif|webp)$/i.test(certPath);
                                    docsHtml += `<div class="p-2 rounded-xl border border-slate-100 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/50">`;
                                    if (isImage) {
                                        docsHtml += `
                                            <div class="flex items-center justify-between mb-1.5">
                                                <span class="text-[11px] font-semibold text-slate-500">Document ${index + 1}</span>
                                                <a href="${documentUrl}" target="_blank" rel="noopener noreferrer" class="text-xs text-blue-600 dark:text-blue-400 hover:underline inline-flex items-center gap-0.5">Open <span class="material-symbols-outlined text-xs">open_in_new</span></a>
                                            </div>
                                            <img src="${documentUrl}&w=480" data-full-src="${documentUrl}" alt="Supporting document ${index + 1}" loading="lazy" decoding="async" data-approval-image role="button" tabindex="0" class="max-h-44 w-full cursor-zoom-in rounded-lg border border-slate-200 dark:border-slate-700 bg-white object-contain" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
                                            <div class="hidden p-2 rounded bg-amber-50 dark:bg-amber-900/30 text-xs text-amber-800 dark:text-amber-200">Preview unavailable. <a href="${documentUrl}" target="_blank" class="underline font-semibold">Open</a></div>`;
                                    } else {
                                        docsHtml += `<a href="${documentUrl}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 text-sm font-semibold text-blue-700 dark:text-blue-400 hover:underline p-2 rounded-lg bg-white dark:bg-slate-800 w-full"><span class="material-symbols-outlined text-base">description</span> Open PDF (${index + 1})</a>`;
                                    }
                                    docsHtml += `</div>`;
                                });
                                docsHtml += `</div></div>`;
                            }
                            docsHtml += `</div></div>`;
                        } else {
                            docsHtml = `<div class="rounded-3xl border border-dashed border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 p-6 flex flex-col items-center justify-center text-center">
                                <span class="material-symbols-outlined text-4xl text-slate-300 dark:text-slate-600 mb-2">folder_off</span>
                                <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">No documents uploaded</p>
                                <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">This youth profile does not have any attached ID or certification files.</p>
                            </div>`;
                        }

                        const isTransfer = Boolean(profile.is_transfer);
                        const statusBadge = isTransfer
                            ? `<span class="inline-flex items-center gap-1.5 rounded-full bg-violet-100 text-violet-800 dark:bg-violet-900/40 dark:text-violet-300 px-3.5 py-1.5 text-xs font-bold uppercase tracking-wide border border-violet-300 dark:border-violet-700">
                                <span class="material-symbols-outlined text-sm">swap_horiz</span> Transfer Request
                               </span>`
                            : `<span class="inline-flex items-center rounded-full bg-orange-100 text-orange-800 px-3 py-1.5 text-xs font-semibold uppercase">Pending Verification</span>`;

                        const transferBanner = isTransfer
                            ? `<div class="mb-5 p-4 rounded-2xl bg-violet-50 dark:bg-violet-900/20 border border-violet-200 dark:border-violet-800 text-sm">
                                <div class="flex items-center gap-2 font-bold text-violet-900 dark:text-violet-200">
                                    <span class="material-symbols-outlined text-lg">swap_horiz</span>
                                    <span>Transfer Request: Move from Barangay <strong>${profile.from_barangay || 'Previous'}</strong> to <strong>${profile.to_barangay || profile.barangay}</strong></span>
                                </div>
                                ${profile.request_remark ? `<p class="mt-2 text-xs text-violet-800 dark:text-violet-300"><strong>Reason given by youth:</strong> ${profile.request_remark}</p>` : ''}
                                <p class="mt-1 text-[11px] text-violet-600 dark:text-violet-400">Requested: ${profile.requested_at || 'Recently'}</p>
                               </div>`
                            : '';

                        const actionFormHtml = isTransfer
                            ? `<form method="POST" class="space-y-4 mt-4">
                                <input type="hidden" name="csrf_token" value="${csrfToken}">
                                <input type="hidden" name="review_transfer" value="1">
                                <input type="hidden" name="transfer_id" value="${profile.transfer_id}">
                                <textarea name="remark" rows="2" class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="Review note for the youth (optional)..."></textarea>
                                <div class="flex flex-wrap gap-3">
                                    <button type="submit" name="action" value="approve" class="rounded-2xl bg-violet-700 hover:bg-violet-800 text-white px-6 py-3 text-sm font-semibold transition flex items-center gap-2">
                                        <span class="material-symbols-outlined text-base">check_circle</span> Verify &amp; Transfer
                                    </button>
                                    <button type="submit" name="action" value="reject" class="rounded-2xl bg-slate-300 hover:bg-slate-400 text-slate-800 px-6 py-3 text-sm font-semibold transition flex items-center gap-2">
                                        <span class="material-symbols-outlined text-base">cancel</span> Decline Transfer
                                    </button>
                                </div>
                               </form>`
                            : `<form method="POST" class="space-y-4 mt-4">
                                <input type="hidden" name="csrf_token" value="${csrfToken}">
                                <input type="hidden" name="verify_youth" value="1">
                                <input type="hidden" name="profile_id" value="${profile.id}">
                                <textarea name="remark" rows="3" class="w-full rounded-3xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-900 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="Add a note for the youth (required when returning or rejecting)..."></textarea>
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                    <div class="flex flex-wrap gap-3">
                                        <button type="submit" name="action" value="approve" class="rounded-2xl bg-green-700 text-white px-6 py-3 text-sm font-semibold hover:bg-green-600 transition flex items-center gap-2">Approve</button>
                                        <button type="submit" name="action" value="return" class="rounded-2xl bg-amber-600 text-white px-6 py-3 text-sm font-semibold hover:bg-amber-500 transition flex items-center gap-2">Return for Correction</button>
                                        <button type="submit" name="action" value="reject" class="rounded-2xl bg-red-700 text-white px-6 py-3 text-sm font-semibold hover:bg-red-600 transition flex items-center gap-2">Reject</button>
                                    </div>
                                </div>
                               </form>`;

                        const fullName = [profile.first_name, profile.middle_name, profile.last_name, profile.suffix]
                            .filter(v => v !== null && v !== undefined && String(v).trim() !== '')
                            .join(' ');
                        let assemblySummary = escapeHtml(profile.attended_kk_assembly || 'N/A');
                        if (profile.attended_kk_assembly === 'Yes' && profile.kk_assembly_attendance_count) {
                            assemblySummary += ` (${escapeHtml(profile.kk_assembly_attendance_count)})`;
                        } else if (profile.attended_kk_assembly === 'No' && profile.kk_assembly_absence_reason) {
                            assemblySummary += ` (${escapeHtml(profile.kk_assembly_absence_reason)})`;
                        }
                        const experienceText = (profile.experience_years !== null && profile.experience_years !== undefined && profile.experience_years !== '')
                            ? `${escapeHtml(profile.experience_years)} yr(s)`
                            : 'N/A';

                        return sectionHeading + `
                    <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border ${isTransfer ? 'border-violet-300 dark:border-violet-700' : 'border-slate-200 dark:border-slate-700'} p-8">
                        ${transferBanner}
                        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-6">
                            <div>
                                <h2 class="text-xl font-bold text-slate-900 dark:text-white">${escapeHtml(fullName)}</h2>
                                <p class="text-sm text-slate-500 mt-2">Barangay: ${escapeHtml(profile.barangay)}</p>
                                <p class="text-sm text-slate-500">Profile Type: ${escapeHtml(profile.profile_type || 'OSY')}</p>
                                <p class="text-sm text-slate-500">Registered: ${escapeHtml(profile.created_at || 'N/A')}</p>
                            </div>
                            ${statusBadge}
                        </div>
                        <div class="grid gap-4 mt-6 sm:grid-cols-2 lg:grid-cols-3">
                            <div class="rounded-3xl bg-slate-50 dark:bg-slate-900 p-4"><p class="text-xs uppercase font-bold text-slate-500 dark:text-slate-400">Age</p><p class="mt-2 text-lg font-semibold text-slate-900 dark:text-white">${escapeHtml(profile.age || '-')}</p></div>
                            <div class="rounded-3xl bg-slate-50 dark:bg-slate-900 p-4"><p class="text-xs uppercase font-bold text-slate-500 dark:text-slate-400">Educational Attainment</p><p class="mt-2 text-lg font-semibold text-slate-900 dark:text-white">${escapeHtml(profile.education_level || '-')}</p></div>
                            <div class="rounded-3xl bg-slate-50 dark:bg-slate-900 p-4"><p class="text-xs uppercase font-bold text-slate-500 dark:text-slate-400">Phone</p><p class="mt-2 text-lg font-semibold text-slate-900 dark:text-white">${escapeHtml(profile.phone || '-')}</p></div>
                        </div>
                        <div class="mt-6 grid gap-6 lg:grid-cols-2">
                            <div class="space-y-6">
                                <div class="rounded-3xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 p-4">
                                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Submitted information</p>
                                    <dl class="mt-4 space-y-3 text-sm text-slate-600 dark:text-slate-300">
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Email</dt><dd class="text-right break-all">${escapeHtml(profile.email || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Sex</dt><dd class="text-right">${escapeHtml(profile.gender || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Birthdate</dt><dd class="text-right">${escapeHtml(profile.date_of_birth || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Civil Status</dt><dd class="text-right">${escapeHtml(profile.civil_status || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Region</dt><dd class="text-right">${escapeHtml(profile.region || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Province / Municipality</dt><dd class="text-right">${escapeHtml([profile.municipality, profile.province].filter(Boolean).join(', ') || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Purok / Barangay</dt><dd class="text-right">${escapeHtml([profile.purok || profile.address, profile.barangay].filter(Boolean).join(', ') || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Course / Field</dt><dd class="text-right">${escapeHtml(profile.course || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Experience</dt><dd class="text-right">${experienceText}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Occupation</dt><dd class="text-right">${escapeHtml(profile.occupation || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Work Status</dt><dd class="text-right">${escapeHtml(profile.work_status || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Engagement Status</dt><dd class="text-right">${escapeHtml(profile.engagement_status || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Primary Skill</dt><dd class="text-right font-semibold text-blue-700 dark:text-blue-400">${escapeHtml(profile.primary_skill || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Additional Skills</dt><dd class="text-right">${escapeHtml(profile.skills || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Certifications</dt><dd class="text-right">${escapeHtml(profile.certificates || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Interests</dt><dd class="text-right">${escapeHtml(profile.interests || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Reason Not in School</dt><dd class="text-right">${escapeHtml(profile.reason_for_not_in_school || 'N/A')}</dd></div>
                                    </dl>
                                </div>
                                <div class="rounded-3xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 p-4">
                                    <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">KK Survey Demographics (Annex 3)</p>
                                    <dl class="mt-4 space-y-3 text-sm text-slate-600 dark:text-slate-300">
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Youth Age Group</dt><dd class="text-right">${escapeHtml(profile.youth_age_group || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Youth Classification</dt><dd class="text-right">${escapeHtml(profile.youth_classification || 'N/A')}</dd></div>
                                        ${profile.specific_needs ? `<div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Specific Needs</dt><dd class="text-right text-amber-700 dark:text-amber-300 font-semibold">${escapeHtml(profile.specific_needs)}</dd></div>` : ''}
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Registered SK Voter</dt><dd class="text-right">${escapeHtml(profile.is_sk_voter || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Registered National Voter</dt><dd class="text-right">${escapeHtml(profile.is_national_voter || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Voted in Last SK Election</dt><dd class="text-right">${escapeHtml(profile.voted_last_sk_election || 'N/A')}</dd></div>
                                        <div class="flex justify-between gap-4"><dt class="font-medium text-slate-500">Attended KK Assembly</dt><dd class="text-right">${assemblySummary}</dd></div>
                                    </dl>
                                </div>
                            </div>
                            ${docsHtml}
                        </div>
                        <div class="mt-6">
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-300">Reviewer Note ${isTransfer ? '(optional)' : '(optional &mdash; required for Reject or Return for Correction)'}</p>
                            ${actionFormHtml}
                        </div>
                    </div>`;
                    }).join('');
            if (window.location.hash === '#returned-for-correction') {
                document.getElementById('returned-for-correction')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function loadPendingYouth() {
            const url = `../api/get_system_data.php?view=verify_youth`;
            if (window.swr) {
                window.swr.fetch(url, {
                    cacheKey: 'verify_youth_list',
                    onCacheHit: renderPendingYouth,
                    onFreshData: renderPendingYouth,
                    onError: (err) => {
                        console.error('Failed to load pending youth profiles:', err);
                        const c = document.getElementById('verifyContainer');
                        if (c && c.querySelector('.skeleton-pulse')) {
                            c.innerHTML = `<div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-700 p-8 text-center text-rose-500">
                                <span class="material-symbols-outlined text-4xl mb-2">error</span>
                                <p class="font-medium">Unable to load pending youth profiles. Please refresh or try again.</p>
                                <button onclick="loadPendingYouth()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 transition">Try Again</button>
                            </div>`;
                        }
                    }
                });
            } else {
                fetch(url)
                    .then(r => r.json())
                    .then(renderPendingYouth)
                    .catch(err => {
                        console.error('Failed to load pending youth profiles:', err);
                        document.getElementById('verifyContainer').innerHTML = `<div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-700 p-8 text-center text-rose-500">
                            <span class="material-symbols-outlined text-4xl mb-2">error</span>
                            <p class="font-medium">Unable to load pending youth profiles. Please refresh or try again.</p>
                            <button onclick="loadPendingYouth()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-xl text-sm font-semibold hover:bg-blue-800 transition">Try Again</button>
                        </div>`;
                    });
            }
        }

        document.getElementById('verifyContainer').addEventListener('submit', function(event) {
            const submitter = event.submitter;
            const action = submitter ? submitter.value : '';
            const form = event.target;
            const remark = form.elements.namedItem('remark');
            if (!remark || !['reject', 'return'].includes(action) || remark.value.trim() !== '') {
                return;
            }

            event.preventDefault();
            alert(action === 'reject'
                ? 'A reviewer note is required when rejecting a youth registration.'
                : 'A reviewer note is required when returning a youth registration for correction.');
            remark.focus();
        });

        loadPendingYouth();
    })();
</script>
<script src="../assets/js/approval-image-viewer.js"></script>
<style>
    .skeleton-pulse {
        background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
        background-size: 200% 100%;
        animation: skeleton-shimmer 1.4s ease-in-out infinite;
        display: block;
    }

    .dark .skeleton-pulse {
        background: linear-gradient(90deg, #1e293b 25%, #334155 50%, #1e293b 75%);
        background-size: 200% 100%;
    }

    @keyframes skeleton-shimmer {
        0% {
            background-position: 200% 0
        }

        100% {
            background-position: -200% 0
        }
    }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>