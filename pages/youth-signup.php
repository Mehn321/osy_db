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

$isAjaxRequest = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
    || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
$isAjaxPost = $isAjaxRequest && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
$ajaxResponseSent = false;

$sendAjaxJson = static function (array $payload, int $statusCode = 200) use (&$ajaxResponseSent): void {
    $ajaxResponseSent = true;
    while (ob_get_level() > 0) {
        $buffered = trim((string) ob_get_clean());
        if ($buffered !== '') {
            error_log('youth-signup.php suppressed unexpected output before JSON: ' . substr($buffered, 0, 500));
        }
    }
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload);
    exit;
};

if ($isAjaxPost) {
    if (ob_get_level() === 0) {
        ob_start();
    }
    register_shutdown_function(static function () use (&$ajaxResponseSent): void {
        if ($ajaxResponseSent) {
            return;
        }
        $lastError = error_get_last();
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
        if ($lastError && in_array($lastError['type'] ?? 0, $fatalTypes, true)) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            $msg = 'Server error during registration: ' . ($lastError['message'] ?? 'Fatal error');
            echo json_encode([
                'success' => false,
                'errors' => [$msg],
                'fieldErrors' => ['_form' => [$msg]],
            ]);
        }
    });
}

// A youth who is completing contact verification may return to edit the submitted signup.
if (isset($_SESSION['user_id']) && empty($_SESSION['contact_verification_required'])) {
    $dashboardUrl = (rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') === '/' ? '' : rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\')) . '/dashboard.php';
    if ($isAjaxRequest) {
        $sendAjaxJson(['success' => true, 'redirect' => $dashboardUrl]);
    }
    header('Location: ' . $dashboardUrl);
    exit;
}

$user = new User($database);
$osyProfile = new OSYProfile($database);
$auditLog = new AuditLog($database);
$ref = new Reference($database);

$pendingSignup = $_SESSION['pending_signup_verification'] ?? [];
if (
    empty($pendingSignup['user_id'])
    && !empty($_SESSION['contact_verification_required'])
    && !empty($_SESSION['user_id'])
) {
    $pendingSignup = [
        'user_id' => (int) $_SESSION['user_id'],
        'created_at' => time(),
        'resend_available_at' => ['email' => 0, 'phone' => 0],
    ];
    $_SESSION['pending_signup_verification'] = $pendingSignup;
}
$pendingSignupUserId = (int) ($pendingSignup['user_id'] ?? 0);
$editPendingSignupRequested = isset($_GET['edit']) && $_GET['edit'] === '1'
    || !empty($_POST['edit_pending_signup']);
$isEditingPendingSignup = $editPendingSignupRequested && $pendingSignupUserId > 0;
$pendingSignupAccount = null;
$pendingSignupProfile = null;
if ($isEditingPendingSignup) {
    if ($user->isLoggedIn() && (int) $_SESSION['user_id'] !== $pendingSignupUserId) {
        header('Location: youth-login.php');
        exit;
    }

    $pendingSignupAccount = $database->fetchOne(
        "SELECT id, username, email, first_name, last_name, fullname, role, phone, status FROM users WHERE id = ? LIMIT 1",
        [$pendingSignupUserId],
        'i'
    );
    $pendingSignupProfile = $osyProfile->getByUserId($pendingSignupUserId);
    if (!$pendingSignupAccount || ($pendingSignupAccount['role'] ?? '') !== User::ROLE_YOUTH || !$pendingSignupProfile) {
        header('Location: youth-login.php');
        exit;
    }
}
$hasExistingGovtId = $isEditingPendingSignup && !empty($pendingSignupProfile['govt_id_image']);
$hasExistingCertificate = $isEditingPendingSignup && !empty($pendingSignupProfile['certificate_document_path']);

$message = '';
$messageType = 'success';
$errors = [];
$fieldErrors = [];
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
$region = Location::DEFAULT_REGION;
$province = Location::DEFAULT_PROVINCE;
$municipality = Location::DEFAULT_MUNICIPALITY;
$barangay = '';
$purok = '';
$phone = '';
$age = '';

// KK Survey Variables (Annex 3)
$civilStatus = '';
$youthAgeGroup = '';
$educationLevel = '';
$course = '';
$experienceYears = '';
$youthClassification = '';
$specificNeeds = [];
$workStatus = '';
$isSkVoter = '';
$isNationalVoter = '';
$attendedKkAssembly = '';
$kkAssemblyAttendanceCount = '';
$kkAssemblyAbsenceReason = '';
$votedLastSkElection = '';

// Optional Livelihood & Skills
$occupation = '';
$primarySkill = '';
$skills = '';
$certifications = '';
$interests = '';
$reasonNotInSchool = '';
$engagementStatus = '';

// Document & Verification
$govtIdType = '';
$govtIdNumber = '';
$govtIdImage = '';
$profileImage = '';
$dataPrivacyAccepted = 0;
$consentAccepted = 0;
$minorConsentAccepted = 0;
$idChoice = '';

if ($isEditingPendingSignup) {
    $account = $pendingSignupAccount;
    $profile = $pendingSignupProfile;
    $username = (string) ($account['username'] ?? '');
    $email = (string) ($account['email'] ?? '');
    $firstName = (string) ($profile['first_name'] ?? $account['first_name'] ?? '');
    $middleName = (string) ($profile['middle_name'] ?? '');
    $lastName = (string) ($profile['last_name'] ?? $account['last_name'] ?? '');
    $suffix = (string) ($profile['suffix'] ?? '');
    $gender = (string) ($profile['gender'] ?? '');
    $dateOfBirth = (string) ($profile['date_of_birth'] ?? '');
    $region = (string) ($profile['region'] ?? Location::DEFAULT_REGION);
    $province = (string) ($profile['province'] ?? '');
    $municipality = (string) ($profile['municipality'] ?? '');
    $barangay = (string) ($profile['barangay'] ?? '');
    $purok = (string) ($profile['purok'] ?? '');
    $phone = (string) ($account['phone'] ?? '');
    $age = (string) ($profile['age'] ?? '');
    $civilStatus = (string) ($profile['civil_status'] ?? '');
    $youthAgeGroup = (string) ($profile['youth_age_group'] ?? '');
    $educationLevel = (string) ($profile['education_level'] ?? '');
    $course = (string) ($profile['course'] ?? '');
    $experienceYears = (string) ($profile['experience_years'] ?? '');
    $youthClassification = (string) ($profile['youth_classification'] ?? '');
    $specificNeeds = array_values(array_filter(array_map('trim', explode(',', (string) ($profile['specific_needs'] ?? '')))));
    $workStatus = (string) ($profile['work_status'] ?? '');
    $isSkVoter = (string) ($profile['is_sk_voter'] ?? '');
    $isNationalVoter = (string) ($profile['is_national_voter'] ?? '');
    $attendedKkAssembly = (string) ($profile['attended_kk_assembly'] ?? '');
    $kkAssemblyAttendanceCount = (string) ($profile['kk_assembly_attendance_count'] ?? '');
    $kkAssemblyAbsenceReason = (string) ($profile['kk_assembly_absence_reason'] ?? '');
    $votedLastSkElection = (string) ($profile['voted_last_sk_election'] ?? '');
    $occupation = (string) ($profile['occupation'] ?? '');
    $primarySkill = (string) ($profile['primary_skill'] ?? '');
    $skills = (string) ($profile['skills'] ?? '');
    $certifications = (string) ($profile['certificates'] ?? '');
    $interests = (string) ($profile['interests'] ?? '');
    $reasonNotInSchool = (string) ($profile['reason_for_not_in_school'] ?? '');
    $engagementStatus = (string) ($profile['engagement_status'] ?? '');
    $govtIdType = (string) ($profile['govt_id_type'] ?? '');
    $govtIdNumber = (string) ($profile['govt_id_number'] ?? '');
    $govtIdImage = (string) ($profile['govt_id_image'] ?? '');
    $profileImage = (string) ($profile['image_path'] ?? '');
    $dataPrivacyAccepted = (int) ($profile['data_privacy_accepted'] ?? 0);
    $consentAccepted = (int) ($profile['consent_accepted'] ?? 0);
    $minorConsentAccepted = (int) ($profile['minor_consent_accepted'] ?? 0);
    $idChoice = $govtIdImage !== '' ? 'govt_id' : (!empty($profile['certificate_document_path']) ? 'cert_residency' : '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $sizeError = 'The uploaded files exceed the maximum allowed size. Please upload smaller files and try again.';
    if ($isAjaxRequest) {
        $sendAjaxJson([
            'success' => false,
            'errors' => [$sizeError],
            'fieldErrors' => ['_documents' => [$sizeError]],
            'formNonce' => getFormNonce(),
        ], 413);
    }
    $errors[] = $sizeError;
    $fieldErrors['_documents'][] = $sizeError;
}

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
    $region = trim($_POST['region'] ?? Location::DEFAULT_REGION);
    $province = trim($_POST['province'] ?? '');
    $municipality = trim($_POST['municipality'] ?? '');
    $barangay = trim($_POST['barangay'] ?? '');
    $purok = trim($_POST['purok'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $age = trim($_POST['age'] ?? '');

    // KK Demographics
    $civilStatus = $_POST['civil_status'] ?? '';
    $youthAgeGroup = trim($_POST['youth_age_group'] ?? '');
    $educationLevel = trim($_POST['education_level'] ?? '');
    $course = trim($_POST['course'] ?? '');
    $experienceYears = trim((string) ($_POST['experience_years'] ?? ''));
    $normalizedExperienceYears = ltrim($experienceYears, '0');
    $normalizedExperienceYears = $normalizedExperienceYears !== '' ? $normalizedExperienceYears : '0';
    $youthClassification = trim($_POST['youth_classification'] ?? '');
    $specificNeeds = isset($_POST['specific_needs']) && is_array($_POST['specific_needs']) ? array_values(array_filter($_POST['specific_needs'])) : [];
    $workStatus = trim($_POST['work_status'] ?? '');
    $isSkVoter = trim($_POST['is_sk_voter'] ?? '');
    $isNationalVoter = trim($_POST['is_national_voter'] ?? '');
    $attendedKkAssembly = trim($_POST['attended_kk_assembly'] ?? '');
    $kkAssemblyAttendanceCount = trim($_POST['kk_assembly_attendance_count'] ?? '');
    $kkAssemblyAbsenceReason = trim($_POST['kk_assembly_absence_reason'] ?? '');
    $votedLastSkElection = trim($_POST['voted_last_sk_election'] ?? '');

    // Optional Livelihood & Skills
    $occupation = trim($_POST['occupation'] ?? '');
    $primarySkill = trim($_POST['primary_skill'] ?? '');
    $skills = trim($_POST['skills'] ?? '');
    $certifications = trim($_POST['certifications'] ?? '');
    $interests = trim($_POST['interests'] ?? '');
    $reasonNotInSchool = trim($_POST['reason_not_in_school'] ?? '');
    $engagementStatus = trim($_POST['engagement_status'] ?? '');

    // Documents & Verification
    $govtIdType = $_POST['govt_id_type'] ?? '';
    $govtIdNumber = trim($_POST['govt_id_number'] ?? '');
    $dataPrivacyAccepted = isset($_POST['data_privacy_accepted']) ? 1 : 0;
    $consentAccepted = isset($_POST['consent_accepted']) ? 1 : 0;
    $minorConsentAccepted = isset($_POST['minor_consent_accepted']) ? 1 : 0;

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

        if (!$isEditingPendingSignup || $password !== '' || $confirmPassword !== '') {
            if (empty($password)) {
                $errors[] = 'Password is required.';
                $fieldErrors['password'][] = end($errors);
            } elseif (strlen($password) < 8) {
                $errors[] = 'Password must be at least 8 characters long.';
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
        } elseif (!in_array($gender, Location::genders(), true)) {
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
                    $age = $dobObject->diff(new DateTime('today'))->y;
                    if (!Location::isEligibleYouthAge((int) $age)) {
                        $errors[] = 'Youth registration is only open to ages ' . Location::MIN_YOUTH_AGE . ' to ' . Location::MAX_YOUTH_AGE . '.';
                        $fieldErrors['date_of_birth'][] = end($errors);
                        $fieldErrors['age'][] = end($errors);
                    }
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

        if ($phone === '') {
            $errors[] = 'Mobile number is required.';
            $fieldErrors['phone'][] = end($errors);
        } else {
            $phoneDigits = preg_replace('/\D+/', '', $phone);
            if ($phoneDigits === null || strlen($phoneDigits) !== 11) {
                $errors[] = 'Enter a valid 11-digit phone number.';
                $fieldErrors['phone'][] = end($errors);
            }
        }

        // Step 2: Demographic Characteristics Validation (Annex 3)
        $validCivilStatuses = Location::civilStatuses();
        if (empty($civilStatus)) {
            $errors[] = 'Civil status is required.';
            $fieldErrors['civil_status'][] = end($errors);
        } elseif (!in_array($civilStatus, $validCivilStatuses, true)) {
            $errors[] = 'Please choose a valid civil status.';
            $fieldErrors['civil_status'][] = end($errors);
        }

        if (empty($educationLevel)) {
            $errors[] = 'Educational attainment is required.';
            $fieldErrors['education_level'][] = end($errors);
        } elseif (!in_array($educationLevel, $ref->getEducationLevels(), true)) {
            $errors[] = 'Please choose a valid educational attainment.';
            $fieldErrors['education_level'][] = end($errors);
        }

        if ($course !== '' && mb_strlen($course) > 255) {
            $errors[] = 'Course or field of study must be 255 characters or fewer.';
            $fieldErrors['course'][] = end($errors);
        }
        if (
            $experienceYears !== ''
            && (
                preg_match('/^\d+$/D', $experienceYears) !== 1
                || filter_var($normalizedExperienceYears, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false
            )
        ) {
            $errors[] = 'Years of experience must be a whole number between 0 and 2,147,483,647.';
            $fieldErrors['experience_years'][] = end($errors);
        }

        $validClassifications = Location::youthClassifications();
        if (empty($youthClassification)) {
            $errors[] = 'Youth classification is required.';
            $fieldErrors['youth_classification'][] = end($errors);
        } elseif (!in_array($youthClassification, $validClassifications, true)) {
            $errors[] = 'Please choose a valid youth classification.';
            $fieldErrors['youth_classification'][] = end($errors);
        }

        $validSpecificNeeds = Location::specificNeedsOptions();
        if ($youthClassification === 'Youth w/ Specific needs' && empty($specificNeeds)) {
            $errors[] = 'Please select at least one specific need category (Person w/ Disability, Children in Conflict w/ Law, or Indigenous People).';
            $fieldErrors['specific_needs'][] = end($errors);
        }

        $validWorkStatuses = Location::workStatuses();
        if (empty($workStatus)) {
            $errors[] = 'Work status is required.';
            $fieldErrors['work_status'][] = end($errors);
        } elseif (!in_array($workStatus, $validWorkStatuses, true)) {
            $errors[] = 'Please choose a valid work status.';
            $fieldErrors['work_status'][] = end($errors);
        }

        if (empty($isSkVoter) || !in_array($isSkVoter, ['Yes', 'No'], true)) {
            $errors[] = 'Please indicate whether you are a registered SK voter.';
            $fieldErrors['is_sk_voter'][] = end($errors);
        }

        if (empty($isNationalVoter) || !in_array($isNationalVoter, ['Yes', 'No'], true)) {
            $errors[] = 'Please indicate whether you are a registered National voter.';
            $fieldErrors['is_national_voter'][] = end($errors);
        }

        if (empty($votedLastSkElection) || !in_array($votedLastSkElection, ['Yes', 'No'], true)) {
            $errors[] = 'Please indicate whether you voted in the last SK election.';
            $fieldErrors['voted_last_sk_election'][] = end($errors);
        }

        if (empty($attendedKkAssembly) || !in_array($attendedKkAssembly, ['Yes', 'No'], true)) {
            $errors[] = 'Please indicate whether you have attended a KK Assembly.';
            $fieldErrors['attended_kk_assembly'][] = end($errors);
        } elseif ($attendedKkAssembly === 'Yes') {
            if (empty($kkAssemblyAttendanceCount) || !in_array($kkAssemblyAttendanceCount, Location::kkAttendanceCounts(), true)) {
                $errors[] = 'Please indicate how many times you attended a KK Assembly.';
                $fieldErrors['kk_assembly_attendance_count'][] = end($errors);
            }
        } elseif ($attendedKkAssembly === 'No') {
            if (empty($kkAssemblyAbsenceReason) || !in_array($kkAssemblyAbsenceReason, Location::kkAbsenceReasons(), true)) {
                $errors[] = 'Please indicate the reason why you have not attended a KK Assembly.';
                $fieldErrors['kk_assembly_absence_reason'][] = end($errors);
            }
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
        $idChoice = (string) ($_POST['id_choice'] ?? $idChoice);
        $hasValidGovtIdUpload = isset($_FILES['govt_id_image']['error'])
            && $_FILES['govt_id_image']['error'] === UPLOAD_ERR_OK;
        $hasValidCertificateUpload = isset($_FILES['certificate_document']['error'])
            && $_FILES['certificate_document']['error'] === UPLOAD_ERR_OK;
        if ($idChoice === 'govt_id' && $hasGovtIdUpload) {
            if ($_FILES['govt_id_image']['error'] === UPLOAD_ERR_OK) {
                $idUploadFile = $_FILES['govt_id_image'];
                $allowedGovtIdTypes = $ref->getGovtIdTypes();
                if (empty($govtIdType) || !in_array($govtIdType, $allowedGovtIdTypes, true)) {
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

        if ($idChoice === 'cert_residency' && $hasCertificateUpload) {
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
        } elseif ($idChoice === 'govt_id' && !$hasValidGovtIdUpload && !$hasExistingGovtId) {
            $errors[] = 'Upload the government ID selected for verification.';
            $fieldErrors['_documents'][] = end($errors);
        } elseif ($idChoice === 'cert_residency' && !$hasValidCertificateUpload && !$hasExistingCertificate) {
            $errors[] = 'Upload the Certificate of Residency / Indigency selected for verification.';
            $fieldErrors['_documents'][] = end($errors);
        }

        // Consent Validation
        if (!$dataPrivacyAccepted) {
            $errors[] = 'You must acknowledge the data privacy notice.';
            $fieldErrors['data_privacy_accepted'][] = end($errors);
        }

        if (!$consentAccepted) {
            $errors[] = 'You must accept the terms and conditions.';
            $fieldErrors['consent_accepted'][] = end($errors);
        }

        if (($age !== '' && is_numeric($age) && (int) $age < 18) && !$minorConsentAccepted) {
            $errors[] = 'A parent or guardian must acknowledge registration for applicants under 18.';
            $fieldErrors['minor_consent_accepted'][] = end($errors);
        }

        // If no validation errors, proceed with registration
        if (empty($errors)) {
            try {
                if ($isEditingPendingSignup) {
                    $computedAgeInt = ($age !== '' && is_numeric($age)) ? (int) $age : null;
                    $computedYouthAgeGroup = Location::ageGroupFromAge($computedAgeInt) ?? ($youthAgeGroup !== '' ? $youthAgeGroup : null);
                    $profileData = [
                        'username' => $username,
                        'first_name' => $firstName,
                        'middle_name' => $middleName,
                        'last_name' => $lastName,
                        'suffix' => $suffix !== '' ? $suffix : null,
                        'email' => $email,
                        'phone' => $phone !== '' ? $phone : null,
                        'age' => $computedAgeInt,
                        'gender' => $gender,
                        'date_of_birth' => $dateOfBirth,
                        'education_level' => $educationLevel,
                        'course' => $course !== '' ? $course : null,
                        'experience_years' => $experienceYears !== '' ? (int) $normalizedExperienceYears : null,
                        'civil_status' => $civilStatus,
                        'region' => $region,
                        'province' => $province,
                        'municipality' => $municipality,
                        'barangay' => $barangay,
                        'purok' => $purok,
                        'youth_age_group' => $computedYouthAgeGroup,
                        'youth_classification' => $youthClassification,
                        'specific_needs' => !empty($specificNeeds) ? implode(', ', $specificNeeds) : null,
                        'work_status' => $workStatus,
                        'is_sk_voter' => $isSkVoter,
                        'is_national_voter' => $isNationalVoter,
                        'attended_kk_assembly' => $attendedKkAssembly,
                        'kk_assembly_attendance_count' => ($attendedKkAssembly === 'Yes') ? $kkAssemblyAttendanceCount : null,
                        'kk_assembly_absence_reason' => ($attendedKkAssembly === 'No') ? $kkAssemblyAbsenceReason : null,
                        'voted_last_sk_election' => $votedLastSkElection,
                        'primary_skill' => $primarySkill,
                        'skills' => $skills !== '' ? $skills : null,
                        'certificates' => $certifications !== '' ? $certifications : null,
                        'interests' => $interests,
                        'reason_for_not_in_school' => $reasonNotInSchool,
                        'engagement_status' => $engagementStatus !== '' ? $engagementStatus : null,
                        'occupation' => $occupation !== '' ? $occupation : null,
                        'profile_type' => ($youthClassification === 'Out of School Youth') ? 'OSY' : 'Regular',
                        'registration_status' => 'Submitted',
                        'data_privacy_accepted' => $dataPrivacyAccepted,
                        'consent_accepted' => $consentAccepted,
                        'minor_consent_accepted' => $minorConsentAccepted,
                    ];
                    if ($idChoice === 'govt_id') {
                        $profileData['govt_id_type'] = $govtIdType;
                        $profileData['govt_id_number'] = $govtIdNumber;
                    }

                    $oldEmail = strtolower(trim((string) ($pendingSignupAccount['email'] ?? '')));
                    $newEmail = strtolower(trim($email));
                    $normalizePhone = static function (string $value): string {
                        $digits = preg_replace('/\D+/', '', $value) ?? '';
                        if ($digits === '') {
                            return '';
                        }
                        if (str_starts_with($digits, '0')) {
                            return '63' . substr($digits, 1);
                        }
                        return str_starts_with($digits, '63') ? $digits : '63' . $digits;
                    };
                    $emailChanged = $oldEmail !== $newEmail;
                    $phoneChanged = $normalizePhone((string) ($pendingSignupAccount['phone'] ?? '')) !== $normalizePhone($phone);

                    $profileResult = $osyProfile->update(
                        (int) $pendingSignupProfile['id'],
                        $profileData,
                        $profileImageUploadFile,
                        $idUploadFile,
                        $certificationUploadFile,
                        $certificateUploadFile
                    );
                    if (empty($profileResult['success'])) {
                        throw new Exception($profileResult['message'] ?? 'Unable to update the submitted signup.');
                    }

                    if ($password !== '') {
                        $passwordResult = $user->updatePasswordForSignupEdit($pendingSignupUserId, $password);
                        if (empty($passwordResult['success'])) {
                            throw new Exception($passwordResult['message'] ?? 'Unable to update the password.');
                        }
                    }

                    if ($emailChanged) {
                        $database->execute('UPDATE users SET email_verified_at = NULL WHERE id = ?', [$pendingSignupUserId], 'i');
                    }
                    if ($phoneChanged) {
                        $database->execute('UPDATE users SET phone_verified_at = NULL WHERE id = ?', [$pendingSignupUserId], 'i');
                    }
                    if ($emailChanged || $phoneChanged) {
                        foreach (['email' => $emailChanged, 'phone' => $phoneChanged] as $channel => $contactChanged) {
                            if ($contactChanged) {
                                $database->execute(
                                    "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE user_id = ? AND purpose = 'signup' AND channel = ? AND consumed_at IS NULL",
                                    [$pendingSignupUserId, $channel],
                                    'is'
                                );
                            }
                        }
                    }

                    $verificationResult = $user->beginSignupVerification($pendingSignupUserId, $email, $phone);
                    if (empty($verificationResult['success'])) {
                        $_SESSION['signup_verification_start_error'] = $verificationResult['message'];
                        if ($isAjaxRequest) {
                            $sendAjaxJson(['success' => true, 'redirect' => 'verify-signup.php']);
                        }
                        header('Location: verify-signup.php');
                        exit;
                    } elseif (!empty($verificationResult['complete'])) {
                        $verifiedUser = $database->fetchOne(
                            'SELECT id, username, email, first_name, last_name, fullname, role, status, barangay, temp_password_required FROM users WHERE id = ? LIMIT 1',
                            [$pendingSignupUserId],
                            'i'
                        );
                        if (!$verifiedUser) {
                            throw new Exception('The updated youth account could not be found.');
                        }
                        $user->forceLoginUser($verifiedUser);
                        unset($_SESSION['pending_signup_verification']);
                        session_write_close();
                        if ($isAjaxRequest) {
                            $sendAjaxJson(['success' => true, 'redirect' => 'dashboard.php']);
                        }
                        header('Location: dashboard.php');
                        exit;
                    } else {
                        if ($isAjaxRequest) {
                            $sendAjaxJson(['success' => true, 'redirect' => 'verify-signup.php']);
                        }
                        header('Location: verify-signup.php');
                        exit;
                    }
                } else {
                if (!$database->beginTransaction()) {
                    throw new Exception('Unable to start registration transaction.');
                }

                // 1. Create user account with role=youth, status=Pending
                $userResult = $user->register($username, $email, $password, $firstName, $lastName, 'youth');

                if (!$userResult['success']) {
                    throw new Exception($userResult['message']);
                }

                $userId = $userResult['user_id'];

                // 1b. Also save the barangay on the users table for SK lookup
                $database->execute(
                    "UPDATE users SET barangay = ?, phone = ? WHERE id = ?",
                    [$barangay, $phone !== '' ? $phone : null, $userId],
                    "ssi"
                );

                // 2. Create osy_profile with verification_status=Pending
                $computedAgeInt = ($age !== '' && is_numeric($age)) ? (int) $age : null;
                $computedYouthAgeGroup = Location::ageGroupFromAge($computedAgeInt) ?? ($youthAgeGroup !== '' ? $youthAgeGroup : null);
                $profileData = [
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'suffix' => $suffix !== '' ? $suffix : null,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'age' => $computedAgeInt,
                    'gender' => $gender,
                    'date_of_birth' => $dateOfBirth,
                    'education_level' => $educationLevel,
                    'course' => $course !== '' ? $course : null,
                    'experience_years' => $experienceYears !== '' ? (int) $normalizedExperienceYears : null,
                    'civil_status' => $civilStatus,
                    'region' => $region,
                    'province' => $province,
                    'municipality' => $municipality,
                    'barangay' => $barangay,
                    'purok' => $purok,
                    'youth_age_group' => $computedYouthAgeGroup,
                    'youth_classification' => $youthClassification,
                    'specific_needs' => !empty($specificNeeds) ? implode(', ', $specificNeeds) : null,
                    'work_status' => $workStatus,
                    'is_sk_voter' => $isSkVoter,
                    'is_national_voter' => $isNationalVoter,
                    'attended_kk_assembly' => $attendedKkAssembly,
                    'kk_assembly_attendance_count' => ($attendedKkAssembly === 'Yes') ? $kkAssemblyAttendanceCount : null,
                    'kk_assembly_absence_reason' => ($attendedKkAssembly === 'No') ? $kkAssemblyAbsenceReason : null,
                    'voted_last_sk_election' => $votedLastSkElection,
                    'primary_skill' => $primarySkill,
                    'skills' => $skills !== '' ? $skills : null,
                    'certificates' => $certifications !== '' ? $certifications : null,
                    'interests' => $interests,
                    'reason_for_not_in_school' => $reasonNotInSchool,
                    'engagement_status' => $engagementStatus !== '' ? $engagementStatus : null,
                    'occupation' => $occupation !== '' ? $occupation : null,
                    'profile_type' => ($youthClassification === 'Out of School Youth') ? 'OSY' : 'Regular',
                    'status' => 'Active', // Profile itself is active
                    'registration_status' => 'Submitted',
                    'verification_status' => 'Pending', // Awaits SK Chairman approval
                    'data_privacy_accepted' => $dataPrivacyAccepted,
                    'consent_accepted' => $consentAccepted,
                    'minor_consent_accepted' => $minorConsentAccepted,
                    'consent_recorded_at' => date('Y-m-d H:i:s'),
                    'created_by' => $userId
                ];
                if ($idChoice === 'govt_id') {
                    $profileData['govt_id_type'] = $govtIdType;
                    $profileData['govt_id_number'] = $govtIdNumber;
                }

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

                $verificationResult = $user->beginSignupVerification($userId, $email, $phone);
                if (!$verificationResult['success']) {
                    if ((int) ($_SESSION['pending_signup_verification']['user_id'] ?? 0) === (int) $userId) {
                        $_SESSION['signup_verification_start_error'] = $verificationResult['message'];
                        if ($isAjaxRequest) {
                            $sendAjaxJson(['success' => true, 'redirect' => 'verify-signup.php']);
                        }
                        header('Location: verify-signup.php');
                        exit;
                    }
                    $errors[] = $verificationResult['message'];
                    $fieldErrors['_form'][] = end($errors);
                } else {
                    if ($isAjaxRequest) {
                        $sendAjaxJson(['success' => true, 'redirect' => 'verify-signup.php']);
                    }
                    header('Location: verify-signup.php');
                    exit;
                }

                // Success message with next steps
                $message = 'Sign up successful! Your registration has been submitted for approval. Your SK Chairman will review your information and documents. Please check back for updates.';
                $messageType = 'success';

                // Clear form
                $username = $email = $password = $confirmPassword = $firstName = $middleName = $lastName = $suffix = '';
                $gender = $dateOfBirth = $purok = $phone = $educationLevel = $course = $experienceYears = $civilStatus = $occupation = '';
                $region = Location::DEFAULT_REGION;
                $province = Location::DEFAULT_PROVINCE;
                $municipality = Location::DEFAULT_MUNICIPALITY;
                $barangay = '';
                $primarySkill = $skills = $certifications = $interests = $reasonNotInSchool = $engagementStatus = $age = '';
                $youthAgeGroup = $youthClassification = $workStatus = '';
                $isSkVoter = $isNationalVoter = $attendedKkAssembly = $kkAssemblyAttendanceCount = $kkAssemblyAbsenceReason = $votedLastSkElection = '';
                $specificNeeds = [];
                $govtIdType = $govtIdNumber = '';
                $dataPrivacyAccepted = $consentAccepted = 0;
                $minorConsentAccepted = 0;
                }
            } catch (Throwable $e) {
                if (!$isEditingPendingSignup) {
                    $database->rollback();
                }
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
    $sendAjaxJson([
        'success' => false,
        'errors' => $errors,
        'fieldErrors' => $fieldErrors,
        'formNonce' => getFormNonce(),
    ], 422);
}

if ($isAjaxPost) {
    $fallbackError = 'Your registration request could not be processed (missing form submission data). Please refresh the page and try again.';
    $sendAjaxJson([
        'success' => false,
        'errors' => [$fallbackError],
        'fieldErrors' => ['_form' => [$fallbackError]],
        'formNonce' => getFormNonce(),
    ], 400);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Youth Sign Up - Youth Profiling System</title>
    <link rel="stylesheet" href="<?php echo (isset($basePath) ? $basePath : ''); ?>/assets/css/tailwind.min.css?v=1" />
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
                    <div class="bg-gradient-to-r from-blue-900 via-indigo-900 to-blue-800 px-6 sm:px-8 py-8 text-white">
                        <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 text-blue-200 text-xs font-semibold uppercase tracking-wider mb-2">
                            <span class="material-symbols-outlined text-sm">person_add</span>
                            Youth account registration
                        </div>
                        <h2 class="text-2xl sm:text-3xl font-bold">Create your youth account</h2>
                        <p class="text-blue-100 text-sm mt-1">Set up your account and youth profile to access local opportunities, training, and support.</p>
                    </div>

                    <!-- Card Body -->
                    <div class="px-6 sm:px-8 py-8">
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
                            <?php if ($isEditingPendingSignup): ?><input type="hidden" name="edit_pending_signup" value="1"><?php endif; ?>
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
                            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

                            <div class="p-4 bg-blue-50/70 border border-blue-200 rounded-2xl text-sm text-slate-700 flex items-start gap-3">
                                <span class="material-symbols-outlined text-blue-700" aria-hidden="true">info</span>
                                <p><?php echo $isEditingPendingSignup
                                        ? 'Review and correct your submitted signup information. Your existing password and uploaded documents will be kept unless you replace a document.'
                                        : 'Create your login, add the details needed for your youth profile, and provide one document for identity verification. Your registration will be reviewed by your SK Chairman before your account is activated.'; ?></p>
                            </div>

                            <p class="text-sm text-slate-600"><span class="font-bold text-red-600" aria-hidden="true">*</span> Required information</p>
                            <div id="signup-validation-summary" class="hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" aria-live="assertive"></div>

                            <!-- Account details -->
                            <div>
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">account_circle</span>
                                    Your account
                                </h3>
                                <p class="text-sm text-slate-600 mb-4">Choose the username, email, and password you'll use to sign in.</p>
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
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Email Address <span class="text-red-600" aria-hidden="true">*</span></label>
                                        <input type="email" name="email" value="<?php echo htmlspecialchars($email); ?>"
                                            required
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="Enter email address">
                                    </div>
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                                Password<?php echo $isEditingPendingSignup ? ' (optional)' : ''; ?>
                                            </label>
                                            <div class="relative">
                                                <input type="password" name="password" <?php echo $isEditingPendingSignup ? '' : 'required'; ?>
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    minlength="8" autocomplete="new-password"
                                                    placeholder="<?php echo $isEditingPendingSignup ? 'Leave blank to keep current password' : 'Create a strong password'; ?>">
                                                <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                                            </div>
                                            <?php if (!$isEditingPendingSignup): ?>
                                                <p class="text-xs text-slate-500 mt-1">At least 8 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">
                                                Confirm Password<?php echo $isEditingPendingSignup ? ' (optional)' : ''; ?>
                                            </label>
                                            <div class="relative">
                                                <input type="password" name="confirm_password" <?php echo $isEditingPendingSignup ? '' : 'required'; ?>
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    minlength="8" autocomplete="new-password"
                                                    placeholder="Re-enter your password">
                                                <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span class="material-symbols-outlined">visibility</span></button>
                                            </div>
                                        </div>
                                    </div>
                                    <?php if ($isEditingPendingSignup): ?>
                                        <p class="text-xs text-slate-500">Your current password is not displayed. Leave both fields blank to keep it, or enter a new password in both fields to change it.</p>
                                        <p class="text-xs text-slate-500">A new password must be at least 8 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Personal information -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">badge</span>
                                    Personal information
                                </h3>
                                <div class="space-y-4">
                                    <!-- Name of Respondent -->
                                    <div>
                                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Your name</label>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-1">Last Name <span class="text-red-600">*</span></label>
                                                <input type="text" name="last_name"
                                                    value="<?php echo htmlspecialchars($lastName); ?>" required
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="Last Name">
                                            </div>
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-1">First Name <span class="text-red-600">*</span></label>
                                                <input type="text" name="first_name"
                                                    value="<?php echo htmlspecialchars($firstName); ?>" required
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="First Name">
                                            </div>
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-1">Middle Name</label>
                                                <input type="text" name="middle_name"
                                                    value="<?php echo htmlspecialchars($middleName); ?>"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                    placeholder="Middle Name">
                                            </div>
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-1">Suffix</label>
                                                <select name="suffix"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                    <option value="">None</option>
                                                    <?php foreach (Location::suffixes() as $suffixOption): ?>
                                                        <option value="<?php echo htmlspecialchars($suffixOption); ?>" <?php echo $suffix === $suffixOption ? 'selected' : ''; ?>><?php echo htmlspecialchars($suffixOption); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Sex Assigned by Birth, Birthday, Age -->
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Sex Assigned by Birth <span class="text-red-600">*</span></label>
                                            <div class="flex flex-wrap items-center gap-4 py-2.5 px-4 border border-slate-200 rounded-2xl bg-white">
                                                <?php foreach (Location::genders() as $genderOpt): ?>
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="gender" value="<?php echo htmlspecialchars($genderOpt); ?>" <?php echo $gender === $genderOpt ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600">
                                                        <span><?php echo htmlspecialchars($genderOpt); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Date of birth <span class="text-red-600">*</span></label>
                                            <input type="date" name="date_of_birth"
                                                value="<?php echo htmlspecialchars($dateOfBirth); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                max="<?php echo htmlspecialchars(date('Y-m-d')); ?>"
                                                onchange="updateAge()">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Age <span class="font-bold text-red-600" aria-hidden="true">*</span></label>
                                            <input type="number" name="age"
                                                value="<?php echo htmlspecialchars($age); ?>" readonly min="15" max="30"
                                                placeholder="Auto-calculated"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm bg-slate-100 font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            <p id="youthAgeEligibilityError" class="hidden mt-1.5 text-xs font-semibold text-red-600">Youth registration is only open to ages 15 to 30.</p>
                                        </div>
                                    </div>

                                    <!-- Contact # and Phone -->
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-1">Mobile number <span class="font-bold text-red-600" aria-hidden="true">*</span></label>
                                            <input type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11"
                                                value="<?php echo htmlspecialchars($phone); ?>" required
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="09XXXXXXXXX">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-1">Occupation (if working/employed)</label>
                                            <input type="text" name="occupation"
                                                value="<?php echo htmlspecialchars($occupation); ?>"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="e.g., Farmer, Student, Vendor">
                                        </div>
                                    </div>

                                    <!-- Location: Region, Province, City/Municipality, Barangay, Purok/Zone -->
                                    <div class="pt-4 border-t border-slate-100">
                                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Location</label>
                                        <?php
                                        $barangays = $ref->getByCategory('barangay');
                                        $selectedRegion = $region;
                                        $selectedProvince = $province;
                                        $selectedMunicipality = $municipality;
                                        $selectedBarangay = $barangay;
                                        $selectedPurok = $purok;
                                        $inputClass = 'w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
                                        $labelClass = 'block text-sm font-semibold text-slate-700 mb-1';
                                        $purokRequired = true;
                                        require __DIR__ . '/../includes/location-fields.php';
                                        ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Youth profile -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-2 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">fact_check</span>
                                    Youth profile
                                </h3>
                                <p class="text-sm text-slate-600 mb-6">These details help your local youth office understand your background and connect you with relevant services.</p>

                                <div class="space-y-6">
                                    <!-- Civil status -->
                                    <div>
                                        <label class="block text-sm font-bold text-slate-800 mb-2">Civil status <span class="text-red-600">*</span></label>
                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                            <?php foreach (Location::civilStatuses() as $csOption): ?>
                                                <label class="flex items-center gap-2.5 p-3 rounded-2xl border border-slate-200 hover:bg-slate-50 cursor-pointer text-sm font-medium text-slate-700 transition">
                                                    <input type="radio" name="civil_status" value="<?php echo htmlspecialchars($csOption); ?>" <?php echo $civilStatus === $csOption ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600">
                                                    <span><?php echo htmlspecialchars($csOption); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <!-- Youth age group -->
                                    <div>
                                        <label class="block text-sm font-bold text-slate-800 mb-1">Youth age group <span class="text-red-600">*</span></label>
                                        <p class="text-xs text-slate-500 mb-2">Automatically categorized based on your Birthday and Age.</p>
                                        <input type="hidden" name="youth_age_group" id="youth_age_group_input" value="<?php echo htmlspecialchars($youthAgeGroup); ?>">
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                            <div class="age-group-badge p-3.5 rounded-2xl border border-slate-200 bg-slate-50 text-slate-700 flex items-center gap-2.5 transition" data-group="Child Youth (15-17 yrs old)">
                                                <span class="material-symbols-outlined text-base">child_care</span>
                                                <div>
                                                    <div class="text-sm font-bold">Child Youth</div>
                                                    <div class="text-xs text-slate-500">15–17 years old</div>
                                                </div>
                                            </div>
                                            <div class="age-group-badge p-3.5 rounded-2xl border border-slate-200 bg-slate-50 text-slate-700 flex items-center gap-2.5 transition" data-group="Core Youth (18-24 yrs old)">
                                                <span class="material-symbols-outlined text-base">person</span>
                                                <div>
                                                    <div class="text-sm font-bold">Core Youth</div>
                                                    <div class="text-xs text-slate-500">18–24 years old</div>
                                                </div>
                                            </div>
                                            <div class="age-group-badge p-3.5 rounded-2xl border border-slate-200 bg-slate-50 text-slate-700 flex items-center gap-2.5 transition" data-group="Young Adult (25-30 yrs old)">
                                                <span class="material-symbols-outlined text-base">supervisor_account</span>
                                                <div>
                                                    <div class="text-sm font-bold">Young Adult</div>
                                                    <div class="text-xs text-slate-500">25–30 years old</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Educational background -->
                                    <div>
                                        <label class="block text-sm font-bold text-slate-800 mb-2">Educational background <span class="text-red-600">*</span></label>
                                        <?php $educationLevels = $ref->getEducationLevels(); ?>
                                        <select name="education_level" required class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="">Select Educational Background</option>
                                            <?php foreach ($educationLevels as $educationOption): ?>
                                                <option value="<?php echo htmlspecialchars($educationOption); ?>" <?php echo $educationLevel === $educationOption ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($educationOption); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Course / field of study (if applicable)</label>
                                            <input type="text" name="course" maxlength="255" value="<?php echo htmlspecialchars($course); ?>"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="e.g., Information Technology">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Years of experience (if any)</label>
                                            <input type="number" name="experience_years" min="0" max="2147483647" step="1" value="<?php echo htmlspecialchars($experienceYears); ?>"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="Enter 0 if you have no work experience">
                                        </div>
                                    </div>

                                    <!-- Youth classification -->
                                    <div>
                                        <label class="block text-sm font-bold text-slate-800 mb-2">Youth classification <span class="text-red-600">*</span></label>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                                            <?php foreach (Location::youthClassifications() as $ycVal): ?>
                                                <label class="flex items-center gap-2.5 p-3 rounded-2xl border border-slate-200 hover:bg-slate-50 cursor-pointer text-sm font-medium text-slate-700 transition">
                                                    <input type="radio" name="youth_classification" value="<?php echo htmlspecialchars($ycVal); ?>" <?php echo $youthClassification === $ycVal ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600 youth-class-radio" onchange="updateClassificationView()">
                                                    <span><?php echo htmlspecialchars($ycVal); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>

                                        <!-- Specific Needs Sub-options (Multi-select) -->
                                        <div id="specific-needs-container" class="<?php echo $youthClassification === 'Youth w/ Specific needs' ? '' : 'hidden'; ?> mt-3 p-4 bg-amber-50/70 border border-amber-200 rounded-2xl">
                                            <span class="block text-xs font-bold uppercase tracking-wider text-amber-900 mb-2">Select Specific Need(s) (Check all that apply): <span class="text-red-600">*</span></span>
                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                                <?php foreach (Location::specificNeedsOptions() as $snVal):
                                                    $checked = in_array($snVal, $specificNeeds, true);
                                                ?>
                                                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-amber-200 bg-white hover:bg-amber-100/50 cursor-pointer text-sm font-medium text-slate-800 transition">
                                                        <input type="checkbox" name="specific_needs[]" value="<?php echo htmlspecialchars($snVal); ?>" <?php echo $checked ? 'checked' : ''; ?> class="w-4 h-4 text-blue-600 rounded">
                                                        <span><?php echo htmlspecialchars($snVal); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Work status -->
                                    <div>
                                        <label class="block text-sm font-bold text-slate-800 mb-2">Work status <span class="text-red-600">*</span></label>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                                            <?php foreach (Location::workStatuses() as $wsOption): ?>
                                                <label class="flex items-center gap-2.5 p-3 rounded-2xl border border-slate-200 hover:bg-slate-50 cursor-pointer text-sm font-medium text-slate-700 transition">
                                                    <input type="radio" name="work_status" value="<?php echo htmlspecialchars($wsOption); ?>" <?php echo $workStatus === $wsOption ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600">
                                                    <span><?php echo htmlspecialchars($wsOption); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <!-- Voting and KK participation -->
                                    <div class="pt-4 border-t border-slate-100 space-y-4">
                                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Voting & Assembly Participation</h4>
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                            <!-- Registered SK voter -->
                                            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50">
                                                <label class="block text-sm font-bold text-slate-800 mb-2">Registered SK voter <span class="text-red-600">*</span></label>
                                                <div class="flex gap-4">
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="is_sk_voter" value="Yes" <?php echo $isSkVoter === 'Yes' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600"> Yes
                                                    </label>
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="is_sk_voter" value="No" <?php echo $isSkVoter === 'No' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600"> No
                                                    </label>
                                                </div>
                                            </div>

                                            <!-- Registered national voter -->
                                            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50">
                                                <label class="block text-sm font-bold text-slate-800 mb-2">Registered national voter <span class="text-red-600">*</span></label>
                                                <div class="flex gap-4">
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="is_national_voter" value="Yes" <?php echo $isNationalVoter === 'Yes' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600"> Yes
                                                    </label>
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="is_national_voter" value="No" <?php echo $isNationalVoter === 'No' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600"> No
                                                    </label>
                                                </div>
                                            </div>

                                            <!-- Voted in last SK election -->
                                            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50">
                                                <label class="block text-sm font-bold text-slate-800 mb-2">Voted in the last SK election <span class="text-red-600">*</span></label>
                                                <div class="flex gap-4">
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="voted_last_sk_election" value="Yes" <?php echo $votedLastSkElection === 'Yes' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600"> Yes
                                                    </label>
                                                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                        <input type="radio" name="voted_last_sk_election" value="No" <?php echo $votedLastSkElection === 'No' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600"> No
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- KK assembly attendance -->
                                        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50">
                                            <label class="block text-sm font-bold text-slate-800 mb-2">Have you attended a KK Assembly? <span class="text-red-600">*</span></label>
                                            <div class="flex gap-6 mb-3">
                                                <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                    <input type="radio" name="attended_kk_assembly" value="Yes" <?php echo $attendedKkAssembly === 'Yes' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600" onchange="updateAssemblyView()"> Yes
                                                </label>
                                                <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-medium text-slate-700">
                                                    <input type="radio" name="attended_kk_assembly" value="No" <?php echo $attendedKkAssembly === 'No' ? 'checked' : ''; ?> required class="w-4 h-4 text-blue-600" onchange="updateAssemblyView()"> No
                                                </label>
                                            </div>

                                            <!-- If Yes Container -->
                                            <div id="kk-assembly-yes-box" class="<?php echo $attendedKkAssembly === 'Yes' ? '' : 'hidden'; ?> p-3 rounded-xl bg-blue-50/80 border border-blue-200 mt-2">
                                                <span class="block text-xs font-bold text-blue-900 mb-2">If Yes, How many times? <span class="text-red-600">*</span></span>
                                                <div class="flex flex-wrap gap-3">
                                                    <?php foreach (Location::kkAttendanceCounts() as $countOpt): ?>
                                                        <label class="inline-flex items-center gap-2 p-2 bg-white rounded-lg border border-blue-200 cursor-pointer text-sm font-medium text-slate-700">
                                                            <input type="radio" name="kk_assembly_attendance_count" value="<?php echo htmlspecialchars($countOpt); ?>" <?php echo $kkAssemblyAttendanceCount === $countOpt ? 'checked' : ''; ?> class="w-4 h-4 text-blue-600">
                                                            <span><?php echo htmlspecialchars($countOpt); ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>

                                            <!-- If No Container -->
                                            <div id="kk-assembly-no-box" class="<?php echo $attendedKkAssembly === 'No' ? '' : 'hidden'; ?> p-3 rounded-xl bg-slate-100 border border-slate-300 mt-2">
                                                <span class="block text-xs font-bold text-slate-800 mb-2">If No, Why? <span class="text-red-600">*</span></span>
                                                <div class="flex flex-wrap gap-3">
                                                    <?php foreach (Location::kkAbsenceReasons() as $reasonOpt): ?>
                                                        <label class="inline-flex items-center gap-2 p-2 bg-white rounded-lg border border-slate-300 cursor-pointer text-sm font-medium text-slate-700">
                                                            <input type="radio" name="kk_assembly_absence_reason" value="<?php echo htmlspecialchars($reasonOpt); ?>" <?php echo $kkAssemblyAbsenceReason === $reasonOpt ? 'checked' : ''; ?> class="w-4 h-4 text-blue-600">
                                                            <span><?php echo htmlspecialchars($reasonOpt); ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Skills and interests -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">star</span>
                                    Skills, Certifications &amp; Interests (Optional)
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Primary Skill</label>
                                        <input type="text" name="primary_skill"
                                            value="<?php echo htmlspecialchars($primarySkill); ?>"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="e.g., Electrical, Carpentry, Welding">
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Additional Skills (if any)</label>
                                            <textarea name="skills" rows="2"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="e.g., Computer Literacy, Cooking, Driving"><?php echo htmlspecialchars($skills); ?></textarea>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-slate-700 mb-2">Certifications (if any)</label>
                                            <textarea name="certifications" rows="2"
                                                class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                                placeholder="e.g., TESDA NC II, Food Safety"><?php echo htmlspecialchars($certifications); ?></textarea>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Interests</label>
                                        <textarea name="interests" rows="2"
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                            placeholder="What are you interested in?"><?php echo htmlspecialchars($interests); ?></textarea>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700 mb-2">Certification
                                            Document</label>
                                        <input type="file" name="certification_file[]"
                                            accept="image/jpeg,image/png,image/gif,image/webp,application/pdf"
                                            multiple
                                            class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <p class="text-xs text-slate-500 mt-1">Upload your certification file if
                                        available. You may select multiple files. Accepted: JPG, PNG, GIF, WebP, PDF (max 5MB each).</p>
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
                                            <?php foreach (Location::engagementStatuses() as $engOption): ?>
                                                <option value="<?php echo htmlspecialchars($engOption); ?>"
                                                    <?php echo $engagementStatus === $engOption ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($engOption); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Identity verification -->
                            <div class="border-t border-slate-200 pt-6">
                                <h3 class="text-lg font-bold text-slate-900 mb-4 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-blue-700">id_card</span>
                                    Verify your identity <span class="text-red-600" aria-hidden="true">*</span>
                                </h3>
                                <p class="text-sm text-slate-600 mb-4">Upload at least one document for identity
                                    verification. Choose either a government ID or a Certificate of Residency / Indigency.
                                    Certification documents are optional and do not replace identity verification.</p>

                                <div class="space-y-4">
                                    <!-- Government ID Section -->
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <h4 class="font-semibold text-slate-900 mb-3 flex items-center gap-2">
                                            <input type="radio" name="id_choice" value="govt_id" id="id_choice_govt"
                                                                <?php echo $idChoice === 'govt_id' ? 'checked' : ''; ?>>
                                            <label for="id_choice_govt" class="cursor-pointer">Government ID</label>
                                        </h4>

                                        <div class="space-y-3 ml-6">
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">ID Type
                                                    <span class="text-xs font-normal text-slate-500">(if uploading a government ID)</span></label>
                                                <?php $govtIdTypes = $ref->getGovtIdTypes($govtIdType); ?>
                                                <select name="govt_id_type"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                    <option value="">Select ID type</option>
                                                    <?php foreach ($govtIdTypes as $idTypeOption): ?>
                                                        <option value="<?php echo htmlspecialchars($idTypeOption); ?>"
                                                            <?php echo $govtIdType === $idTypeOption ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($idTypeOption); ?></option>
                                                    <?php endforeach; ?>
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
                                                <?php if ($isEditingPendingSignup && !empty($pendingSignupProfile['govt_id_image'])): ?>
                                                    <p class="text-xs text-emerald-700 mt-1">Your existing government ID document is saved and will be kept unless you upload a replacement.</p>
                                                <?php endif; ?>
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
                                                id="id_choice_cert" <?php echo $idChoice === 'cert_residency' ? 'checked' : ''; ?>>
                                            <label for="id_choice_cert" class="cursor-pointer">Certificate of Residency
                                                / Indigency <span class="font-bold text-red-600" aria-hidden="true">*</span></label>
                                        </h4>

                                        <div class="space-y-3 ml-6">
                                            <div>
                                                <label class="block text-sm font-semibold text-slate-700 mb-2">Upload Certificate</label>
                                                <input type="file" name="certificate_document"
                                                    id="certificateDocumentInput"
                                                    accept="image/jpeg,image/png,image/gif,image/webp,application/pdf"
                                                    class="w-full rounded-2xl border border-slate-200 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <p class="text-xs text-slate-500 mt-1">Accepted: JPEG, PNG, GIF, WebP, or PDF (max 5MB).</p>
                                                <?php if ($isEditingPendingSignup && !empty($pendingSignupProfile['certificate_document_path'])): ?>
                                                    <p class="text-xs text-emerald-700 mt-1">Your existing certificate is saved and will be kept unless you upload a replacement.</p>
                                                <?php endif; ?>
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
                                    <h4 class="font-bold text-blue-900 mb-2 flex items-center gap-2">
                                        <span class="material-symbols-outlined text-sm" aria-hidden="true">policy</span>
                                        Data Privacy Notice (RA 10173 - Data Privacy Act of 2012)
                                    </h4>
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

                                <!-- Required privacy and terms acknowledgments -->
                                <div class="space-y-3 mb-4">
                                    <label class="flex items-start gap-3 cursor-pointer p-3 border border-slate-200 rounded-2xl hover:bg-slate-50 transition">
                                        <input type="checkbox" name="data_privacy_accepted"
                                            <?php echo $dataPrivacyAccepted ? 'checked' : ''; ?>
                                            required
                                            class="mt-1 w-5 h-5 rounded border-slate-300 focus:ring-2 focus:ring-blue-500 flex-shrink-0">
                                        <span class="text-sm text-slate-700">
                                            <strong>I have read and consent</strong> to the collection, processing, and
                                            lawful sharing of my personal data as described in the
                                            <a href="privacy-policy.php" target="_blank" rel="noopener noreferrer" class="text-blue-700 underline">Privacy Policy</a>
                                            and Data Privacy Notice above.
                                        </span>
                                    </label>

                                    <label class="flex items-start gap-3 cursor-pointer p-3 border border-slate-200 rounded-2xl hover:bg-slate-50 transition">
                                        <input type="checkbox" name="consent_accepted"
                                            <?php echo $consentAccepted ? 'checked' : ''; ?>
                                            required
                                            class="mt-1 w-5 h-5 rounded border-slate-300 focus:ring-2 focus:ring-blue-500 flex-shrink-0">
                                        <span class="text-sm text-slate-700">
                                            <strong>I have read and accept</strong> the
                                            <a href="terms-of-service.php" target="_blank" rel="noopener noreferrer" class="text-blue-700 underline">Terms of Service</a>.
                                            I confirm that the information I submitted is accurate and complete.
                                        </span>
                                    </label>

                                    <label id="minorConsentWrapper"
                                        class="hidden flex items-start gap-3 cursor-pointer p-3 border border-amber-300 bg-amber-50 rounded-2xl">
                                        <input type="checkbox" name="minor_consent_accepted"
                                            <?php echo $minorConsentAccepted ? 'checked' : ''; ?>
                                            class="mt-1 w-5 h-5 rounded border-slate-300 focus:ring-2 focus:ring-blue-500 flex-shrink-0">
                                        <span class="text-sm text-slate-700">
                                            <strong>Applicant under 18:</strong> a parent or guardian has reviewed this
                                            registration and authorized submission of the applicant's information.
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <!-- Action Buttons -->
                            <div class="border-t border-slate-200 pt-6 flex gap-4">
                                <button type="submit"
                                    class="flex-1 rounded-2xl bg-blue-700 text-white px-6 py-3 text-sm font-semibold hover:bg-blue-600 transition flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined"><?php echo $isEditingPendingSignup ? 'save' : 'person_add'; ?></span>
                                    <?php echo $isEditingPendingSignup ? 'Save changes and return to verification' : 'Create my account'; ?>
                                </button>
                                <a href="login.php"
                                    class="flex-1 rounded-2xl border border-slate-200 text-slate-700 px-6 py-3 text-sm font-semibold hover:bg-slate-50 transition flex items-center justify-center gap-2">
                                    <span class="material-symbols-outlined">arrow_back</span>
                                    Sign in instead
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

            const ageErrorEl = document.getElementById('youthAgeEligibilityError');
            const isOutOfRange = dobValue !== '' && (age < 15 || age > 30);
            if (isOutOfRange) {
                dobInput.setCustomValidity('Youth registration is only open to ages 15 to 30.');
                ageInput.classList.add('border-red-500', 'text-red-700');
                if (ageErrorEl) ageErrorEl.classList.remove('hidden');
            } else {
                dobInput.setCustomValidity('');
                ageInput.classList.remove('border-red-500', 'text-red-700');
                if (ageErrorEl) ageErrorEl.classList.add('hidden');
            }

            // Update Youth Age Group
            let ageGroup = '';
            if (age >= 15 && age <= 17) {
                ageGroup = 'Child Youth (15-17 yrs old)';
            } else if (age >= 18 && age <= 24) {
                ageGroup = 'Core Youth (18-24 yrs old)';
            } else if (age >= 25 && age <= 30) {
                ageGroup = 'Young Adult (25-30 yrs old)';
            }

            const ageGroupInput = document.getElementById('youth_age_group_input');
            if (ageGroupInput) {
                ageGroupInput.value = ageGroup;
            }

            const minorWrapper = document.getElementById('minorConsentWrapper');
            const minorInput = minorWrapper ? minorWrapper.querySelector('[name="minor_consent_accepted"]') : null;
            if (minorWrapper && minorInput) {
                const isMinor = age >= 0 && age < 18;
                minorWrapper.classList.toggle('hidden', !isMinor);
                minorInput.required = isMinor;
                if (!isMinor) {
                    minorInput.checked = false;
                }
            }

            document.querySelectorAll('.age-group-badge').forEach((badge) => {
                const group = badge.dataset.group;
                if (group && group === ageGroup) {
                    badge.classList.remove('bg-slate-50', 'text-slate-700', 'border-slate-200');
                    badge.classList.add('bg-blue-100', 'text-blue-900', 'border-blue-500', 'ring-2', 'ring-blue-400');
                } else {
                    badge.classList.remove('bg-blue-100', 'text-blue-900', 'border-blue-500', 'ring-2', 'ring-blue-400');
                    badge.classList.add('bg-slate-50', 'text-slate-700', 'border-slate-200');
                }
            });
        }

        function updateClassificationView() {
            const selectedRadio = document.querySelector('input[name="youth_classification"]:checked');
            const container = document.getElementById('specific-needs-container');
            if (!container) return;
            if (selectedRadio && selectedRadio.value === 'Youth w/ Specific needs') {
                container.classList.remove('hidden');
            } else {
                container.classList.add('hidden');
            }
        }

        function updateAssemblyView() {
            const selectedRadio = document.querySelector('input[name="attended_kk_assembly"]:checked');
            const yesBox = document.getElementById('kk-assembly-yes-box');
            const noBox = document.getElementById('kk-assembly-no-box');
            if (!yesBox || !noBox) return;

            if (selectedRadio && selectedRadio.value === 'Yes') {
                yesBox.classList.remove('hidden');
                noBox.classList.add('hidden');
            } else if (selectedRadio && selectedRadio.value === 'No') {
                yesBox.classList.add('hidden');
                noBox.classList.remove('hidden');
            } else {
                yesBox.classList.add('hidden');
                noBox.classList.add('hidden');
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            updateAge();
            updateClassificationView();
            updateAssemblyView();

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

                const emailInput = signupForm.elements.email;
                const emailMirror = document.getElementById('display_email_mirror');
                if (emailInput && emailMirror) {
                    emailInput.addEventListener('input', () => {
                        emailMirror.value = emailInput.value;
                    });
                    emailMirror.value = emailInput.value;
                }

                const summary = document.getElementById('signup-validation-summary');
                const submitButton = signupForm.querySelector('button[type="submit"]');
                let activeErrors = new Map();

                function syncVerificationDocumentFields() {
                    const selectedChoice = signupForm.querySelector('input[name="id_choice"]:checked');
                    const choice = selectedChoice ? selectedChoice.value : '';
                    const govtFields = [
                        signupForm.elements.namedItem('govt_id_type'),
                        signupForm.elements.namedItem('govt_id_number'),
                        signupForm.elements.namedItem('govt_id_image')
                    ].filter(Boolean);
                    const certificateFields = [
                        signupForm.elements.namedItem('certificate_document')
                    ].filter(Boolean);

                    govtFields.forEach((field) => {
                        field.disabled = choice !== 'govt_id';
                    });
                    certificateFields.forEach((field) => {
                        field.disabled = choice !== 'cert_residency';
                    });
                }

                syncVerificationDocumentFields();
                signupForm.querySelectorAll('input[name="id_choice"]').forEach((radio) => {
                    radio.addEventListener('change', syncVerificationDocumentFields);
                });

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
                    let targetFields;
                    if (fieldName === '_documents') {
                        targetFields = selectedIdChoice
                            ? [selectedIdChoice, selectedDocumentInput].filter(Boolean)
                            : Array.from(signupForm.querySelectorAll('input[name="id_choice"]'));
                    } else {
                        targetFields = [field];
                    }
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
                    const phoneValue = signupForm.elements.phone.value.trim();
                    const phoneDigits = phoneValue.replace(/\D/g, '');
                    if (!phoneValue) {
                        addIssue('phone', 'Mobile number is required.');
                    } else if (phoneDigits.length !== 11) {
                        addIssue('phone', 'Enter a valid 11-digit phone number.');
                    }
                    const password = signupForm.elements.password.value;
                    const passwordRules = [
                        [password.length >= 8, 'Password must be at least 8 characters long.'],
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

                    // Check conditional specific needs
                    const selectedYouthClass = signupForm.querySelector('input[name="youth_classification"]:checked');
                    if (selectedYouthClass && selectedYouthClass.value === 'Youth w/ Specific needs') {
                        const checkedNeeds = signupForm.querySelectorAll('input[name="specific_needs[]"]:checked');
                        if (!checkedNeeds || checkedNeeds.length === 0) {
                            addIssue('specific_needs', 'Please select at least one specific need category (Person w/ Disability, Children in Conflict w/ Law, or Indigenous People).');
                        }
                    }

                    // Check conditional KK Assembly questions
                    const selectedAssembly = signupForm.querySelector('input[name="attended_kk_assembly"]:checked');
                    if (selectedAssembly && selectedAssembly.value === 'Yes') {
                        const selectedCount = signupForm.querySelector('input[name="kk_assembly_attendance_count"]:checked');
                        if (!selectedCount) {
                            addIssue('kk_assembly_attendance_count', 'Please indicate how many times you attended a KK Assembly.');
                        }
                    } else if (selectedAssembly && selectedAssembly.value === 'No') {
                        const selectedReason = signupForm.querySelector('input[name="kk_assembly_absence_reason"]:checked');
                        if (!selectedReason) {
                            addIssue('kk_assembly_absence_reason', 'Please indicate the reason why you have not attended a KK Assembly.');
                        }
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
                    const hasExistingVerificationDocument = selectedChoice === 'govt_id'
                        ? <?php echo $hasExistingGovtId ? 'true' : 'false'; ?>
                        : selectedChoice === 'cert_residency'
                            ? <?php echo $hasExistingCertificate ? 'true' : 'false'; ?>
                            : false;
                    if (!selectedChoice) {
                        addIssue('_documents', 'Choose Government ID or Certificate of Residency / Indigency for identity verification.');
                    } else if (!hasSelectedVerificationDocument && !hasExistingVerificationDocument) {
                        addIssue('_documents', selectedChoice === 'cert_residency'
                            ? 'Upload the Certificate of Residency / Indigency selected for verification.'
                            : 'Upload the government ID selected for verification.');
                    }
                    if (selectedChoice === 'govt_id' && govtIdInput && govtIdInput.files && govtIdInput.files.length > 0) {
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
                    if (field.name === 'youth_classification') {
                        activeErrors.delete('youth_classification');
                        activeErrors.delete('specific_needs');
                        updateClassificationView();
                    }
                    if (field.name === 'attended_kk_assembly') {
                        activeErrors.delete('attended_kk_assembly');
                        activeErrors.delete('kk_assembly_attendance_count');
                        activeErrors.delete('kk_assembly_absence_reason');
                        updateAssemblyView();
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
                    if (signupForm.dataset.submitting === 'true') return;

                    if (!validateForm()) {
                        const firstInvalid = signupForm.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) {
                            firstInvalid.focus({ preventScroll: true });
                            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return;
                    }

                    activeErrors.delete('_form');
                    renderSummary();

                    signupForm.dataset.submitting = 'true';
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
                        const rawText = await response.text();
                        let result = null;
                        try {
                            result = JSON.parse(rawText);
                        } catch (parseError) {
                            if (response.redirected && response.url) {
                                window.location.assign(response.url);
                                return;
                            }
                            const cleanedSnippet = rawText
                                .replace(/<style[\s\S]*?<\/style>/gi, ' ')
                                .replace(/<script[\s\S]*?<\/script>/gi, ' ')
                                .replace(/<[^>]+>/g, ' ')
                                .replace(/\s+/g, ' ')
                                .trim()
                                .slice(0, 220);
                            const statusLabel = response.status
                                ? `HTTP ${response.status}${response.statusText ? ' ' + response.statusText : ''}`
                                : 'Invalid response';
                            throw new Error(
                                cleanedSnippet
                                    ? `Server returned an unexpected response (${statusLabel}): ${cleanedSnippet}`
                                    : `Server returned an empty or invalid response (${statusLabel}).`
                            );
                        }
                        if (result.formNonce) signupForm.elements.form_nonce.value = result.formNonce;
                        if (result.success && result.redirect) {
                            window.location.assign(result.redirect);
                            return;
                        }
                        if (result.fieldErrors && Object.keys(result.fieldErrors).length > 0) {
                            Object.entries(result.fieldErrors).forEach(([fieldName, messages]) => {
                                messages.forEach((message) => addFieldError(fieldName, message));
                            });
                        } else if (Array.isArray(result.errors) && result.errors.length > 0) {
                            result.errors.forEach((message) => addFieldError('_form', message));
                        } else if (result.message) {
                            addFieldError('_form', result.message);
                        } else {
                            addFieldError('_form', `Registration failed (HTTP ${response.status || 'error'}). Please review your details and try again.`);
                        }
                        const firstInvalid = signupForm.querySelector('[aria-invalid="true"]');
                        if (firstInvalid) {
                            firstInvalid.focus({ preventScroll: true });
                            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        } else if (summary) {
                            summary.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    } catch (error) {
                        let specificMessage;
                        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                            specificMessage = 'You appear to be offline. Please check your internet connection and try again.';
                        } else if (error && error.name === 'AbortError') {
                            specificMessage = 'The registration request timed out before the server responded. Please try again.';
                        } else if (error instanceof TypeError) {
                            specificMessage = `Could not reach the server (${error.message || 'network error'}). Please make sure the server is running and try again.`;
                        } else if (error && error.message) {
                            specificMessage = error.message;
                        } else {
                            specificMessage = 'An unexpected error occurred while submitting your registration. Please try again.';
                        }
                        addFieldError('_form', specificMessage);
                        if (summary) {
                            summary.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    } finally {
                        delete signupForm.dataset.submitting;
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
    <script>window.PANAON_BASE_PATH = '..';</script>
    <script src="../assets/js/cookie-notice.js" defer></script>
</body>

</html>