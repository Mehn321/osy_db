<?php
$pageTitle = 'Settings';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'Settings']];
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: lydo-login.php');
    exit;
}
requireRole('lydo');

require_once __DIR__ . '/../includes/header.php';

$message = '';
$messageType = '';
$allowedTabs = ['profile', 'security', 'notifications', 'ai', 'match-youth', 'about'];
$activeTab = $_GET['tab'] ?? 'profile';
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'profile';
}


// Get current system settings
$sys_settings = [];
$raw_settings = $database->fetchAll("SELECT * FROM system_settings");
foreach ($raw_settings as $s) {
    $sys_settings[$s['setting_key']] = $s['setting_value'];
}
$managedGeminiKeys = [];
$savedGeminiKeys = json_decode((string) ($sys_settings['gemini_api_keys'] ?? '[]'), true);
if (is_array($savedGeminiKeys)) {
    $managedGeminiKeys = $savedGeminiKeys;
} elseif (!empty($sys_settings['gemini_api_keys'])) {
    error_log('Gemini API key settings contain invalid JSON.');
}
if (!empty($sys_settings['gemini_api_key'])) {
    array_unshift($managedGeminiKeys, $sys_settings['gemini_api_key']);
}
$managedGeminiKeys = array_values(array_unique(array_filter(
    array_map(static fn($key): string => is_string($key) ? trim($key) : '', $managedGeminiKeys),
    static fn(string $key): bool => $key !== ''
)));
$automaticMatchingSyncEnabled = ($sys_settings['automatic_matching_sync'] ?? '1') === '1';
$brevoEnvironmentApiKey = trim((string) (getenv('BREVO_API_KEY') ?: ($_ENV['BREVO_API_KEY'] ?? $_SERVER['BREVO_API_KEY'] ?? '')));
$brevoEnvironmentSenderEmail = trim((string) (getenv('BREVO_SENDER_EMAIL') ?: ($_ENV['BREVO_SENDER_EMAIL'] ?? $_SERVER['BREVO_SENDER_EMAIL'] ?? '')));
$brevoConfigured = (!empty($sys_settings['brevo_api_key']) || $brevoEnvironmentApiKey !== '')
   && (!empty($sys_settings['brevo_sender_email']) || $brevoEnvironmentSenderEmail !== '');


// Load LYDO account & role profile details so Settings stays in sync with account.php
try {
    $user->ensureAccountProfileSchema();
} catch (Throwable $e) {}
$lydoAccount = $database->fetchOne(
    'SELECT u.username, u.email, u.first_name, u.last_name, u.fullname, u.phone,
            p.job_title, p.department, p.office_location, p.bio
     FROM users u
     LEFT JOIN user_role_profiles p ON p.user_id = u.id
     WHERE u.id = ? LIMIT 1',
    [(int) ($_SESSION['user_id'] ?? 0)],
    'i'
) ?: [];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Prevent duplicate submissions using server-side form nonce
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This request has already been submitted or the session expired. Please refresh and try again.';
        $messageType = 'error';
    } else {
        if (isset($_POST['update_profile'])) {
            $firstName = trim((string) ($_POST['first_name'] ?? ''));
            $lastName = trim((string) ($_POST['last_name'] ?? ''));
            $fullname = User::formatName([
                'first_name' => $firstName,
                'last_name' => $lastName,
            ], '');
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $roleProfileData = [
                'job_title' => trim((string) ($_POST['job_title'] ?? '')),
                'department' => trim((string) ($_POST['department'] ?? '')),
                'office_location' => trim((string) ($_POST['office_location'] ?? '')),
                'bio' => trim((string) ($_POST['bio'] ?? '')),
            ];
            $result = $user->updatePersonalProfile(
                $_SESSION['user_id'],
                $firstName,
                $lastName,
                $email,
                $phone
            );
            if ($result['success']) {
                $roleResult = $user->updateRoleProfile((int) $_SESSION['user_id'], 'lydo', $roleProfileData);
                $_SESSION['first_name'] = $firstName;
                $_SESSION['last_name'] = $lastName;
                $_SESSION['fullname'] = $fullname;
                $_SESSION['email'] = $email;
                $_SESSION['phone'] = $phone;
                $lydoAccount = array_merge($lydoAccount, [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'fullname' => $fullname,
                    'email' => $email,
                    'phone' => $phone,
                ], $roleProfileData);
                $message = $roleResult['success'] ? $result['message'] : $roleResult['message'];
                $messageType = $roleResult['success'] ? 'success' : 'error';
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
            $activeTab = 'profile';
        } elseif (isset($_POST['change_password'])) {
            if ($_POST['new_password'] !== $_POST['confirm_password']) {
                $message = 'New password and confirmation do not match';
                $messageType = 'error';
            } else {
                $result = $user->changePassword(
                    $_SESSION['user_id'],
                    $_POST['current_password'],
                    $_POST['new_password']
                );
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'error';
            }
            $activeTab = 'security';
        } elseif (isset($_POST['update_notifications'])) {
            $supportEmail = trim((string) ($_POST['contact_support_email'] ?? ''));
            $semaphoreApiKey = trim((string) ($_POST['semaphore_api_key'] ?? ''));
            $brevoApiKey = trim((string) ($_POST['brevo_api_key'] ?? ''));
            $brevoSenderEmail = trim((string) ($_POST['brevo_sender_email'] ?? ''));
            if (!filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                $message = 'Enter a valid general Contact Support email address.';
                $messageType = 'error';
            } elseif ($brevoSenderEmail !== '' && !filter_var($brevoSenderEmail, FILTER_VALIDATE_EMAIL)) {
                $message = 'Enter a valid verified Brevo sender email address.';
                $messageType = 'error';
            } else {
                if ($brevoApiKey !== '') {
                    $database->execute(
                        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                        ['brevo_api_key', $brevoApiKey],
                        "ss"
                    );
                    $sys_settings['brevo_api_key'] = $brevoApiKey;
                } elseif (isset($_POST['clear_brevo_api_key'])) {
                    $database->execute(
                        "DELETE FROM system_settings WHERE setting_key = ?",
                        ['brevo_api_key'],
                        "s"
                    );
                    unset($sys_settings['brevo_api_key']);
                }

                if (isset($_POST['clear_brevo_sender_email'])) {
                    $database->execute(
                        "DELETE FROM system_settings WHERE setting_key = ?",
                        ['brevo_sender_email'],
                        "s"
                    );
                    unset($sys_settings['brevo_sender_email']);
                } elseif ($brevoSenderEmail !== '') {
                    $database->execute(
                        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                        ['brevo_sender_email', $brevoSenderEmail],
                        "ss"
                    );
                    $sys_settings['brevo_sender_email'] = $brevoSenderEmail;
                }
                if ($semaphoreApiKey !== '') {
                    $database->execute(
                        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                        ['semaphore_api_key', $semaphoreApiKey],
                        "ss"
                    );
                    $sys_settings['semaphore_api_key'] = $semaphoreApiKey;
                } elseif (isset($_POST['clear_semaphore_api_key'])) {
                    $database->execute(
                        "DELETE FROM system_settings WHERE setting_key = ?",
                        ['semaphore_api_key'],
                        "s"
                    );
                    unset($sys_settings['semaphore_api_key']);
                }
                $database->execute(
                    "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                    ['contact_support_email', $supportEmail],
                    "ss"
                );
                $sys_settings['contact_support_email'] = $supportEmail;
                $brevoConfigured = (!empty($sys_settings['brevo_api_key']) || $brevoEnvironmentApiKey !== '')
                    && (!empty($sys_settings['brevo_sender_email']) || $brevoEnvironmentSenderEmail !== '');
                $message = "Notification settings updated successfully.";
                $messageType = "success";
            }
            $activeTab = 'notifications';
        } elseif (isset($_POST['test_sms'])) {
            require_once __DIR__ . '/../Classes/SmsService.php';
            $sms = new SmsService($database);
            // We'll test with the admin's own phone if available, or just a dummy
            $testResult = $sms->send(
                $_POST['test_phone'] ?? '',
                'This is a test SMS message via the configured gateway.',
                'System Test'
            );
            $message = $testResult['message'];
            $messageType = $testResult['success'] ? 'success' : 'error';
            $activeTab = 'notifications';
        } elseif (isset($_POST['test_email'])) {
            require_once __DIR__ . '/../Classes/EmailService.php';
            $email = new EmailService($database);
            $testResult = $email->send($_POST['test_email_addr'] ?? '', "System Test", "<h1>Test Successful</h1><p>Your Brevo API setup is working perfectly!</p>");
            $message = $testResult['message'];
            $messageType = $testResult['success'] ? 'success' : 'error';
            $activeTab = 'notifications';
        } elseif (isset($_POST['update_ai_settings'])) {
            $newGeminiApiKeyInput = $_POST['new_gemini_api_key'] ?? '';
            $removeKeyFingerprints = $_POST['remove_gemini_api_keys'] ?? [];
            if (!is_string($newGeminiApiKeyInput)) {
                $message = 'Invalid Gemini API key value.';
                $messageType = 'error';
            } elseif (!is_array($removeKeyFingerprints)) {
                $message = 'Invalid Gemini key selection.';
                $messageType = 'error';
            } elseif (strlen($newGeminiApiKeyInput) > 512) {
                $message = 'Gemini API keys must be 512 characters or fewer.';
                $messageType = 'error';
            } else {
                $newGeminiApiKey = trim($newGeminiApiKeyInput);
                $removeKeyFingerprints = array_filter(
                    $removeKeyFingerprints,
                    static fn($fingerprint): bool =>
                        is_string($fingerprint) && preg_match('/^[a-f0-9]{64}$/', $fingerprint) === 1
                );
                $managedGeminiKeys = array_values(array_filter(
                    $managedGeminiKeys,
                    static fn(string $key): bool => !in_array(hash('sha256', $key), $removeKeyFingerprints, true)
                ));
                if ($newGeminiApiKey !== '' && !in_array($newGeminiApiKey, $managedGeminiKeys, true)) {
                    $managedGeminiKeys[] = $newGeminiApiKey;
                }

                $encodedGeminiKeys = json_encode($managedGeminiKeys, JSON_UNESCAPED_SLASHES);
                if ($encodedGeminiKeys === false) {
                    $message = 'Gemini API keys could not be saved. Check the key value and try again.';
                    $messageType = 'error';
                } else {
                    $aiEnabled = isset($_POST['ai_enabled']) ? '1' : '0';
                    $database->execute(
                        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                        ['ai_enabled', $aiEnabled],
                        'ss'
                    );
                    $database->execute(
                        "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                        ['gemini_api_keys', $encodedGeminiKeys],
                        'ss'
                    );
                    $database->execute(
                        "DELETE FROM system_settings WHERE setting_key = ?",
                        ['gemini_api_key'],
                        's'
                    );

                    $sys_settings['ai_enabled'] = $aiEnabled;
                    $sys_settings['gemini_api_keys'] = $encodedGeminiKeys;
                    unset($sys_settings['gemini_api_key']);
                    $message = 'AI settings updated successfully.';
                    $messageType = 'success';
                }
            }
            $activeTab = 'ai';
        }
    }
}

