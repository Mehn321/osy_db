<?php
$pageTitle = 'Manage SK Chairmen';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/Notification.php';
require_once __DIR__ . '/../Classes/Cache.php';

requireLogin();
requireRole('lydo');

$reference = new Reference($database);
$barangays = $reference->getByCategory('barangay');
$userModel = new User($database);
$auditLog = new AuditLog($database);
$cache = new Cache(60);

$message = '';
$messageType = 'success';
$newChairmanPassword = null;

// Handle DELETE chairman
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_chairman'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Invalid or expired form submission.';
        $messageType = 'error';
    } else {
        try {
            $chairmanId = intval($_POST['chairman_id']);
            if ($chairmanId <= 0 || !$database->fetchOne(
                "SELECT id FROM users WHERE id = ? AND role = 'sk_chairman'",
                [$chairmanId],
                'i'
            )) {
                throw new Exception('SK Chairman account not found.');
            }

            $database->beginTransaction();
            try {
                $database->execute(
                    "DELETE FROM user_role_profiles WHERE user_id = ? AND role = 'sk_chairman'",
                    [$chairmanId],
                    'i'
                );
                $database->execute("DELETE FROM users WHERE id = ? AND role = 'sk_chairman'", [$chairmanId], 'i');
                $database->commit();
            } catch (Exception $e) {
                $database->rollback();
                throw $e;
            }

            $cache->forget('sk_chairmen_list_v3');
            $message = 'SK Chairman account deleted successfully.';
            $messageType = 'success';
            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                'Deleted SK Chairman account',
                'User',
                $chairmanId,
                ''
            );
        } catch (Exception $e) {
            $message = 'Error deleting SK Chairman: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Handle EDIT chairman details
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_chairman'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Invalid or expired form submission.';
        $messageType = 'error';
    } else {
        try {
            $chairmanId = intval($_POST['chairman_id']);
            $firstName = trim((string) ($_POST['first_name'] ?? ''));
            $lastName = trim((string) ($_POST['last_name'] ?? ''));
            $fullname = User::formatName([
                'first_name' => $firstName,
                'last_name' => $lastName,
            ], '');
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $barangay = trim($_POST['barangay'] ?? '');
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $officialPosition = trim((string) ($_POST['official_position'] ?? ''));
            $termStart = trim((string) ($_POST['term_start'] ?? ''));
            $termEnd = trim((string) ($_POST['term_end'] ?? ''));
            $officeContact = trim((string) ($_POST['office_contact'] ?? ''));

            $fullNameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
            if ($firstName === '' || $lastName === '') {
                throw new Exception('First name and last name are required.');
            }
            if ($fullNameLength > 100) {
                throw new Exception('First name and last name must total no more than 100 characters.');
            }
            if ($username === '' || $email === '' || $barangay === '') {
                throw new Exception('All chairman details are required.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Enter a valid email address.');
            }
            if ($phone !== '' && strlen(preg_replace('/\D+/', '', $phone) ?? '') !== 11) {
                throw new Exception('Enter a valid 11-digit phone number.');
            }
            foreach (['Term start' => $termStart, 'Term end' => $termEnd] as $label => $termDate) {
                if ($termDate === '') {
                    continue;
                }
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $termDate);
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (!$date
                    || $date->format('Y-m-d') !== $termDate
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
                    throw new Exception("Enter a valid {$label} date.");
                }
            }
            if (strlen($officialPosition) > 150 || strlen($officeContact) > 50) {
                throw new Exception('Position or office contact exceeds the allowed length.');
            }
            if ($termStart !== '' && $termEnd !== '' && $termStart > $termEnd) {
                throw new Exception('The term end date must be on or after the term start date.');
            }
            $existing = $database->fetchOne(
                "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND id != ? LIMIT 1",
                [$barangay, $chairmanId],
                'si'
            );
            if ($existing) {
                throw new Exception('Another SK Chairman is already assigned to this barangay.');
            }
            $userModel->ensureAccountProfileSchema();
            $database->beginTransaction();
            try {
                $database->execute(
                    "UPDATE users SET first_name = ?, last_name = ?, fullname = ?, username = ?, email = ?, barangay = ?, phone = ? WHERE id = ? AND role = 'sk_chairman'",
                    [$firstName, $lastName, $fullname, $username, $email, $barangay, ($phone !== '' ? $phone : null), $chairmanId],
                    'sssssssi'
                );
                $profileResult = $userModel->updateRoleProfile($chairmanId, 'sk_chairman', [
                    'official_position' => $officialPosition,
                    'term_start' => $termStart,
                    'term_end' => $termEnd,
                    'office_contact' => $officeContact,
                ]);
                if (!$profileResult['success']) {
                    throw new Exception($profileResult['message']);
                }
                $database->commit();
            } catch (Exception $e) {
                $database->rollback();
                throw $e;
            }

            $cache->forget('sk_chairmen_list_v3');
            $message = 'SK Chairman details updated successfully.';
            $messageType = 'success';
            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                'Updated SK Chairman details',
                'User',
                $chairmanId,
                ''
            );
        } catch (Exception $e) {
            $message = 'Error updating SK Chairman details: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_chairman'])) {
    // Prevent duplicate submissions using server-side form nonce
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This form has already been submitted or the session expired. Please refresh and try again.';
        $messageType = 'error';
    } else {
        try {
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $firstName = trim((string) ($_POST['first_name'] ?? ''));
            $lastName = trim((string) ($_POST['last_name'] ?? ''));
            $fullname = User::formatName([
                'first_name' => $firstName,
                'last_name' => $lastName,
            ], '');
            $barangay = trim($_POST['barangay']);
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $officialPosition = trim((string) ($_POST['official_position'] ?? ''));
            $termStart = trim((string) ($_POST['term_start'] ?? ''));
            $termEnd = trim((string) ($_POST['term_end'] ?? ''));
            $officeContact = trim((string) ($_POST['office_contact'] ?? ''));

            if ($phone !== '' && strlen(preg_replace('/\D+/', '', $phone) ?? '') !== 11) {
                throw new Exception('Enter a valid 11-digit phone number.');
            }
            $fullNameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
            if ($firstName === '' || $lastName === '' || $fullNameLength > 100) {
                throw new Exception('Enter a first name and last name totaling no more than 100 characters.');
            }

            foreach (['Term start' => $termStart, 'Term end' => $termEnd] as $label => $termDate) {
                if ($termDate === '') {
                    continue;
                }
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $termDate);
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (!$date
                    || $date->format('Y-m-d') !== $termDate
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
                    throw new Exception("Enter a valid {$label} date.");
                }
            }
            if (strlen($officialPosition) > 150 || strlen($officeContact) > 50) {
                throw new Exception('Position or office contact exceeds the allowed length.');
            }
            if ($termStart !== '' && $termEnd !== '' && $termStart > $termEnd) {
                throw new Exception('The term end date must be on or after the term start date.');
            }

            // CHECK: Prevent duplicate SK Chairman per barangay
            $existingChairman = $database->fetchOne(
                "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? LIMIT 1",
                [$barangay],
                "s"
            );
            if ($existingChairman) {
                throw new Exception("A SK Chairman is already assigned to Barangay " . htmlspecialchars($barangay) . ". Delete the existing account first.");
            }

            $userModel->ensureAccountProfileSchema();
            $result = $userModel->createUser([
                'username' => $username,
                'email' => $email,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'fullname' => $fullname,
                'phone' => $phone !== '' ? $phone : null,
                'role' => 'sk_chairman',
                'status' => 'Active',
                'barangay' => $barangay,
                'temp_password_required' => 1,
                'created_by' => $_SESSION['user_id'],
                'role_profile' => [
                    'official_position' => $officialPosition,
                    'term_start' => $termStart,
                    'term_end' => $termEnd,
                    'office_contact' => $officeContact,
                ],
            ]);

            if ($result['success']) {
                $newChairmanPassword = $result['password'] ?? null;
                $message = 'SK Chairman account created successfully.';
                $messageType = 'success';
                $cache->forget('sk_chairmen_list_v3');

                $createdId = $result['id'] ?? $result['user_id'] ?? null;

                // 1. Create a system notification for the new SK Chairman
                $notifObj = new Notification($database);
                $notifObj->sendToUser(
                    $createdId,
                    'Account Created',
                    "Welcome to the Youth Profiling System! Your SK Chairman account has been created by the LYDO. Your temporary password is: $newChairmanPassword. Please change it on your first login.",
                    'System',
                    $_SESSION['user_id']
                );

                // 2. Send welcome email with login credentials
                try {
                    require_once __DIR__ . '/../Classes/EmailService.php';
                    $emailService = new EmailService($database);
                    $emailBody = "
                    <h3>Welcome to the Municipal Youth Profiling System</h3>
                    <p>Hello <strong>" . htmlspecialchars($fullname) . "</strong>,</p>
                    <p>Your SK Chairman account for Barangay <strong>" . htmlspecialchars($barangay) . "</strong> has been created by the LYDO.</p>
                    <p>Here are your temporary credentials to log in:</p>
                    <ul>
                        <li><strong>Username:</strong> " . htmlspecialchars($username) . "</li>
                        <li><strong>Temporary Password:</strong> " . htmlspecialchars($newChairmanPassword) . "</li>
                    </ul>
                    <p>Please log in and change your password to continue using the system.</p>
                ";
                    $emailService->send($email, 'SK Chairman Account Created', $emailBody);
                } catch (Exception $ex) {
                    // Silently log or capture email delivery error so it doesn't block the UI
                    $message .= ' (Email notification could not be sent)';
                }

                $auditLog->logAction(
                    $_SESSION['user_id'],
                    $_SESSION['role'],
                    'Created SK Chairman account',
                    'User',
                    $createdId,
                    json_encode(['username' => $username, 'barangay' => $barangay])
                );
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}


$editId = isset($_GET['edit_id']) ? intval($_GET['edit_id']) : 0;
$editChairman = $editId > 0 ? $database->fetchOne("SELECT * FROM users WHERE id = ? AND role = 'sk_chairman'", [$editId], 'i') : null;
$shouldOpenCreateChairmanModal = $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['create_chairman'])
    && $messageType === 'error';
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-8">
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400 tracking-wider uppercase mb-3" aria-label="Breadcrumb">
        <span>Administration</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-blue-900 dark:text-blue-300 font-bold">SK Chairmen</span>
    </nav>
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
        <div>
            <h1 class="text-3xl md:text-4xl font-extrabold text-slate-900 dark:text-white tracking-tight">Manage SK Chairmen</h1>
            <p class="text-slate-600 dark:text-slate-400 mt-1.5 max-w-2xl">Create accounts and maintain barangay-level youth verification assignments.</p>
        </div>
        <button type="button" id="focusCreateChairman" class="inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-blue-900 text-white text-sm font-bold shadow-sm hover:bg-blue-800">
            <span class="material-symbols-outlined text-lg">person_add</span>
            New Chairman
        </button>
    </div>
