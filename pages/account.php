<?php
$pageTitle = 'Account Information';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'Account Settings']];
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
    'SELECT u.username, u.email, u.first_name, u.last_name, u.fullname, u.phone, u.role, u.barangay, u.image_path,
            u.official_provider_key,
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
$isOrganizationAccount = in_array($role, ['employer', 'training_provider'], true);
$officialProviderKey = strtolower(trim((string) ($account['official_provider_key'] ?? '')));
$roleLabels = [
    'admin' => 'Administrator',
    'lydo' => 'LYDO',
    'sk_chairman' => 'SK Chairman',
    'employer' => 'Employer',
    'training_provider' => 'Training Provider',
];
$providerProfileContent = [
    'peso' => [
        'label' => 'PESO Office Profile',
        'description' => 'Public Employment Service Office (PESO), Municipality of Panaon. Provides job matching, employment referrals, career guidance, and applicant assistance.',
        'fields' => [
            ['name' => 'organization_name', 'label' => 'Office name', 'type' => 'text', 'max' => 180],
            ['name' => 'industry', 'label' => 'Office function', 'type' => 'text', 'max' => 120],
            ['name' => 'organization_address', 'label' => 'Office address', 'type' => 'text', 'max' => 255],
            ['name' => 'website', 'label' => 'Official website', 'type' => 'url', 'max' => 255],
            ['name' => 'hiring_focus', 'label' => 'Employment services', 'type' => 'textarea', 'max' => 1000],
        ],
    ],
    'tesda' => [
        'label' => 'TESDA Office Profile',
        'description' => 'Technical Education and Skills Development Authority (TESDA). Provides technical-vocational education and training, assessment, and certification services.',
        'fields' => [
            ['name' => 'organization_name', 'label' => 'Office name', 'type' => 'text', 'max' => 180],
            ['name' => 'accreditation', 'label' => 'Authority or office designation', 'type' => 'text', 'max' => 180],
            ['name' => 'organization_address', 'label' => 'Office address', 'type' => 'text', 'max' => 255],
            ['name' => 'website', 'label' => 'Official website', 'type' => 'url', 'max' => 255],
            ['name' => 'training_specializations', 'label' => 'Training and certification services', 'type' => 'textarea', 'max' => 1000],
        ],
    ],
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
    'employer' => $providerProfileContent['peso']['fields'],
    'training_provider' => $providerProfileContent['tesda']['fields'],
];
$roleFields = $roleFieldDefinitions[$role];
if ($isOrganizationAccount) {
    $roleFields = array_values(array_filter(
        $roleFields,
        static fn(array $field): bool => $field['name'] !== 'organization_name'
    ));
}
$accountDisplayName = $isOrganizationAccount
    ? (string) (($account['organization_name'] ?? '') ?: ($account['fullname'] ?? ''))
    : User::formatName($account);
$providerProfile = $providerProfileContent[$officialProviderKey] ?? null;
if ($providerProfile !== null) {
    $pageTitle = $providerProfile['label'];
} elseif (in_array($role, ['employer', 'training_provider'], true)) {
    $pageTitle = $roleLabels[$role] . ' Profile';
}
$hasSubmittedProfile = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile']);
if (in_array($role, ['employer', 'training_provider'], true)
    && $account['role_profile_user_id'] === null
    && !$hasSubmittedProfile) {
    if (empty($account['organization_name'])) {
        $account['organization_name'] = $account['fullname'] ?? '';
    }
    if (empty($account['organization_address'])) {
        $account['organization_address'] = $account['barangay'] ?? '';
    }
}