// Load AI usage data
require_once __DIR__ . '/../Classes/GeminiService.php';
$gemini = new GeminiService($database);
$aiStats = $gemini->getUsageStats();

// Load matching sync stats
require_once __DIR__ . '/../Classes/Matching.php';
$matching = new Matching($database);
$syncStats = $matching->getGlobalSyncStats();
$missingMatches = (int) $syncStats['missing_matches'];

$scoringPct = $syncStats['total_possible'] > 0
    ? round(($syncStats['existing_matches'] / $syncStats['total_possible']) * 100, 1)
    : 0;

?>

<div class="settings-page">
    <!-- Page Header -->
    <div class="settings-page__heading mb-8">
        <div class="settings-page__heading-icon">
            <span class="material-symbols-outlined" aria-hidden="true">tune</span>
        </div>
        <div class="min-w-0">
            <p class="settings-page__eyebrow">System administration</p>
            <h2 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight mb-1">Settings</h2>
            <p class="text-slate-600 dark:text-slate-400">Manage your account and system settings.</p>
        </div>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl">
        <p class="<?php echo $messageType === 'success' ? 'text-green-800' : 'text-red-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'success' ? 'check_circle' : 'error'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<div class="settings-layout grid w-full min-w-0 grid-cols-1 gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-8 items-start">
    <!-- Sidebar Navigation -->
    <div class="settings-sidebar min-w-0 lg:col-span-1">
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
            <nav class="settings-tabs space-y-1 p-4" aria-label="Settings sections">
                <button onclick="switchTab('profile')" id="tab-profile" class="w-full text-left px-4 py-3 <?php echo $activeTab === 'profile' ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-900 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?> rounded-lg font-semibold flex items-center gap-3 transition-colors">
                    <span class="material-symbols-outlined">account_circle</span>
                    Profile
                </button>
                <button onclick="switchTab('security')" id="tab-security" class="w-full text-left px-4 py-3 <?php echo $activeTab === 'security' ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-900 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?> rounded-lg font-semibold flex items-center gap-3 transition-colors">
                    <span class="material-symbols-outlined">security</span>
                    Security
                </button>
                <button onclick="switchTab('notifications')" id="tab-notifications" class="w-full text-left px-4 py-3 <?php echo $activeTab === 'notifications' ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-900 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?> rounded-lg font-semibold flex items-center gap-3 transition-colors">
                    <span class="material-symbols-outlined">notifications_active</span>
                    Notifications
                </button>
                <button onclick="switchTab('ai')" id="tab-ai" class="w-full text-left px-4 py-3 <?php echo $activeTab === 'ai' ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-900 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?> rounded-lg font-semibold flex items-center gap-3 transition-colors">
                    <span class="material-symbols-outlined">auto_awesome</span>
                    AI Services
                    <span id="aiTabWarning" class="ml-auto w-2 h-2 rounded-full bg-amber-500 <?php echo $gemini->isConfigured() ? 'hidden' : ''; ?>" title="No Gemini API key configured"></span>
                </button>
                <button onclick="switchTab('match-youth')" id="tab-match-youth" class="w-full text-left px-4 py-3 <?php echo $activeTab === 'match-youth' ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-900 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?> rounded-lg font-semibold flex items-center gap-3 transition-colors">
                    <span class="material-symbols-outlined">hub</span>
                    Match Youth
                </button>
                <button onclick="switchTab('about')" id="tab-about" class="w-full text-left px-4 py-3 <?php echo $activeTab === 'about' ? 'bg-blue-50 dark:bg-blue-900/20 text-blue-900 dark:text-blue-400' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'; ?> rounded-lg font-semibold flex items-center gap-3 transition-colors">
                    <span class="material-symbols-outlined">info</span>
                    About System
                </button>
            </nav>
        </div>
    </div>

    <!-- Main Settings Content -->
    <div class="settings-content min-w-0 lg:col-span-1 space-y-8">
        <!-- Profile Settings -->
        <div id="section-profile" class="<?php echo $activeTab !== 'profile' ? 'hidden' : ''; ?>">
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 sm:p-6 lg:p-8">
                <h3 class="text-xl font-bold text-slate-900 dark:text-white mb-6">Profile Information</h3>
                <form method="POST" class="space-y-6">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Username</label>
                            <input type="text" value="<?php echo htmlspecialchars($lydoAccount['username'] ?? $_SESSION['username'] ?? 'N/A'); ?>" disabled class="w-full px-4 py-3 bg-slate-100 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 rounded-lg disabled:opacity-60" />
                        </div>
                        <div>
                            <label for="first_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">First Name</label>
                            <input id="first_name" type="text" name="first_name" value="<?php echo htmlspecialchars($lydoAccount['first_name'] ?? $_SESSION['first_name'] ?? ''); ?>" required maxlength="100" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                        <div>
                            <label for="last_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Last Name</label>
                            <input id="last_name" type="text" name="last_name" value="<?php echo htmlspecialchars($lydoAccount['last_name'] ?? $_SESSION['last_name'] ?? ''); ?>" required maxlength="100" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Email Address</label>
                            <input type="email" name="email" value="<?php echo htmlspecialchars($lydoAccount['email'] ?? $_SESSION['email'] ?? ''); ?>" required maxlength="100" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Phone Number</label>
                            <input type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" value="<?php echo htmlspecialchars($lydoAccount['phone'] ?? $_SESSION['phone'] ?? ''); ?>" placeholder="09XXXXXXXXX" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Job Title</label>
                            <input type="text" name="job_title" value="<?php echo htmlspecialchars($lydoAccount['job_title'] ?? ''); ?>" maxlength="150" placeholder="e.g. Local Youth Development Officer" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Department or Office</label>
                            <input type="text" name="department" value="<?php echo htmlspecialchars($lydoAccount['department'] ?? ''); ?>" maxlength="150" placeholder="e.g. LYDO Panaon" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Office Location</label>
                            <input type="text" name="office_location" value="<?php echo htmlspecialchars($lydoAccount['office_location'] ?? ''); ?>" maxlength="255" placeholder="Municipal Hall, Panaon" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Account Role</label>
                            <input type="text" value="<?php echo ucfirst(htmlspecialchars($_SESSION['role'] ?? 'N/A')); ?>" disabled class="w-full px-4 py-3 bg-slate-100 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 rounded-lg disabled:opacity-60" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Professional Background</label>
                        <textarea name="bio" rows="3" maxlength="1000" placeholder="Brief summary of responsibilities and background" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900"><?php echo htmlspecialchars($lydoAccount['bio'] ?? ''); ?></textarea>
                    </div>

                    <button type="submit" name="update_profile" value="1" class="px-8 py-3 bg-blue-900 text-white rounded-lg font-semibold hover:bg-blue-800 transition-colors">
                        Save Changes
                    </button>
                </form>
            </div>
        </div>

        <!-- Security Settings -->
        <div id="section-security" class="<?php echo $activeTab !== 'security' ? 'hidden' : ''; ?>">
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
                <h3 class="text-xl font-bold text-slate-900 dark:text-white mb-6">Security Settings</h3>
                <form method="POST" class="space-y-6">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Current Password</label>
                        <div class="relative">
                            <input type="password" name="current_password" required placeholder="Enter current password" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">New Password</label>
                        <div class="relative">
                            <input type="password" name="new_password" required placeholder="Create a strong password" minlength="8" autocomplete="new-password" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                        </div>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">At least 8 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Confirm New Password</label>
                        <div class="relative">
                            <input type="password" name="confirm_password" required placeholder="Confirm new password" minlength="8" autocomplete="new-password" class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                        </div>
                    </div>

                    <button type="submit" name="change_password" value="1" class="px-8 py-3 bg-blue-900 text-white rounded-lg font-semibold hover:bg-blue-800 transition-colors">
                        Update Password
                    </button>
                </form>
            </div>
        </div>

        <!-- Notification Settings -->
        <div id="section-notifications" class="<?php echo $activeTab !== 'notifications' ? 'hidden' : ''; ?>">
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
                <div class="flex items-center justify-between mb-8">
                    <h3 class="text-xl font-bold text-slate-900 dark:text-white">External Notification Services</h3>
                    <span class="px-2 py-1 bg-green-100 text-green-700 text-[10px] font-bold rounded uppercase tracking-wider">Manual Only</span>
                </div>

                <form method="POST" class="space-y-10">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                    <!-- Semaphore SMS Section -->
                    <div class="space-y-4">
                        <div class="flex items-center gap-2 text-blue-900 dark:text-blue-400 mb-4">
                            <span class="material-symbols-outlined text-xl">sms</span>
                            <h4 class="font-bold uppercase tracking-widest text-xs">Semaphore SMS Gateway</h4>
                        </div>

                        <div class="p-5 bg-slate-50 dark:bg-slate-700/30 rounded-xl border border-slate-200 dark:border-slate-700 space-y-4">
                            <div class="p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg">
                                <p class="text-xs text-blue-800 dark:text-blue-300 flex items-start gap-2">
                                    <span class="material-symbols-outlined text-sm mt-0.5">info</span>
                                    <span>LYDO can save the Semaphore API key here or configure <code>SEMAPHORE_API_KEY</code> as an environment secret. A saved LYDO setting takes priority over the environment key. The saved key is never shown after saving. Semaphore uses its default registered sender name.</span>
                                </p>
                            </div>

                            <div>
                                <label for="semaphore-api-key" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Semaphore API Key</label>
                                <input id="semaphore-api-key" type="password" name="semaphore_api_key" autocomplete="new-password" placeholder="<?php echo !empty($sys_settings['semaphore_api_key']) ? 'Saved — enter a new key to replace it' : 'Enter Semaphore API key'; ?>" class="w-full px-4 py-3 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Leave blank to keep the current key. Only select clear if you want to remove the saved key.</p>
                                <?php if (!empty($sys_settings['semaphore_api_key'])): ?>
                                    <label class="mt-3 inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                        <input type="checkbox" name="clear_semaphore_api_key" value="1" class="rounded border-slate-300">
                                        Clear saved Semaphore API key
                                    </label>
                                <?php endif; ?>
                            </div>
                            <p class="text-sm font-semibold <?php echo !empty($sys_settings['semaphore_api_key']) || !empty(getenv('SEMAPHORE_API_KEY')) ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'; ?>">
                                <?php echo !empty($sys_settings['semaphore_api_key']) || !empty(getenv('SEMAPHORE_API_KEY')) ? 'Semaphore API key is configured.' : 'Semaphore API key is not configured.'; ?>
                            </p>
                        </div>
                    </div>

                    <!-- Brevo API Section -->
                    <div class="space-y-4">
                        <div class="flex items-center gap-2 text-blue-600 dark:text-blue-400 mb-4">
                            <span class="material-symbols-outlined text-xl">api</span>
                            <h4 class="font-bold uppercase tracking-widest text-xs">Brevo API Configuration</h4>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-5 bg-slate-50 dark:bg-slate-700/30 rounded-xl border border-slate-200 dark:border-slate-700">
                            <div class="md:col-span-2 space-y-4">
                                <div class="rounded-lg border border-blue-200 bg-blue-50 p-3 dark:border-blue-800 dark:bg-blue-900/20">
                                    <p class="flex items-start gap-2 text-xs text-blue-800 dark:text-blue-300">
                                        <span class="material-symbols-outlined mt-0.5 text-sm">info</span>
                                        <span>Save your Brevo credentials here or configure <code>BREVO_API_KEY</code> and <code>BREVO_SENDER_EMAIL</code> as environment secrets. Saved settings take priority. The API key is never displayed after saving.</span>
                                    </p>
                                </div>
                                <div>
                                    <label for="brevo-api-key" class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-300">Brevo API Key (v3)</label>
                                    <input id="brevo-api-key" type="password" name="brevo_api_key" autocomplete="new-password" placeholder="<?php echo (!empty($sys_settings['brevo_api_key']) || $brevoEnvironmentApiKey !== '') ? 'Configured — enter a new key to replace it' : 'Enter Brevo API key'; ?>" class="w-full rounded-lg border border-slate-200 bg-white px-4 py-3 text-slate-900 focus:ring-2 focus:ring-blue-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white" />
                                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Leave blank to keep the current key.</p>
                                    <?php if (!empty($sys_settings['brevo_api_key'])): ?>
                                        <label class="mt-3 inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                            <input type="checkbox" name="clear_brevo_api_key" value="1" class="rounded border-slate-300">
                                            Clear saved Brevo API key
                                        </label>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <label for="brevo-sender-email" class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-300">Verified Sender Email</label>
                                    <input id="brevo-sender-email" type="email" name="brevo_sender_email" value="<?php echo htmlspecialchars($sys_settings['brevo_sender_email'] ?? $brevoEnvironmentSenderEmail); ?>" placeholder="sender@yourdomain.com" class="w-full rounded-lg border border-slate-200 bg-white px-4 py-3 text-slate-900 focus:ring-2 focus:ring-blue-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white" />
                                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Leave blank to keep the saved sender email.</p>
                                    <?php if (!empty($sys_settings['brevo_sender_email'])): ?>
                                        <label class="mt-3 inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                            <input type="checkbox" name="clear_brevo_sender_email" value="1" class="rounded border-slate-300">
                                            Clear saved sender email
                                        </label>
                                    <?php endif; ?>
                                </div>
                                <p class="text-sm font-semibold <?php echo $brevoConfigured ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400'; ?>">
                                    <?php echo $brevoConfigured ? 'Brevo API key and sender email are configured.' : 'Brevo API key and/or verified sender email are not configured.'; ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="flex items-center gap-2 text-slate-900 dark:text-white">
                            <span class="material-symbols-outlined text-xl">support_agent</span>
                            <h4 class="font-bold uppercase tracking-widest text-xs">Contact Support Routing</h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-slate-50 p-5 dark:border-slate-700 dark:bg-slate-700/30 md:grid-cols-2">
                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-300">General Contact Support Email</label>
                                <input type="email" name="contact_support_email" required maxlength="254" value="<?php echo htmlspecialchars($sys_settings['contact_support_email'] ?? 'aclonhemday@gmail.com'); ?>" class="w-full rounded-lg border border-slate-200 bg-white px-4 py-3 text-slate-900 focus:ring-2 focus:ring-blue-900 dark:border-slate-600 dark:bg-slate-800 dark:text-white" />
                                <p class="mt-2 text-xs text-slate-500">Contact requests from users other than LYDO are sent to this address.</p>
                            </div>
                            <div>
                                <label class="mb-2 block text-sm font-semibold text-slate-700 dark:text-slate-300">LYDO Contact Support Email</label>
                                <input type="email" value="aclonhemday@gmail.com" readonly aria-readonly="true" class="w-full rounded-lg border border-slate-200 bg-slate-100 px-4 py-3 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300" />
                                <p class="mt-2 text-xs text-slate-500">Fixed address for LYDO support requests; it cannot be edited.</p>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 flex justify-between items-center border-t border-slate-100 dark:border-slate-700">
                        <p class="text-xs text-slate-500">Changes affect the entire Municipal system.</p>
                        <button type="submit" name="update_notifications" class="bg-blue-900 text-white px-8 py-3 rounded-lg font-bold hover:bg-blue-800 transition-all shadow-md">
                            Save Notification Settings
                        </button>
                    </div>
                </form>

                <!-- Connection Testing Panel -->
                <div class="mt-12 pt-12 border-t-2 border-dashed border-slate-100 dark:border-slate-800">
                    <h4 class="text-sm font-bold text-slate-900 dark:text-white mb-6 flex items-center gap-2">
                        <span class="material-symbols-outlined text-slate-400">test_connect</span>
                        Connection Testing
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <!-- Test SMS form -->
                        <form method="POST" class="space-y-4">
                            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest">Test SMS Gateway</label>
                            <div class="flex gap-2">
                                <input type="text" name="test_phone" placeholder="Enter phone (e.g. 0912...)" class="flex-1 px-4 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600 text-sm rounded-lg" />
                                <button type="submit" name="test_sms" class="px-4 py-2 bg-slate-900 text-white text-xs font-bold rounded-lg hover:bg-slate-800">Send Test</button>
                            </div>
                        </form>
                        <!-- Test Email form -->
                        <form method="POST" class="space-y-4">
                            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                            <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest">Test Brevo API Email</label>
                            <div class="flex gap-2">
                                <input type="email" name="test_email_addr" placeholder="Enter recipient email" class="flex-1 px-4 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600 text-sm rounded-lg" />
                                <button type="submit" name="test_email" class="px-4 py-2 bg-slate-900 text-white text-xs font-bold rounded-lg hover:bg-slate-800">Send Test</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- AI Services -->
        <div id="section-ai" class="<?php echo $activeTab !== 'ai' ? 'hidden' : ''; ?>">
            <?php
            $usageAvailable = !empty($aiStats['available']);
            $configuredGeminiKeyCount = $gemini->getConfiguredApiKeyCount();
            $dailyRequestEstimate = (int) $aiStats['reference_estimates']['requests_per_day'];
            $minuteRequestEstimate = (int) $aiStats['reference_estimates']['requests_per_minute'];
            $dailyEstimatePct = $usageAvailable && $dailyRequestEstimate > 0
                ? round(($aiStats['today']['calls'] / $dailyRequestEstimate) * 100, 1)
                : 0;
            $minuteEstimatePct = $usageAvailable && $minuteRequestEstimate > 0
                ? round(($aiStats['recent_activity']['calls_last_minute'] / $minuteRequestEstimate) * 100, 1)
                : 0;
            $formatUsage = static function ($value) use ($usageAvailable): string {
                return $usageAvailable ? number_format((int) $value) : '—';
            };
            ?>

            <!-- AI Status Banner -->
            <div id="aiServiceStatusBanner" class="<?php echo $configuredGeminiKeyCount > 0 ? 'bg-blue-50 border-blue-200' : 'bg-amber-50 border-amber-200'; ?> border rounded-xl p-5 flex items-center gap-4">
                <div id="aiServiceStatusIconWrap" class="p-3 rounded-lg <?php echo $configuredGeminiKeyCount > 0 ? 'bg-blue-100' : 'bg-amber-100'; ?>">
                    <span id="aiServiceStatusIcon" class="material-symbols-outlined text-2xl <?php echo $configuredGeminiKeyCount > 0 ? 'text-blue-600' : 'text-amber-600'; ?>">monitoring</span>
                </div>
                <div class="flex-1">
                    <h4 id="aiServiceStatus" class="font-bold <?php echo $configuredGeminiKeyCount > 0 ? 'text-blue-700' : 'text-amber-700'; ?> text-sm">
                        <?php echo $configuredGeminiKeyCount > 0 ? 'Gemini API key(s) configured' : 'No Gemini API key configured'; ?>
                    </h4>
                    <p id="aiServiceStatusMessage" class="text-xs text-slate-600 mt-0.5">
                        <?php echo $usageAvailable ? 'Usage below is measured by this application. Google provider quotas are project-specific.' : 'Usage metrics are temporarily unavailable.'; ?>
                    </p>
                </div>
            </div>

            <!-- Usage Overview -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8 mt-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="material-symbols-outlined text-blue-600">auto_awesome</span>
                        Google Gemini AI Usage
                    </h3>
                    <span class="text-xs text-slate-500">Application-observed usage</span>
                </div>

                <!-- Model & Usage Info -->
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
                    <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-4 text-center">
                        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Active Model</p>
                        <p id="aiUsageModel" class="text-sm font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($aiStats['model']); ?></p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-4 text-center">
                        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Configured Keys</p>
                        <p id="aiConfiguredKeyCount" class="text-sm font-bold text-slate-900 dark:text-white"><?php echo $configuredGeminiKeyCount; ?></p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-4 text-center">
                        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Calls Today</p>
                        <p id="aiTodayCallCount" class="text-sm font-bold text-slate-900 dark:text-white"><?php echo $formatUsage($aiStats['today']['calls']); ?></p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-4 text-center">
                        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Calls Last Minute</p>
                        <p id="aiLastMinuteCallCount" class="text-sm font-bold text-slate-900 dark:text-white"><?php echo $formatUsage($aiStats['recent_activity']['calls_last_minute']); ?></p>
                    </div>
                </div>

                <div class="mb-6 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-900/20 dark:text-blue-200">
                    The 1,500 RPD and 15 RPM values below are reference estimates, not your provider-reported quota. Actual limits vary by model and Google Cloud project. Google's 1,500 RPD example is for Grounding with Google Search, not a universal Gemini limit; multiple keys in the same project do not multiply its quota.
                    <a href="https://aistudio.google.com/rate-limit?timeRange=last-28-days" target="_blank" rel="noopener noreferrer" class="font-semibold underline">View active limits in Google AI Studio</a>.
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                    <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-5">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-sm font-bold text-slate-700 dark:text-slate-300">Daily requests vs. reference estimate</span>
                            <span class="text-sm font-bold text-slate-900 dark:text-white"><?php echo number_format($dailyRequestEstimate); ?> RPD est.</span>
                        </div>
                        <div class="flex items-center justify-between text-xs mb-2">
                            <span id="aiDailyEstimateUsage" class="font-mono font-semibold text-slate-700 dark:text-slate-300"><?php echo $formatUsage($aiStats['today']['calls']); ?> / <?php echo number_format($dailyRequestEstimate); ?></span>
                            <span id="aiDailyEstimatePercent" class="text-slate-500"><?php echo $usageAvailable ? $dailyEstimatePct . '% estimated' : 'Usage unavailable'; ?></span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden">
                            <div id="aiDailyEstimateBar" class="h-full bg-blue-500 rounded-full transition-all duration-500" style="width: <?php echo min(100, $dailyEstimatePct); ?>%"></div>
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-5">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-sm font-bold text-slate-700 dark:text-slate-300">Requests in last minute vs. reference estimate</span>
                            <span class="text-sm font-bold text-slate-900 dark:text-white"><?php echo number_format($minuteRequestEstimate); ?> RPM est.</span>
                        </div>
                        <div class="flex items-center justify-between text-xs mb-2">
                            <span id="aiMinuteEstimateUsage" class="font-mono font-semibold text-slate-700 dark:text-slate-300"><?php echo $formatUsage($aiStats['recent_activity']['calls_last_minute']); ?> / <?php echo number_format($minuteRequestEstimate); ?></span>
                            <span id="aiMinuteEstimatePercent" class="text-slate-500"><?php echo $usageAvailable ? $minuteEstimatePct . '% estimated' : 'Usage unavailable'; ?></span>
                        </div>
                        <div class="w-full h-2 bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden">
                            <div id="aiMinuteEstimateBar" class="h-full bg-blue-500 rounded-full transition-all duration-500" style="width: <?php echo min(100, $minuteEstimatePct); ?>%"></div>
                        </div>
                    </div>
                </div>

                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <!-- Today -->
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 dark:from-blue-900/20 dark:to-blue-800/10 rounded-xl p-5 border border-blue-200 dark:border-blue-800">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-symbols-outlined text-blue-600 text-lg">today</span>
                            <span class="text-xs font-bold text-blue-800 dark:text-blue-400 uppercase tracking-wider">Today</span>
                        </div>
                        <p id="aiUsageTodayCalls" class="text-3xl font-black text-blue-900 dark:text-white"><?php echo $formatUsage($aiStats['today']['calls']); ?></p>
                        <p class="text-[10px] text-blue-700 dark:text-blue-400 font-medium mt-1">API calls made</p>
                        <div class="flex gap-4 mt-3 pt-3 border-t border-blue-200 dark:border-blue-700">
                            <div>
                                <p id="aiUsageTodaySuccess" class="text-xs font-bold text-emerald-700"><?php echo $formatUsage($aiStats['today']['success']); ?></p>
                                <p class="text-[9px] text-slate-500">Success</p>
                            </div>
                            <div>
                                <p id="aiUsageTodayFailed" class="text-xs font-bold text-red-600"><?php echo $formatUsage($aiStats['today']['failed']); ?></p>
                                <p class="text-[9px] text-slate-500">Failed</p>
                            </div>
                            <div>
                                <p id="aiUsageTodayTokens" class="text-xs font-bold text-slate-700 dark:text-slate-300"><?php echo $formatUsage($aiStats['today']['tokens']); ?></p>
                                <p class="text-[9px] text-slate-500">Tokens</p>
                            </div>
                        </div>
                    </div>

                    <!-- This Month -->
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 dark:from-purple-900/20 dark:to-purple-800/10 rounded-xl p-5 border border-purple-200 dark:border-purple-800">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-symbols-outlined text-purple-600 text-lg">calendar_month</span>
                            <span class="text-xs font-bold text-purple-800 dark:text-purple-400 uppercase tracking-wider">This Month</span>
                        </div>
                        <p id="aiUsageMonthCalls" class="text-3xl font-black text-purple-900 dark:text-white"><?php echo $formatUsage($aiStats['month']['calls']); ?></p>
                        <p class="text-[10px] text-purple-700 dark:text-purple-400 font-medium mt-1">API calls made</p>
                        <div class="flex gap-4 mt-3 pt-3 border-t border-purple-200 dark:border-purple-700">
                            <div>
                                <p id="aiUsageMonthSuccess" class="text-xs font-bold text-emerald-700"><?php echo $formatUsage($aiStats['month']['success']); ?></p>
                                <p class="text-[9px] text-slate-500">Success</p>
                            </div>
                            <div>
                                <p id="aiUsageMonthTokens" class="text-xs font-bold text-slate-700 dark:text-slate-300"><?php echo $formatUsage($aiStats['month']['tokens']); ?></p>
                                <p class="text-[9px] text-slate-500">Tokens</p>
                            </div>
                        </div>
                    </div>

                    <!-- All Time -->
                    <div class="bg-gradient-to-br from-slate-50 to-slate-100 dark:from-slate-700/30 dark:to-slate-700/10 rounded-xl p-5 border border-slate-200 dark:border-slate-700">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-symbols-outlined text-slate-600 text-lg">database</span>
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wider">All Time</span>
                        </div>
                        <p id="aiUsageAllTimeCalls" class="text-3xl font-black text-slate-900 dark:text-white"><?php echo $formatUsage($aiStats['all_time']['calls']); ?></p>
                        <p class="text-[10px] text-slate-600 dark:text-slate-400 font-medium mt-1">Total API calls</p>
                        <div class="flex gap-4 mt-3 pt-3 border-t border-slate-200 dark:border-slate-600">
                            <div>
                                <p id="aiUsageAllTimeSuccess" class="text-xs font-bold text-emerald-700"><?php echo $formatUsage($aiStats['all_time']['success']); ?></p>
                                <p class="text-[9px] text-slate-500">Success</p>
                            </div>
                            <div>
                                <p id="aiUsageAllTimeTokens" class="text-xs font-bold text-slate-700 dark:text-slate-300"><?php echo $formatUsage($aiStats['all_time']['tokens']); ?></p>
                                <p class="text-[9px] text-slate-500">Tokens</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Scoring Coverage -->
                <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-6 border border-slate-200 dark:border-slate-700 mb-8" id="scoringCoverageContainer">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-indigo-600">verified</span>
                            <h4 class="font-bold text-slate-900 dark:text-white text-sm">AI Scoring Coverage</h4>
                        </div>
                        <div class="skeleton-pulse w-16 h-8 rounded"></div>
                    </div>
                    <div class="w-full h-3 bg-slate-200 dark:bg-slate-600 rounded-full overflow-hidden mb-3">
                        <div class="skeleton-pulse h-full rounded-full w-full"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-400">
                        <div class="skeleton-pulse w-48 h-3 rounded"></div>
                        <div class="skeleton-pulse w-24 h-3 rounded"></div>
                    </div>
                    <div class="grid grid-cols-3 gap-4 mt-4 pt-4 border-t border-slate-200 dark:border-slate-600">
                        <div class="text-center flex flex-col items-center">
                            <div class="skeleton-pulse w-12 h-6 rounded mb-1"></div>
                            <p class="text-[9px] text-slate-500 font-medium uppercase tracking-wider">Youth Profiles</p>
                        </div>
                        <div class="text-center flex flex-col items-center">
                            <div class="skeleton-pulse w-12 h-6 rounded mb-1"></div>
                            <p class="text-[9px] text-slate-500 font-medium uppercase tracking-wider">Open Jobs</p>
                        </div>
                        <div class="text-center flex flex-col items-center">
                            <div class="skeleton-pulse w-12 h-6 rounded mb-1"></div>
                            <p class="text-[9px] text-slate-500 font-medium uppercase tracking-wider">AI Scores Generated</p>
                        </div>
                    </div>
                </div>

                <!-- Last Call & Connection Info -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-5 border border-slate-200 dark:border-slate-700">
                        <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-4 flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">schedule</span>
                            Last API Call
                        </h4>
                        <p id="aiLastCallTimestamp" class="text-sm font-bold text-slate-900 dark:text-white">
                            <?php echo $usageAvailable && $aiStats['last_call'] ? date('M d, Y \a\t h:i:s A', strtotime($aiStats['last_call']['created_at'])) : ($usageAvailable ? 'No API calls recorded yet.' : 'Usage metrics unavailable.'); ?>
                        </p>
                        <div id="aiLastCallDetails" class="<?php echo $usageAvailable && $aiStats['last_call'] ? 'flex' : 'hidden'; ?> items-center gap-2 mt-2">
                            <span id="aiLastCallIndicator" class="w-2 h-2 rounded-full <?php echo !empty($aiStats['last_call']['success']) ? 'bg-green-500' : 'bg-red-500'; ?>"></span>
                            <span id="aiLastCallStatus" class="text-xs <?php echo !empty($aiStats['last_call']['success']) ? 'text-green-700' : 'text-red-700'; ?> font-medium">
                                <?php if ($usageAvailable && $aiStats['last_call']): ?>
                                    <?php echo !empty($aiStats['last_call']['success']) ? 'Success' : 'Failed'; ?> (HTTP <?php echo (int) $aiStats['last_call']['http_status']; ?>)
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <div class="bg-slate-50 dark:bg-slate-700/30 rounded-xl p-5 border border-slate-200 dark:border-slate-700">
                        <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-4 flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">info</span>
                            Important Notes
                        </h4>
                        <ul class="space-y-2 text-xs text-slate-600 dark:text-slate-400">
                            <li class="flex items-start gap-2">
                                <span class="material-symbols-outlined text-[14px] text-blue-500 mt-0.5">check_circle</span>
                                Gemini project quotas and data policies depend on your Google account and project
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="material-symbols-outlined text-[14px] text-blue-500 mt-0.5">check_circle</span>
                                Adding keys for the same project does not increase its provider quota
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="material-symbols-outlined text-[14px] text-amber-500 mt-0.5">warning</span>
                                HTTP 429 errors mean quota is temporarily exhausted
                            </li>
                            <li>
                                <a href="https://aistudio.google.com/rate-limit?timeRange=last-28-days" target="_blank" rel="noopener noreferrer" class="font-semibold text-blue-600 hover:underline">Check active limits in Google AI Studio</a>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- API Configuration -->
                <div class="border-t border-slate-200 dark:border-slate-700 pt-8 mt-8">
                    <h4 class="text-lg font-bold text-slate-900 dark:text-white mb-6 flex items-center gap-2">
                        <span class="material-symbols-outlined text-blue-600">key</span>
                        API Configuration & Service Control
                    </h4>

                    <form method="POST" class="space-y-6">
                        <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

                        <!-- AI Service Toggle -->
                        <div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-xl p-6">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h5 class="font-bold text-slate-900 dark:text-white mb-1">AI Service Status</h5>
                                    <p class="text-sm text-slate-600 dark:text-slate-400">
                                        <?php if ($sys_settings['ai_enabled'] ?? '1' === '1'): ?>
                                            ✅ AI services are <strong>enabled</strong>. System will use Gemini for skill matching and analysis.
                                        <?php else: ?>
                                            ⚠️ AI services are <strong>disabled</strong>. Skill matching will use rule-based scoring only.
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="ai_enabled" value="1" class="sr-only peer" <?php echo ($sys_settings['ai_enabled'] ?? '1') === '1' ? 'checked' : ''; ?> />
                                    <div class="w-14 h-8 bg-slate-300 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 dark:peer-focus:ring-blue-800 rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[4px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-7 after:w-7 after:transition-all dark:border-slate-600 peer-checked:bg-blue-600"></div>
                                </label>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Configured Google Gemini API Keys</label>
                                <?php if ($managedGeminiKeys): ?>
                                    <div class="space-y-2">
                                        <?php foreach ($managedGeminiKeys as $key): ?>
                                            <?php $keyHint = strlen($key) > 4 ? substr($key, -4) : substr(hash('sha256', $key), 0, 4); ?>
                                            <label class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 dark:border-slate-600 px-4 py-3">
                                                <span class="text-sm text-slate-700 dark:text-slate-300">Key fingerprint ending in <?php echo htmlspecialchars($keyHint); ?></span>
                                                <span class="flex items-center gap-2 text-xs text-red-600">
                                                    <input type="checkbox" name="remove_gemini_api_keys[]" value="<?php echo htmlspecialchars(hash('sha256', $key)); ?>" class="rounded" />
                                                    Remove
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-sm text-amber-700 dark:text-amber-300">No Gemini key is saved in system settings.</p>
                                <?php endif; ?>
                            </div>
                            <div>
                                <label for="new-gemini-api-key" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-2">Add another Google Gemini API Key</label>
                                <input
                                    id="new-gemini-api-key"
                                    type="password"
                                    name="new_gemini_api_key"
                                    autocomplete="new-password"
                                    maxlength="512"
                                    placeholder="Enter a new Gemini API key"
                                    class="w-full px-4 py-3 bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-900 dark:text-white rounded-lg focus:ring-2 focus:ring-blue-900" />
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-2">
                                    Keys are never displayed after saving. The service tries the next configured key when Gemini reports quota exhaustion or rejects a key as invalid. Replace or remove keys that are invalid.
                                    <a href="https://ai.google.dev/tutorials/python_quickstart" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline">Get a key from Google AI Studio</a>.
                                </p>
                            </div>
                            <p id="aiConfiguredKeySummary" class="text-xs <?php echo $configuredGeminiKeyCount > 0 ? 'text-emerald-600' : 'text-amber-600'; ?>">
                                <?php echo $configuredGeminiKeyCount; ?> Gemini key(s) available, including any environment-configured key.
                            </p>
                        </div>

                        <button type="submit" name="update_ai_settings" value="1" class="px-8 py-3 bg-blue-900 text-white rounded-lg font-semibold hover:bg-blue-800 transition-colors">
                            Save AI Settings
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Match Youth Settings -->
        <div id="section-match-youth" class="<?php echo $activeTab !== 'match-youth' ? 'hidden' : ''; ?>">
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
                <h3 class="text-xl font-bold text-slate-900 dark:text-white mb-2">Match Youth</h3>
                <p class="text-sm text-slate-600 dark:text-slate-400 mb-6">Create and synchronize youth-to-opportunity matches. Employers review and decide on candidates.</p>
                <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">
                    <span id="matchGeminiKeyCount"><?php echo $configuredGeminiKeyCount; ?></span> Gemini API key(s) configured. Multiple keys for the same Google project do not increase its provider quota; check actual limits in
                    <a href="https://aistudio.google.com/rate-limit?timeRange=last-28-days" target="_blank" rel="noopener noreferrer" class="font-semibold text-blue-600 hover:underline">Google AI Studio</a>.
                </p>
                <div class="p-5 bg-amber-50 dark:bg-amber-900/20 rounded-xl border border-amber-200 dark:border-amber-800">
                    <div class="flex flex-col md:flex-row md:items-center gap-4">
                        <span class="material-symbols-outlined text-amber-600 text-3xl">sync</span>
                        <div class="flex-1">
                            <h4 class="font-bold text-slate-900 dark:text-white">Match score synchronization</h4>
                            <p class="text-sm text-amber-800 dark:text-amber-300"><strong id="missingMatchesCount"><?php echo $missingMatches; ?></strong> potential matches need scores.</p>
                        </div>
                        <label class="flex items-center gap-2 text-sm font-bold text-slate-700 dark:text-slate-300">
                            <input id="autoSyncToggle" type="checkbox" class="rounded" <?php echo $automaticMatchingSyncEnabled ? 'checked' : ''; ?> /> Automatic
                        </label>
                        <button type="button" id="syncNowButton" class="px-4 py-2.5 bg-amber-600 text-white rounded-lg font-bold hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-50" <?php echo $missingMatches === 0 ? 'disabled title="No potential matches are missing scores."' : ''; ?>><?php echo $missingMatches === 0 ? 'No missing scores' : 'Calculate match scores'; ?></button>
                    </div>
                    <p class="mt-3 text-xs text-slate-600 dark:text-slate-400">Automatic synchronization is enabled by default unless turned off. Profile and opportunity changes are collected for up to 30 seconds, then synchronized in batches. Each Gemini request compares up to 10 profile–job pairs; PHP still calculates the score and falls back to text matching if AI is unavailable. The background scheduler processes queued changes; use Calculate match scores to run a full recalculation.</p>
                    <p id="syncStatus" class="hidden mt-3 text-sm text-blue-800 dark:text-blue-300"></p>
                </div>
            </div>
        </div>

        <!-- About System -->
        <div id="section-about" class="<?php echo $activeTab !== 'about' ? 'hidden' : ''; ?>">
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
                <h3 class="text-xl font-bold text-slate-900 dark:text-white mb-6">About System</h3>
                <div class="space-y-4 text-sm text-slate-600 dark:text-slate-400">
                    <div class="flex justify-between py-3 border-b border-slate-200 dark:border-slate-700">
                        <span class="font-semibold text-slate-700 dark:text-slate-300">System Name</span>
                        <span>Youth Profiling System</span>
                    </div>
                    <div class="flex justify-between py-3 border-b border-slate-200 dark:border-slate-700">
                        <span class="font-semibold text-slate-700 dark:text-slate-300">Version</span>
                        <span>1.0.0</span>
                    </div>
                    <div class="flex justify-between py-3 border-b border-slate-200 dark:border-slate-700">
                        <span class="font-semibold text-slate-700 dark:text-slate-300">Database</span>
                        <span>MySQL (<?php echo DB_HOST; ?>)</span>
                    </div>
                    <div class="flex justify-between py-3 border-b border-slate-200 dark:border-slate-700">
                        <span class="font-semibold text-slate-700 dark:text-slate-300">PHP Version</span>
                        <span><?php echo phpversion(); ?></span>
                    </div>
                    <div class="flex justify-between py-3">
                        <span class="font-semibold text-slate-700 dark:text-slate-300">Server Time</span>
                        <span><?php echo date('M d, Y H:i:s'); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<style>
    .settings-page,
    .settings-layout,
    .settings-sidebar,
    .settings-content {
        min-width: 0;
    }

    .settings-content [id^="section-"] {
        width: 100%;
        min-width: 0;
        grid-column: auto;
    }

    @media (min-width: 1024px) {
        .settings-layout {
            grid-template-columns: minmax(13rem, 15rem) minmax(0, 1fr);
        }
    }
