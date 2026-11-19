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
$fieldErrors = [];
$isAjaxRequest = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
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
        $fieldErrors['_form'][] = end($errors);
    } else {
        // Step 1: Account & Identity Validation
        if (empty($username)) {
            $errors[] = 'Username is required.';
            $fieldErrors['username'][] = end($errors);
        } elseif (strlen($username) < 4) {
            $errors[] = 'Username must be at least 4 characters.';
            $fieldErrors['username'][] = end($errors);
        }

        if (empty($email)) {
            $errors[] = 'Email is required.';
            $fieldErrors['email'][] = end($errors);
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format.';
            $fieldErrors['email'][] = end($errors);
        }

        if (empty($password)) {
            $errors[] = 'Password is required.';
            $fieldErrors['password'][] = end($errors);
        } elseif (strlen($password) < 12) {
            $errors[] = 'Password must be at least 12 characters long.';
            $fieldErrors['password'][] = end($errors);
        } else {
            $passwordRules = [
                [preg_match('/[A-Z]/', $password) && preg_match('/[a-z]/', $password), 'Password must include both uppercase and lowercase letters.'],
                [preg_match('/\d/', $password), 'Password must include at least one number.'],
                [preg_match('/[^a-zA-Z0-9]/', $password), 'Password must include at least one symbol.'],
            ];
            foreach ($passwordRules as [$passes, $passwordError]) {
                if (!$passes) {
                    $errors[] = $passwordError;
                    $fieldErrors['password'][] = end($errors);
                }
            }
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
            $fieldErrors['confirm_password'][] = end($errors);
        }

        if (empty($firstName)) {
            $errors[] = 'First name is required.';
            $fieldErrors['first_name'][] = end($errors);
        }

        if (empty($lastName)) {
            $errors[] = 'Last name is required.';
            $fieldErrors['last_name'][] = end($errors);
        }

        if (empty($gender)) {
            $errors[] = 'Sex is required.';
            $fieldErrors['gender'][] = end($errors);
        } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            $errors[] = 'Please choose a valid sex.';
            $fieldErrors['gender'][] = end($errors);
        }

        if (empty($dateOfBirth)) {
            $errors[] = 'Date of birth is required.';
            $fieldErrors['date_of_birth'][] = end($errors);
        } else {
            $dobObject = DateTime::createFromFormat('!Y-m-d', $dateOfBirth);
            $dobErrors = DateTime::getLastErrors();
            if ($dobObject && ($dobErrors === false || ($dobErrors['warning_count'] === 0 && $dobErrors['error_count'] === 0))) {
                if ($dobObject > new DateTime('today')) {
                    $errors[] = 'Date of birth cannot be in the future.';
                    $fieldErrors['date_of_birth'][] = end($errors);
                } else {
                    $age = $dobObject->diff(new DateTime('now'))->y;
                }
            } else {
                $errors[] = 'Enter a valid date of birth.';
                $fieldErrors['date_of_birth'][] = end($errors);
            }
        }

        if ($suffix !== '' && !Location::isValidSuffix($suffix)) {
            $errors[] = 'Please choose a valid name suffix or leave it blank.';
            $fieldErrors['suffix'][] = end($errors);
        }

        if (!Location::isValidProvince($province)) {
            $errors[] = 'Province is required.';
            $fieldErrors['province'][] = end($errors);
        }

        if (!Location::isValidMunicipality($province, $municipality)) {
            $errors[] = 'Municipality is required.';
            $fieldErrors['municipality'][] = end($errors);
        }

        if (empty($purok)) {
            $errors[] = 'Purok is required.';
            $fieldErrors['purok'][] = end($errors);
        }

        if (empty($barangay)) {
            $errors[] = 'Barangay is required. Please select your barangay.';
            $fieldErrors['barangay'][] = end($errors);
        } elseif (!in_array($barangay, $ref->getByCategory('barangay'), true)) {
            $errors[] = 'Please choose a valid barangay.';
            $fieldErrors['barangay'][] = end($errors);
        }

        if (empty($phone)) {
            $errors[] = 'Phone number is required.';
            $fieldErrors['phone'][] = end($errors);
        } else {
            $phoneDigits = preg_replace('/\D+/', '', $phone);
            if ($phoneDigits === null || strlen($phoneDigits) < 10 || strlen($phoneDigits) > 13) {
                $errors[] = 'Enter a valid phone number with 10 to 13 digits.';
                $fieldErrors['phone'][] = end($errors);
            }
        }

        // Step 2: Profile Information Validation
        if (empty($educationLevel)) {
            $errors[] = 'Educational attainment is required.';
            $fieldErrors['education_level'][] = end($errors);
        } elseif (!in_array($educationLevel, $ref->getByCategory('education_level'), true)) {
            $errors[] = 'Please choose a valid educational attainment.';
            $fieldErrors['education_level'][] = end($errors);
        }

        if (empty($civilStatus)) {
            $errors[] = 'Civil status is required.';
            $fieldErrors['civil_status'][] = end($errors);
        } elseif (!in_array($civilStatus, ['Single', 'Married', 'Widowed', 'Solo Parent'], true)) {
            $errors[] = 'Please choose a valid civil status.';
            $fieldErrors['civil_status'][] = end($errors);
        }

        // Step 3: Document Upload Validation
        $idUploadFile = null;
        $profileImageUploadFile = null;
        $certificationUploadFile = null;
        $certificateUploadFile = null;

        $hasUpload = static function (array $file): bool {
            $names = $file['name'] ?? '';
            if (is_array($names)) {
                foreach ($names as $name) {
                    if (is_string($name) && $name !== '') {
                        return true;
                    }
                }
                return false;
            }
            return is_string($names) && $names !== '';
        };
        $hasGovtIdUpload = $hasUpload($_FILES['govt_id_image'] ?? []);
        $hasProfileImageUpload = $hasUpload($_FILES['profile_image'] ?? []);
        $hasCertificationUpload = $hasUpload($_FILES['certification_file'] ?? []);
        $hasCertificateUpload = $hasUpload($_FILES['certificate_document'] ?? []);
        $idChoice = (string) ($_POST['id_choice'] ?? '');
        $hasValidGovtIdUpload = isset($_FILES['govt_id_image']['error'])
            && $_FILES['govt_id_image']['error'] === UPLOAD_ERR_OK;
        $hasValidCertificateUpload = isset($_FILES['certificate_document']['error'])
            && $_FILES['certificate_document']['error'] === UPLOAD_ERR_OK;

        if ($hasGovtIdUpload) {
            if ($_FILES['govt_id_image']['error'] === UPLOAD_ERR_OK) {
                $idUploadFile = $_FILES['govt_id_image'];
                if (empty($govtIdType) || !in_array($govtIdType, ['National ID', 'Passport', "Driver's License", 'Voter ID', 'PRC License', 'Senior Citizen ID'], true)) {
                    $errors[] = 'Choose a valid government ID type when uploading an ID.';
                    $fieldErrors['govt_id_type'][] = end($errors);
                }
                if (empty($govtIdNumber)) {
                    $errors[] = 'Government ID number is required when uploading ID.';
                    $fieldErrors['govt_id_number'][] = end($errors);
                }
            } elseif ($_FILES['govt_id_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Error uploading government ID image.';
                $fieldErrors['govt_id_image'][] = end($errors);
            }
        }

        if ($hasProfileImageUpload) {
            if ($_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                $profileImageUploadFile = $_FILES['profile_image'];
            } elseif ($_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Error uploading profile image.';
                $fieldErrors['profile_image'][] = end($errors);
            }
        }

        if ($hasCertificationUpload) {
            $certificationErrors = $_FILES['certification_file']['error'] ?? UPLOAD_ERR_NO_FILE;
            if (is_array($certificationErrors) || $certificationErrors === UPLOAD_ERR_OK) {
                $certificationUploadFile = $_FILES['certification_file'];
            } elseif ($certificationErrors !== UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Error uploading certification document.';
                $fieldErrors['certification_file[]'][] = end($errors);
            }
        }

        if ($hasCertificateUpload) {
            if ($_FILES['certificate_document']['error'] === UPLOAD_ERR_OK) {
                $certificateUploadFile = $_FILES['certificate_document'];
            } elseif ($_FILES['certificate_document']['error'] !== UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Error uploading certificate document.';
                $fieldErrors['certificate_document'][] = end($errors);
            }
        }

        if (!in_array($idChoice, ['govt_id', 'cert_residency'], true)) {
            $errors[] = 'Choose Government ID or Certificate of Residency / Indigency as your verification document.';
            $fieldErrors['id_choice'][] = end($errors);
        } elseif ($idChoice === 'govt_id' && !$hasValidGovtIdUpload) {
            $errors[] = 'Upload the government ID selected for verification.';
            $fieldErrors['_documents'][] = end($errors);
        } elseif ($idChoice === 'cert_residency' && !$hasValidCertificateUpload) {
            $errors[] = 'Upload the Certificate of Residency / Indigency selected for verification.';
            $fieldErrors['_documents'][] = end($errors);
        }

        // Consent Validation
        if (!$consentAccepted) {
            $errors[] = 'You must accept the terms and conditions.';
            $fieldErrors['consent_accepted'][] = end($errors);
        }

        if (!$dataPrivacyAccepted) {
            $errors[] = 'You must accept the data privacy notice.';
            $fieldErrors['data_privacy_accepted'][] = end($errors);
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
                    "UPDATE users SET barangay = ?, phone = ? WHERE id = ?",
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

                $profileResult = $osyProfile->create(
                    $profileData,
                    $profileImageUploadFile,
                    $idUploadFile,
                    $certificationUploadFile,
                    $certificateUploadFile
                );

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

                try {
                    $skChairman = $database->fetchOne(
                        "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND status = 'Active' LIMIT 1",
                        [$barangay],
                        's'
                    );
                    if ($skChairman) {
                        $notificationResult = (new Notification($database))->sendToUser(
                            (int) $skChairman['id'],
                            'New Youth Registration awaiting review',
                            "A new youth member ($firstName $lastName) has self-registered in barangay $barangay and is awaiting verification.",
                            'System',
                            $userId
                        );
                        if (empty($notificationResult['success'])) {
                            error_log('Unable to notify the SK Chairman of a new youth registration: ' . ($notificationResult['message'] ?? 'Unknown notification error.'));
                        }
                    }
                } catch (Throwable $e) {
                    error_log('Unable to notify the SK Chairman of a new youth registration: ' . $e->getMessage());
                }

                /*
                 * TEMPORARILY DISABLED: youth signup does not require email/mobile OTP.
                 *
                 * To restore signup verification, replace this redirect block with:
                 *
                 * $verificationResult = $user->beginSignupVerification($userId, $email, $phone);
                 * if (!$verificationResult['success']) {
                 *     $errors[] = $verificationResult['message'];
                 *     $fieldErrors['_form'][] = end($errors);
                 * } else {
                 *     if ($isAjaxRequest) {
                 *         header('Content-Type: application/json; charset=utf-8');
                 *         echo json_encode(['success' => true, 'redirect' => 'verify-signup.php']);
                 *         exit;
                 *     }
                 *     header('Location: verify-signup.php');
                 *     exit;
                 * }
                 */
                if ($isAjaxRequest) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['success' => true, 'redirect' => 'youth-login.php?registered=1']);
                    exit;
                }
                header('Location: youth-login.php?registered=1');
                exit;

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
                $errorMessage = $e->getMessage();
                $errors[] = $errorMessage;
                $lowerError = strtolower($errorMessage);
                $errorField = strpos($lowerError, 'username') !== false
                    ? 'username'
                    : (strpos($lowerError, 'email') !== false
                        ? 'email'
                        : (strpos($lowerError, 'password') !== false
                            ? 'password'
                            : (strpos($lowerError, 'file') !== false || strpos($lowerError, 'upload') !== false || strpos($lowerError, 'image') !== false
                                ? '_documents'
                                : '_form')));
                $fieldErrors[$errorField][] = $errorMessage;
            }
        }
    }
}