$message = '';
$messageType = '';
$isEditing = isset($_GET['edit']) && $_GET['edit'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This request has already been submitted or the session expired. Please refresh and try again.';
        $messageType = 'error';
    } elseif (isset($_POST['update_profile'])) {
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $organizationName = trim((string) ($_POST['organization_name'] ?? ''));
        $fullname = $isOrganizationAccount
            ? $organizationName
            : User::formatName([
                'first_name' => $firstName,
                'last_name' => $lastName,
            ], '');
        $username = trim((string) ($_POST['username'] ?? ''));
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

        $nameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
        $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($isOrganizationAccount && ($fullname === '' || $nameLength > 100)) {
            $validationError = 'Enter an organization name of no more than 100 characters.';
        } elseif (!$isOrganizationAccount && ($firstName === '' || $lastName === '' || $nameLength > 100)) {
            $validationError = 'Enter a first name and last name totaling no more than 100 characters.';
        } elseif (strlen($username) < 3 || strlen($username) > 50) {
            $validationError = 'Username must be between 3 and 50 characters.';
        } elseif (!preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
            $validationError = 'Username may contain only letters, numbers, periods, underscores, and hyphens.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $validationError = 'Enter a valid email address of no more than 100 characters.';
        } elseif ($isOrganizationAccount && $phone === '') {
            $validationError = 'Phone number is required for provider accounts.';
        } elseif ($phone !== '' && (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 13)) {
            $validationError = 'Enter a valid phone number with 10 to 13 digits.';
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
            if ($isOrganizationAccount) {
                $account['organization_name'] = $organizationName;
            } else {
                $account['first_name'] = $firstName;
                $account['last_name'] = $lastName;
                $account['fullname'] = $fullname;
            }
            $account['username'] = $username;
            $account['email'] = $email;
            $account['phone'] = $phone;
        } else {
            $usernameResult = $user->updateUsername($userId, $username);
            if (!$usernameResult['success']) {
                $profileResult = $usernameResult;
            } elseif ($isOrganizationAccount) {
                $profileValues['organization_name'] = $organizationName;
                $profileResult = $user->updateOrganizationProfile($userId, $organizationName, $email, $phone);
            } else {
                $profileResult = $user->updatePersonalProfile($userId, $firstName, $lastName, $email, $phone);
            }
            if ($profileResult['success']) {
                $roleResult = $user->updateRoleProfile($userId, $role, $profileValues);
                $_SESSION['username'] = $username;
                if ($isOrganizationAccount) {
                    $_SESSION['fullname'] = $organizationName;
                    $account['organization_name'] = $organizationName;
                } else {
                    $_SESSION['first_name'] = $firstName;
                    $_SESSION['last_name'] = $lastName;
                    $_SESSION['fullname'] = $fullname;
                    $account['first_name'] = $firstName;
                    $account['last_name'] = $lastName;
                }
                $_SESSION['email'] = $email;
                $_SESSION['phone'] = $phone;
                $account['username'] = $username;
                $account['fullname'] = $fullname;
                $account['email'] = $email;
                $account['phone'] = $phone;
                $message = $roleResult['success']
                    ? 'Profile details saved successfully.'
                    : 'Your account details were saved, but role-specific details could not be saved: ' . $roleResult['message'];
                $messageType = $roleResult['success'] ? 'success' : 'error';
            } else {
                $message = $profileResult['message'];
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

$accountDisplayName = $isOrganizationAccount
    ? (string) (($account['organization_name'] ?? '') ?: ($account['fullname'] ?? ''))
    : User::formatName($account);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-5xl">
    <section class="relative isolate mb-8 overflow-hidden rounded-3xl bg-gradient-to-br from-blue-950 via-blue-900 to-indigo-800 p-6 text-white shadow-xl shadow-blue-950/15 sm:p-8">
        <div class="pointer-events-none absolute -right-10 -top-24 h-64 w-64 rounded-full bg-cyan-300/15 blur-3xl"></div>
        <div class="relative flex flex-wrap items-center gap-5">
            <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-white/25 bg-white/10 shadow-lg">
                <?php if (!empty($account['image_path'])): ?>
                    <img src="../api/thumb.php?w=160&src=<?php echo rawurlencode(ltrim($account['image_path'], '/')); ?>" alt="Profile photo" decoding="async" class="h-full w-full object-cover">
                <?php else: ?>
                    <span class="material-symbols-outlined text-5xl text-white/90">account_circle</span>
                <?php endif; ?>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-blue-200"><?php echo htmlspecialchars($roleLabels[$role]); ?> account</p>
                <h1 class="mt-1 break-words text-2xl font-extrabold tracking-tight sm:text-3xl"><?php echo htmlspecialchars($accountDisplayName !== '' ? $accountDisplayName : 'My Profile'); ?></h1>
                <p class="mt-1 text-sm text-blue-100"><?php echo $isEditing
                    ? 'Update your contact information and office profile.'
                    : ($providerProfile['description'] ?? 'Your contact information and role-specific profile.'); ?></p>
            </div>
            <?php if ($isEditing): ?>
                <a href="account.php" class="inline-flex items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-sm font-bold text-white transition hover:bg-white/20">
                    <span class="material-symbols-outlined text-base">arrow_back</span>
                    Back to profile
                </a>
            <?php else: ?>
                <a href="account.php?edit=1" class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-bold text-blue-950 shadow-lg transition hover:-translate-y-0.5 hover:bg-blue-50">
                    <span class="material-symbols-outlined text-base">edit</span>
                    Edit Profile
                </a>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-xl <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800'; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (!$isEditing): ?>
        <div class="grid gap-6">
            <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-8">
                <div class="mb-6 flex items-center gap-3">
                    <span class="material-symbols-outlined flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-50 text-blue-900 dark:bg-blue-900/30 dark:text-blue-300">contact_page</span>
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Contact and Account Details</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400">Your account identity and preferred contact information.</p>
                    </div>
                </div>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <?php foreach (array_merge($isOrganizationAccount
                        ? ['Organization name' => $accountDisplayName]
                        : [
                            'First name' => $account['first_name'] ?? '',
                            'Last name' => $account['last_name'] ?? '',
                        ], [
                        'Username' => $account['username'] ?? '',
                        'Email address' => $account['email'] ?? '',
                        'Phone number' => $account['phone'] ?? '',
                    ]) as $label => $value): ?>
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

                <div class="mb-5 mt-8 flex items-center gap-3">
                    <span class="material-symbols-outlined flex h-11 w-11 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-800 dark:bg-cyan-900/30 dark:text-cyan-300">badge</span>
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($providerProfile['label'] ?? $roleLabels[$role] . ' Details'); ?></h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400"><?php echo htmlspecialchars($providerProfile['description'] ?? 'Details tailored to your role in the portal.'); ?></p>
                    </div>
                </div>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <?php foreach ($roleFields as $field): ?>
                        <?php
                        $value = trim((string) ($account[$field['name']] ?? ''));
                        if ($value !== '' && $field['type'] === 'date') {
                            $value = date('F j, Y', strtotime($value));
                        }
                        ?>
                        <div class="rounded-2xl border border-slate-100 bg-slate-50/80 p-4 dark:border-slate-700 dark:bg-slate-900/40 <?php echo $field['type'] === 'textarea' ? 'sm:col-span-2' : ''; ?>">
                            <dt class="text-xs font-bold uppercase tracking-wide text-slate-500"><?php echo htmlspecialchars($field['label']); ?></dt>
                            <dd class="mt-1 break-words whitespace-pre-line font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($value !== '' ? $value : 'Not provided'); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
        </div>
    <?php else: ?>
        <div class="space-y-6">
            <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-8">
                <div class="mb-6 flex items-center gap-3">
                    <span class="material-symbols-outlined flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-50 text-violet-800 dark:bg-violet-900/30 dark:text-violet-300">photo_camera</span>
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Profile Photo</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400">This photo also appears beside your name in the top navigation.</p>
                    </div>
                </div>
                <form method="POST" enctype="multipart/form-data" class="flex flex-wrap items-end gap-4">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                    <input type="hidden" name="update_photo" value="1">
                    <div class="flex w-full items-center gap-4 rounded-2xl bg-slate-50 p-4 dark:bg-slate-900/50 sm:w-auto">
                        <div id="profile-photo-preview" class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
                            <?php if (!empty($account['image_path'])): ?>
                                <img src="../api/thumb.php?w=160&src=<?php echo rawurlencode(ltrim($account['image_path'], '/')); ?>" alt="Current profile photo" decoding="async" class="h-full w-full object-cover">
                            <?php else: ?>
                                <span class="material-symbols-outlined text-4xl text-slate-400">account_circle</span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <p class="font-semibold text-slate-900 dark:text-white">Current photo</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Choose a new photo to preview it here.</p>
                        </div>
                    </div>
                    <div class="min-w-[220px] flex-1">
                        <label for="profile_image" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Choose a photo (JPG, PNG, GIF, or WEBP; up to 5 MB)</label>
                        <input id="profile_image" name="profile_image" type="file" accept=".jpg,.jpeg,.png,.gif,.webp" required class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                    </div>
                    <button type="submit" class="rounded-xl bg-blue-900 px-6 py-3 font-bold text-white hover:bg-blue-800">Upload photo</button>
                </form>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-8">
                    <div class="mb-6 flex items-center gap-3">
                        <span class="material-symbols-outlined flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-50 text-blue-900 dark:bg-blue-900/30 dark:text-blue-300">edit_note</span>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Contact and Role Details</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-400">Keep your information current.</p>
                        </div>
                    </div>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                        <input type="hidden" name="update_profile" value="1">
                        <?php if ($isOrganizationAccount): ?>
                            <div>
                                <label for="organization_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Organization name</label>
                                <input id="organization_name" name="organization_name" required maxlength="100" value="<?php echo htmlspecialchars($account['organization_name'] ?? $account['fullname'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                            </div>
                        <?php else: ?>
                            <div>
                                <label for="first_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">First name</label>
                                <input id="first_name" name="first_name" required maxlength="100" value="<?php echo htmlspecialchars($account['first_name'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label for="last_name" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Last name</label>
                                <input id="last_name" name="last_name" required maxlength="100" value="<?php echo htmlspecialchars($account['last_name'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                            </div>
                        <?php endif; ?>
                        <div>
                            <label for="email" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Email address</label>
                            <input id="email" name="email" type="email" required maxlength="100" value="<?php echo htmlspecialchars($account['email'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Phone number<?php echo $isOrganizationAccount ? ' <span class="text-rose-500">*</span>' : ''; ?></label>
                            <input id="phone" name="phone" type="tel" <?php echo $isOrganizationAccount ? 'required' : ''; ?> maxlength="20" value="<?php echo htmlspecialchars($account['phone'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="username" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Username</label>
                            <input id="username" name="username" required minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" value="<?php echo htmlspecialchars($account['username'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <?php if ($role === 'sk_chairman'): ?>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Assigned barangay</label>
                                <input disabled value="<?php echo htmlspecialchars($account['barangay'] ?? ''); ?>" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-100 dark:bg-slate-700/60 px-4 py-3 text-slate-500 dark:text-slate-400">
                            </div>
                        <?php endif; ?>

                        <h3 class="pt-3 text-base font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($providerProfile['label'] ?? $roleLabels[$role] . ' Details'); ?></h3>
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

                <section class="h-fit rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-8">
                    <div class="mb-6 flex items-center gap-3">
                        <span class="material-symbols-outlined flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-50 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">lock</span>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Change Password</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-400">Protect your account with a strong password.</p>
                        </div>
                    </div>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                        <input type="hidden" name="change_password" value="1">
                        <div>
                            <label for="current_password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Current password</label>
                            <input id="current_password" name="current_password" type="password" required class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label for="new_password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">New password</label>
                            <input id="new_password" name="new_password" type="password" required minlength="8" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">At least 8 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                        </div>
                        <div>
                            <label for="confirm_password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Confirm new password</label>
                            <input id="confirm_password" name="confirm_password" type="password" required minlength="8" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-4 py-3 text-slate-900 dark:text-white">
                        </div>
                        <button type="submit" class="w-full rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold py-3">Change password</button>
                    </form>
                </section>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    const profilePhotoInput = document.getElementById('profile_image');
    const profilePhotoPreview = document.getElementById('profile-photo-preview');
    if (profilePhotoInput && profilePhotoPreview) {
        profilePhotoInput.addEventListener('change', () => {
            const file = profilePhotoInput.files && profilePhotoInput.files[0];
            if (!file || !file.type.startsWith('image/')) return;
            const previewUrl = URL.createObjectURL(file);
            profilePhotoPreview.replaceChildren();
            const previewImage = document.createElement('img');
            previewImage.src = previewUrl;
            previewImage.alt = 'Selected profile photo preview';
            previewImage.className = 'h-full w-full object-cover';
            previewImage.onload = () => URL.revokeObjectURL(previewUrl);
            profilePhotoPreview.appendChild(previewImage);
        });
    }
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