</style>
<script>
    function switchTab(tab) {
        // Hide all sections
        document.querySelectorAll('[id^="section-"]').forEach(s => s.classList.add('hidden'));
        // Deactivate all tabs
        document.querySelectorAll('[id^="tab-"]').forEach(t => {
            t.className = t.className.replace(/bg-blue-50|dark:bg-blue-900\/20|text-blue-900|dark:text-blue-400/g, '');
            t.classList.add('text-slate-700', 'dark:text-slate-300', 'hover:bg-slate-50', 'dark:hover:bg-slate-700/50');
        });
        // Show target section
        document.getElementById('section-' + tab).classList.remove('hidden');
        // Activate target tab
        const tabBtn = document.getElementById('tab-' + tab);
        tabBtn.classList.remove('text-slate-700', 'dark:text-slate-300', 'hover:bg-slate-50', 'dark:hover:bg-slate-700/50');
        tabBtn.classList.add('bg-blue-50', 'dark:bg-blue-900/20', 'text-blue-900', 'dark:text-blue-400');
    }

    async function triggerGlobalSync(confirmBeforeStart = true) {
        const startSync = async () => {
            const status = document.getElementById('syncStatus');
            const button = document.getElementById('syncNowButton');
            if (button) button.disabled = true;
            if (status) {
                status.textContent = 'Starting match-score calculation...';
                status.classList.remove('hidden');
            }
            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                if (!csrfToken) {
                    throw new Error('Your session token is missing. Refresh the page and try again.');
                }
                const response = await fetch('../api/trigger_global_sync.php', {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    }
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Match-score calculation could not be started.');
                }
                if (status) {
                    status.textContent = result.message || 'Match-score calculation was queued. Completion is recorded in the server logs.';
                }
            } catch (error) {
                if (status) {
                    status.textContent = error.message || 'Match-score calculation could not be started.';
                    status.classList.remove('hidden');
                }
            } finally {
                if (button) button.disabled = false;
            }
        };

        if (confirmBeforeStart) {
            customConfirm('Calculate scores for all youth matches using Gemini semantic matching? This may take several minutes.', (confirmed) => {
                if (confirmed) startSync();
            });
        } else {
            startSync();
        }
    }

    async function configureAutoSync(enabled) {
        const toggle = document.getElementById('autoSyncToggle');
        const status = document.getElementById('syncStatus');
        if (toggle) toggle.disabled = true;
        try {
            const response = await fetch('../api/update_matching_sync_setting.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ enabled })
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to save automatic synchronization.');
            }
            if (status) {
                status.textContent = enabled
                    ? (result.message || 'Automatic synchronization is enabled. Profile and opportunity changes are queued for grouped background processing.')
                    : 'Automatic synchronization is disabled.';
                status.classList.remove('hidden');
            }
        } catch (error) {
            if (toggle) toggle.checked = !enabled;
            if (status) {
                status.textContent = error.message || 'Unable to save automatic synchronization.';
                status.classList.remove('hidden');
            }
        } finally {
            if (toggle) toggle.disabled = false;
        }
    }

    document.getElementById('syncNowButton')?.addEventListener('click', () => triggerGlobalSync());
    document.getElementById('autoSyncToggle')?.addEventListener('change', function() {
        configureAutoSync(this.checked);
    });
