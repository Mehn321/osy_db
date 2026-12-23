<?php

/**
 * Youth Personal Profile Management
 *
 * Allows youth to view and edit their own profile information.
 */

$pageTitle = 'My Profile';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'My Profile']];
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'youth') {
    header('Location: dashboard.php?error=Unauthorized access');
    exit;
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../Classes/Reference.php';

if (!function_exists('osy_ref_values')) {
    function osy_ref_values(mixed $items, mixed $current = ''): array
    {
        $out = [];
        foreach ((array) $items as $item) {
            if (is_array($item)) {
                $val = trim((string) ($item['value'] ?? $item['label'] ?? ''));
            } else {
                $val = trim((string) $item);
            }
            if ($val !== '' && !in_array($val, $out, true)) {
                $out[] = $val;
            }
        }
        $current = trim((string) $current);
        if ($current !== '' && !in_array($current, $out, true)) {
            array_unshift($out, $current);
        }
        return $out;
    }
}

if (!function_exists('osy_display')) {
    function osy_display(mixed $value, string $fallback = 'Not provided'): string
    {
        $value = trim((string) ($value ?? ''));
        return $value !== '' ? $value : $fallback;
    }
}

$osyProfile = new OSYProfile($database);
$notification = new Notification($database);
$message = '';
$messageType = '';
$isEditing = isset($_GET['edit']) && $_GET['edit'] === '1';

// Session status and barangay are already cached and synced by header.php (30s TTL)

$profile = $osyProfile->getByUserId($_SESSION['user_id']);
if (!$profile) {
    echo '<div class="max-w-xl mx-auto mt-16 text-center bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-10">';
    echo '<span class="material-symbols-outlined text-5xl text-slate-400">person_off</span>';
    echo '<p class="mt-4 text-slate-600 dark:text-slate-300">No profile found. Please complete your registration first.</p>';
    echo '<a href="youth-signup.php" class="mt-6 inline-block px-6 py-2.5 bg-blue-900 text-white rounded-xl font-semibold hover:bg-blue-800">Complete Registration</a>';
    echo '</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This form has already been submitted or the session expired. Please refresh and try again.';
        $messageType = 'error';
        $isEditing = true;
    } else {
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $submittedDateOfBirth = trim($_POST['date_of_birth'] ?? $profile['date_of_birth'] ?? '');
        $submittedGender = trim((string) ($_POST['gender'] ?? ''));
        $submittedCivilStatus = trim((string) ($_POST['civil_status'] ?? ''));
        $submittedPurok = trim((string) ($_POST['purok'] ?? ''));
        $submittedEducationLevel = trim((string) ($_POST['education_level'] ?? ''));
        $submittedWorkStatus = trim((string) ($_POST['work_status'] ?? ''));
        $submittedYouthClassification = trim((string) ($_POST['youth_classification'] ?? ''));
        $submittedSpecificNeeds = !empty($_POST['specific_needs']) && is_array($_POST['specific_needs'])
            ? array_values(array_filter(array_map('trim', $_POST['specific_needs'])))
            : [];
        $submittedSkVoter = trim((string) ($_POST['is_sk_voter'] ?? ''));
        $submittedNationalVoter = trim((string) ($_POST['is_national_voter'] ?? ''));
        $submittedVotedLastSk = trim((string) ($_POST['voted_last_sk_election'] ?? ''));
        $submittedAttendedKk = trim((string) ($_POST['attended_kk_assembly'] ?? ''));
        $submittedKkCount = trim((string) ($_POST['kk_assembly_attendance_count'] ?? ''));
        $submittedKkReason = trim((string) ($_POST['kk_assembly_absence_reason'] ?? ''));
        $submittedCourse = trim((string) ($_POST['course'] ?? ''));
        $submittedExperienceYears = trim((string) ($_POST['experience_years'] ?? ''));
        $normalizedExperienceYears = ltrim($submittedExperienceYears, '0');
        $normalizedExperienceYears = $normalizedExperienceYears !== '' ? $normalizedExperienceYears : '0';
        $calculatedAge = $profile['age'];
        $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
        $isUnapprovedProfile = in_array($profile['verification_status'] ?? 'Pending', ['Pending', 'Drafting', 'Action Required', 'Rejected', 'Declined'], true);

        if ($firstName === '' || $lastName === '') {
            $message = 'First name and last name are required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'A valid email address is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($phone === '' || strlen($phoneDigits) !== 11) {
            $message = 'Enter a valid 11-digit mobile number.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedDateOfBirth === '') {
            $message = 'Date of birth is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedGender === '' || !in_array($submittedGender, Location::genders(), true)) {
            $message = 'Please select a valid sex.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedCivilStatus === '') {
            $message = 'Civil status is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedPurok === '') {
            $message = 'Purok / street address is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedEducationLevel === '') {
            $message = 'Educational attainment is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedWorkStatus === '') {
            $message = 'Work status is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedYouthClassification === '') {
            $message = 'Youth classification is required.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedYouthClassification === 'Youth w/ Specific needs' && empty($submittedSpecificNeeds)) {
            $message = 'Please select at least one specific need category.';
            $messageType = 'error';
            $isEditing = true;
        } elseif (!in_array($submittedSkVoter, ['Yes', 'No'], true)
            || !in_array($submittedNationalVoter, ['Yes', 'No'], true)
            || !in_array($submittedVotedLastSk, ['Yes', 'No'], true)
            || !in_array($submittedAttendedKk, ['Yes', 'No'], true)) {
            $message = 'Please complete all voting and KK assembly questions.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedAttendedKk === 'Yes' && $submittedKkCount === '') {
            $message = 'Please indicate how many times you attended a KK Assembly.';
            $messageType = 'error';
            $isEditing = true;
        } elseif ($submittedAttendedKk === 'No' && $submittedKkReason === '') {
            $message = 'Please indicate the reason why you have not attended a KK Assembly.';
            $messageType = 'error';
            $isEditing = true;
        } else {
            if ($submittedDateOfBirth !== '') {
                $birthDate = DateTime::createFromFormat('Y-m-d', $submittedDateOfBirth);
                $today = new DateTime('today');
                if ($birthDate && $birthDate->format('Y-m-d') === $submittedDateOfBirth && $birthDate <= $today) {
                    $calculatedAge = $birthDate->diff($today)->y;
                    if (!Location::isEligibleYouthAge((int) $calculatedAge)) {
                        $message = 'Youth age must be between ' . Location::MIN_YOUTH_AGE . ' and ' . Location::MAX_YOUTH_AGE . ' years old.';
                        $messageType = 'error';
                        $isEditing = true;
                    }
                } else {
                    $message = 'Please enter a valid date of birth.';
                    $messageType = 'error';
                    $isEditing = true;
                }
            }

            if ($submittedCourse !== '' && mb_strlen($submittedCourse) > 255) {
                $message = 'Course or field of study must be 255 characters or fewer.';
                $messageType = 'error';
                $isEditing = true;
            } elseif (
                $submittedExperienceYears !== ''
                && (
                    preg_match('/^\d+$/D', $submittedExperienceYears) !== 1
                    || filter_var($normalizedExperienceYears, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false
                )
            ) {
                $message = 'Years of experience must be a whole number between 0 and 2,147,483,647.';
                $messageType = 'error';
                $isEditing = true;
            }

            if ($messageType !== 'error') {
                $data = [
                    'first_name' => $firstName,
                    'middle_name' => trim((string) ($_POST['middle_name'] ?? '')),
                    'last_name' => $lastName,
                    'suffix' => trim((string) ($_POST['suffix'] ?? '')),
                    'email' => $email !== '' ? $email : ($profile['email'] ?? ''),
                    'phone' => $phone,
                    'age' => $calculatedAge,
                    'date_of_birth' => $submittedDateOfBirth,
                    'gender' => $_POST['gender'] ?? $profile['gender'],
                    'civil_status' => $_POST['civil_status'] ?? $profile['civil_status'],
                    'region' => trim((string) ($_POST['region'] ?? $profile['region'] ?? Location::DEFAULT_REGION)),
                    'purok' => trim((string) ($_POST['purok'] ?? $profile['purok'] ?? '')),
                    'province' => Location::isValidProvince(trim($_POST['province'] ?? '')) ? trim($_POST['province']) : ($profile['province'] ?? Location::DEFAULT_PROVINCE),
                    'municipality' => Location::isValidMunicipality(trim($_POST['province'] ?? Location::DEFAULT_PROVINCE), trim($_POST['municipality'] ?? '')) ? trim($_POST['municipality']) : ($profile['municipality'] ?? Location::DEFAULT_MUNICIPALITY),
                    'barangay' => ($isUnapprovedProfile && trim((string) ($_POST['barangay'] ?? '')) !== '')
                        ? trim((string) $_POST['barangay'])
                        : $profile['barangay'],
                    'education_level' => $_POST['education_level'] ?? $profile['education_level'],
                    'course' => $submittedCourse !== '' ? $submittedCourse : null,
                    'experience_years' => $submittedExperienceYears !== '' ? (int) $normalizedExperienceYears : null,
                    'occupation' => trim((string) ($_POST['occupation'] ?? '')),
                    'reason_for_not_in_school' => trim((string) ($_POST['reason_for_not_in_school'] ?? '')),
                    'engagement_status' => trim((string) ($_POST['engagement_status'] ?? '')) !== ''
                        ? trim((string) $_POST['engagement_status'])
                        : ($profile['engagement_status'] ?? null),
                    'work_status' => trim((string) ($_POST['work_status'] ?? $profile['work_status'] ?? '')),
                    'govt_id_type' => $_POST['govt_id_type'] ?? $profile['govt_id_type'],
                    'govt_id_number' => trim((string) ($_POST['govt_id_number'] ?? '')),
                    'primary_skill' => trim((string) ($_POST['primary_skill'] ?? '')),
                    'skills' => trim((string) ($_POST['skills'] ?? '')),
                    'certificates' => trim((string) ($_POST['certificates'] ?? '')),
                    'interests' => trim((string) ($_POST['interests'] ?? '')),
                    'youth_classification' => trim((string) ($_POST['youth_classification'] ?? $profile['youth_classification'] ?? '')),
                    'specific_needs' => !empty($_POST['specific_needs']) && is_array($_POST['specific_needs'])
                        ? implode(', ', array_map('trim', $_POST['specific_needs']))
                        : null,
                    'is_sk_voter' => $_POST['is_sk_voter'] ?? null,
                    'is_national_voter' => $_POST['is_national_voter'] ?? null,
                    'voted_last_sk_election' => $_POST['voted_last_sk_election'] ?? null,
                    'attended_kk_assembly' => $_POST['attended_kk_assembly'] ?? null,
                    'kk_assembly_attendance_count' => ($_POST['attended_kk_assembly'] ?? '') === 'Yes'
                        ? ($_POST['kk_assembly_attendance_count'] ?? null)
                        : null,
                    'kk_assembly_absence_reason' => ($_POST['attended_kk_assembly'] ?? '') === 'No'
                        ? ($_POST['kk_assembly_absence_reason'] ?? null)
                        : null,
                ];

                $profileTypeForClassification = $data['youth_classification'] !== ''
                    ? ($data['youth_classification'] === 'Out of School Youth' ? 'OSY' : 'Regular')
                    : ($profile['profile_type'] ?? 'Regular');
                $data['profile_type'] = $profileTypeForClassification;
                if ($submittedDateOfBirth !== '' && $messageType !== 'error') {
                    $data['youth_age_group'] = Location::ageGroupFromAge((int) $calculatedAge);
                } else {
                    $data['youth_age_group'] = $profile['youth_age_group'] ?? null;
                }

                $profileImageFile = !empty($_FILES['profile_image']['name']) ? $_FILES['profile_image'] : null;
                $govtIdImageFile = !empty($_FILES['govt_id_image']['name']) ? $_FILES['govt_id_image'] : null;
                $certificationNames = $_FILES['certification_file']['name'] ?? [];
                $hasCertificationFiles = is_array($certificationNames)
                    ? count(array_filter($certificationNames, static fn($name) => is_string($name) && $name !== '')) > 0
                    : (is_string($certificationNames) && $certificationNames !== '');
                $certificationFile = $hasCertificationFiles ? $_FILES['certification_file'] : null;
                $certificateFile = !empty($_FILES['certificate_document']['name']) ? $_FILES['certificate_document'] : null;
                $removeCertificationIndices = $_POST['remove_certification_indices'] ?? [];
                if (!is_array($removeCertificationIndices)) {
                    $removeCertificationIndices = [];
                }
                $removeCertificate = isset($_POST['remove_certificate']);

                $result = $osyProfile->update(
                    $profile['id'],
                    $data,
                    $profileImageFile,
                    $govtIdImageFile,
                    $certificationFile,
                    $certificateFile,
                    $removeCertificationIndices,
                    $removeCertificate
                );
                if ($result['success']) {
                    $requestedBarangay = trim($_POST['barangay'] ?? '');
                    $transferRequested = false;
                    if (!$isUnapprovedProfile && $requestedBarangay !== '' && $requestedBarangay !== $profile['barangay']) {
                        $transfer = $osyProfile->requestBarangayTransfer(
                            $profile['id'],
                            $requestedBarangay,
                            $_SESSION['user_id'],
                            trim($_POST['transfer_remark'] ?? '')
                        );
                        if (!$transfer['success']) {
                            $message = $transfer['message'];
                            $messageType = 'error';
                            $isEditing = true;
                        } else {
                            $transferRequested = true;
                            $receivingSk = $database->fetchOne(
                                "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND status = 'Active' LIMIT 1",
                                [$requestedBarangay],
                                's'
                            );
                            if ($receivingSk) {
                                $notification->sendToUser(
                                    $receivingSk['id'],
                                    'Youth Barangay Transfer Awaiting Review',
                                    "{$firstName} {$lastName} is requesting a transfer from {$profile['barangay']} to {$requestedBarangay}.",
                                    'System',
                                    $profile['linked_user_id']
                                );
                            }
                        }
                    }

                    $resubmitted = false;
                    if (in_array($profile['verification_status'], ['Rejected', 'Declined', 'Action Required'], true)) {
                        $osyProfile->setVerificationStatus($profile['id'], 'Pending', 'Resubmitted by user');
                        if (($profile['status'] ?? '') === 'Deactivated' && ($profile['deactivation_reason'] ?? '') === 'Rejected during SK verification') {
                            $osyProfile->setStatus($profile['id'], 'Active');
                        }
                        $database->execute("UPDATE users SET status = 'Pending', is_active = 1 WHERE id = ? AND role = 'youth'", [$profile['linked_user_id']], 'i');
                        $_SESSION['status'] = 'Pending';
                        $resubmitted = true;
                    }

                    if ($resubmitted) {
                        $skChairman = $database->fetchOne(
                            "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND status = 'Active' LIMIT 1",
                            [$profile['barangay']],
                            's'
                        );
                        if ($skChairman) {
                            $notification->sendToUser(
                                $skChairman['id'],
                                'Resubmitted Youth Profile',
                                "Youth member {$firstName} {$lastName} has updated and resubmitted their profile for verification.",
                                'System',
                                $profile['linked_user_id']
                            );
                        }
                    }

                    $_SESSION['first_name'] = $firstName;
                    $_SESSION['last_name'] = $lastName;
                    $_SESSION['fullname'] = User::formatName([
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                    ]);
                    if ($email !== '') {
                        $_SESSION['email'] = $email;
                    }

                    if ($messageType !== 'error') {
                        $message = 'Profile updated successfully.'
                            . (!empty($result['warning']) ? ' ' . $result['warning'] : '')
                            . ($transferRequested ? ' Your barangay transfer is awaiting verification by the receiving SK Chairman.' : '')
                            . ($resubmitted ? ' Your profile has been resubmitted for verification.' : '');
                        $messageType = 'success';
                        $isEditing = false;
                    }
                    $profile = $osyProfile->getById($profile['id']);
                } else {
                    $message = $result['message'] ?? 'Error updating profile';
                    $messageType = 'error';
                    $isEditing = true;
                }
            }
        }
    }
}

$ref = new Reference($database);
$barangays = osy_ref_values($ref->getByCategory('barangay'), $profile['barangay'] ?? '');
$eduLevels = $ref->getEducationLevels($profile['education_level'] ?? '');
$govtIdTypes = $ref->getGovtIdTypes($profile['govt_id_type'] ?? '');
$skillSuggestions = osy_ref_values($ref->getByCategory('skills'), $profile['primary_skill'] ?? '');
$reasonSuggestions = osy_ref_values($ref->getByCategory('reason'), '');

$workStatusOptions = osy_ref_values(Location::workStatuses(), $profile['work_status'] ?? '');
$engagementStatusOptions = osy_ref_values(Location::engagementStatuses(), $profile['engagement_status'] ?? '');
$youthClassificationOptions = osy_ref_values(Location::youthClassifications(), $profile['youth_classification'] ?? '');
$specificNeedOptions = osy_ref_values(Location::specificNeedsOptions(), '');
$specificNeeds = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) ($profile['specific_needs'] ?? ''))
)));