</div>

<?php if ($message && !$shouldOpenCreateChairmanModal): ?>
    <div class="mb-6 p-4 <?php echo $messageType === 'error' ? 'bg-red-50 border border-red-200' : 'bg-green-50 border border-green-200'; ?> rounded-xl">
        <p class="<?php echo $messageType === 'error' ? 'text-red-800' : 'text-green-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'error' ? 'error' : 'check_circle'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<?php if ($newChairmanPassword): ?>
    <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-xl">
        <p class="text-sm font-semibold text-blue-900">Temporary password generated:</p>
        <p class="mt-2 text-xl font-bold text-slate-900 bg-slate-100 p-3 rounded-xl break-all"><?php echo htmlspecialchars($newChairmanPassword); ?></p>
        <p class="mt-2 text-xs text-slate-500">Share this temporary password with the SK Chairman. They will be prompted to reset it on first login.</p>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6" aria-label="SK Chairman summary">
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 px-5 py-4 shadow-sm">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Chairmen</p>
                <p id="chairmenCount" class="text-2xl font-extrabold text-slate-900 dark:text-white mt-1">—</p>
            </div>
            <span class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300 inline-flex items-center justify-center"><span class="material-symbols-outlined">groups</span></span>
        </div>
    </div>
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 px-5 py-4 shadow-sm">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Assigned Barangays</p>
                <p id="assignedBarangaysCount" class="text-2xl font-extrabold text-slate-900 dark:text-white mt-1">—</p>
            </div>
            <span class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 inline-flex items-center justify-center"><span class="material-symbols-outlined">location_city</span></span>
        </div>
    </div>
