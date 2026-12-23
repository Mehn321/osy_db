<?php
$pageTitle = 'Provider Registration';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/User.php';

http_response_code(410);
echo 'Provider registration is closed. PESO and TESDA use designated official accounts. Please contact LYDO for assistance.';
exit;

require_once __DIR__ . '/../Classes/ProviderDocumentStorage.php';

$userModel = new User($database);
$message = '';
$messageType = 'success';
$errors = [];

// Initialize variables so form doesn't crash on initial GET
$providerType = 'employer';
$organizationName = '';
$username = '';
$email = '';
$phone = '';
$address = '';
$providerProfile = [
    'industry' => '',
    'website' => '',
    'hiring_focus' => '',
    'accreditation' => '',
    'training_specializations' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_provider'])) {

    // Unconditionally capture POST data to retain inputs
    $providerType = $_POST['provider_type'] ?? 'employer';
    $organizationName = trim($_POST['organization_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    foreach ($providerProfile as $field => $default) {
        $providerProfile[$field] = trim((string) ($_POST[$field] ?? $default));
    }

    // Prevent duplicate submissions using server-side form nonce
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Your session security token has expired. Please refresh the page and try again.';
    } elseif (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $errors[] = 'This form has already been submitted or the session expired. Please refresh the page and try again.';
    } else {
        $storedDocumentKeys = [];
        $providerAccountCreated = false;
        try {
            if (!in_array($providerType, ['employer', 'training_provider'], true)) {
                throw new Exception('Please select a valid provider type.');
            }
            $organizationNameLength = function_exists('mb_strlen')
                ? mb_strlen($organizationName, 'UTF-8')
                : strlen($organizationName);
            if ($organizationName === '' || $organizationNameLength > 100) {
                throw new Exception('Enter an organization name of no more than 100 characters.');
            }
            $profileFieldLimits = [
                'industry' => 120,
                'website' => 255,
                'hiring_focus' => 1000,
                'accreditation' => 180,
                'training_specializations' => 1000,
            ];
            foreach ($profileFieldLimits as $field => $limit) {
                $length = function_exists('mb_strlen') ? mb_strlen($providerProfile[$field], 'UTF-8') : strlen($providerProfile[$field]);
                if ($length > $limit) {
                    throw new Exception(ucfirst(str_replace('_', ' ', $field)) . " must be no more than {$limit} characters.");
                }
            }
            if ($providerProfile['website'] !== '') {
                $websiteScheme = strtolower((string) parse_url($providerProfile['website'], PHP_URL_SCHEME));
                if (!filter_var($providerProfile['website'], FILTER_VALIDATE_URL) || !in_array($websiteScheme, ['http', 'https'], true)) {
                    throw new Exception('Enter a valid website address beginning with http:// or https://.');
                }
            }
            $userModel->ensureAccountProfileSchema();
            $userModel->ensureProviderDocumentSchema();
            // Validate password fields
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (empty($password)) {
                throw new Exception('Password is required.');
            }
            if (strlen($password) < 8) {
                throw new Exception('Password must be at least 8 characters and include uppercase and lowercase letters, a number, and a symbol.');
            }
            if ($password !== $confirmPassword) {
                throw new Exception('Passwords do not match.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('A valid email address is required.');
            }
            if ($phone === '') {
                throw new Exception('Phone number is required.');
            }
            $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
            if (strlen($phoneDigits) !== 11) {
                throw new Exception('Enter a valid 11-digit phone number.');
            }

            $providerFiles = $_FILES['provider_document'] ?? [];
            $fileNames = $providerFiles['name'] ?? [];
            $fileIndexes = is_array($fileNames) ? array_keys($fileNames) : [0];
            $filesToSave = [];
            $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);

            foreach ($fileIndexes as $index) {
                $fileName = is_array($fileNames) ? ($fileNames[$index] ?? '') : $fileNames;
                if ($fileName === '') {
                    continue;
                }

                $file = [
                    'name' => $fileName,
                    'tmp_name' => is_array($providerFiles['tmp_name'] ?? null) ? ($providerFiles['tmp_name'][$index] ?? '') : ($providerFiles['tmp_name'] ?? ''),
                    'error' => is_array($providerFiles['error'] ?? null) ? ($providerFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE) : ($providerFiles['error'] ?? UPLOAD_ERR_NO_FILE),
                    'size' => is_array($providerFiles['size'] ?? null) ? ($providerFiles['size'][$index] ?? 0) : ($providerFiles['size'] ?? 0),
                ];

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('Error uploading proof of legitimacy document.');
                }
                $detectedType = $fileInfo->file($file['tmp_name']);
                if (!in_array($detectedType, $allowedTypes, true)) {
                    throw new Exception('Each proof document must be a PDF, PNG, or JPEG file.');
                }
                if ($file['size'] > 5 * 1024 * 1024) {
                    throw new Exception('Each proof document must be smaller than 5MB.');
                }
                $filesToSave[] = ['file' => $file, 'mime' => $detectedType];
            }

            if (!$filesToSave) {
                throw new Exception('Please upload a proof of legitimacy document.');
            }

            $documentPaths = [];
            foreach ($filesToSave as $upload) {
                $storedPath = ProviderDocumentStorage::store($upload['file']['tmp_name'], $upload['mime']);
                $documentPaths[] = $storedPath;
                $storedDocumentKeys[] = ltrim($storedPath, '/');
            }
            $documentPath = json_encode($documentPaths, JSON_UNESCAPED_SLASHES);
            if ($documentPath === false) {
                throw new Exception('Unable to prepare the uploaded document paths.');
            }

            $data = [
                'username' => $username,
                'email' => $email,
                'phone' => $phone,
                'password' => $password,
                'organization_name' => $organizationName,
                'fullname' => $organizationName,
                'role' => $providerType,
                'barangay' => $address,
                'provider_type' => $providerType,
                'provider_document_path' => $documentPath,
                'role_profile' => $providerType === 'employer'
                    ? [
                        'organization_name' => $organizationName,
                        'industry' => $providerProfile['industry'],
                        'organization_address' => $address,
                        'website' => $providerProfile['website'],
                        'hiring_focus' => $providerProfile['hiring_focus'],
                    ]
                    : [
                        'organization_name' => $organizationName,
                        'accreditation' => $providerProfile['accreditation'],
                        'organization_address' => $address,
                        'website' => $providerProfile['website'],
                        'training_specializations' => $providerProfile['training_specializations'],
                    ],
            ];

            $result = $userModel->createUser($data);

            if ($result['success']) {
                $providerAccountCreated = true;
                $verificationResult = $userModel->beginSignupVerification($result['user_id'], $email, $phone);
                if (!$verificationResult['success']) {
                    throw new Exception($verificationResult['message']);
                }
                header('Location: verify-signup.php');
                exit;
            } else {
                foreach ($storedDocumentKeys as $key) {
                    try {
                        if (!UploadStorage::delete($key)) {
                            error_log('Unable to remove a provider document after registration failed.');
                        }
                    } catch (Throwable $cleanupException) {
                        error_log('Unable to remove a provider document after registration failed: ' . $cleanupException->getMessage());
                    }
                }
                $message = $result['message'];
                $messageType = 'error';
            }
        } catch (Throwable $e) {
            if (!$providerAccountCreated) {
                foreach ($storedDocumentKeys as $key) {
                    try {
                        if (!UploadStorage::delete($key)) {
                            error_log('Unable to remove a provider document after registration failed.');
                        }
                    } catch (Throwable $cleanupException) {
                        error_log('Unable to remove a provider document after registration failed: ' . $cleanupException->getMessage());
                    }
                }
            }
            $errors[] = $e->getMessage();
            $messageType = 'error';
            $message = 'There was an issue submitting your registration. Please fix the highlighted errors and try again.';
        }
    }
}