$pendingTransfer = null;
if (!empty($profile['id'])) {
    try {
        $pendingTransfer = $database->fetchOne(
            "SELECT * FROM youth_barangay_transfers WHERE profile_id = ? AND status = 'Pending' LIMIT 1",
            [$profile['id']],
            'i'
        );
    } catch (Exception $e) {
        $pendingTransfer = null;
    }
}

$verificationStatus = $profile['verification_status'] ?? 'Pending';
$needsAction = in_array($verificationStatus, ['Declined', 'Rejected', 'Action Required'], true);
$isVerified = $verificationStatus === 'Verified';
$fullName = trim(($profile['first_name'] ?? '') . ' ' . ($profile['middle_name'] ?? '') . ' ' . ($profile['last_name'] ?? '') . ' ' . ($profile['suffix'] ?? ''));
$photoRaw = !empty($profile['image_path']) ? ltrim($profile['image_path'], '/') : '';
$photoSrc = $photoRaw ? '../api/thumb.php?w=320&src=' . rawurlencode($photoRaw) : '';
$govtDocumentUrl = 'youth-document.php?type=govt_id&profile_id=' . intval($profile['id']);
$certificationDocumentPaths = [];
if (!empty($profile['identity_document_path'])) {
    $decodedCertificationPaths = json_decode((string) $profile['identity_document_path'], true);
    $certificationDocumentPaths = is_array($decodedCertificationPaths)
        ? array_values(array_filter($decodedCertificationPaths, 'is_string'))
        : [(string) $profile['identity_document_path']];
}
$certificateDocumentPath = trim((string) ($profile['certificate_document_path'] ?? ''));
$certificateDocumentUrl = 'youth-document.php?type=certificate&profile_id=' . intval($profile['id']);
$imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$isGovtDocumentImage = !empty($profile['govt_id_image']) && in_array(strtolower(pathinfo($profile['govt_id_image'], PATHINFO_EXTENSION)), $imageExtensions, true);
$inputClass = 'w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 py-3 px-4 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-700';
$labelClass = 'block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1.5';