</div>

<div id="createChairmanModal" class="fixed inset-0 z-[80] <?php echo $shouldOpenCreateChairmanModal ? 'flex' : 'hidden'; ?> items-start sm:items-center justify-center overflow-y-auto bg-slate-950/60 p-3 sm:p-4 md:p-6" role="dialog" aria-modal="true" aria-labelledby="createChairmanTitle">
    <div class="my-auto w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-3xl bg-white dark:bg-slate-800 shadow-2xl border border-slate-200 dark:border-slate-700">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 dark:border-slate-700 px-6 py-5">
            <div>
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300 inline-flex items-center justify-center"><span class="material-symbols-outlined text-xl">person_add</span></span>
                    <div>
                        <h2 id="createChairmanTitle" class="text-xl font-bold text-slate-900 dark:text-white">New SK Chairman</h2>
                        <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">Create a barangay account</p>
                    </div>
                </div>
            </div>
            <button type="button" id="closeCreateChairman" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" title="Close create dialog" aria-label="Close create SK Chairman dialog"><span class="material-symbols-outlined">close</span></button>
        </div>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="create_chairman" value="1">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <?php if ($shouldOpenCreateChairmanModal): ?>
                <div class="p-3 bg-red-50 border border-red-200 rounded-xl" role="alert">
                    <p class="text-sm text-red-800"><?php echo htmlspecialchars($message); ?></p>
                </div>
            <?php endif; ?>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="createFirstName" class="text-xs font-bold text-slate-600 dark:text-slate-300">First Name</label>
                    <input id="createFirstName" name="first_name" required maxlength="100" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="Juan">
                </div>
                <div>
                    <label for="createLastName" class="text-xs font-bold text-slate-600 dark:text-slate-300">Last Name</label>
                    <input id="createLastName" name="last_name" required maxlength="100" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="Dela Cruz">
                </div>
            </div>
            <div>
                <label for="createUsername" class="text-xs font-bold text-slate-600 dark:text-slate-300">Username</label>
                <input id="createUsername" name="username" required class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="skchairman01">
            </div>
            <div>
                <label for="createEmail" class="text-xs font-bold text-slate-600 dark:text-slate-300">Email Address</label>
                <input id="createEmail" type="email" name="email" required class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="chairman@example.com">
            </div>
            <div>
                <label for="createPhone" class="text-xs font-bold text-slate-600 dark:text-slate-300">Mobile / Contact Phone</label>
                <input id="createPhone" type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="Optional phone number">
            </div>
            <div>
                <label for="createBarangay" class="text-xs font-bold text-slate-600 dark:text-slate-300">Assigned Barangay</label>
                <select id="createBarangay" name="barangay" required class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white">
                    <option value="">Select Barangay</option>
                    <?php foreach ($barangays as $barangay): ?>
                        <option value="<?php echo htmlspecialchars($barangay); ?>"><?php echo htmlspecialchars($barangay); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="createPosition" class="text-xs font-bold text-slate-600 dark:text-slate-300">Official Position</label>
                <input id="createPosition" name="official_position" maxlength="150" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="e.g. SK Chairperson">
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="createTermStart" class="text-xs font-bold text-slate-600 dark:text-slate-300">Term Start</label>
                    <input id="createTermStart" type="date" name="term_start" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="createTermEnd" class="text-xs font-bold text-slate-600 dark:text-slate-300">Term End</label>
                    <input id="createTermEnd" type="date" name="term_end" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white">
                </div>
            </div>
            <div>
                <label for="createOfficeContact" class="text-xs font-bold text-slate-600 dark:text-slate-300">SK Office Contact</label>
                <input id="createOfficeContact" type="tel" name="office_contact" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" class="w-full mt-2 h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm text-slate-900 dark:text-white" placeholder="Optional office phone number">
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" id="cancelCreateChairman" class="rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 py-3 px-6 text-sm font-semibold">Cancel</button>
                <button type="submit" class="inline-flex items-center justify-center gap-2 h-11 rounded-xl bg-blue-900 text-white text-sm font-bold shadow-sm hover:bg-blue-800 px-6">
                    <span class="material-symbols-outlined text-lg">add</span>
                    Create Account
                </button>
            </div>
        </form>
    </div>
