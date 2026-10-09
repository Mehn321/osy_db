<?php

/**
 * Enhanced Public Youth Sign Up
 * 
 * Allows new youth to self-register with full profile information and document upload.
 * Creates both a user account (role=youth, status=Pending) and an osy_profile 
 * (verification_status=Pending) that requires SK Chairman approval.
 */

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/OSYProfile.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/Reference.php';

$basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'])));
$basePath = $basePath === '/' ? '' : $basePath;

// If already logged in, redirect
if (isset($_SESSION['user_id'])) {
    header('Location: ' . (rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') === '/' ? '' : rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\')) . '/dashboard.php');
    exit;
}

$user = new User($database);
$osyProfile = new OSYProfile($database);
$auditLog = new AuditLog($database);
$ref = new Reference($database);

$message = '';
$messageType = 'success';
$errors = [];
$currentStep = 1;

// Initialize all form variables to prevent undefined variable warnings
$username = '';
$email = '';
$password = '';
$confirmPassword = '';
$firstName = '';
$middleName = '';
$lastName = '';
$suffix = '';
$gender = '';
$dateOfBirth = '';
$province = Location::DEFAULT_PROVINCE;
$municipality = Location::DEFAULT_MUNICIPALITY;
$barangay = '';
$purok = '';
$phone = '';
$age = '';
$educationLevel = '';
$civilStatus = '';
$occupation = '';
$primarySkill = '';
$certifications = '';
$interests = '';
$reasonNotInSchool = '';
$engagementStatus = '';
$govtIdType = '';
$govtIdNumber = '';
$govtIdNumberLimits = [
    'National ID' => 16,
    'Passport' => 9,
    "Driver's License" => 15,
    'Voter ID' => 20,
    'PRC License' => 20,
    'Senior Citizen ID' => 20,
];
$govtIdImage = '';
$profileImage = '';
$consentAccepted = 0;
$dataPrivacyAccepted = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    // Unconditionally capture POST data to retain inputs on validation or CSRF failure
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $suffix = trim($_POST['suffix'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $dateOfBirth = $_POST['date_of_birth'] ?? '';
    $province = trim($_POST['province'] ?? '');
    $municipality = trim($_POST['municipality'] ?? '');
    $barangay = trim($_POST['barangay'] ?? '');
    $purok = trim($_POST['purok'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $age = trim($_POST['age'] ?? '');
    $educationLevel = trim($_POST['education_level'] ?? '');
    $civilStatus = $_POST['civil_status'] ?? '';
    $occupation = trim($_POST['occupation'] ?? '');
    $primarySkill = trim($_POST['primary_skill'] ?? '');
    $certifications = trim($_POST['certifications'] ?? '');
    $interests = trim($_POST['interests'] ?? '');
    $reasonNotInSchool = trim($_POST['reason_not_in_school'] ?? '');
    $engagementStatus = trim($_POST['engagement_status'] ?? '');
    $govtIdType = $_POST['govt_id_type'] ?? '';
    $govtIdNumber = trim($_POST['govt_id_number'] ?? '');
    $consentAccepted = isset($_POST['consent_accepted']) ? 1 : 0;
    $dataPrivacyAccepted = isset($_POST['data_privacy_accepted']) ? 1 : 0;

    // Prevent duplicate submissions using server-side form nonce
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $errors[] = 'This form has already been submitted or the session expired. Please refresh the page and try again.';
    } else {
        // Step 1: Account & Identity Validation
        if (empty($username)) {
            $errors[] = 'Username is required.';
        } elseif (strlen($username) < 4) {
            $errors[] = 'Username must be at least 4 characters.';
        }

        if (empty($email)) {
            $errors[] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format.';
        } elseif (!$user->isYouthSignupContactVerified('email', $email)) {
            $errors[] = 'Verify your email address before submitting your registration.';
        }

        if (empty($password)) {
            $errors[] = 'Password is required.';
        } elseif (strlen($password) < 12 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'Password must be at least 12 characters and include uppercase and lowercase letters, a number, and a symbol.';
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($firstName)) {
            $errors[] = 'First name is required.';
        }

        if (empty($lastName)) {
            $errors[] = 'Last name is required.';
        }

        if (empty($gender)) {
            $errors[] = 'Gender is required.';
        }

        if (empty($dateOfBirth)) {
            $errors[] = 'Date of birth is required.';
        } else {
            $dobObject = DateTime::createFromFormat('Y-m-d', $dateOfBirth);
            if ($dobObject) {
                $age = $dobObject->diff(new DateTime('now'))->y;
            }
        }

        if ($suffix !== '' && !Location::isValidSuffix($suffix)) {
            $errors[] = 'Please choose a valid name suffix or leave it blank.';
        }

        if (!Location::isValidProvince($province)) {
            $errors[] = 'Province is required.';
        }

        if (!Location::isValidMunicipality($province, $municipality)) {
            $errors[] = 'Municipality is required.';
        }

        if (empty($purok)) {
            $errors[] = 'Purok is required.';
        }

        if (empty($barangay)) {
            $errors[] = 'Barangay is required. Please select your barangay.';
        }

        if (empty($phone)) {
            $errors[] = 'Phone number is required.';
        } elseif (!$user->isYouthSignupContactVerified('phone', $phone)) {
            $errors[] = 'Verify your mobile number before submitting your registration.';
        }

        // Step 2: Profile Information Validation
        if (empty($educationLevel)) {
            $errors[] = 'Educational attainment is required.';
        }

        if (empty($civilStatus)) {
            $errors[] = 'Civil status is required.';
        }

        // Step 3: Document Upload Validation
        $idUploadFile = null;
        $profileImageUploadFile = null;
        $certificationUploadFile = null;
        $uploadErrorMessage = static function (string $document, int $uploadError): string {
            if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                return $document . ' exceeds the server upload limit. Please choose a smaller file.';
            }
            return 'Error uploading ' . $document . '.';
        };

        if (!empty($_FILES['govt_id_image']['name']) || !empty($_FILES['profile_image']['name']) || !empty($_FILES['certification_file']['name'])) {
            // At least one document must be uploaded
            if (!empty($_FILES['govt_id_image']['name'])) {
                if ($_FILES['govt_id_image']['error'] === UPLOAD_ERR_OK) {
                    $idUploadFile = $_FILES['govt_id_image'];
                    if (empty($govtIdType)) {
                        $errors[] = 'Government ID type is required when uploading ID.';
                    }
                    if (empty($govtIdNumber)) {
                        $errors[] = 'Government ID number is required when uploading ID.';
                    }
                } elseif ($_FILES['govt_id_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $errors[] = $uploadErrorMessage('government ID image', (int) $_FILES['govt_id_image']['error']);
                }
            }

            if (!empty($_FILES['profile_image']['name'])) {
                if ($_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                    $profileImageUploadFile = $_FILES['profile_image'];
                } elseif ($_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $errors[] = $uploadErrorMessage('profile image', (int) $_FILES['profile_image']['error']);
                }
            }

            if (!empty($_FILES['certification_file']['name'])) {
                if ($_FILES['certification_file']['error'] === UPLOAD_ERR_OK) {
                    $certificationUploadFile = $_FILES['certification_file'];
                } elseif ($_FILES['certification_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $errors[] = $uploadErrorMessage('certification document', (int) $_FILES['certification_file']['error']);
                }
            }
        } else {
            $errors[] = 'At least one document (Government ID, Certificate of Residency/Profile Image, or Certification Document) must be uploaded for verification.';
        }

        if ($govtIdNumber !== '' || $idUploadFile !== null) {
            if (!array_key_exists($govtIdType, $govtIdNumberLimits)) {
                $errors[] = 'Please select a valid government ID type.';
            } elseif (strlen($govtIdNumber) > $govtIdNumberLimits[$govtIdType]) {
                $errors[] = $govtIdType . ' number must not exceed ' . $govtIdNumberLimits[$govtIdType] . ' characters.';
            }
        }

        // Consent Validation
        if (!$consentAccepted) {
            $errors[] = 'You must accept the terms and conditions.';
        }

        if (!$dataPrivacyAccepted) {
            $errors[] = 'You must accept the data privacy notice.';
        }

        // If no validation errors, proceed with registration
        if (empty($errors)) {
            try {
                if (!$database->beginTransaction()) {
                    throw new Exception('Unable to start registration transaction.');
                }

                // 1. Create user account with role=youth, status=Pending
                $userResult = $user->register($username, $email, $password, $firstName . ' ' . $lastName, 'youth');

                if (!$userResult['success']) {
                    throw new Exception($userResult['message']);
                }

                $userId = $userResult['user_id'];

                // 1b. Also save the barangay on the users table for SK lookup
                $database->execute(
                    "UPDATE users SET barangay = ?, phone = ?, email_verified_at = NOW(), phone_verified_at = NOW() WHERE id = ?",
                    [$barangay, $phone, $userId],
                    "ssi"
                );

                // 2. Create osy_profile with verification_status=Pending
                $profileData = [
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'suffix' => $suffix !== '' ? $suffix : null,
                    'email' => $email,
                    'phone' => $phone,
                    'age' => !empty($age) ? (int) $age : null,
                    'gender' => $gender,
                    'date_of_birth' => $dateOfBirth,
                    'education_level' => $educationLevel,
                    'civil_status' => $civilStatus,
                    'province' => $province,
                    'municipality' => $municipality,
                    'barangay' => $barangay,
                    'purok' => $purok,
                    'address' => $purok,
                    'primary_skill' => $primarySkill,
                    'skills' => $certifications,
                    'interests' => $interests,
                    'reason_for_not_in_school' => $reasonNotInSchool,
                    'engagement_status' => $engagementStatus,
                    'occupation' => $occupation !== '' ? $occupation : null,
                    'govt_id_type' => $govtIdType,
                    'govt_id_number' => $govtIdNumber,
                    'profile_type' => 'OSY',
                    'status' => 'Active', // Profile itself is active
                    'registration_status' => 'Submitted',
                    'verification_status' => 'Pending', // Awaits SK Chairman approval
                    'consent_accepted' => $consentAccepted,
                    'created_by' => $userId
                ];

                $profileResult = $osyProfile->create($profileData, $profileImageUploadFile, $idUploadFile, $certificationUploadFile);

                if (!$profileResult['success']) {
                    throw new Exception($profileResult['message']);
                }

                $profileId = $profileResult['id'];

                // 3. Log the signup action
                $auditLog->logAction(
                    $userId,
                    'youth',
                    'Youth self-registered with full profile for approval',
                    'OSYProfile',
                    $profileId,
                    json_encode(['barangay' => $barangay, 'id_type' => $govtIdType])
                );

                $database->commit();

                unset($_SESSION['youth_signup_verification']);

                // 4. Send notification to the active SK Chairman of this barangay
                $skChairman = $database->fetchOne(
                    "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND status = 'Active' LIMIT 1",
                    [$barangay],
                    "s"
                );
                if ($skChairman) {
                    $notifObj = new Notification($database);
                    $notifObj->sendToUser(
                        $skChairman['id'],
                        'New Youth Registration awaiting review',
                        "A new youth member ($firstName $lastName) has self-registered in barangay $barangay and is awaiting verification.",
                        'System',
                        $userId
                    );
                }

                // Success message with next steps
                $message = 'Sign up successful! Your registration has been submitted for approval. Your SK Chairman will review your information and documents. Please check back for updates.';
                $messageType = 'success';

                // Clear form
                $username = $email = $password = $confirmPassword = $firstName = $middleName = $lastName = $suffix = '';
                $gender = $dateOfBirth = $purok = $phone = $educationLevel = $civilStatus = $occupation = '';
                $province = Location::DEFAULT_PROVINCE;
                $municipality = Location::DEFAULT_MUNICIPALITY;
                $barangay = '';
                $primarySkill = $certifications = $interests = $reasonNotInSchool = $engagementStatus = $age = '';
                $govtIdType = $govtIdNumber = '';
                $consentAccepted = $dataPrivacyAccepted = 0;
            } catch (Exception $e) {
                $database->rollback();
                $errors[] = $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Youth Sign Up - Youth Profiling System</title>
    <script src="<?php echo (isset($basePath) ? $basePath : ''); ?>/assets/js/tailwind.js"></script>
    <link href="<?php echo (isset($basePath) ? $basePath : ''); ?>/assets/css/design-system.css" rel="stylesheet">
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" />
    <style>
        * {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
    </style>
</head>

<body class="bg-gradient-to-br from-blue-50 via-slate-50 to-purple-50">
    <div class="min-h-screen flex flex-col">
        <!-- Header -->
        <div class="bg-white shadow-sm border-b border-slate-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <img src="../assets/images/logo.svg" alt="Panaon KK logo" class="h-10 w-10 rounded-lg object-contain">
                            <h1 class="text-2xl font-bold text-blue-900">Youth Profiling System</h1>
                        </div>
                        <p class="text-sm text-slate-600">Community Youth Registration & Matching</p>
                    </div>
                    <a href="login.php" class="text-blue-700 hover:text-blue-900 font-semibold flex items-center gap-2">
                        <span class="material-symbols-outlined">login</span>
                        Back to Login
                    </a>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex-1 flex items-center justify-center px-4 py-12">
            <div class="w-full max-w-4xl">
                <!-- Card -->
                <div class="bg-white rounded-3xl shadow-lg border border-slate-200 overflow-hidden">
                    <!-- Card Header -->
                    <div class="bg-gradient-to-r from-blue-900 to-blue-700 px-8 py-8 text-white">
                        <h2 class="text-3xl font-bold">Youth Sign Up</h2>
                        <p class="text-blue-100 mt-2">Create your account and complete your profile to access
                            opportunities and training programs</p>
                    </div>

                    <!-- Card Body -->
                    <div class="px-8 py-8">
                        <!-- Messages -->
                        <?php if ($message): ?>
                            <div
                                class="mb-6 p-4 <?php echo $messageType === 'error' ? 'bg-red-50 border border-red-200' : 'bg-green-50 border border-green-200'; ?> rounded-xl">
                                <p
                                    class="<?php echo $messageType === 'error' ? 'text-red-800' : 'text-green-800'; ?> flex items-center gap-2">
                                    <span
                                        class="material-symbols-outlined text-base"><?php echo $messageType === 'error' ? 'error' : 'check_circle'; ?></span>
                                    <?php echo htmlspecialchars($message); ?>
                                </p>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($errors)): ?>
                            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-xl">
                                <ul class="space-y-2">
                                    <?php foreach ($errors as $error): ?>
                                        <li class="text-red-800 flex items-start gap-2">
                                            <span class="material-symbols-outlined text-base flex-shrink-0 mt-0.5">error</span>
                                            <span><?php echo htmlspecialchars($error); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <!-- Form -->
                        <form method="POST" enctype="multipart/form-data" class="space-y-6">
                            <input type="hidden" name="signup" value="1">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
                            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

                            <!-- STEP 1: Account Credentials -->
                            <div>
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">account_circle</span>
                                    Account Credentials
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Username <span class="text-red-600" aria-hidden="true">*</span></label>
                                        <input type="text" name="username"
                                            value="<?php echo htmlspecialchars($username); ?>" required
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Enter username (4+ characters)">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Email
                                            Address <span class="text-red-600" aria-hidden="true">*</span></label>
                                        <input id="signup-email" type="email" name="email" value="<?php echo htmlspecialchars($email); ?>"
                                            required
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Enter email address">
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            <button type="button" data-send-signup-code="email" class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-50">Send email code</button>
                                            <input id="signup-email-code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-label="Email verification code" class="min-w-0 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="6-digit code">
                                            <button type="button" data-verify-signup-code="email" class="rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-600">Verify email</button>
                                        </div>
                                        <p id="signup-email-status" class="mt-1 text-xs <?php echo $user->isYouthSignupContactVerified('email', $email) ? 'text-green-700' : 'text-slate-500'; ?>" role="status" aria-live="polite">
                                            <?php echo $user->isYouthSignupContactVerified('email', $email) ? 'Email verified.' : 'Verify this email before submitting registration.'; ?>
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Password <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <div class="relative">
                                                <input type="password" name="password" required
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="12+ characters">
                                                <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                                            </div>
                                            <p class="text-xs text-slate-500 mt-1">Required: at least 12 characters, with uppercase and lowercase letters, a number, and a symbol.</p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Confirm Password <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <div class="relative">
                                                <input type="password" name="confirm_password" required
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="Confirm password">
                                                <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- STEP 2: Personal Information -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">person</span>
                                    Personal Information
                                </h3>
                                <div class="space-y-4">
                                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">First Name
                                                <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <input type="text" name="first_name"
                                                value="<?php echo htmlspecialchars($firstName); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Middle
                                                Name</label>
                                            <input type="text" name="middle_name"
                                                value="<?php echo htmlspecialchars($middleName); ?>"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Last Name
                                                <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <input type="text" name="last_name"
                                                value="<?php echo htmlspecialchars($lastName); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Suffix</label>
                                            <select name="suffix"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">None</option>
                                                <?php foreach (Location::suffixes() as $suffixOption): ?>
                                                    <option value="<?php echo htmlspecialchars($suffixOption); ?>" <?php echo $suffix === $suffixOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($suffixOption); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-3 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Gender
                                                <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <select name="gender" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Select gender</option>
                                                <option value="Male"
                                                    <?php echo $gender === 'Male' ? 'selected' : ''; ?>>Male</option>
                                                <option value="Female"
                                                    <?php echo $gender === 'Female' ? 'selected' : ''; ?>>Female
                                                </option>
                                                <option value="Other"
                                                    <?php echo $gender === 'Other' ? 'selected' : ''; ?>>Other</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Date of Birth
                                                <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <input type="date" name="date_of_birth"
                                                value="<?php echo htmlspecialchars($dateOfBirth); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                onchange="updateAge()">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Age <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <input type="number" name="age"
                                                value="<?php echo htmlspecialchars($age); ?>" readonly
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Civil Status
                                                <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <select name="civil_status" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Select status</option>
                                                <option value="Single"
                                                    <?php echo $civilStatus === 'Single' ? 'selected' : ''; ?>>Single
                                                </option>
                                                <option value="Married"
                                                    <?php echo $civilStatus === 'Married' ? 'selected' : ''; ?>>Married
                                                </option>
                                                <option value="Widowed"
                                                    <?php echo $civilStatus === 'Widowed' ? 'selected' : ''; ?>>Widowed
                                                </option>
                                                <option value="Solo Parent"
                                                    <?php echo $civilStatus === 'Solo Parent' ? 'selected' : ''; ?>>Solo
                                                    Parent</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Educational
                                                Attainment <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <?php $educationLevels = $ref->getByCategory('education_level'); ?>
                                            <select name="education_level" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Select attainment</option>
                                                <?php foreach ($educationLevels as $educationOption): ?>
                                                    <option value="<?php echo htmlspecialchars($educationOption); ?>" <?php echo $educationLevel === $educationOption ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($educationOption); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Phone Number
                                                <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <input id="signup-phone" type="tel" name="phone"
                                                value="<?php echo htmlspecialchars($phone); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="09XXXXXXXXX">
                                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                                <button type="button" data-send-signup-code="phone" class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-50">Send SMS code</button>
                                                <input id="signup-phone-code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-label="Mobile verification code" class="min-w-0 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="6-digit code">
                                                <button type="button" data-verify-signup-code="phone" class="rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-600">Verify mobile</button>
                                            </div>
                                            <p id="signup-phone-status" class="mt-1 text-xs <?php echo $user->isYouthSignupContactVerified('phone', $phone) ? 'text-green-700' : 'text-slate-500'; ?>" role="status" aria-live="polite">
                                                <?php echo $user->isYouthSignupContactVerified('phone', $phone) ? 'Mobile number verified.' : 'Verify this mobile number before submitting registration.'; ?>
                                            </p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Occupation</label>
                                            <input type="text" name="occupation"
                                                value="<?php echo htmlspecialchars($occupation); ?>"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="e.g., Farmer, Student, Vendor">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">location_on</span>
                                    Address
                                </h3>
                                <?php
                                $barangays = $ref->getByCategory('barangay');
                                $selectedProvince = $province;
                                $selectedMunicipality = $municipality;
                                $selectedBarangay = $barangay;
                                $selectedPurok = $purok;
                                $inputClass = 'w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
                                $labelClass = 'block text-sm font-semibold text-slate-700 mb-2';
                                $purokRequired = true;
                                require __DIR__ . '/../includes/location-fields.php';
                                ?>
                            </div>

                            <!-- STEP 3: Skills & Interests -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">star</span>
                                    Certifications & Interests (Optional)
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Primary
                                            Skill</label>
                                        <input type="text" name="primary_skill"
                                            value="<?php echo htmlspecialchars($primarySkill); ?>"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="e.g., Electrical, Carpentry, Welding">
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label
                                                class="block text-sm font-semibold text-slate-700 mb-2">Certifications
                                                (if any)</label>
                                            <textarea name="certifications" rows="2"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="e.g., TESDA NC II, Food Safety, Computer Programming"><?php echo htmlspecialchars($certifications); ?></textarea>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-semibold text-slate-700 mb-2">Interests</label>
                                            <textarea name="interests" rows="2"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="What are you interested in?"><?php echo htmlspecialchars($interests); ?></textarea>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Certification
                                            Document</label>
                                        <input type="file" name="certification_file"
                                            accept="image/jpeg,image/png,image/gif,application/pdf"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <p class="text-xs text-slate-500 mt-1">Upload your certification file if
                                            available. Accepted: JPG, PNG, GIF, PDF (maximum 5 MB).</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Reason Not in
                                            School (if applicable)</label>
                                        <textarea name="reason_not_in_school" rows="2"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Tell us why you're not currently in school"><?php echo htmlspecialchars($reasonNotInSchool); ?></textarea>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Current
                                            Status/Engagement</label>
                                        <select name="engagement_status"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="">Select status</option>
                                            <option value="Unemployed"
                                                <?php echo $engagementStatus === 'Unemployed' ? 'selected' : ''; ?>>
                                                Unemployed</option>
                                            <option value="Self-Employed"
                                                <?php echo $engagementStatus === 'Self-Employed' ? 'selected' : ''; ?>>
                                                Self-Employed</option>
                                            <option value="Part-Time Work"
                                                <?php echo $engagementStatus === 'Part-Time Work' ? 'selected' : ''; ?>>
                                                Part-Time Work</option>
                                            <option value="Full-Time Work"
                                                <?php echo $engagementStatus === 'Full-Time Work' ? 'selected' : ''; ?>>
                                                Full-Time Work</option>
                                            <option value="In Training"
                                                <?php echo $engagementStatus === 'In Training' ? 'selected' : ''; ?>>In
                                                Training</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- STEP 4: Document Verification -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">id_card</span>
                                    Document Verification <span class="text-red-600" aria-hidden="true">*</span>
                                </h3>
                                <p class="text-sm text-slate-600 mb-4">Upload at least one document for identity
                                    verification. You can upload a government ID or certificate of residency.</p>

                                <div class="space-y-4">
                                    <!-- Government ID Section -->
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <h4 class="font-semibold text-slate-900 mb-3 flex items-center gap-2">
                                            <input type="radio" name="id_choice" value="govt_id" id="id_choice_govt"
                                                checked>
                                            <label for="id_choice_govt" class="cursor-pointer">Government ID</label>
                                        </h4>

                                        <div class="space-y-3 ml-6">
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID
                                                    Type</label>
                                                <select name="govt_id_type" id="govt_id_type"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                    <option value="">Select ID type</option>
                                                    <option value="National ID"
                                                        <?php echo $govtIdType === 'National ID' ? 'selected' : ''; ?>>
                                                        National ID (PhilID)</option>
                                                    <option value="Passport"
                                                        <?php echo $govtIdType === 'Passport' ? 'selected' : ''; ?>>
                                                        Passport</option>
                                                    <option value="Driver's License"
                                                        <?php echo $govtIdType === 'Driver\'s License' ? 'selected' : ''; ?>>
                                                        Driver's License</option>
                                                    <option value="Voter ID"
                                                        <?php echo $govtIdType === 'Voter ID' ? 'selected' : ''; ?>>
                                                        Voter ID</option>
                                                    <option value="PRC License"
                                                        <?php echo $govtIdType === 'PRC License' ? 'selected' : ''; ?>>
                                                        PRC License</option>
                                                    <option value="Senior Citizen ID"
                                                        <?php echo $govtIdType === 'Senior Citizen ID' ? 'selected' : ''; ?>>
                                                        Senior Citizen ID</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID
                                                    Number</label>
                                                <input type="text" name="govt_id_number" id="govt_id_number" maxlength="20"
                                                    value="<?php echo htmlspecialchars($govtIdNumber); ?>"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="Enter your government ID number">
                                                <p id="govt_id_number_limit" class="mt-1 text-xs text-slate-500">Select an ID type to see its character limit.</p>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID
                                                    Image/Photo</label>
                                                <input type="file" name="govt_id_image"
                                                    accept="image/jpeg,image/png,image/gif"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <p class="text-xs text-slate-500 mt-1">Accepted: JPEG, PNG, GIF (Max
                                                    5 MB)</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- OR Divider -->
                                    <div class="flex items-center gap-2 my-4">
                                        <div class="flex-1 border-t border-slate-300"></div>
                                        <span class="text-xs font-semibold text-slate-500">OR</span>
                                        <div class="flex-1 border-t border-slate-300"></div>
                                    </div>

                                    <!-- Profile Image (Certificate of Residency) Section -->
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <h4 class="font-semibold text-slate-900 mb-3 flex items-center gap-2">
                                            <input type="radio" name="id_choice" value="cert_residency"
                                                id="id_choice_cert">
                                            <label for="id_choice_cert" class="cursor-pointer">Certificate of Residency
                                                / Profile Photo</label>
                                        </h4>

                                        <div class="space-y-3 ml-6">
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">Upload
                                                    Document or Photo</label>
                                                <input type="file" name="profile_image"
                                                    accept="image/jpeg,image/png,image/gif"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <p class="text-xs text-slate-500 mt-1">Clear photo of Certificate of
                                                    Residency or recent portrait photo. Maximum file size: 5 MB.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- STEP 5: Data Privacy & Terms -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">shield</span>
                                    Data Privacy & Terms
                                </h3>

                                <!-- Data Privacy Notice -->
                                <div
                                    class="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-2xl max-h-48 overflow-y-auto">
                                    <h4 class="font-bold text-blue-900 mb-2">📋 Data Privacy Notice (RA 10173 - Data
                                        Privacy Act of 2012)</h4>
                                    <div class="text-xs text-slate-700 space-y-2">
                                        <p><strong>Collection and Use:</strong> Your personal information including
                                            name, contact details, educational background, skills, and identifying
                                            documents are collected to register you in the Youth Profiling System for
                                            employment and training opportunity matching.</p>

                                        <p><strong>Legal Basis:</strong> This collection is authorized under the Data
                                            Privacy Act of 2012 (RA 10173) and processed for legitimate purposes of
                                            youth development and employment facilitation.</p>

                                        <p><strong>Data Protection:</strong> All personal data is stored securely on
                                            protected servers with restricted access. We implement industry-standard
                                            encryption and access controls to prevent unauthorized access, alteration,
                                            or disclosure.</p>

                                        <p><strong>Data Sharing:</strong> Your information will be shared with:
                                        <ul class="list-disc ml-4 mt-1">
                                            <li>SK Chairman/Barangay Officials for verification and approval</li>
                                            <li>Employers, Training Providers, and LYDO Staff for opportunity matching
                                                (with your consent)</li>
                                            <li>Government agencies as required by law</li>
                                        </ul>
                                        </p>

                                        <p><strong>Data Retention:</strong> Your data will be retained for as long as
                                            you remain an active user of the system, plus 3 years after account closure,
                                            unless legally required to retain longer.</p>

                                        <p><strong>Your Rights:</strong> You have the right to:
                                        <ul class="list-disc ml-4 mt-1">
                                            <li>Access your personal data</li>
                                            <li>Correct inaccurate information</li>
                                            <li>Request deletion (subject to legal requirements)</li>
                                            <li>Object to processing</li>
                                            <li>Lodge complaints with the National Privacy Commission (NPC)</li>
                                        </ul>
                                        </p>

                                        <p><strong>Contact:</strong> For privacy concerns, contact your SK Chairman,
                                            LYDO, or submit complaints to the National Privacy Commission
                                            (www.privacy.gov.ph).</p>
                                    </div>
                                </div>

                                <!-- Checkboxes -->
                                <div class="space-y-3 mb-4">
                                    <label
                                        class="flex items-start gap-3 cursor-pointer p-3 border border-slate-200 rounded-2xl hover:bg-slate-50 transition">
                                        <input type="checkbox" name="data_privacy_accepted"
                                            <?php echo $dataPrivacyAccepted ? 'checked' : ''; ?>
                                            required
                                            class="mt-1 w-5 h-5 rounded border-slate-300 focus:ring-2 focus:ring-blue-500 flex-shrink-0">
                                        <span class="text-sm text-slate-700">
                                            <strong>I acknowledge and consent <span class="text-red-600" aria-hidden="true">*</span></strong> to the collection, processing,
                                            and sharing of my personal data as described in the Data Privacy Notice
                                            above. I understand that my data will be used for youth profiling,
                                            opportunity matching, and employment services in accordance with RA 10173.
                                        </span>
                                    </label>

                                    <label
                                        class="flex items-start gap-3 cursor-pointer p-3 border border-slate-200 rounded-2xl hover:bg-slate-50 transition">
                                        <input type="checkbox" name="consent_accepted"
                                            <?php echo $consentAccepted ? 'checked' : ''; ?>
                                            required
                                            class="mt-1 w-5 h-5 rounded border-slate-300 focus:ring-2 focus:ring-blue-500 flex-shrink-0">
                                        <span class="text-sm text-slate-700">
                                            <strong>I understand and accept <span class="text-red-600" aria-hidden="true">*</span></strong> the terms and conditions of the
                                            Youth Profiling System. I confirm that the information I provided is
                                            accurate and complete. I will not be able to access the system until my SK
                                            Chairman verifies and approves my registration.
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <!-- Action Buttons -->
                            <div class="border-t border-slate-200 pt-6 flex gap-4">
                                <button type="submit"
                                    class="flex-1 rounded-2xl bg-blue-700 text-white px-6 py-3 text-sm font-semibold hover:bg-blue-600 transition flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined">check_circle</span>
                                    Submit Registration
                                </button>
                                <a href="login.php" data-confirm="Leave registration? Any information you entered will be lost."
                                    class="flex-1 rounded-2xl border border-slate-200 text-slate-700 px-6 py-3 text-sm font-semibold hover:bg-slate-50 transition flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined">arrow_back</span>
                                    Back to Login
                                </a>
                            </div>
                        </form>

                        <!-- Info Box -->
                        <div class="mt-8 space-y-3">
                            <div class="p-4 bg-blue-50 rounded-2xl border border-blue-200">
                                <p class="text-sm text-blue-900 flex items-start gap-2">
                                    <span class="material-symbols-outlined text-base flex-shrink-0 mt-0.5">info</span>
                                    <span><strong>Verification Process:</strong> Verify your email and mobile number
                                        beside their fields before submitting. Your SK Chairman will then review your
                                        profile and documents. Once approved, you'll receive a notification and can
                                        start accessing job opportunities and training programs.</span>
                                </p>
                            </div>
                            <div class="p-4 bg-amber-50 rounded-2xl border border-amber-200">
                                <p class="text-sm text-amber-900 flex items-start gap-2">
                                    <span class="material-symbols-outlined text-base flex-shrink-0 mt-0.5">shield</span>
                                    <span><strong>Your Privacy Matters:</strong> We are committed to protecting your
                                        personal information in compliance with Philippine Data Privacy Law (RA 10173).
                                        Your data will only be used for youth development and employment
                                        services.</span>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <p class="text-center text-sm text-slate-600 mt-6">
                    Already have an account? <a href="login.php"
                        class="text-blue-700 font-semibold hover:text-blue-900">Sign in here</a>
                </p>
            </div>
        </div>
    </div>
    <script>
        function updateAge() {
            const dobInput = document.querySelector('[name="date_of_birth"]');
            const ageInput = document.querySelector('[name="age"]');
            if (!dobInput || !ageInput) return;

            const dobValue = dobInput.value;
            if (!dobValue) {
                ageInput.value = '';
                return;
            }

            const dob = new Date(dobValue);
            const today = new Date();
            let age = today.getFullYear() - dob.getFullYear();
            const monthDiff = today.getMonth() - dob.getMonth();
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate())) {
                age--;
            }

            ageInput.value = age >= 0 ? age : '';
        }

        document.addEventListener('DOMContentLoaded', function() {
            updateAge();
            const signupForm = document.querySelector('form[enctype="multipart/form-data"]');
            const csrfToken = signupForm?.querySelector('[name="csrf_token"]')?.value || '';
            const contactInputs = {
                email: document.getElementById('signup-email'),
                phone: document.getElementById('signup-phone')
            };
            const codeInputs = {
                email: document.getElementById('signup-email-code'),
                phone: document.getElementById('signup-phone-code')
            };
            const statusLabels = {
                email: document.getElementById('signup-email-status'),
                phone: document.getElementById('signup-phone-status')
            };
            const verified = {
                email: <?php echo $user->isYouthSignupContactVerified('email', $email) ? 'true' : 'false'; ?>,
                phone: <?php echo $user->isYouthSignupContactVerified('phone', $phone) ? 'true' : 'false'; ?>
            };
            const credentialStorageKey = 'youth-signup-credentials';
            const signupHadErrors = <?php echo !empty($errors) ? 'true' : 'false'; ?>;
            if (!signupHadErrors) {
                sessionStorage.removeItem(credentialStorageKey);
            } else {
                try {
                    const savedCredentials = JSON.parse(sessionStorage.getItem(credentialStorageKey) || '{}');
                    if (savedCredentials.password) signupForm.elements.password.value = savedCredentials.password;
                    if (savedCredentials.confirm_password) signupForm.elements.confirm_password.value = savedCredentials.confirm_password;
                } finally {
                    sessionStorage.removeItem(credentialStorageKey);
                }
            }

            const showVerificationStatus = (channel, message, isVerified = false, isError = false) => {
                const status = statusLabels[channel];
                status.textContent = message;
                status.className = `mt-1 text-xs ${isError ? 'text-red-700' : (isVerified ? 'text-green-700' : 'text-slate-500')}`;
            };

            const startSignupResendCountdown = (channel, seconds = 60) => {
                const button = document.querySelector(`[data-send-signup-code="${channel}"]`);
                if (!button) return;
                button.disabled = true;
                let secondsLeft = seconds;
                button.textContent = `Resend code (${secondsLeft}s)`;
                const timer = window.setInterval(() => {
                    secondsLeft -= 1;
                    if (secondsLeft <= 0) {
                        window.clearInterval(timer);
                        button.disabled = false;
                        button.textContent = channel === 'email' ? 'Resend email code' : 'Resend SMS code';
                    } else {
                        button.textContent = `Resend code (${secondsLeft}s)`;
                    }
                }, 1000);
            };

            const requestSignupVerification = async (channel, action) => {
                const destination = contactInputs[channel].value.trim();
                if (!destination || !contactInputs[channel].checkValidity()) {
                    contactInputs[channel].reportValidity();
                    return;
                }
                const button = document.querySelector(`[data-${action === 'send' ? 'send' : 'verify'}-signup-code="${channel}"]`);
                button.disabled = true;
                const payload = new FormData();
                payload.set('csrf_token', csrfToken);
                payload.set('action', action);
                payload.set('channel', channel);
                payload.set('destination', destination);
                if (action === 'verify') {
                    payload.set('code', codeInputs[channel].value.trim());
                }

                let cooldownStarted = false;
                try {
                    const response = await fetch('../api/youth_signup_verification.php', {
                        method: 'POST',
                        body: payload,
                        credentials: 'same-origin'
                    });
                    const result = await response.json();
                    const isVerified = result.success && (action === 'verify' || result.verified);
                    showVerificationStatus(channel, result.message || 'Verification request failed.', isVerified, !result.success);
                    if (isVerified) verified[channel] = true;
                    if (action === 'send' && result.success && !result.verified) {
                        codeInputs[channel].focus();
                        startSignupResendCountdown(channel);
                        cooldownStarted = true;
                    }
                    if (action === 'verify' && result.success) {
                        codeInputs[channel].value = '';
                    }
                } catch (error) {
                    showVerificationStatus(channel, 'Unable to contact the verification service. Please try again.', false, true);
                } finally {
                    if (!cooldownStarted) button.disabled = false;
                }
            };

            Object.entries(contactInputs).forEach(([channel, input]) => {
                input.addEventListener('input', () => {
                    if (verified[channel]) {
                        verified[channel] = false;
                        showVerificationStatus(channel, `Verify this ${channel === 'phone' ? 'mobile number' : 'email'} before submitting registration.`);
                    }
                });
            });
            document.querySelectorAll('[data-send-signup-code]').forEach(button => {
                button.addEventListener('click', () => requestSignupVerification(button.dataset.sendSignupCode, 'send'));
            });
            document.querySelectorAll('[data-verify-signup-code]').forEach(button => {
                button.addEventListener('click', () => requestSignupVerification(button.dataset.verifySignupCode, 'verify'));
            });
            signupForm?.addEventListener('submit', event => {
                const unverifiedChannel = Object.keys(verified).find(channel => !verified[channel]);
                if (unverifiedChannel) {
                    event.preventDefault();
                    showVerificationStatus(
                        unverifiedChannel,
                        `Verify your ${unverifiedChannel === 'phone' ? 'mobile number' : 'email address'} before submitting registration.`,
                        false,
                        true
                    );
                    contactInputs[unverifiedChannel].scrollIntoView({ behavior: 'smooth', block: 'center' });
                    contactInputs[unverifiedChannel].focus({ preventScroll: true });
                    return;
                }
                sessionStorage.setItem(credentialStorageKey, JSON.stringify({
                    password: signupForm.elements.password.value,
                    confirm_password: signupForm.elements.confirm_password.value
                }));
            });

            const govtIdTypeInput = document.getElementById('govt_id_type');
            const govtIdNumberInput = document.getElementById('govt_id_number');
            const govtIdNumberLimit = document.getElementById('govt_id_number_limit');
            const govtIdLimits = {
                'National ID': 16,
                'Passport': 9,
                "Driver's License": 15,
                'Voter ID': 20,
                'PRC License': 20,
                'Senior Citizen ID': 20
            };
            const updateGovtIdLimit = () => {
                const limit = govtIdLimits[govtIdTypeInput.value] || 20;
                govtIdNumberInput.maxLength = limit;
                govtIdNumberLimit.textContent = govtIdTypeInput.value
                    ? `Maximum ${limit} characters for ${govtIdTypeInput.value}.`
                    : 'Select an ID type to see its character limit.';
            };
            govtIdTypeInput.addEventListener('change', updateGovtIdLimit);
            updateGovtIdLimit();
            const dobInput = document.querySelector('[name="date_of_birth"]');
            if (dobInput) {
                dobInput.addEventListener('change', updateAge);
            }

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
        });
    </script>
    <div id="signupConfirmModal" class="fixed inset-0 z-[9999] hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="signupConfirmTitle" aria-describedby="signupConfirmMessage">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
            <h2 id="signupConfirmTitle" class="text-lg font-bold text-slate-900">Leave registration?</h2>
            <p id="signupConfirmMessage" class="mt-3 text-sm text-slate-600"></p>
            <div class="mt-6 flex gap-3">
                <button type="button" id="signupConfirmCancel" class="flex-1 rounded-lg bg-slate-100 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-200">Stay here</button>
                <button type="button" id="signupConfirmOk" class="flex-1 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700">Leave</button>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('signupConfirmModal');
            let pendingLink = null;
            document.addEventListener('click', (event) => {
                const link = event.target.closest('a[data-confirm]');
                if (!link) return;
                event.preventDefault();
                pendingLink = link;
                document.getElementById('signupConfirmMessage').textContent = link.dataset.confirm;
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.getElementById('signupConfirmCancel').focus();
            });
            const close = () => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                pendingLink = null;
            };
            document.getElementById('signupConfirmCancel').addEventListener('click', close);
            document.getElementById('signupConfirmOk').addEventListener('click', () => {
                const link = pendingLink;
                close();
                if (link) window.location.assign(link.href);
            });
            modal.addEventListener('click', (event) => {
                if (event.target === modal) close();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !modal.classList.contains('hidden')) close();
            });
        });
    </script>
</body>

</html>