$matching = new Matching($database);
$applications = [];
if ($isVerified) {
    $applications = $matching->getApplicationsForOSY($profile['id']);
}
?>

<div id="real-content" class="max-w-6xl mx-auto pb-12 break-words">
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-8">
        <div>
            <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500 tracking-wider uppercase mb-2">
                <a href="dashboard.php" class="hover:text-blue-800">Account</a>
                <span class="material-symbols-outlined text-[14px]">chevron_right</span>
                <span class="text-blue-900">My Profile</span>
            </nav>
            <h1 class="text-3xl sm:text-4xl font-extrabold text-blue-900 tracking-tight"><?php echo $isEditing ? 'Edit Profile' : 'My Profile'; ?></h1>
            <p class="text-slate-600 dark:text-slate-400 mt-1"><?php echo $isEditing ? 'Update every detail of your youth record, including documents.' : 'Review your personal record and keep it complete for matching and verification.'; ?></p>
        </div>
        <?php if (!$isEditing): ?>
            <a href="my-profile.php?edit=1" class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-blue-900 hover:bg-blue-800 text-white rounded-xl font-bold text-sm shadow-lg shadow-blue-900/20">
                <span class="material-symbols-outlined text-base">edit</span>
                Edit all information
            </a>
        <?php else: ?>
            <a href="my-profile.php" class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-slate-100 dark:bg-slate-700 text-slate-800 dark:text-white rounded-xl font-bold text-sm">
                Cancel
            </a>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="mb-6 p-4 rounded-xl border <?php echo $messageType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800'; ?>">
            <p class="flex items-start gap-2 font-medium">
                <span class="material-symbols-outlined text-base mt-0.5"><?php echo $messageType === 'success' ? 'check_circle' : 'error'; ?></span>
                <span><?php echo htmlspecialchars($message); ?></span>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($needsAction && !empty($profile['verification_remark'])): ?>
        <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-2xl p-6 mb-8">
            <div class="flex gap-4">
                <span class="material-symbols-outlined text-red-600 text-2xl">warning</span>
                <div>
                    <h4 class="font-bold text-red-900 dark:text-red-300 mb-1">Action required</h4>
                    <p class="text-red-800 dark:text-red-200 text-sm mb-3">Your profile was declined. Update the information below and save to resubmit for verification.</p>
                    <div class="bg-white dark:bg-slate-800 rounded-lg p-4 border-l-4 border-red-500 text-sm italic text-slate-700 dark:text-slate-300">
                        <?php echo htmlspecialchars($profile['verification_remark']); ?>
                    </div>
                    <?php if (!$isEditing): ?>
                        <a href="my-profile.php?edit=1" class="inline-flex mt-4 px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold hover:bg-red-700">Edit and resubmit</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($pendingTransfer): ?>
        <div class="mb-8 rounded-2xl border border-amber-200 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-800 p-5">
            <p class="font-semibold text-amber-900 dark:text-amber-200">Barangay transfer pending</p>
            <p class="text-sm text-amber-800 dark:text-amber-300 mt-1">
                Requested move from <?php echo htmlspecialchars($pendingTransfer['from_barangay']); ?>
                to <?php echo htmlspecialchars($pendingTransfer['to_barangay']); ?>.
                Your current barangay stays the same until the receiving SK Chairman verifies it.
            </p>
        </div>
    <?php endif; ?>

    <?php if ($isEditing): ?>
        <form id="profileEditForm" method="POST" enctype="multipart/form-data" class="space-y-6">
            <input type="hidden" name="update_profile" value="1">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Photo and personal details</h2>
                    <p class="text-sm text-slate-500">This is the identity information used for verification.</p>
                </div>
                <div class="p-6 grid grid-cols-1 lg:grid-cols-[200px_1fr] gap-8">
                    <div class="text-center">
                        <div class="w-36 h-36 mx-auto rounded-full overflow-hidden border-4 border-white shadow-md bg-slate-100 dark:bg-slate-700 flex items-center justify-center">
                            <?php if ($photoSrc): ?>
                                <img id="profilePhotoPreview" src="<?php echo htmlspecialchars($photoSrc); ?>" alt="Profile photo" decoding="async" fetchpriority="high" class="w-full h-full object-cover">
                                <span id="profilePhotoPlaceholder" class="material-symbols-outlined text-5xl text-slate-400 hidden" aria-hidden="true">person</span>
                            <?php else: ?>
                                <img id="profilePhotoPreview" alt="Profile photo" class="w-full h-full object-cover hidden">
                                <span id="profilePhotoPlaceholder" class="material-symbols-outlined text-5xl text-slate-400" aria-hidden="true">person</span>
                            <?php endif; ?>
                        </div>
                        <label class="<?php echo $labelClass; ?> mt-4">Profile photo</label>
                        <input type="file" name="profile_image" id="profileImageInput" accept="image/jpeg,image/png,image/gif" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-full file:border-0 file:bg-blue-100 file:text-blue-800 file:font-semibold">
                        <p class="mt-1 text-[11px] text-slate-500">JPG, PNG, or GIF. Maximum file size: 5 MB.</p>
                    </div>
                    <div class="space-y-5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                            <div>
                                <label class="<?php echo $labelClass; ?>">First name *</label>
                                <input type="text" name="first_name" required maxlength="50" value="<?php echo htmlspecialchars($profile['first_name'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Middle name</label>
                                <input type="text" name="middle_name" maxlength="50" value="<?php echo htmlspecialchars($profile['middle_name'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Last name *</label>
                                <input type="text" name="last_name" required maxlength="50" value="<?php echo htmlspecialchars($profile['last_name'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Suffix</label>
                                <select name="suffix" class="<?php echo $inputClass; ?>">
                                    <option value="">None</option>
                                    <?php foreach (Location::suffixes() as $suffixOption): ?>
                                        <option value="<?php echo htmlspecialchars($suffixOption); ?>" <?php echo (($profile['suffix'] ?? '') === $suffixOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($suffixOption); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="<?php echo $labelClass; ?>">Email <span class="text-rose-500">*</span></label>
                                <input type="email" name="email" required value="<?php echo htmlspecialchars($profile['email'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Phone <span class="text-rose-500">*</span></label>
                                <input type="tel" name="phone" required inputmode="numeric" pattern="[0-9]{11}" maxlength="11" placeholder="09XXXXXXXXX" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                            <div>
                                <label class="<?php echo $labelClass; ?>">Date of birth <span class="text-rose-500">*</span></label>
                                <input type="date" name="date_of_birth" id="profileDob" required value="<?php echo htmlspecialchars($profile['date_of_birth'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Age</label>
                                <input type="number" name="age" id="profileAge" readonly value="<?php echo htmlspecialchars((string) ($profile['age'] ?? '')); ?>" class="<?php echo $inputClass; ?> bg-slate-100 dark:bg-slate-700 cursor-not-allowed">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Sex <span class="text-rose-500">*</span></label>
                                <select name="gender" required class="<?php echo $inputClass; ?>">
                                    <option value="">Select</option>
                                    <?php foreach (['Male', 'Female', 'Other'] as $genderOption): ?>
                                        <option value="<?php echo $genderOption; ?>" <?php echo (($profile['gender'] ?? '') === $genderOption) ? 'selected' : ''; ?>><?php echo $genderOption; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Civil status <span class="text-rose-500">*</span></label>
                                <select name="civil_status" required class="<?php echo $inputClass; ?>">
                                    <option value="">Select civil status</option>
                                    <?php foreach (osy_ref_values(['Single', 'Married', 'Widowed', 'Divorced', 'Separated', 'Annulled', 'Unknown', 'Live-in'], $profile['civil_status'] ?? '') as $civilOption): ?>
                                        <option value="<?php echo $civilOption; ?>" <?php echo (($profile['civil_status'] ?? '') === $civilOption) ? 'selected' : ''; ?>><?php echo $civilOption; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Address</h2>
                    <p class="text-sm text-slate-500">Select province, municipality, and barangay. Enter purok manually. Changing barangay starts a transfer request.</p>
                </div>
                <div class="p-6 space-y-4">
                    <?php
                    $selectedRegion = $profile['region'] ?? Location::DEFAULT_REGION;
                    $selectedProvince = $profile['province'] ?? Location::DEFAULT_PROVINCE;
                    $selectedMunicipality = $profile['municipality'] ?? Location::DEFAULT_MUNICIPALITY;
                    $selectedBarangay = $profile['barangay'] ?? '';
                    $selectedPurok = $profile['purok'] ?? ($profile['address'] ?? '');
                    $purokRequired = true;
                    $lockBarangay = $pendingTransfer ? ($profile['barangay'] ?? '') : null;
                    require __DIR__ . '/../includes/location-fields.php';
                    ?>
                    <?php if ($pendingTransfer): ?>
                        <p class="text-xs text-amber-700">You already have a pending transfer request.</p>
                    <?php else: ?>
                        <p class="text-xs text-slate-500">Changing barangay does not move you immediately. The receiving SK Chairman must verify the transfer.</p>
                    <?php endif; ?>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Reason for transfer (optional)</label>
                        <textarea name="transfer_remark" rows="2" <?php echo $pendingTransfer ? 'disabled' : ''; ?> placeholder="Why are you requesting a barangay transfer?" class="<?php echo $inputClass; ?>"></textarea>
                    </div>
                </div>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Education and current status</h2>
                </div>
                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="<?php echo $labelClass; ?>">Educational attainment <span class="text-rose-500">*</span></label>
                        <select name="education_level" required class="<?php echo $inputClass; ?>">
                            <option value="">Select educational attainment</option>
                            <?php foreach ($eduLevels as $eduOption): ?>
                                <option value="<?php echo htmlspecialchars($eduOption); ?>" <?php echo (($profile['education_level'] ?? '') === $eduOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($eduOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Course / field of study</label>
                        <input type="text" name="course" maxlength="255" value="<?php echo htmlspecialchars($profile['course'] ?? ''); ?>" placeholder="e.g., Information Technology" class="<?php echo $inputClass; ?>">
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Years of experience</label>
                        <input type="number" name="experience_years" min="0" max="2147483647" step="1" value="<?php echo htmlspecialchars((string) ($profile['experience_years'] ?? '')); ?>" placeholder="Enter 0 if you have no work experience" class="<?php echo $inputClass; ?>">
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Occupation</label>
                        <input type="text" name="occupation" maxlength="150" value="<?php echo htmlspecialchars($profile['occupation'] ?? ''); ?>" placeholder="e.g., Farmer, Student, Vendor" class="<?php echo $inputClass; ?>">
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Work status <span class="text-rose-500">*</span></label>
                        <select name="work_status" required class="<?php echo $inputClass; ?>">
                            <option value="">Select status</option>
                            <?php foreach ($workStatusOptions as $statusOption): ?>
                                <option value="<?php echo htmlspecialchars($statusOption); ?>" <?php echo (($profile['work_status'] ?? '') === $statusOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($statusOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Current engagement</label>
                        <select name="engagement_status" class="<?php echo $inputClass; ?>">
                            <option value="">Select engagement</option>
                            <?php foreach ($engagementStatusOptions as $engOption): ?>
                                <option value="<?php echo htmlspecialchars($engOption); ?>" <?php echo (($profile['engagement_status'] ?? '') === $engOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($engOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="<?php echo $labelClass; ?>">Reason not in school (if applicable)</label>
                        <input list="reasonSuggestions" type="text" name="reason_for_not_in_school" value="<?php echo htmlspecialchars($profile['reason_for_not_in_school'] ?? ''); ?>" placeholder="Financial problem, employment, family, etc." class="<?php echo $inputClass; ?>">
                        <datalist id="reasonSuggestions">
                            <?php foreach ($reasonSuggestions as $reasonOption): ?>
                                <option value="<?php echo htmlspecialchars($reasonOption); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="md:col-span-2">
                        <label class="<?php echo $labelClass; ?>">Youth classification <span class="text-rose-500">*</span></label>
                        <select name="youth_classification" id="youthClassification" required class="<?php echo $inputClass; ?>">
                            <option value="">Select classification</option>
                            <?php foreach ($youthClassificationOptions as $classificationOption): ?>
                                <option value="<?php echo htmlspecialchars($classificationOption); ?>" <?php echo (($profile['youth_classification'] ?? '') === $classificationOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($classificationOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2" id="specificNeedsField">
                        <span class="<?php echo $labelClass; ?>">Specific needs</span>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <?php foreach ($specificNeedOptions as $needOption): ?>
                                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" name="specific_needs[]" value="<?php echo htmlspecialchars($needOption); ?>" <?php echo in_array($needOption, $specificNeeds, true) ? 'checked' : ''; ?> class="rounded border-slate-300">
                                    <?php echo htmlspecialchars($needOption); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Voting and KK assembly participation</h2>
                </div>
                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php foreach ([
                        'is_sk_voter' => 'Registered SK voter',
                        'is_national_voter' => 'Registered national voter',
                        'voted_last_sk_election' => 'Voted in the last SK election',
                    ] as $fieldName => $fieldLabel): ?>
                        <div>
                            <label class="<?php echo $labelClass; ?>"><?php echo htmlspecialchars($fieldLabel); ?> <span class="text-rose-500">*</span></label>
                            <select name="<?php echo htmlspecialchars($fieldName); ?>" required class="<?php echo $inputClass; ?>">
                                <option value="">Not provided</option>
                                <?php foreach (['Yes', 'No'] as $yesNoOption): ?>
                                    <option value="<?php echo $yesNoOption; ?>" <?php echo (($profile[$fieldName] ?? '') === $yesNoOption) ? 'selected' : ''; ?>><?php echo $yesNoOption; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Attended a KK assembly <span class="text-rose-500">*</span></label>
                        <select name="attended_kk_assembly" id="attendedKkAssembly" required class="<?php echo $inputClass; ?>">
                            <option value="">Not provided</option>
                            <?php foreach (['Yes', 'No'] as $yesNoOption): ?>
                                <option value="<?php echo $yesNoOption; ?>" <?php echo (($profile['attended_kk_assembly'] ?? '') === $yesNoOption) ? 'selected' : ''; ?>><?php echo $yesNoOption; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="assemblyCountField">
                        <label class="<?php echo $labelClass; ?>">If yes, how many times?</label>
                        <select name="kk_assembly_attendance_count" class="<?php echo $inputClass; ?>">
                            <option value="">Select frequency</option>
                            <?php foreach (Location::kkAttendanceCounts() as $countOption): ?>
                                <option value="<?php echo htmlspecialchars($countOption); ?>" <?php echo (($profile['kk_assembly_attendance_count'] ?? '') === $countOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($countOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="assemblyReasonField">
                        <label class="<?php echo $labelClass; ?>">If no, why?</label>
                        <select name="kk_assembly_absence_reason" class="<?php echo $inputClass; ?>">
                            <option value="">Select reason</option>
                            <?php foreach (Location::kkAbsenceReasons() as $reasonOption): ?>
                                <option value="<?php echo htmlspecialchars($reasonOption); ?>" <?php echo (($profile['kk_assembly_absence_reason'] ?? '') === $reasonOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($reasonOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Skills, certifications, and goals</h2>
                    <p class="text-sm text-slate-500">These fields are used to match you with jobs and training.</p>
                </div>
                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2">
                        <label class="<?php echo $labelClass; ?>">Primary skill</label>
                        <input list="skillSuggestions" type="text" name="primary_skill" maxlength="100" value="<?php echo htmlspecialchars($profile['primary_skill'] ?? ''); ?>" placeholder="e.g. Welding, Culinary, Computer Literacy" class="<?php echo $inputClass; ?>">
                        <datalist id="skillSuggestions">
                            <?php foreach ($skillSuggestions as $skillOption): ?>
                                <option value="<?php echo htmlspecialchars($skillOption); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Additional skills</label>
                        <textarea name="skills" rows="3" placeholder="e.g., Computer Literacy, Food Preparation, Driving" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars($profile['skills'] ?? ''); ?></textarea>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Certifications (if any)</label>
                        <textarea name="certificates" rows="3" placeholder="e.g., TESDA NC II, Food Safety" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars($profile['certificates'] ?? ''); ?></textarea>
                    </div>
                    <div class="md:col-span-2">
                        <label class="<?php echo $labelClass; ?>">Interests / career goals</label>
                        <textarea name="interests" rows="3" placeholder="What work or training are you looking for?" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars($profile['interests'] ?? ''); ?></textarea>
                    </div>
                </div>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Government ID and supporting documents</h2>
                </div>
                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="<?php echo $labelClass; ?>">Government ID type</label>
                        <select name="govt_id_type" class="<?php echo $inputClass; ?>">
                            <option value="">Select ID type</option>
                            <?php foreach ($govtIdTypes as $idOption): ?>
                                <option value="<?php echo htmlspecialchars($idOption); ?>" <?php echo (($profile['govt_id_type'] ?? '') === $idOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($idOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Government ID number</label>
                        <input type="text" name="govt_id_number" maxlength="100" value="<?php echo htmlspecialchars($profile['govt_id_number'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Update government ID file</label>
                        <input type="file" name="govt_id_image" accept="image/jpeg,image/png,image/gif,application/pdf" class="block w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-full file:border-0 file:bg-blue-100 file:text-blue-800 file:font-semibold">
                        <p class="mt-1 text-xs text-slate-500">Maximum file size: 5 MB.</p>
                        <?php if (!empty($profile['govt_id_image'])): ?>
                            <a href="youth-document.php?type=govt_id&profile_id=<?php echo intval($profile['id']); ?>" target="_blank" class="inline-flex items-center gap-1 mt-2 text-sm font-semibold text-blue-700 hover:text-blue-800">
                                <span class="material-symbols-outlined text-base">open_in_new</span> View current ID
                            </a>
                        <?php else: ?>
                            <p class="mt-2 text-xs text-slate-500">No ID file uploaded yet.</p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Certificate of Residency / Indigency</label>
                        <input type="file" name="certificate_document" accept="image/jpeg,image/png,image/gif,image/webp,application/pdf" class="block w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-full file:border-0 file:bg-blue-100 file:text-blue-800 file:font-semibold">
                        <p class="mt-1 text-xs text-slate-500">Accepted: JPEG, PNG, GIF, WebP, or PDF. Maximum file size: 5 MB. Uploading a new certificate replaces the current one.</p>
                        <?php if ($certificateDocumentPath !== ''): ?>
                            <a href="<?php echo htmlspecialchars($certificateDocumentUrl); ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 mt-2 text-sm font-semibold text-blue-700 hover:text-blue-800">
                                <span class="material-symbols-outlined text-base">open_in_new</span> View current certificate
                            </a>
                            <label class="mt-2 flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                <input type="checkbox" name="remove_certificate" value="1" class="rounded border-slate-300">
                                Remove current certificate (unless replaced above)
                            </label>
                        <?php else: ?>
                            <p class="mt-2 text-xs text-slate-500">No certificate uploaded yet.</p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Certification / supporting documents</label>
                        <input type="file" name="certification_file[]" accept="image/jpeg,image/png,image/gif,image/webp,application/pdf" multiple class="block w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-full file:border-0 file:bg-blue-100 file:text-blue-800 file:font-semibold">
                        <p class="mt-1 text-xs text-slate-500">Accepted: JPEG, PNG, GIF, WebP, or PDF. Maximum file size: 5 MB per file. New files are added to the existing list.</p>
                        <?php if ($certificationDocumentPaths): ?>
                            <div class="mt-3 space-y-3">
                                <?php foreach ($certificationDocumentPaths as $documentIndex => $documentPath): ?>
                                    <?php
                                    $documentUrl = 'youth-document.php?type=certification&profile_id=' . intval($profile['id']) . '&index=' . $documentIndex;
                                    $isDocumentImage = in_array(strtolower(pathinfo($documentPath, PATHINFO_EXTENSION)), $imageExtensions, true);
                                    ?>
                                    <div class="flex items-center gap-3 rounded-lg border border-slate-200 dark:border-slate-600 p-2">
                                        <?php if ($isDocumentImage): ?>
                                            <a href="<?php echo htmlspecialchars($documentUrl); ?>" target="_blank" rel="noopener" class="shrink-0">
                                                <img src="<?php echo htmlspecialchars($documentUrl . '&w=96'); ?>" alt="Supporting document <?php echo $documentIndex + 1; ?>" loading="lazy" decoding="async" class="h-14 w-14 rounded object-cover" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
                                                <span class="hidden text-xs text-amber-700">Preview unavailable</span>
                                            </a>
                                        <?php else: ?>
                                            <a href="<?php echo htmlspecialchars($documentUrl); ?>" target="_blank" rel="noopener" class="shrink-0 text-blue-700 font-semibold">PDF <?php echo $documentIndex + 1; ?></a>
                                        <?php endif; ?>
                                        <span class="min-w-0 flex-1 truncate text-xs text-slate-600 dark:text-slate-300"><?php echo htmlspecialchars(basename($documentPath)); ?></span>
                                        <label class="flex shrink-0 items-center gap-1 text-xs text-red-700">
                                            <input type="checkbox" name="remove_certification_indices[]" value="<?php echo $documentIndex; ?>" class="rounded border-slate-300">
                                            Remove
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="mt-2 text-xs text-slate-500">No supporting document uploaded yet.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <div class="sticky bottom-4 z-20 flex flex-col-reverse sm:flex-row sm:justify-end gap-3 bg-white/90 dark:bg-slate-900/90 backdrop-blur rounded-2xl border border-slate-200 dark:border-slate-700 p-4 shadow-lg">
                <a href="my-profile.php" class="px-6 py-3 bg-slate-100 dark:bg-slate-700 text-slate-800 dark:text-white rounded-xl font-bold text-sm text-center">Cancel</a>
                <button id="saveProfileButton" type="submit" class="px-6 py-3 bg-blue-900 hover:bg-blue-800 text-white rounded-xl font-bold text-sm inline-flex items-center justify-center gap-2">
                    <span id="saveProfileIcon" class="material-symbols-outlined text-base">save</span>
                    <span id="saveProfileSpinner" class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" aria-hidden="true"></span>
                    <span id="saveProfileButtonText" aria-live="polite">Save all changes</span>
                </button>
            </div>
        </form>
    <?php else: ?>
        <div class="bg-gradient-to-br from-blue-900 to-blue-700 rounded-2xl p-6 sm:p-8 text-white mb-6 shadow-lg">
            <div class="flex flex-col sm:flex-row gap-6 items-start sm:items-center">
                <div id="profilePhotoContainer" class="w-28 h-28 rounded-full overflow-hidden border-4 border-white/20 bg-white/10 flex items-center justify-center shrink-0">
                    <?php if ($photoSrc): ?>
                        <img src="<?php echo htmlspecialchars($photoSrc); ?>" alt="Profile photo" decoding="async" fetchpriority="high" class="w-full h-full object-cover">
                    <?php else: ?>
                        <span class="material-symbols-outlined text-5xl text-white/70">person</span>
                    <?php endif; ?>
                </div>
                <div class="flex-1 min-w-0">
                    <h2 class="text-2xl sm:text-3xl font-extrabold break-words"><?php echo htmlspecialchars(osy_display($fullName, 'Youth member')); ?></h2>
                    <p class="text-blue-100 mt-1"><?php echo htmlspecialchars(osy_display($profile['email'] ?? '')); ?> · <?php echo htmlspecialchars(osy_display($profile['phone'] ?? '')); ?></p>
                    <div class="flex flex-wrap gap-2 mt-4">
                        <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold <?php echo $isVerified ? 'bg-emerald-400 text-emerald-950' : ($needsAction ? 'bg-red-200 text-red-900' : 'bg-amber-200 text-amber-950'); ?>">
                            <?php echo htmlspecialchars($verificationStatus); ?>
                        </span>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-white/15"><?php echo htmlspecialchars($_SESSION['status'] ?? 'Pending'); ?> account</span>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-white/15"><?php echo htmlspecialchars(osy_display($profile['barangay'] ?? '', 'No barangay')); ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Registration</p>
                <p class="mt-2 text-xl font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($verificationStatus); ?></p>
                <p class="text-xs text-slate-500 mt-1"><?php echo $isVerified ? 'Approved by SK Chairman' : ($needsAction ? 'Please correct and resubmit' : 'Awaiting SK Chairman review'); ?></p>
            </div>
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Account access</p>
                <p class="mt-2 text-xl font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($_SESSION['status'] ?? 'Pending'); ?></p>
                <p class="text-xs text-slate-500 mt-1"><?php echo (($_SESSION['status'] ?? '') === 'Active') ? 'You can use all youth features' : 'Limited access until approved'; ?></p>
            </div>
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Last updated</p>
                <p class="mt-2 text-xl font-bold text-slate-900 dark:text-white"><?php echo !empty($profile['updated_at']) ? date('M d, Y', strtotime($profile['updated_at'])) : '—'; ?></p>
                <p class="text-xs text-slate-500 mt-1">Keep this current for better matching</p>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-blue-800">badge</span> Personal information</h3>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">First name</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['first_name'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Middle name</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['middle_name'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Last name</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['last_name'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Suffix</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['suffix'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Date of birth</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo !empty($profile['date_of_birth']) ? htmlspecialchars(date('F d, Y', strtotime($profile['date_of_birth']))) : 'Not provided'; ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Age</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['age'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Sex</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['gender'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Civil status</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['civil_status'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Phone</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['phone'] ?? '')); ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-slate-500">Email</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1 break-all"><?php echo htmlspecialchars(osy_display($profile['email'] ?? '')); ?></dd>
                    </div>
                </dl>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-blue-800">home</span> Address</h3>
                <dl class="grid grid-cols-1 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Purok</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['purok'] ?? ($profile['address'] ?? ''))); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Region</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['region'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Barangay</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['barangay'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Municipality</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['municipality'] ?? Location::DEFAULT_MUNICIPALITY)); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Province</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['province'] ?? Location::DEFAULT_PROVINCE)); ?></dd>
                    </div>
                </dl>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-blue-800">school</span> Education and status</h3>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Educational attainment</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['education_level'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Course / field of study</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['course'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Years of experience</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo isset($profile['experience_years']) && $profile['experience_years'] !== '' ? htmlspecialchars((string) $profile['experience_years']) : 'Not provided'; ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Occupation</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['occupation'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Work status</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['work_status'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Current engagement</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['engagement_status'] ?? '')); ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-slate-500">Reason not in school</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['reason_for_not_in_school'] ?? '')); ?></dd>
                    </div>
                </dl>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-blue-800">fact_check</span> Youth survey information</h3>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Youth age group</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['youth_age_group'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Youth classification</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['youth_classification'] ?? '')); ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-slate-500">Specific needs</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['specific_needs'] ?? '')); ?></dd>
                    </div>
                    <?php foreach ([
                        'is_sk_voter' => 'Registered SK voter',
                        'is_national_voter' => 'Registered national voter',
                        'voted_last_sk_election' => 'Voted in the last SK election',
                        'attended_kk_assembly' => 'Attended a KK assembly',
                    ] as $fieldName => $fieldLabel): ?>
                        <div>
                            <dt class="text-slate-500"><?php echo htmlspecialchars($fieldLabel); ?></dt>
                            <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile[$fieldName] ?? '')); ?></dd>
                        </div>
                    <?php endforeach; ?>
                    <div>
                        <dt class="text-slate-500">KK assembly attendance</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['kk_assembly_attendance_count'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Reason for not attending</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['kk_assembly_absence_reason'] ?? '')); ?></dd>
                    </div>
                </dl>
            </section>

            <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-blue-800">workspace_premium</span> Skills and goals</h3>
                <dl class="grid grid-cols-1 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Primary skill</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['primary_skill'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Additional skills</dt>
                        <dd class="font-medium text-slate-900 dark:text-white mt-1 whitespace-pre-line"><?php echo htmlspecialchars(osy_display($profile['skills'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Certifications</dt>
                        <dd class="font-medium text-slate-900 dark:text-white mt-1 whitespace-pre-line"><?php echo htmlspecialchars(osy_display($profile['certificates'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Interests / career goals</dt>
                        <dd class="font-medium text-slate-900 dark:text-white mt-1 whitespace-pre-line"><?php echo htmlspecialchars(osy_display($profile['interests'] ?? '')); ?></dd>
                    </div>
                </dl>
            </section>
        </div>

        <section class="mt-6 bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
            <h3 class="font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2"><span class="material-symbols-outlined text-blue-800">id_card</span> Documents</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <div class="rounded-xl bg-slate-50 dark:bg-slate-700/40 p-4">
                    <p class="text-slate-500">Government ID</p>
                    <p class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['govt_id_type'] ?? '')); ?></p>
                    <p class="text-slate-600 dark:text-slate-300 mt-1">No. <?php echo htmlspecialchars(osy_display($profile['govt_id_number'] ?? '')); ?></p>
                    <?php if (!empty($profile['govt_id_image'])): ?>
                        <?php if ($isGovtDocumentImage): ?>
                            <a href="<?php echo htmlspecialchars($govtDocumentUrl); ?>" target="_blank" rel="noopener" class="group block mt-3" title="Open government ID in full size">
                                <img src="<?php echo htmlspecialchars($govtDocumentUrl . '&w=480'); ?>" alt="Government ID document" loading="lazy" decoding="async" class="w-full h-40 object-contain rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 group-hover:ring-2 group-hover:ring-blue-500 transition-all">
                                <span class="inline-flex items-center gap-1 mt-2 text-xs font-semibold text-blue-700 dark:text-blue-400"><span class="material-symbols-outlined text-sm">open_in_new</span> Click image to view full size</span>
                            </a>
                        <?php else: ?>
                            <a href="<?php echo htmlspecialchars($govtDocumentUrl); ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 mt-3 text-blue-700 font-semibold"><span class="material-symbols-outlined text-base">open_in_new</span> View ID file</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div class="rounded-xl bg-slate-50 dark:bg-slate-700/40 p-4">
                    <p class="text-slate-500">Certificate of Residency / Indigency</p>
                    <?php if ($certificateDocumentPath !== ''): ?>
                        <?php $isCertificateImage = in_array(strtolower(pathinfo($certificateDocumentPath, PATHINFO_EXTENSION)), $imageExtensions, true); ?>
                        <?php if ($isCertificateImage): ?>
                            <a href="<?php echo htmlspecialchars($certificateDocumentUrl); ?>" target="_blank" rel="noopener" class="group block mt-3" title="Open certificate in full size">
                                <img src="<?php echo htmlspecialchars($certificateDocumentUrl . '&w=480'); ?>" alt="Certificate of Residency or Indigency" loading="lazy" decoding="async" class="w-full h-40 object-contain rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 group-hover:ring-2 group-hover:ring-blue-500 transition-all">
                            </a>
                        <?php else: ?>
                            <a href="<?php echo htmlspecialchars($certificateDocumentUrl); ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 mt-3 text-blue-700 font-semibold">
                                <span class="material-symbols-outlined text-base">open_in_new</span> View certificate file
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="font-semibold text-slate-900 dark:text-white mt-1">Not provided</p>
                    <?php endif; ?>
                </div>
                <div class="rounded-xl bg-slate-50 dark:bg-slate-700/40 p-4">
                    <p class="text-slate-500">Certification / supporting document</p>
                    <?php if ($certificationDocumentPaths): ?>
                        <div class="grid grid-cols-2 gap-3 mt-3">
                            <?php foreach ($certificationDocumentPaths as $documentIndex => $documentPath): ?>
                                <?php $documentUrl = 'youth-document.php?type=certification&profile_id=' . intval($profile['id']) . '&index=' . $documentIndex; ?>
                                <?php $isDocumentImage = in_array(strtolower(pathinfo($documentPath, PATHINFO_EXTENSION)), $imageExtensions, true); ?>
                                <?php if ($isDocumentImage): ?>
                                    <a href="<?php echo htmlspecialchars($documentUrl); ?>" target="_blank" rel="noopener" class="group" title="Open supporting document in full size">
                                        <img src="<?php echo htmlspecialchars($documentUrl . '&w=320'); ?>" alt="Certification or supporting document <?php echo $documentIndex + 1; ?>" loading="lazy" decoding="async" class="w-full h-32 object-contain rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 group-hover:ring-2 group-hover:ring-blue-500 transition-all" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
                                        <span class="hidden text-xs text-amber-700">Preview unavailable. Use the document link to open the file.</span>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo htmlspecialchars($documentUrl); ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-blue-700 font-semibold"><span class="material-symbols-outlined text-base">open_in_new</span> View file <?php echo $documentIndex + 1; ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                        <p class="mt-2 text-xs text-slate-500">Click an image to view it in full size.</p>
                    <?php else: ?>
                        <p class="font-semibold text-slate-900 dark:text-white mt-1">Not provided</p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php if ($isVerified): ?>
            <section class="mt-6 bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-5 border-b border-slate-200 dark:border-slate-700">
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">My applications</h3>
                    <p class="text-sm text-slate-500">Opportunity matches linked to this profile.</p>
                </div>
                <div class="p-6">
                    <?php if (!empty($applications)): ?>
                        <div class="space-y-3">
                            <?php foreach ($applications as $app): ?>
                                <?php $isJobApplication = ($app['type'] ?? '') === 'Job Opening'; ?>
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200 dark:border-slate-600">
                                    <div>
                                        <p class="font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($app['title'] ?? $app['opp_title'] ?? 'Opportunity'); ?></p>
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
                                            <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold <?php echo $isJobApplication ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300' : 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300'; ?>">
                                                <?php echo $isJobApplication ? 'Job' : 'Training'; ?>
                                            </span>
                                            <?php if ($isJobApplication && $app['match_score'] !== null): ?>
                                                <span class="text-sm text-slate-500">Match score: <?php echo round((float) $app['match_score']); ?>%</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <span class="self-start px-3 py-1 rounded-full text-xs font-bold <?php echo ($app['status'] ?? '') === 'Accepted' ? 'bg-green-100 text-green-700' : (($app['status'] ?? '') === 'Rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700'); ?>">
                                        <?php echo htmlspecialchars($app['status'] ?? 'Pending'); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-slate-500">You have not applied to any opportunities yet. <a href="opportunities.php" class="text-blue-700 font-semibold hover:underline">Browse opportunities</a></p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($isEditing): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var dob = document.getElementById('profileDob');
            var age = document.getElementById('profileAge');
            if (dob && age) {
                dob.addEventListener('change', function() {
                    if (!dob.value) {
                        age.value = '';
                        return;
                    }
                    var birth = new Date(dob.value + 'T00:00:00');
                    var today = new Date();
                    var years = today.getFullYear() - birth.getFullYear();
                    var monthDifference = today.getMonth() - birth.getMonth();
                    if (monthDifference < 0 || (monthDifference === 0 && today.getDate() < birth.getDate())) years--;
                    age.value = years >= 0 ? years : '';
                });
            }
            var youthClassification = document.getElementById('youthClassification');
            var specificNeedsField = document.getElementById('specificNeedsField');
            var attendedKkAssembly = document.getElementById('attendedKkAssembly');
            var assemblyCountField = document.getElementById('assemblyCountField');
            var assemblyReasonField = document.getElementById('assemblyReasonField');
            function updateSurveyFields() {
                if (youthClassification && specificNeedsField) {
                    specificNeedsField.classList.toggle('hidden', youthClassification.value !== 'Youth w/ Specific needs');
                }
                if (attendedKkAssembly && assemblyCountField && assemblyReasonField) {
                    assemblyCountField.classList.toggle('hidden', attendedKkAssembly.value !== 'Yes');
                    assemblyReasonField.classList.toggle('hidden', attendedKkAssembly.value !== 'No');
                }
            }
            if (youthClassification) {
                youthClassification.addEventListener('change', function() {
                    if (youthClassification.value !== 'Youth w/ Specific needs' && specificNeedsField) {
                        specificNeedsField.querySelectorAll('input[type="checkbox"]').forEach(function(checkbox) {
                            checkbox.checked = false;
                        });
                    }
                    updateSurveyFields();
                });
            }
            if (attendedKkAssembly) attendedKkAssembly.addEventListener('change', updateSurveyFields);
            updateSurveyFields();

            var photoInput = document.getElementById('profileImageInput');
            var preview = document.getElementById('profilePhotoPreview');
            var placeholder = document.getElementById('profilePhotoPlaceholder');
            var editForm = document.getElementById('profileEditForm');
            var saveButton = document.getElementById('saveProfileButton');
            var saveButtonText = document.getElementById('saveProfileButtonText');
            var saveIcon = document.getElementById('saveProfileIcon');
            var saveSpinner = document.getElementById('saveProfileSpinner');

            if (editForm && saveButton) {
                editForm.addEventListener('submit', function() {
                    saveButton.disabled = true;
                    saveButton.classList.add('opacity-70', 'cursor-not-allowed');
                    if (saveButtonText) saveButtonText.textContent = 'Saving profile...';
                    if (saveIcon) saveIcon.classList.add('hidden');
                    if (saveSpinner) saveSpinner.classList.remove('hidden');
                });
            }

            if (photoInput && preview) {
                photoInput.addEventListener('change', function() {
                    var file = photoInput.files && photoInput.files[0];
                    if (!file) return;
                    preview.src = URL.createObjectURL(file);
                    preview.classList.remove('hidden');
                    if (placeholder) placeholder.classList.add('hidden');
                });
            }
        });
    </script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>