</div>

<div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="px-5 md:px-6 py-4 border-b border-slate-200 dark:border-slate-700">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-base md:text-lg font-bold text-slate-900 dark:text-white">Chairman Accounts</h2>
                    <p id="chairmenListStatus" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5" aria-live="polite">Loading accounts...</p>
                </div>
                <div class="flex items-center gap-2">
                    <div class="relative flex-1 sm:flex-none">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-lg">search</span>
                        <input id="chairmenSearch" type="search" placeholder="Search name or barangay" class="w-full sm:w-56 h-10 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 pl-9 pr-3 text-sm text-slate-900 dark:text-white">
                    </div>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="responsive-table w-full text-left text-sm text-slate-700 dark:text-slate-300">
                <thead>
                    <tr>
                        <th class="px-5 py-3 font-bold uppercase">Chairman</th>
                        <th class="px-4 py-3 font-bold uppercase">Barangay</th>
                        <th class="px-4 py-3 font-bold uppercase">Created</th>
                        <th class="px-5 py-3 font-bold uppercase text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="chairmenTableBody">
                    <?php for ($i=0; $i<4; $i++): ?>
                        <tr class="border-t border-slate-200 dark:border-slate-700">
                            <td class="px-5 py-4"><div class="skeleton-pulse h-9 w-44 rounded-xl"></div></td>
                            <td class="px-4 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                            <td class="px-4 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                            <td class="px-5 py-4 text-right"><div class="skeleton-pulse h-8 w-20 rounded-lg float-right"></div></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="editChairmanModal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="editChairmanTitle">
    <div class="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-3xl bg-white dark:bg-slate-800 shadow-2xl border border-slate-200 dark:border-slate-700">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 dark:border-slate-700 px-6 py-5">
            <div>
                <h2 id="editChairmanTitle" class="text-xl font-bold text-slate-900 dark:text-white">Edit SK Chairman</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">Update account details and barangay assignment.</p>
            </div>
            <button type="button" id="closeEditChairman" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" title="Close edit dialog"><span class="material-symbols-outlined">close</span></button>
        </div>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 p-6">
            <input type="hidden" name="edit_chairman" value="1">
            <input type="hidden" name="chairman_id" id="editChairmanId">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editFirstName">First Name</label><input id="editFirstName" name="first_name" required maxlength="100" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editLastName">Last Name</label><input id="editLastName" name="last_name" required maxlength="100" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editUsername">Username</label><input id="editUsername" name="username" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editEmail">Email Address</label><input id="editEmail" type="email" name="email" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editPhone">Mobile / Contact Phone</label><input id="editPhone" type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="Optional phone number"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editBarangay">Assigned Barangay</label><select id="editBarangay" name="barangay" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"><?php foreach ($barangays as $barangay): ?><option value="<?php echo htmlspecialchars($barangay); ?>"><?php echo htmlspecialchars($barangay); ?></option><?php endforeach; ?></select></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editPosition">Official Position</label><input id="editPosition" name="official_position" maxlength="150" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editOfficeContact">SK Office Contact</label><input id="editOfficeContact" type="tel" name="office_contact" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editTermStart">Term Start</label><input id="editTermStart" type="date" name="term_start" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editTermEnd">Term End</label><input id="editTermEnd" type="date" name="term_end" class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div class="md:col-span-2 flex justify-end gap-3 pt-2"><button type="button" id="cancelEditChairman" class="rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 py-3 px-6 text-sm font-semibold">Cancel</button><button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-blue-900 text-white py-3 px-6 text-sm font-semibold hover:bg-blue-800"><span class="material-symbols-outlined text-base">save</span>Save Details</button></div>
        </form>
    </div>