</script>


<script>
    (function() {
        const numberFormat = new Intl.NumberFormat();

        function setMetric(id, value) {
            const element = document.getElementById(id);
            if (element) element.textContent = numberFormat.format(Number(value) || 0);
        }

        function updateEstimateUsage(prefix, used, limit) {
            const count = Number(used) || 0;
            const cap = Number(limit);
            const usage = document.getElementById(`ai${prefix}EstimateUsage`);
            const percent = document.getElementById(`ai${prefix}EstimatePercent`);
            const bar = document.getElementById(`ai${prefix}EstimateBar`);
            const safePercent = Number.isFinite(cap) && cap > 0 ? Math.round((count / cap) * 1000) / 10 : 0;

            if (usage) {
                usage.textContent = Number.isFinite(cap) && cap > 0
                    ? `${numberFormat.format(count)} / ${numberFormat.format(cap)}`
                    : `${numberFormat.format(count)} / unavailable`;
            }
            if (percent) {
                percent.textContent = Number.isFinite(cap) && cap > 0
                    ? `${safePercent}% estimated`
                    : 'Estimate unavailable';
            }
            if (bar) bar.style.width = `${Math.min(100, safePercent)}%`;
        }

        function markEstimateUsageUnavailable(prefix, limit) {
            const usage = document.getElementById(`ai${prefix}EstimateUsage`);
            const percent = document.getElementById(`ai${prefix}EstimatePercent`);
            const bar = document.getElementById(`ai${prefix}EstimateBar`);
            if (usage) usage.textContent = `— / ${numberFormat.format(Number(limit) || 0)}`;
            if (percent) percent.textContent = 'Usage unavailable';
            if (bar) bar.style.width = '0%';
        }

        function updateGeminiMetrics(data) {
            const stats = data && data.ai_usage_stats;
            if (!stats) return;

            const keyCount = Number(data.configured_gemini_api_keys) || 0;
            const hasKeys = keyCount > 0;
            const status = document.getElementById('aiServiceStatus');
            const statusMessage = document.getElementById('aiServiceStatusMessage');
            const banner = document.getElementById('aiServiceStatusBanner');
            const iconWrap = document.getElementById('aiServiceStatusIconWrap');
            const icon = document.getElementById('aiServiceStatusIcon');
            const keySummary = document.getElementById('aiConfiguredKeySummary');
            const tabWarning = document.getElementById('aiTabWarning');
            const countElement = document.getElementById('aiConfiguredKeyCount');
            const matchKeyCount = document.getElementById('matchGeminiKeyCount');

            if (countElement) countElement.textContent = numberFormat.format(keyCount);
            if (matchKeyCount) matchKeyCount.textContent = numberFormat.format(keyCount);
            if (keySummary) {
                keySummary.textContent = `${numberFormat.format(keyCount)} Gemini key(s) available, including any environment-configured key.`;
                keySummary.classList.toggle('text-emerald-600', hasKeys);
                keySummary.classList.toggle('text-amber-600', !hasKeys);
            }
            if (tabWarning) tabWarning.classList.toggle('hidden', hasKeys);
            if (status) {
                status.textContent = hasKeys ? 'Gemini API key(s) configured' : 'No Gemini API key configured';
                status.classList.toggle('text-blue-700', hasKeys);
                status.classList.toggle('text-amber-700', !hasKeys);
            }
            if (banner) {
                banner.classList.toggle('bg-blue-50', hasKeys);
                banner.classList.toggle('border-blue-200', hasKeys);
                banner.classList.toggle('bg-amber-50', !hasKeys);
                banner.classList.toggle('border-amber-200', !hasKeys);
            }
            if (iconWrap) {
                iconWrap.classList.toggle('bg-blue-100', hasKeys);
                iconWrap.classList.toggle('bg-amber-100', !hasKeys);
            }
            if (icon) {
                icon.classList.toggle('text-blue-600', hasKeys);
                icon.classList.toggle('text-amber-600', !hasKeys);
            }

            const model = document.getElementById('aiUsageModel');
            if (model && stats.model) model.textContent = stats.model;
            if (!stats.available) {
                if (statusMessage) statusMessage.textContent = 'Usage metrics are temporarily unavailable.';
                const lastCallTimestamp = document.getElementById('aiLastCallTimestamp');
                const lastCallDetails = document.getElementById('aiLastCallDetails');
                if (lastCallTimestamp) lastCallTimestamp.textContent = 'Usage metrics unavailable.';
                if (lastCallDetails) {
                    lastCallDetails.classList.add('hidden');
                    lastCallDetails.classList.remove('flex');
                }
                [
                    'aiTodayCallCount',
                    'aiLastMinuteCallCount',
                    'aiUsageTodayCalls',
                    'aiUsageTodaySuccess',
                    'aiUsageTodayFailed',
                    'aiUsageTodayTokens',
                    'aiUsageMonthCalls',
                    'aiUsageMonthSuccess',
                    'aiUsageMonthTokens',
                    'aiUsageAllTimeCalls',
                    'aiUsageAllTimeSuccess',
                    'aiUsageAllTimeTokens'
                ].forEach((id) => {
                    const element = document.getElementById(id);
                    if (element) element.textContent = '—';
                });
                markEstimateUsageUnavailable('Daily', stats.reference_estimates.requests_per_day);
                markEstimateUsageUnavailable('Minute', stats.reference_estimates.requests_per_minute);
                return;
            }

            if (statusMessage) {
                statusMessage.textContent = 'Usage below is measured by this application. Google provider quotas are project-specific.';
            }
            setMetric('aiTodayCallCount', stats.today.calls);
            setMetric('aiLastMinuteCallCount', stats.recent_activity.calls_last_minute);
            setMetric('aiUsageTodayCalls', stats.today.calls);
            setMetric('aiUsageTodaySuccess', stats.today.success);
            setMetric('aiUsageTodayFailed', stats.today.failed);
            setMetric('aiUsageTodayTokens', stats.today.tokens);
            setMetric('aiUsageMonthCalls', stats.month.calls);
            setMetric('aiUsageMonthSuccess', stats.month.success);
            setMetric('aiUsageMonthTokens', stats.month.tokens);
            setMetric('aiUsageAllTimeCalls', stats.all_time.calls);
            setMetric('aiUsageAllTimeSuccess', stats.all_time.success);
            setMetric('aiUsageAllTimeTokens', stats.all_time.tokens);
            updateEstimateUsage('Daily', stats.today.calls, stats.reference_estimates.requests_per_day);
            updateEstimateUsage('Minute', stats.recent_activity.calls_last_minute, stats.reference_estimates.requests_per_minute);

            const lastCallTimestamp = document.getElementById('aiLastCallTimestamp');
            const lastCallDetails = document.getElementById('aiLastCallDetails');
            const lastCallStatus = document.getElementById('aiLastCallStatus');
            const lastCallIndicator = document.getElementById('aiLastCallIndicator');
            if (stats.last_call) {
                if (lastCallTimestamp) {
                    lastCallTimestamp.textContent = new Date(
                        String(stats.last_call.created_at).replace(' ', 'T')
                    ).toLocaleString();
                }
                if (lastCallDetails) {
                    lastCallDetails.classList.remove('hidden');
                    lastCallDetails.classList.add('flex');
                }
                const succeeded = Number(stats.last_call.success) === 1;
                if (lastCallStatus) {
                    lastCallStatus.textContent = `${succeeded ? 'Success' : 'Failed'} (HTTP ${Number(stats.last_call.http_status) || 0})`;
                    lastCallStatus.classList.toggle('text-green-700', succeeded);
                    lastCallStatus.classList.toggle('text-red-700', !succeeded);
                }
                if (lastCallIndicator) {
                    lastCallIndicator.classList.toggle('bg-green-500', succeeded);
                    lastCallIndicator.classList.toggle('bg-red-500', !succeeded);
                }
            } else {
                if (lastCallTimestamp) lastCallTimestamp.textContent = 'No API calls recorded yet.';
                if (lastCallDetails) {
                    lastCallDetails.classList.add('hidden');
                    lastCallDetails.classList.remove('flex');
                }
            }
        }

        function handleSettingsData(res) {
            if (res && res.success && res.data) {
                updateGeminiMetrics(res.data);
            }
            const container = document.getElementById('scoringCoverageContainer');
            if (!container) return;
            try {
                if (res && res.success && res.data && res.data.sync_stats) {
                    const stats = res.data.sync_stats;
                    const missingMatches = Number(stats.missing_matches) || 0;
                    const missingMatchesCount = document.getElementById('missingMatchesCount');
                    const syncButton = document.getElementById('syncNowButton');
                    if (missingMatchesCount) {
                        missingMatchesCount.textContent = missingMatches.toLocaleString();
                    }
                    if (syncButton) {
                        syncButton.disabled = missingMatches === 0;
                        syncButton.textContent = missingMatches === 0 ? 'No missing scores' : 'Calculate match scores';
                        syncButton.title = missingMatches === 0 ? 'No potential matches are missing scores.' : '';
                    }
                    const pct = stats.total_possible > 0 ? Math.round((stats.existing_matches / stats.total_possible) * 100 * 10) / 10 : 0;

                    const pctColorClass = pct >= 100 ? 'text-emerald-600' : (pct >= 50 ? 'text-amber-600' : 'text-red-600');

                    container.innerHTML = `
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-indigo-600">verified</span>
                                <h4 class="font-bold text-slate-900 dark:text-white text-sm">AI Scoring Coverage</h4>
                            </div>
                            <span class="text-2xl font-black ${pctColorClass}">
                                ${pct}%
                            </span>
                        </div>
                        <div class="w-full h-3 bg-slate-200 dark:bg-slate-600 rounded-full overflow-hidden mb-3">
                            <div class="h-full bg-indigo-500 rounded-full transition-all duration-700" style="width: ${Math.min(100, pct)}%"></div>
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-400">
                            <span><strong>${stats.existing_matches.toLocaleString()}</strong> scored out of <strong>${stats.total_possible.toLocaleString()}</strong> possible matches</span>
                            <span>${stats.missing_matches.toLocaleString()} remaining</span>
                        </div>
                        <div class="grid grid-cols-3 gap-4 mt-4 pt-4 border-t border-slate-200 dark:border-slate-600">
                            <div class="text-center">
                                <p class="text-lg font-black text-slate-900 dark:text-white">${stats.profiles_count.toLocaleString()}</p>
                                <p class="text-[9px] text-slate-500 font-medium uppercase tracking-wider">Youth Profiles</p>
                            </div>
                            <div class="text-center">
                                <p class="text-lg font-black text-slate-900 dark:text-white">${stats.opportunities_count.toLocaleString()}</p>
                                <p class="text-[9px] text-slate-500 font-medium uppercase tracking-wider">Open Jobs</p>
                            </div>
                            <div class="text-center">
                                <p class="text-lg font-black text-slate-900 dark:text-white">${stats.existing_matches.toLocaleString()}</p>
                                <p class="text-[9px] text-slate-500 font-medium uppercase tracking-wider">AI Scores Generated</p>
                            </div>
                        </div>`;
                }
            } catch (err) {
                console.error('Error rendering settings coverage data:', err);
                container.innerHTML = `<div class="p-4 text-center text-slate-500 text-sm">AI scoring stats currently unavailable.</div>`;
            }
        }

        let settingsDataRequestInProgress = false;
        function loadSettingsData() {
            if (document.visibilityState === 'hidden' || settingsDataRequestInProgress) return;
            settingsDataRequestInProgress = true;
            fetch('../api/get_settings_data.php', { cache: 'no-store' })
                .then((response) => {
                    if (!response.ok) throw new Error('Settings data could not be refreshed.');
                    return response.json();
                })
                .then(handleSettingsData)
                .catch((error) => console.error('Settings data error:', error))
                .finally(() => {
                    settingsDataRequestInProgress = false;
                });
        }

        loadSettingsData();
        window.setInterval(loadSettingsData, 30000);
        document.addEventListener('visibilitychange', loadSettingsData);
    })();
</script>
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