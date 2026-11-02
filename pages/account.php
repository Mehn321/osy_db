<?php
$pageTitle = 'Account Information';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$supportedRoles = ['admin', 'lydo', 'sk_chairman', 'employer', 'training_provider'];
requireRole($supportedRoles);

try {
    $user->ensureAccountProfileSchema();
} catch (Exception $e) {
    error_log('Account profile schema unavailable: ' . $e->getMessage());
    http_response_code(503);
    exit('Account profiles are temporarily unavailable. Please contact support.');
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$account = $database->fetchOne(
    'SELECT u.username, u.email, u.fullname, u.phone, u.role, u.barangay, u.image_path,
            p.user_id AS role_profile_user_id,
            p.job_title, p.department, p.office_location, p.bio,
            p.official_position, p.term_start, p.term_end, p.office_contact,
            p.organization_name, p.industry, p.organization_address, p.website,
            p.hiring_focus, p.accreditation, p.training_specializations
     FROM users u
     LEFT JOIN user_role_profiles p ON p.user_id = u.id
     WHERE u.id = ? LIMIT 1',
    [$userId],
    'i'
);

if (!$account || !in_array($account['role'], $supportedRoles, true)) {
    header('Location: logout.php');
    exit;
}

$role = $account['role'];
$roleLabels = [
    'admin' => 'Administrator',
    'lydo' => 'LYDO',
    'sk_chairman' => 'SK Chairman',
    'employer' => 'Employer',
    'training_provider' => 'Training Provider',
];
$roleFieldDefinitions = [
    'admin' => [
        ['name' => 'job_title', 'label' => 'Job title', 'type' => 'text', 'max' => 150],
        ['name' => 'department', 'label' => 'Department or office', 'type' => 'text', 'max' => 150],
        ['name' => 'office_location', 'label' => 'Office location', 'type' => 'text', 'max' => 255],
        ['name' => 'bio', 'label' => 'Professional background', 'type' => 'textarea', 'max' => 1000],
    ],
    'lydo' => [
        ['name' => 'job_title', 'label' => 'Job title', 'type' => 'text', 'max' => 150],
        ['name' => 'department', 'label' => 'Department or office', 'type' => 'text', 'max' => 150],
        ['name' => 'office_location', 'label' => 'Office location', 'type' => 'text', 'max' => 255],
        ['name' => 'bio', 'label' => 'Professional background', 'type' => 'textarea', 'max' => 1000],
    ],
    'sk_chairman' => [
        ['name' => 'official_position', 'label' => 'Official position', 'type' => 'text', 'max' => 150],
        ['name' => 'term_start', 'label' => 'Term start date', 'type' => 'date', 'max' => 10],
        ['name' => 'term_end', 'label' => 'Term end date', 'type' => 'date', 'max' => 10],
        ['name' => 'office_contact', 'label' => 'SK office contact number', 'type' => 'tel', 'max' => 50],
    ],
    'employer' => [
        ['name' => 'organization_name', 'label' => 'Company or organization name', 'type' => 'text', 'max' => 180],
        ['name' => 'industry', 'label' => 'Industry', 'type' => 'text', 'max' => 120],
        ['name' => 'organization_address', 'label' => 'Business address', 'type' => 'text', 'max' => 255],
        ['name' => 'website', 'label' => 'Company website', 'type' => 'url', 'max' => 255],
        ['name' => 'hiring_focus', 'label' => 'Roles or skills you hire for', 'type' => 'textarea', 'max' => 1000],
    ],
    'training_provider' => [
        ['name' => 'organization_name', 'label' => 'Institution or training center', 'type' => 'text', 'max' => 180],
        ['name' => 'accreditation', 'label' => 'Accreditation or provider category', 'type' => 'text', 'max' => 180],
        ['name' => 'organization_address', 'label' => 'Institution address', 'type' => 'text', 'max' => 255],
        ['name' => 'website', 'label' => 'Institution website', 'type' => 'url', 'max' => 255],
        ['name' => 'training_specializations', 'label' => 'Training specializations', 'type' => 'textarea', 'max' => 1000],
    ],
];
$roleFields = $roleFieldDefinitions[$role];
$hasSubmittedProfile = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile']);
if (in_array($role, ['employer', 'training_provider'], true)
    && $account['role_profile_user_id'] === null
    && !$hasSubmittedProfile
    && empty($account['organization_address'])) {
    $account['organization_address'] = $account['barangay'] ?? '';
}

$message = '';
$messageType = '';
$isEditing = isset($_GET['edit']) && $_GET['edit'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This request has already been submitted or the session expired. Please refresh and try again.';
        $messageType = 'error';
    } elseif (isset($_POST['update_profile'])) {
        $fullname = trim((string) ($_POST['fullname'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $profileValues = [];
        $validationError = '';

        foreach ($roleFields as $field) {
            $name = $field['name'];
            $value = trim((string) ($_POST[$name] ?? ''));
            $profileValues[$name] = $value;
            $account[$name] = $value;

            $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
            if ($length > $field['max']) {
                $validationError = $field['label'] . ' must be no more than ' . $field['max'] . ' characters.';
                break;
            }
            if ($value !== '' && $field['type'] === 'url') {
                $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
                if (!filter_var($value, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                    $validationError = 'Enter a valid website address beginning with http:// or https://.';
                    break;
                }
            }
            if ($value !== '' && $field['type'] === 'date') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) {
                    $validationError = 'Enter valid term dates.';
                    break;
                }
            }
        }

        $fullNameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
        if ($fullname === '' || $fullNameLength > 100) {
            $validationError = 'Enter a full name of no more than 100 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $validationError = 'Enter a valid email address of no more than 100 characters.';
        } elseif (strlen($phone) > 20) {
            $validationError = 'Phone number must be no more than 20 characters.';
        } elseif ($role === 'sk_chairman'
            && !empty($profileValues['term_start'])
            && !empty($profileValues['term_end'])
            && $profileValues['term_start'] > $profileValues['term_end']) {
            $validationError = 'The term end date must be on or after the term start date.';
        }

        if ($validationError !== '') {
            $message = $validationError;
            $messageType = 'error';
            $account['fullname'] = $fullname;
            $account['email'] = $email;
            $account['phone'] = $phone;
        } else {
            $result = $user->updateProfile($userId, $fullname, $email, $phone);
            if ($result['success']) {
                $roleResult = $user->updateRoleProfile($userId, $role, $profileValues);
                $_SESSION['fullname'] = $fullname;
                $_SESSION['email'] = $email;
                $_SESSION['phone'] = $phone;
                $account['fullname'] = $fullname;
                $account['email'] = $email;
                $account['phone'] = $phone;
                $message = $roleResult['success']
                    ? 'Profile details saved successfully.'
                    : 'Your name, email, and phone were saved, but role-specific details could not be saved: ' . $roleResult['message'];
                $messageType = $roleResult['success'] ? 'success' : 'error';
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
        }
    } elseif (isset($_POST['update_photo'])) {
        $result = $user->updateProfileImage($userId, $_FILES['profile_image'] ?? []);
        $message = $result['message'];
        $messageType = $result['success'] ? 'success' : 'error';
        if ($result['success']) {
            $account['image_path'] = $result['image_path'] ?? ($_SESSION['image_path'] ?? '');
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($newPassword !== $confirmPassword) {
            $message = 'New password and confirmation do not match.';
            $messageType = 'error';
        } else {
            $result = $user->changePassword($userId, $currentPassword, $newPassword);
            $message = $result['message'];
            $messageType = $result['success'] ? 'success' : 'error';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-4xl mx-auto">
    <div class="mb-8">
        <p class="text-xs font-bold uppercase tracking-widest text-blue-700 dark:text-blue-400 mb-2">Account</p>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-3xl font-extrabold text-slate-900 dark:text-white"><?php echo $isEditing ? 'Edit Profile' : 'My Profile'; ?></h1>
                <p class="text-slate-600 dark:text-slate-400 mt-2"><?php echo $isEditing ? 'Update your contact information and role-specific details.' : 'Review your account and role-specific information.'; ?></p>
            </div>
            <?php if ($isEditing): ?>
                <a href="account.php" class="inline-flex items-center gap-2 rounded-xl bg-slate-100 dark:bg-slate-700 px-5 py-3 font-bold text-slate-800 dark:text-white">
                    <span class="material-symbols-outlined text-base">arrow_back</span>
                    Back to profile
                </a>
            <?php else: ?>
                <a href="account.php?edit=1" class="inline-flex items-center gap-2 rounded-xl bg-blue-900 px-5 py-3 font-bold text-white hover:bg-blue-800">
                    <span class="material-symbols-outlined text-base">edit</span>
                    Edit Profile
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-xl <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800'; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (!$isEditing): ?>
        <div class="grid gap-6 lg:grid-cols-[220px_1fr]">
            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 shadow-sm text-center">
                <?php if (!empty($account['image_path'])): ?>
                    <img src="../<?php echo htmlspecialchars(ltrim($account['image_path'], '/')); ?>" alt="Profile photo" class="mx-auto h-32 w-32 rounded-full object-cover">
                <?php else: ?>
                    <div class="mx-auto flex h-32 w-32 items-center justify-center rounded-full bg-blue-100 text-blue-900 dark:bg-blue-900 dark:text-blue-200">
                        <span class="material-symbols-outlined text-6xl">account_circle</span>
                    </div>
                <?php endif; ?>
                <p class="mt-4 font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($roleLabels[$role]); ?></p>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 shadow-sm">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-5">Contact and Account Details</h2>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <?php foreach ([
                        'Full name' => $account['fullname'] ?? '',
                        'Username' => $account['username'] ?? '',
                        'Email address' => $account['email'] ?? '',
                        'Phone number' => $account['phone'] ?? '',
                    ] as $label => $value): ?>
                        <?php $value = trim((string) $value); ?>
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-wide text-slate-500"><?php echo htmlspecialchars($label); ?></dt>
                            <dd class="mt-1 break-words font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($value !== '' ? $value : 'Not provided'); ?></dd>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($role === 'sk_chairman'): ?>
                        <div>
                            <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Assigned barangay</dt>
                            <dd class="mt-1 break-words font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($account['barangay'] ?: 'Not provided'); ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>

                <h2 class="mt-8 text-lg font-bold text-slate-900 dark:text-white mb-5"><?php echo htmlspecialchars($roleLabels[$role]); ?> Details</h2>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <?php foreach ($roleFields as $field): ?>
                        <?php
                        $value = trim((string) ($account[$field['name']] ?? ''));
                        if ($value !== '' && $field['type'] === 'date') {
                            $value = date('F j, Y', strtotime($value));
                        }
                        ?>
                        <div class="<?php echo $field['type'] === 'textarea' ? 'sm:col-span-2' : ''; ?>">
                            <dt class="text-xs font-bold uppercase tracking-wide text-slate-500"><?php echo htmlspecialchars($field['label']); ?></dt>
                            <dd class="mt-1 break-words whitespace-pre-line font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($value !== '' ? $value : 'Not provided'); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
        </div>
    <?php else: ?>
        <div class="space-y-6">
            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 shadow-sm">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-5">Profile Photo</h2>
                <form method="POST" enctype="multipart/form-data" class="flex flex-wrap items-end gap-4">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                    <input type="hidden" name="update_photo" value="1">
                    <div class="min-w-[220px] flex-1">
                        <label for="profile_image" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Choose a photo (JPG, PNG, GIF, or WEBP; up to 5 MB)</label>
                        <input id="profile_image" name="profile_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" required class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                    </div>
                    <button type="submit" class="rounded-xl bg-blue-900 px-6 py-3 font-bold text-white hover:bg-blue-800">Upload photo</button>
                </form>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 shadow-sm">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-5">Contact and Role Details</h2>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                        <input type="hidden" name="update_profile" value="1">
                        <div>
                            <label for="fullname" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Full name</label>
                            <input id="fullname" name="fullname" required maxlength="100" value="<?php echo htmlspecialchars($account['fullname'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Email address</label>
                            <input id="email" name="email" type="email" required maxlength="100" value="<?php echo htmlspecialchars($account['email'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone number</label>
                            <input id="phone" name="phone" type="tel" maxlength="20" value="<?php echo htmlspecialchars($account['phone'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Username</label>
                            <input disabled value="<?php echo htmlspecialchars($account['username'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-100 dark:bg-slate-700/60 px-4 py-3 text-slate-500 dark:text-slate-400">
                        </div>
                        <?php if ($role === 'sk_chairman'): ?>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Assigned barangay</label>
                                <input disabled value="<?php echo htmlspecialchars($account['barangay'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-100 dark:bg-slate-700/60 px-4 py-3 text-slate-500 dark:text-slate-400">
                            </div>
                        <?php endif; ?>

                        <h3 class="pt-3 text-base font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($roleLabels[$role]); ?> Details</h3>
                        <?php foreach ($roleFields as $field): ?>
                            <?php
                            $fieldValue = (string) ($account[$field['name']] ?? '');
                            $fieldClass = 'w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white';
                            ?>
                            <div>
                                <label for="<?php echo htmlspecialchars($field['name']); ?>" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1"><?php echo htmlspecialchars($field['label']); ?></label>
                                <?php if ($field['type'] === 'textarea'): ?>
                                    <textarea id="<?php echo htmlspecialchars($field['name']); ?>" name="<?php echo htmlspecialchars($field['name']); ?>" maxlength="<?php echo (int) $field['max']; ?>" rows="3" class="<?php echo $fieldClass; ?>"><?php echo htmlspecialchars($fieldValue); ?></textarea>
                                <?php else: ?>
                                    <input id="<?php echo htmlspecialchars($field['name']); ?>" name="<?php echo htmlspecialchars($field['name']); ?>" type="<?php echo htmlspecialchars($field['type']); ?>" maxlength="<?php echo (int) $field['max']; ?>" value="<?php echo htmlspecialchars($fieldValue); ?>" class="<?php echo $fieldClass; ?>">
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="w-full rounded-xl bg-blue-900 hover:bg-blue-800 text-white font-bold py-3">Save profile details</button>
                    </form>
                </section>

                <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 shadow-sm">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white mb-5">Change Password</h2>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                        <input type="hidden" name="change_password" value="1">
                        <div>
                            <label for="current_password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Current password</label>
                            <input id="current_password" name="current_password" type="password" required class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="new_password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">New password</label>
                            <input id="new_password" name="new_password" type="password" required class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="confirm_password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Confirm new password</label>
                            <input id="confirm_password" name="confirm_password" type="password" required class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <button type="submit" class="w-full rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold py-3">Change password</button>
                    </form>
                </section>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