</div>

<script>
    const createChairmanModal = document.getElementById('createChairmanModal');
    const openCreateChairmanButton = document.getElementById('focusCreateChairman');
    const openCreateChairman = () => {
        createChairmanModal?.classList.replace('hidden', 'flex');
        document.getElementById('createFirstName')?.focus();
    };
    const closeCreateChairman = () => {
        if (createChairmanModal?.classList.replace('flex', 'hidden')) {
            openCreateChairmanButton?.focus();
        }
    };

    const editChairmanModal = document.getElementById('editChairmanModal');
    const closeEditChairman = () => editChairmanModal?.classList.replace('flex', 'hidden');
    openCreateChairmanButton?.addEventListener('click', openCreateChairman);
    document.getElementById('closeCreateChairman')?.addEventListener('click', closeCreateChairman);
    document.getElementById('cancelCreateChairman')?.addEventListener('click', closeCreateChairman);
    createChairmanModal?.addEventListener('click', event => {
        if (event.target === createChairmanModal) closeCreateChairman();
    });
    if (createChairmanModal?.classList.contains('flex')) {
        document.getElementById('createFirstName')?.focus();
    }

    document.querySelectorAll('.edit-chairman-btn').forEach(button => {
        button.addEventListener('click', () => {
            document.getElementById('editChairmanId').value = button.dataset.id;
            document.getElementById('editFirstName').value = button.dataset.firstName || '';
            document.getElementById('editLastName').value = button.dataset.lastName || '';
            document.getElementById('editUsername').value = button.dataset.username;
            document.getElementById('editEmail').value = button.dataset.email;
            document.getElementById('editPhone').value = button.dataset.phone || '';
            document.getElementById('editBarangay').value = button.dataset.barangay;
            document.getElementById('editPosition').value = button.dataset.position || '';
            document.getElementById('editOfficeContact').value = button.dataset.officeContact || '';
            document.getElementById('editTermStart').value = button.dataset.termStart || '';
            document.getElementById('editTermEnd').value = button.dataset.termEnd || '';
            editChairmanModal.classList.replace('hidden', 'flex');
            document.getElementById('editFirstName').focus();
        });
    });
    document.getElementById('closeEditChairman')?.addEventListener('click', closeEditChairman);
    document.getElementById('cancelEditChairman')?.addEventListener('click', closeEditChairman);
    editChairmanModal?.addEventListener('click', event => {
        if (event.target === editChairmanModal) closeEditChairman();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeCreateChairman();
            closeEditChairman();
        }
    });