if (!empty($errors)) {
    $errors = array_values(array_unique($errors));
    foreach ($fieldErrors as $fieldName => $messages) {
        $fieldErrors[$fieldName] = array_values(array_unique($messages));
    }
}

if ($isAjaxRequest && !empty($errors)) {
    http_response_code(422);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'errors' => $errors,
        'fieldErrors' => $fieldErrors,
        'formNonce' => getFormNonce(),
    ]);
    exit;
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
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body class="bg-gradient-to-br from-blue-50 via-slate-50 to-purple-50">
    <div class="min-h-screen flex flex-col">
        <!-- Header -->
        <div class="bg-white shadow-sm border-b border-slate-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <img src="../assets/images/logo.svg" alt="Panaon KK logo" class="h-12 w-12 object-contain">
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
                            <p class="text-sm text-slate-600"><span class="font-bold text-red-600" aria-hidden="true">*</span> Required information</p>
                            <div id="signup-validation-summary" class="hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" aria-live="assertive"></div>

                            <!-- STEP 1: Account Credentials -->
                            <div>
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">account_circle</span>
                                    Account Credentials
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Username</label>
                                        <input type="text" name="username"
                                            value="<?php echo htmlspecialchars($username); ?>" required
                                            minlength="4"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Enter username (4+ characters)">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Email
                                            Address</label>
                                        <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>"
                                            required
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Enter email address">
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Password</label>
                                            <div class="relative">
                                                <input type="password" name="password" required
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    minlength="12" autocomplete="new-password"
                                                    placeholder="Create a strong password">
                                                <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                                            </div>
                                            <p class="text-xs text-slate-500">At least 12 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Confirm Password</label>
                                            <div class="relative">
                                                <input type="password" name="confirm_password" required
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    minlength="12" autocomplete="new-password"
                                                    placeholder="Re-enter your password">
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
                                                *</label>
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
                                                *</label>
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
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Sex
                                                *</label>
                                            <select name="gender" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Select sex</option>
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
                                                *</label>
                                            <input type="date" name="date_of_birth"
                                                value="<?php echo htmlspecialchars($dateOfBirth); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                max="<?php echo htmlspecialchars(date('Y-m-d')); ?>"
                                                onchange="updateAge()">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Age <span class="font-bold text-red-600" aria-hidden="true">*</span></label>
                                            <input type="number" name="age"
                                                value="<?php echo htmlspecialchars($age); ?>" readonly
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm bg-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Civil Status
                                                *</label>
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
                                                Attainment *</label>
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
                                                *</label>
                                            <input type="tel" name="phone"
                                                value="<?php echo htmlspecialchars($phone); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="09XXXXXXXXX">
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
                                        <input type="file" name="certification_file[]"
                                            accept="image/jpeg,image/png,image/gif,application/pdf"
                                            multiple
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <p class="text-xs text-slate-500 mt-1">Upload your certification file if
                                            available. You may select multiple files. Accepted: JPG, PNG, GIF, PDF (max 5MB each).</p>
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
                                    verification. Choose either a government ID or a Certificate of Residency / Indigency.
                                    Certification documents are optional and do not replace identity verification.</p>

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
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID Type
                                                    <span class="text-xs font-normal text-slate-500">(if uploading a government ID)</span></label>
                                                <select name="govt_id_type"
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
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID Number
                                                    <span class="text-xs font-normal text-slate-500">(if uploading a government ID)</span></label>
                                                <input type="text" name="govt_id_number"
                                                    value="<?php echo htmlspecialchars($govtIdNumber); ?>"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="Enter your government ID number">
                                            </div>
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID
                                                    Image/Photo</label>
                                                <input type="file" name="govt_id_image"
                                                    accept="image/jpeg,image/png,image/gif"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <p class="text-xs text-slate-500 mt-1">Accepted: JPEG, PNG, GIF (Max
                                                    5MB)</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- OR Divider -->
                                    <div class="flex items-center gap-2 my-4">
                                        <div class="flex-1 border-t border-slate-300"></div>
                                        <span class="text-xs font-semibold text-slate-500">OR</span>
                                        <div class="flex-1 border-t border-slate-300"></div>
                                    </div>

                                    <!-- Certificate document section -->
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <h4 class="font-semibold text-slate-900 mb-3 flex items-center gap-2">
                                            <input type="radio" name="id_choice" value="cert_residency"
                                                id="id_choice_cert">
                                            <label for="id_choice_cert" class="cursor-pointer">Certificate of Residency
                                                / Indigency <span class="font-bold text-red-600" aria-hidden="true">*</span></label>
                                        </h4>

                                        <div class="space-y-3 ml-6">
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">Upload Certificate</label>
                                                <input type="file" name="certificate_document"
                                                    id="certificateDocumentInput"
                                                    accept="image/jpeg,image/png,image/gif,application/pdf"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <p class="text-xs text-slate-500 mt-1">Accepted: JPEG, PNG, GIF, or PDF (max 5MB).</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Profile Photo (Optional)</label>
                                        <input type="file" name="profile_image"
                                            accept="image/jpeg,image/png,image/gif"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <p class="text-xs text-slate-500 mt-1">Accepted: JPEG, PNG, or GIF (max 5MB). This is separate from verification documents.</p>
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
                                            <strong>I acknowledge and consent</strong> to the collection, processing,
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
                                            <strong>I understand and accept</strong> the terms and conditions of the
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
                                <a href="login.php"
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
                                    <span><strong>Verification Process:</strong> Your SK Chairman will review your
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
            if (signupForm) {
                signupForm.noValidate = true;
                signupForm.querySelectorAll('input[required], select[required], textarea[required]').forEach((field) => {
                    let label = field.id ? signupForm.querySelector(`label[for="${field.id}"]`) : null;
                    if (!label) label = field.closest('label');
                    if (!label) {
                        let parent = field.parentElement;
                        while (parent && parent !== signupForm && !label) {
                            const previous = parent.previousElementSibling;
                            if (previous && previous.tagName === 'LABEL') label = previous;
                            parent = parent.parentElement;
                        }
                    }
                    if (!label || label.querySelector('.required-indicator, span[aria-hidden="true"]')) return;

                    const textNodes = document.createTreeWalker(label, NodeFilter.SHOW_TEXT);
                    let textNode;
                    while ((textNode = textNodes.nextNode())) {
                        textNode.nodeValue = textNode.nodeValue.replace(/\s*\*\s*$/, '');
                    }
                    const indicator = document.createElement('span');
                    indicator.className = 'required-indicator ml-1 font-bold text-red-600';
                    indicator.setAttribute('aria-hidden', 'true');
                    indicator.textContent = '*';
                    label.appendChild(indicator);
                });

                const summary = document.getElementById('signup-validation-summary');
                const submitButton = signupForm.querySelector('button[type="submit"]');
                let activeErrors = new Map();

                function renderSummary() {
                    if (!summary) return;
                    const messages = Array.from(activeErrors.values()).flat();
                    summary.replaceChildren();
                    summary.classList.toggle('hidden', messages.length === 0);
                    if (!messages.length) return;

                    const heading = document.createElement('p');
                    heading.className = 'mb-2 font-semibold';
                    heading.textContent = 'Please correct the following before submitting:';
                    const list = document.createElement('ul');
                    list.className = 'list-disc space-y-1 pl-5';
                    messages.forEach((message) => {
                        const item = document.createElement('li');
                        item.textContent = message;
                        list.appendChild(item);
                    });
                    summary.append(heading, list);
                }

                function removeFieldError(field) {
                    field.classList.remove('border-red-500', 'ring-1', 'ring-red-500');
                    field.removeAttribute('aria-invalid');
                    const errorId = field.dataset.errorId;
                    if (errorId) {
                        const fieldError = document.getElementById(errorId);
                        if (fieldError) fieldError.remove();
                        delete field.dataset.errorId;
                    }
                    const describedBy = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
                    const remaining = describedBy.filter((id) => id !== errorId);
                    if (remaining.length) field.setAttribute('aria-describedby', remaining.join(' '));
                    else field.removeAttribute('aria-describedby');
                }

                function addFieldError(fieldName, message) {
                    const field = fieldName === '_documents'
                        ? signupForm.elements.namedItem('govt_id_image')
                        : Array.from(signupForm.elements).find((element) => element.name === fieldName);
                    if (!field) {
                        activeErrors.set('_form', [...(activeErrors.get('_form') || []), message]);
                        renderSummary();
                        return;
                    }

                    const selectedIdChoice = signupForm.querySelector('input[name="id_choice"]:checked');
                    const selectedDocumentInput = selectedIdChoice && selectedIdChoice.value === 'cert_residency'
                        ? signupForm.elements.namedItem('certificate_document')
                        : signupForm.elements.namedItem('govt_id_image');
                    const targetFields = fieldName === '_documents'
                        ? [selectedIdChoice, selectedDocumentInput].filter(Boolean)
                        : [field];
                    const messages = activeErrors.get(fieldName) || [];
                    if (!messages.includes(message)) messages.push(message);
                    activeErrors.set(fieldName, messages);

                    targetFields.forEach((targetField) => {
                        targetField.classList.add('border-red-500', 'ring-1', 'ring-red-500');
                        targetField.setAttribute('aria-invalid', 'true');
                    });
                    const errorTarget = fieldName === '_documents' ? selectedIdChoice || targetFields[0] : field;
                    if (errorTarget) {
                        const errorId = `signup-error-${fieldName.replace(/[^a-z0-9_-]/gi, '-')}`;
                        let errorElement = document.getElementById(errorId);
                        if (!errorElement) {
                            errorElement = document.createElement('p');
                            errorElement.id = errorId;
                            errorElement.dataset.fieldError = 'true';
                            errorElement.className = 'mt-1 text-sm text-red-700';
                            const insertionPoint = errorTarget.closest('.relative') || errorTarget.closest('label') || errorTarget;
                            insertionPoint.insertAdjacentElement('afterend', errorElement);
                        }
                        errorElement.textContent = activeErrors.get(fieldName).join(' ');
                        targetFields.forEach((targetField) => {
                            targetField.dataset.errorId = errorId;
                            const describedBy = (targetField.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
                            if (!describedBy.includes(errorId)) {
                                describedBy.push(errorId);
                                targetField.setAttribute('aria-describedby', describedBy.join(' '));
                            }
                        });
                    }
                    renderSummary();
                }

                function clearErrors() {
                    signupForm.querySelectorAll('[aria-invalid="true"]').forEach(removeFieldError);
                    activeErrors.clear();
                    renderSummary();
                }

                function validateForm() {
                    clearErrors();
                    let valid = true;
                    const addIssue = (fieldName, message) => {
                        addFieldError(fieldName, message);
                        valid = false;
                    };

                    signupForm.querySelectorAll('input[required], select[required], textarea[required]').forEach((field) => {
                        if (!field.validity.valid) {
                            addIssue(field.name, field.validationMessage || 'This field is required.');
                        }
                    });

                    const username = signupForm.elements.username.value.trim();
                    if (username && username.length < 4) {
                        addIssue('username', 'Username must be at least 4 characters.');
                    }
                    const dateOfBirth = signupForm.elements.date_of_birth.value;
                    const today = new Date();
                    const localToday = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
                    if (dateOfBirth && dateOfBirth > localToday) {
                        addIssue('date_of_birth', 'Date of birth cannot be in the future.');
                    }
                    const phoneDigits = signupForm.elements.phone.value.replace(/\D/g, '');
                    if (signupForm.elements.phone.value && (phoneDigits.length < 10 || phoneDigits.length > 13)) {
                        addIssue('phone', 'Enter a valid phone number with 10 to 13 digits.');
                    }
                    const password = signupForm.elements.password.value;
                    const passwordRules = [
                        [password.length >= 12, 'Password must be at least 12 characters long.'],
                        [/[A-Z]/.test(password) && /[a-z]/.test(password), 'Password must include both uppercase and lowercase letters.'],
                        [/\d/.test(password), 'Password must include at least one number.'],
                        [/[^a-zA-Z0-9]/.test(password), 'Password must include at least one symbol.']
                    ];
                    if (password) {
                        passwordRules.forEach(([passes, message]) => {
                            if (!passes) addIssue('password', message);
                        });
                        const personalDetails = [
                            username,
                            signupForm.elements.email.value.split('@')[0],
                            signupForm.elements.first_name.value,
                            signupForm.elements.last_name.value
                        ].filter((value) => value && value.trim().length >= 3);
                        if (personalDetails.some((value) => password.toLowerCase().includes(value.trim().toLowerCase()))) {
                            addIssue('password', 'Password must not contain your personal account details.');
                        }
                    }
                    if (password !== signupForm.elements.confirm_password.value) {
                        addIssue('confirm_password', 'Passwords do not match.');
                    }

                    const selectedIdChoice = signupForm.querySelector('input[name="id_choice"]:checked');
                    const selectedChoice = selectedIdChoice ? selectedIdChoice.value : '';
                    const govtIdInput = signupForm.elements.namedItem('govt_id_image');
                    const certificateInput = signupForm.elements.namedItem('certificate_document');
                    const hasSelectedVerificationDocument = selectedChoice === 'govt_id'
                        ? govtIdInput && govtIdInput.files && govtIdInput.files.length > 0
                        : selectedChoice === 'cert_residency'
                            ? certificateInput && certificateInput.files && certificateInput.files.length > 0
                            : false;
                    if (!hasSelectedVerificationDocument) {
                        addIssue('_documents', selectedChoice === 'cert_residency'
                            ? 'Upload the Certificate of Residency / Indigency selected for verification.'
                            : 'Upload the government ID selected for verification.');
                    }
                    if (govtIdInput && govtIdInput.files && govtIdInput.files.length > 0) {
                        if (!signupForm.elements.govt_id_type.value) {
                            addIssue('govt_id_type', 'Government ID type is required when uploading an ID.');
                        }
                        if (!signupForm.elements.govt_id_number.value.trim()) {
                            addIssue('govt_id_number', 'Government ID number is required when uploading an ID.');
                        }
                    }
                    return valid;
                }

                function clearEditedFieldError(field) {
                    if (!field.name) return;
                    if (field.name === 'id_choice') {
                        signupForm.querySelectorAll('input[name="id_choice"]').forEach(removeFieldError);
                        ['govt_id_image', 'certificate_document'].forEach((name) => {
                            const relatedField = signupForm.elements.namedItem(name);
                            if (relatedField) removeFieldError(relatedField);
                        });
                        activeErrors.delete('id_choice');
                        activeErrors.delete('_documents');
                        renderSummary();
                        return;
                    }
                    if (['govt_id_image', 'certificate_document', 'profile_image', 'certification_file[]'].includes(field.name)) {
                        ['govt_id_image', 'certificate_document', 'profile_image', 'certification_file[]'].forEach((name) => {
                            const relatedField = signupForm.elements.namedItem(name);
                            if (relatedField) removeFieldError(relatedField);
                            activeErrors.delete(name);
                        });
                        activeErrors.delete('_documents');
                    }
                    removeFieldError(field);
                    activeErrors.delete(field.name);
                    renderSummary();
                }

                signupForm.addEventListener('input', (event) => clearEditedFieldError(event.target));
                signupForm.addEventListener('change', (event) => clearEditedFieldError(event.target));

                signupForm.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    if (!validateForm()) {
                        const firstInvalid = signupForm.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) {
                            firstInvalid.focus({ preventScroll: true });
                            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return;
                    }

                    if (submitButton) {
                        submitButton.disabled = true;
                        submitButton.classList.add('opacity-60', 'cursor-wait');
                    }
                    try {
                        const response = await fetch(signupForm.action || window.location.href, {
                            method: 'POST',
                            body: new FormData(signupForm),
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                        });
                        const result = await response.json();
                        if (result.formNonce) signupForm.elements.form_nonce.value = result.formNonce;
                        if (result.success && result.redirect) {
                            window.location.assign(result.redirect);
                            return;
                        }
                        if (result.fieldErrors) {
                            Object.entries(result.fieldErrors).forEach(([fieldName, messages]) => {
                                messages.forEach((message) => addFieldError(fieldName, message));
                            });
                        } else {
                            addFieldError('_form', 'We could not submit your registration. Please try again.');
                        }
                        const firstInvalid = signupForm.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) {
                            firstInvalid.focus({ preventScroll: true });
                            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        } else if (summary) {
                            summary.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    } catch (error) {
                        addFieldError('_form', 'Unable to submit your registration right now. Check your connection and try again.');
                    } finally {
                        if (submitButton) {
                            submitButton.disabled = false;
                            submitButton.classList.remove('opacity-60', 'cursor-wait');
                        }
                    }
                });
            }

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
</body>

</html>