// Redirect if already logged in
if ($user->isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Provider Registration - Youth Profiling System</title>
    <link rel="stylesheet" href="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/css/tailwind.min.css?v=1" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
    </style>
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col">
    <main class="flex-grow flex items-center justify-center px-6 py-12 relative overflow-hidden">
        <!-- Decorative Background -->
        <div class="absolute top-[-10%] left-[-10%] w-[40%] h-[40%] bg-blue-100 rounded-full blur-3xl opacity-50"></div>
        <div class="absolute bottom-[-10%] right-[-10%] w-[40%] h-[40%] bg-cyan-100 rounded-full blur-3xl opacity-50"></div>

        <div class="w-full max-w-2xl bg-white rounded-2xl overflow-hidden shadow-2xl shadow-blue-200 border border-slate-200 p-8 md:p-12 my-6">
            <div class="mb-8">
                <div class="flex items-center gap-3 mb-6">
                    <img src="../assets/images/logo.svg" alt="Panaon KK logo" class="w-12 h-12 object-contain">
                    <span class="text-xl font-bold tracking-tight text-blue-950">Panaon KK</span>
                </div>
                <h2 class="text-3xl font-bold text-slate-900 mb-2">Provider Registration</h2>
                <p class="text-slate-600 font-medium">Create your account to start posting opportunities.</p>
                <p class="mt-2 text-sm text-slate-600"><span class="font-bold text-red-600" aria-hidden="true">*</span> Required information</p>
            </div>

                <?php if ($message): ?>
                    <div class="mb-6 p-4 <?php echo $messageType === 'error' ? 'bg-red-50 border border-red-200' : 'bg-green-50 border border-green-200'; ?> rounded-xl">
                        <p class="<?php echo $messageType === 'error' ? 'text-red-800' : 'text-green-800'; ?> flex items-center gap-2">
                            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'error' ? 'error' : 'check_circle'; ?></span>
                            <?php echo htmlspecialchars($message); ?>
                        </p>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl">
                        <ul class="list-disc list-inside text-sm text-red-800">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" class="space-y-6">
                    <input type="hidden" name="register_provider" value="1">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

                    <!-- Provider Type Selection -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Provider Type <span class="text-red-600" aria-hidden="true">*</span></label>
                        <div class="space-y-2">
                            <label class="flex items-center gap-3 cursor-pointer">
                                <input type="radio" name="provider_type" value="employer" <?php echo $providerType === 'employer' ? 'checked' : ''; ?> class="w-4 h-4 text-blue-900">
                                <span class="text-sm font-semibold text-slate-900">Employer</span>
                                <span class="text-xs text-slate-500 ml-auto">Post job opportunities</span>
                            </label>
                            <label class="flex items-center gap-3 cursor-pointer">
                                <input type="radio" name="provider_type" value="training_provider" <?php echo $providerType === 'training_provider' ? 'checked' : ''; ?> class="w-4 h-4 text-blue-900">
                                <span class="text-sm font-semibold text-slate-900">Training Provider</span>
                                <span class="text-xs text-slate-500 ml-auto">Offer training programs</span>
                            </label>
                        </div>
                    </div>

                    <!-- Full Name -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Organization Name</label>
                        <input type="text" name="organization_name" value="<?php echo htmlspecialchars($organizationName); ?>" required maxlength="100" class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="Enter your organization name">
                    </div>

                    <!-- Username -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Username</label>
                        <input type="text" name="username" value="<?php echo htmlspecialchars($username); ?>" required class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="Choose a username">
                    </div>

                    <!-- Email -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Email Address</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="your@email.com">
                    </div>

                    <!-- Phone -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Mobile Number</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($phone); ?>" required inputmode="numeric" pattern="[0-9]{11}" maxlength="11" class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="09XXXXXXXXX">
                    </div>

                    <!-- Password -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Password</label>
                        <div class="relative">
                            <input type="password" name="password" id="password" required minlength="8" autocomplete="new-password" class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="Create a strong password">
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                        </div>
                        <p class="text-xs text-slate-500">At least 8 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                    </div>

                    <!-- Confirm Password -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Confirm Password</label>
                        <div class="relative">
                            <input type="password" name="confirm_password" id="confirm_password" required minlength="8" autocomplete="new-password" class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="Confirm your password">
                            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                        </div>
                        <p id="password-match-error" class="text-xs text-red-600 hidden">Passwords do not match.</p>
                    </div>

                    <!-- Address -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Address</label>
                        <input type="text" name="address" value="<?php echo htmlspecialchars($address); ?>" required class="w-full bg-slate-100 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900" placeholder="Enter your address">
                    </div>

                    <div class="space-y-4 rounded-2xl border border-slate-200 bg-slate-50 p-5">
                        <div>
                            <h3 class="font-bold text-slate-900">Organization Profile</h3>
                            <p class="mt-1 text-xs text-slate-600">These details will be added to your profile. You can update them later.</p>
                        </div>
                        <div class="space-y-2">
                            <label class="block text-sm font-bold text-slate-700">Website (optional)</label>
                            <input type="url" name="website" maxlength="255" value="<?php echo htmlspecialchars($providerProfile['website']); ?>" class="w-full rounded-xl border-0 bg-white px-4 py-3 text-sm text-slate-900 focus:ring-2 focus:ring-blue-900" placeholder="https://example.com">
                        </div>
                        <div id="employer-profile-fields" class="<?php echo $providerType === 'employer' ? 'space-y-4' : 'hidden space-y-4'; ?>">
                            <div class="space-y-2">
                                <label class="block text-sm font-bold text-slate-700">Industry (optional)</label>
                                <input type="text" name="industry" maxlength="120" value="<?php echo htmlspecialchars($providerProfile['industry']); ?>" class="w-full rounded-xl border-0 bg-white px-4 py-3 text-sm text-slate-900 focus:ring-2 focus:ring-blue-900" placeholder="e.g. Retail, Agriculture, Hospitality">
                            </div>
                            <div class="space-y-2">
                                <label class="block text-sm font-bold text-slate-700">Roles or skills you hire for (optional)</label>
                                <textarea name="hiring_focus" maxlength="1000" rows="3" class="w-full rounded-xl border-0 bg-white px-4 py-3 text-sm text-slate-900 focus:ring-2 focus:ring-blue-900" placeholder="Describe the roles or skills your organization hires for"><?php echo htmlspecialchars($providerProfile['hiring_focus']); ?></textarea>
                            </div>
                        </div>
                        <div id="training-profile-fields" class="<?php echo $providerType === 'training_provider' ? 'space-y-4' : 'hidden space-y-4'; ?>">
                            <div class="space-y-2">
                                <label class="block text-sm font-bold text-slate-700">Accreditation or provider category (optional)</label>
                                <input type="text" name="accreditation" maxlength="180" value="<?php echo htmlspecialchars($providerProfile['accreditation']); ?>" class="w-full rounded-xl border-0 bg-white px-4 py-3 text-sm text-slate-900 focus:ring-2 focus:ring-blue-900" placeholder="e.g. TESDA-accredited training center">
                            </div>
                            <div class="space-y-2">
                                <label class="block text-sm font-bold text-slate-700">Training specializations (optional)</label>
                                <textarea name="training_specializations" maxlength="1000" rows="3" class="w-full rounded-xl border-0 bg-white px-4 py-3 text-sm text-slate-900 focus:ring-2 focus:ring-blue-900" placeholder="List your main training areas"><?php echo htmlspecialchars($providerProfile['training_specializations']); ?></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Proof of Legitimacy Document -->
                    <div class="space-y-2">
                        <label class="block text-sm font-bold text-slate-700">Proof of Legitimacy</label>
                        <input type="file" name="provider_document[]" accept="application/pdf,image/png,image/jpeg" multiple required class="w-full text-sm text-slate-900">
                        <p class="text-xs text-slate-500">Upload one or more business permits, training certificates, or other valid proof documents (PDF, JPEG, PNG; up to 5MB each).</p>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" class="w-full bg-blue-900 text-white py-3 px-6 rounded-xl text-sm font-semibold hover:bg-blue-800 transition-colors">
                        Submit Registration
                    </button>

                    <!-- Login Link -->
                    <div class="text-center">
                        <p class="text-sm text-slate-600">
                            Already have an account?
                            <a href="provider-login.php" class="text-blue-900 font-semibold hover:underline">Sign in here</a>
                        </p>
                    </div>
                </form>
        </div>
    </main>

    <script>
        const providerSignupForm = document.querySelector('form[enctype="multipart/form-data"]');
        if (providerSignupForm) {
            providerSignupForm.querySelectorAll('input[required], select[required], textarea[required]').forEach((field) => {
                let label = field.id ? providerSignupForm.querySelector(`label[for="${field.id}"]`) : null;
                if (!label) label = field.closest('label');
                if (!label) {
                    let parent = field.parentElement;
                    while (parent && parent !== providerSignupForm && !label) {
                        const previous = parent.previousElementSibling;
                        if (previous && previous.tagName === 'LABEL') label = previous;
                        parent = parent.parentElement;
                    }
                }
                if (!label || label.querySelector('.required-indicator, span[aria-hidden="true"]')) return;
                const indicator = document.createElement('span');
                indicator.className = 'required-indicator ml-1 font-bold text-red-600';
                indicator.setAttribute('aria-hidden', 'true');
                indicator.textContent = '*';
                label.appendChild(indicator);
            });
        }

        const providerTypeInputs = document.querySelectorAll('input[name="provider_type"]');
        const employerProfileFields = document.getElementById('employer-profile-fields');
        const trainingProfileFields = document.getElementById('training-profile-fields');
        const updateProviderProfileFields = () => {
            const selectedType = document.querySelector('input[name="provider_type"]:checked')?.value;
            employerProfileFields.classList.toggle('hidden', selectedType !== 'employer');
            trainingProfileFields.classList.toggle('hidden', selectedType !== 'training_provider');
        };
        providerTypeInputs.forEach((input) => input.addEventListener('change', updateProviderProfileFields));

        // Auto-generate username from the organization name
        document.querySelector('input[name="organization_name"]').addEventListener('input', function() {
            const organizationName = this.value;
            const username = organizationName.toLowerCase()
                .replace(/[^a-z0-9]/g, '')
                .substring(0, 20);
            document.querySelector('input[name="username"]').value = username;
        });

        // Real-time password matching validation
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const passwordMatchError = document.getElementById('password-match-error');

        confirmPasswordInput.addEventListener('input', function() {
            if (passwordInput.value !== confirmPasswordInput.value) {
                passwordMatchError.classList.remove('hidden');
            } else {
                passwordMatchError.classList.add('hidden');
            }
        });

        // Password visibility toggle
        document.querySelectorAll('button.toggle-password-btn').forEach(btn => {
            const container = btn.closest('div');
            const input = container.querySelector('input');
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                if (input.type === 'password') {
                    input.type = 'text';
                    btn.innerHTML = '<span class="material-symbols-outlined">visibility_off</span>';
                } else {
                    input.type = 'password';
                    btn.innerHTML = '<span class="material-symbols-outlined">visibility</span>';
                }
            });
        });
    </script>
</body>

</html>