</script>


<script>
(function() {
    let chairmen = [];

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }

    function formatCreatedDate(value) {
        if (!value) return '—';
        const date = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString(undefined, {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    }

    function getInitials(displayName) {
        return String(displayName || '?')
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map(part => part.charAt(0))
            .join('')
            .toUpperCase();
    }

    function renderChairmen() {
        const tbody = document.getElementById('chairmenTableBody');
        const search = document.getElementById('chairmenSearch').value.trim().toLowerCase();
        const visible = chairmen.filter(chairman => {
            const matchesSearch = !search || [
                chairman.first_name,
                chairman.last_name,
                chairman.username,
                chairman.email,
                chairman.phone,
                chairman.barangay,
                chairman.official_position,
                chairman.office_contact
            ].some(value => String(value || '').toLowerCase().includes(search));
            return matchesSearch;
        });

        document.getElementById('chairmenListStatus').textContent =
            visible.length === chairmen.length
                ? `${visible.length} account${visible.length === 1 ? '' : 's'}`
                : `${visible.length} of ${chairmen.length} accounts`;

        if (visible.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="4" class="px-6 py-12 text-center">
                        <div class="w-12 h-12 mx-auto rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-400 inline-flex items-center justify-center mb-3">
                            <span class="material-symbols-outlined">person_search</span>
                        </div>
                        <p class="font-bold text-slate-700 dark:text-slate-200">No chairmen found</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Try changing the search.</p>
                    </td>
                </tr>`;
            return;
        }

        tbody.innerHTML = visible.map(chairman => {
            const rawDisplayName = [chairman.first_name, chairman.last_name].filter(Boolean).join(' ');
            const displayName = escapeHtml(rawDisplayName);
            const username = escapeHtml(chairman.username);
            const phone = escapeHtml(chairman.phone || chairman.office_contact || '');
            const position = escapeHtml(chairman.official_position || '');
            const email = escapeHtml(chairman.email || '');
            const metaLine = [
                `@${username}`,
                position,
                phone || email
            ].filter(Boolean).join(' · ');
            const barangay = escapeHtml(chairman.barangay || 'Unassigned');
            return `
                <tr class="border-t border-slate-200 dark:border-slate-700">
                    <td data-label="Chairman" class="px-5 py-4">
                        <div class="flex items-center gap-3">
                            <span class="w-9 h-9 shrink-0 rounded-full bg-blue-100 dark:bg-blue-900/40 text-blue-800 dark:text-blue-300 inline-flex items-center justify-center text-xs font-extrabold">${escapeHtml(getInitials(rawDisplayName))}</span>
                            <div class="min-w-0">
                                <p class="font-bold text-slate-900 dark:text-white truncate">${displayName}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 truncate">${metaLine}</p>
                            </div>
                        </div>
                    </td>
                    <td data-label="Barangay" class="px-4 py-4">
                        <div class="inline-flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-base text-slate-400">location_on</span>
                            <span>${barangay}</span>
                        </div>
                    </td>
                    <td data-label="Created" class="px-4 py-4 text-xs text-slate-500 dark:text-slate-400">${escapeHtml(formatCreatedDate(chairman.created_at))}</td>
                    <td data-label="Actions" class="table-actions px-5 py-4 text-right">
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <button type="button" onclick="openEditChairman(${Number(chairman.id)})" data-position="${escapeHtml(chairman.official_position || '')}" data-office-contact="${escapeHtml(chairman.office_contact || '')}" data-term-start="${escapeHtml(chairman.term_start || '')}" data-term-end="${escapeHtml(chairman.term_end || '')}" class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 dark:bg-blue-950/40 dark:text-blue-300 text-xs font-bold transition" title="Edit ${displayName}">
                                <span class="material-symbols-outlined text-base">edit</span>Edit
                            </button>
                            <form method="POST" class="inline-block" data-confirm="Permanently delete this SK Chairman account? This cannot be undone." data-confirm-title="Delete Chairman">
                                <input type="hidden" name="form_nonce" value="${escapeHtml(document.querySelector('input[name="form_nonce"]')?.value || '')}">
                                <input type="hidden" name="delete_chairman" value="1">
                                <input type="hidden" name="chairman_id" value="${Number(chairman.id)}">
                                <button type="submit" class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 dark:bg-red-950/30 dark:text-red-300 text-xs font-bold transition" title="Delete ${displayName}">
                                    <span class="material-symbols-outlined text-base">delete</span>Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>`;
        }).join('');
    }

    function handleChairmenData(res) {
        const tbody = document.getElementById('chairmenTableBody');
        try {
            if (!res || !res.success || !res.sk_chairmen || res.sk_chairmen.length === 0) {
                tbody.innerHTML = `<tr><td colspan="4" class="px-6 py-12 text-center text-slate-500">No SK Chairman accounts have been created yet.</td></tr>`;
                document.getElementById('chairmenCount').textContent = '0';
                document.getElementById('assignedBarangaysCount').textContent = '0';
                document.getElementById('chairmenListStatus').textContent = '0 accounts';
                return;
            }

            chairmen = res.sk_chairmen;
            document.getElementById('chairmenCount').textContent = chairmen.length;
            document.getElementById('assignedBarangaysCount').textContent =
                new Set(chairmen.map(chairman => chairman.barangay).filter(Boolean)).size;
            renderChairmen();
        } catch (err) {
            console.error('Error rendering SK chairmen:', err);
            tbody.innerHTML = `<tr><td colspan="4" class="px-6 py-12 text-center text-red-600">Failed to render chairmen accounts. Please refresh.</td></tr>`;
        }
    }

    function loadChairmen() {
        const url = `../api/get_system_data.php?view=sk_chairmen`;
        if (window.swr) {
            window.swr.fetch(url, {
                cacheKey: 'sk_chairmen_list_v3',
                onCacheHit: handleChairmenData,
                onFreshData: handleChairmenData,
                onError: () => {
                    if (!chairmen.length) {
                        document.getElementById('chairmenTableBody').innerHTML =
                            `<tr><td colspan="4" class="px-6 py-12 text-center text-red-600">Unable to load chairman accounts.</td></tr>`;
                        document.getElementById('chairmenListStatus').textContent = 'Could not load accounts';
                    }
                }
            });
        } else {
            fetch(url)
                .then(r => r.json())
                .then(handleChairmenData)
                .catch(() => {
                    document.getElementById('chairmenTableBody').innerHTML =
                        `<tr><td colspan="4" class="px-6 py-12 text-center text-red-600">Unable to load chairman accounts.</td></tr>`;
                    document.getElementById('chairmenListStatus').textContent = 'Could not load accounts';
                });
        }
    }
    
    window.openEditChairman = function(id) {
        const chairman = chairmen.find(item => Number(item.id) === Number(id));
        if (!chairman) return;
        document.getElementById('editChairmanId').value = id;
        document.getElementById('editFirstName').value = chairman.first_name || '';
        document.getElementById('editLastName').value = chairman.last_name || '';
        document.getElementById('editUsername').value = chairman.username || '';
        document.getElementById('editEmail').value = chairman.email || '';
        document.getElementById('editPhone').value = chairman.phone || '';
        document.getElementById('editBarangay').value = chairman.barangay || '';
        document.getElementById('editPosition').value = chairman.official_position || '';
        document.getElementById('editOfficeContact').value = chairman.office_contact || '';
        document.getElementById('editTermStart').value = chairman.term_start || '';
        document.getElementById('editTermEnd').value = chairman.term_end || '';
        document.getElementById('editChairmanModal').classList.replace('hidden', 'flex');
        document.getElementById('editFirstName').focus();
    };

    document.getElementById('chairmenSearch')?.addEventListener('input', renderChairmen);
    loadChairmen();
})();
</script>
<style>
.skeleton-pulse { background: linear-gradient(90deg,#e2e8f0 25%,#f1f5f9 50%,#e2e8f0 75%); background-size: 200% 100%; animation: skeleton-shimmer 1.4s ease-in-out infinite; display: block; }
.dark .skeleton-pulse { background: linear-gradient(90deg,#1e293b 25%,#334155 50%,#1e293b 75%); background-size: 200% 100%; }
@keyframes skeleton-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>