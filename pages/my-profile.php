<?php

/**
 * Youth Personal Profile Management
 *
 * Allows youth to view and edit their own profile information.
 */

$pageTitle = 'My Profile';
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

// Sync session status with live database status
$userRow = $database->fetchOne("SELECT status, barangay FROM users WHERE id = ?", [$_SESSION['user_id']], 'i');
if ($userRow) {
    $_SESSION['status'] = $userRow['status'];
    if (!empty($userRow['barangay'])) {
        $_SESSION['barangay'] = $userRow['barangay'];
    }
}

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
        $calculatedAge = $profile['age'];

        if ($firstName === '' || $lastName === '') {
            $message = 'First name and last name are required.';
            $messageType = 'error';
            $isEditing = true;
        } else {
            if ($submittedDateOfBirth !== '') {
                $birthDate = DateTime::createFromFormat('Y-m-d', $submittedDateOfBirth);
                $today = new DateTime('today');
                if ($birthDate && $birthDate->format('Y-m-d') === $submittedDateOfBirth && $birthDate <= $today) {
                    $calculatedAge = $birthDate->diff($today)->y;
                } else {
                    $message = 'Please enter a valid date of birth.';
                    $messageType = 'error';
                    $isEditing = true;
                }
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
                    'purok' => trim($_POST['purok'] ?? $profile['purok'] ?? ''),
                    'province' => Location::isValidProvince(trim($_POST['province'] ?? '')) ? trim($_POST['province']) : ($profile['province'] ?? Location::DEFAULT_PROVINCE),
                    'municipality' => Location::isValidMunicipality(trim($_POST['province'] ?? Location::DEFAULT_PROVINCE), trim($_POST['municipality'] ?? '')) ? trim($_POST['municipality']) : ($profile['municipality'] ?? Location::DEFAULT_MUNICIPALITY),
                    'barangay' => $profile['barangay'],
                    'education_level' => $_POST['education_level'] ?? $profile['education_level'],
                    'occupation' => trim((string) ($_POST['occupation'] ?? '')),
                    'reason_for_not_in_school' => trim((string) ($_POST['reason_for_not_in_school'] ?? '')),
                    'engagement_status' => $_POST['engagement_status'] ?? $profile['engagement_status'],
                    'govt_id_type' => $_POST['govt_id_type'] ?? $profile['govt_id_type'],
                    'govt_id_number' => trim((string) ($_POST['govt_id_number'] ?? '')),
                    'primary_skill' => trim((string) ($_POST['primary_skill'] ?? '')),
                    'skills' => trim((string) ($_POST['skills'] ?? '')),
                    'interests' => trim((string) ($_POST['interests'] ?? '')),
                ];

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
                    $removeCertificationIndices = [null];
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
                    if ($requestedBarangay !== '' && $requestedBarangay !== $profile['barangay']) {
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
                        $database->execute("UPDATE users SET status = 'Pending' WHERE id = ? AND role = 'youth'", [$profile['linked_user_id']], 'i');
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

                    $_SESSION['fullname'] = trim($firstName . ' ' . $lastName);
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
$eduLevels = osy_ref_values($ref->getByCategory('education_level'), $profile['education_level'] ?? '');
if (empty($eduLevels)) {
    $eduLevels = osy_ref_values([
        'Elementary Undergraduate',
        'Elementary Graduate',
        'High School Undergraduate',
        'High School Graduate',
        'College Undergraduate',
        'College Graduate',
        'Vocational',
        'No Formal Education',
    ], $profile['education_level'] ?? '');
}
$govtIdTypes = osy_ref_values($ref->getByCategory('govt_id_type'), $profile['govt_id_type'] ?? '');
if (empty($govtIdTypes)) {
    $govtIdTypes = osy_ref_values([
        'National ID',
        'Passport',
        "Driver's License",
        'Voter ID',
        'PRC License',
        'Postal ID',
        'SSS',
        'PhilHealth',
        'Pag-IBIG',
    ], $profile['govt_id_type'] ?? '');
}
$skillSuggestions = osy_ref_values($ref->getByCategory('skills'), $profile['primary_skill'] ?? '');
$reasonSuggestions = osy_ref_values($ref->getByCategory('reason'), '');

$engagementOptions = osy_ref_values([
    'Unemployed',
    'Self-Employed',
    'Part-Time Work',
    'Full-Time Work',
    'In Training',
    'Studying',
    'Working',
    'Seeking Employment',
], $profile['engagement_status'] ?? '');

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
$photoSrc = !empty($profile['image_path']) ? '../' . ltrim($profile['image_path'], '/') : '';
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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isVerified) {
    $applications = $matching->getMatchesForOSY($profile['id']);
}
?>

<div id="skeleton-loader" class="max-w-6xl mx-auto pb-12">
    <div class="animate-pulse space-y-8">
        <div class="h-10 bg-slate-200 dark:bg-slate-700 rounded w-1/3"></div>
        <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-1/2"></div>
        <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded-2xl"></div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded-2xl"></div>
            <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded-2xl"></div>
            <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded-2xl"></div>
        </div>
        <div class="h-64 bg-slate-200 dark:bg-slate-700 rounded-2xl"></div>
    </div>
</div>
<div id="real-content" class="max-w-6xl mx-auto pb-12 hidden break-words">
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
                                <img id="profilePhotoPreview" src="<?php echo htmlspecialchars($photoSrc); ?>" alt="Profile photo" class="w-full h-full object-cover">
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
                                <label class="<?php echo $labelClass; ?>">Email</label>
                                <input type="email" name="email" value="<?php echo htmlspecialchars($profile['email'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                            <div>
                                <label class="<?php echo $labelClass; ?>">Phone</label>
                                <input type="tel" name="phone" maxlength="20" placeholder="09XXXXXXXXX" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                            <div>
                                <label class="<?php echo $labelClass; ?>">Date of birth</label>
                                <input type="date" name="date_of_birth" id="profileDob" value="<?php echo htmlspecialchars($profile['date_of_birth'] ?? ''); ?>" class="<?php echo $inputClass; ?>">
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
                                <label class="<?php echo $labelClass; ?>">Civil status</label>
                                <select name="civil_status" class="<?php echo $inputClass; ?>">
                                    <?php foreach (['Single', 'Married', 'Widowed', 'Solo Parent'] as $civilOption): ?>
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
                        <label class="<?php echo $labelClass; ?>">Educational attainment</label>
                        <select name="education_level" class="<?php echo $inputClass; ?>">
                            <option value="">Select educational attainment</option>
                            <?php foreach ($eduLevels as $eduOption): ?>
                                <option value="<?php echo htmlspecialchars($eduOption); ?>" <?php echo (($profile['education_level'] ?? '') === $eduOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($eduOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Occupation</label>
                        <input type="text" name="occupation" maxlength="150" value="<?php echo htmlspecialchars($profile['occupation'] ?? ''); ?>" placeholder="e.g., Farmer, Student, Vendor" class="<?php echo $inputClass; ?>">
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Engagement / work status</label>
                        <select name="engagement_status" class="<?php echo $inputClass; ?>">
                            <option value="">Select status</option>
                            <?php foreach ($engagementOptions as $statusOption): ?>
                                <option value="<?php echo htmlspecialchars($statusOption); ?>" <?php echo (($profile['engagement_status'] ?? '') === $statusOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($statusOption); ?></option>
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
                        <label class="<?php echo $labelClass; ?>">Skills / certifications</label>
                        <textarea name="skills" rows="4" placeholder="TESDA NC II, Food Safety, Computer Programming" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars($profile['skills'] ?? ''); ?></textarea>
                    </div>
                    <div>
                        <label class="<?php echo $labelClass; ?>">Interests / career goals</label>
                        <textarea name="interests" rows="4" placeholder="What work or training are you looking for?" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars($profile['interests'] ?? ''); ?></textarea>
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
                                                <img src="<?php echo htmlspecialchars($documentUrl); ?>" alt="Supporting document <?php echo $documentIndex + 1; ?>" loading="lazy" class="h-14 w-14 rounded object-cover" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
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
                        <img src="<?php echo htmlspecialchars($photoSrc); ?>" alt="Profile photo" class="w-full h-full object-cover">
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
                        <dt class="text-slate-500">Full name</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($fullName)); ?></dd>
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
                        <dt class="text-slate-500">Occupation</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['occupation'] ?? '')); ?></dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Engagement</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['engagement_status'] ?? '')); ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-slate-500">Reason not in school</dt>
                        <dd class="font-semibold text-slate-900 dark:text-white mt-1"><?php echo htmlspecialchars(osy_display($profile['reason_for_not_in_school'] ?? '')); ?></dd>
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
                        <dt class="text-slate-500">Skills / certifications</dt>
                        <dd class="font-medium text-slate-900 dark:text-white mt-1 whitespace-pre-line"><?php echo htmlspecialchars(osy_display($profile['skills'] ?? '')); ?></dd>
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
                                <img src="<?php echo htmlspecialchars($govtDocumentUrl); ?>" alt="Government ID document" loading="lazy" class="w-full h-40 object-contain rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 group-hover:ring-2 group-hover:ring-blue-500 transition-all">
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
                                <img src="<?php echo htmlspecialchars($certificateDocumentUrl); ?>" alt="Certificate of Residency or Indigency" loading="lazy" class="w-full h-40 object-contain rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 group-hover:ring-2 group-hover:ring-blue-500 transition-all">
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
                                        <img src="<?php echo htmlspecialchars($documentUrl); ?>" alt="Certification or supporting document <?php echo $documentIndex + 1; ?>" loading="lazy" class="w-full h-32 object-contain rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 group-hover:ring-2 group-hover:ring-blue-500 transition-all" onerror="this.onerror=null;this.classList.add('hidden');this.nextElementSibling.classList.remove('hidden');">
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
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200 dark:border-slate-600">
                                    <div>
                                        <p class="font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars($app['title'] ?? $app['opp_title'] ?? 'Opportunity'); ?></p>
                                        <p class="text-sm text-slate-500">Match score: <?php echo isset($app['match_score']) ? round((float) $app['match_score']) : 0; ?>%</p>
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
<?php if ($_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
    <script>
        (function() {
            var loader = document.getElementById('skeleton-loader');
            var content = document.getElementById('real-content');

            fetch('../api/get_my_profile.php')
                .then(function(res) {
                    return res.json();
                })
                .then(function(data) {
                    if (data.error) {
                        if (data.error === 'No profile found') {
                            window.location.href = 'youth-signup.php';
                        }
                        return;
                    }

                    if (loader) loader.style.display = 'none';
                    if (content) content.classList.remove('hidden');

                    var isEditing = <?php echo $isEditing ? 'true' : 'false'; ?>;
                    var profile = data.profile;

                    if (isEditing) {
                        var updateInput = function(name, val) {
                            var el = document.querySelector('input[name="' + name + '"], select[name="' + name + '"], textarea[name="' + name + '"]');
                            if (el) el.value = val || '';
                        };
                        updateInput('first_name', profile.first_name);
                        updateInput('middle_name', profile.middle_name);
                        updateInput('last_name', profile.last_name);
                        updateInput('suffix', profile.suffix);
                        updateInput('email', profile.email);
                        updateInput('phone', profile.phone);
                        updateInput('date_of_birth', profile.date_of_birth);
                        updateInput('age', profile.age);
                        updateInput('gender', profile.gender);
                        updateInput('civil_status', profile.civil_status);
                        updateInput('purok', profile.purok || profile.address);
                        updateInput('province', profile.province);
                        updateInput('municipality', profile.municipality);
                        updateInput('barangay', profile.barangay);
                        updateInput('education_level', profile.education_level);
                        updateInput('occupation', profile.occupation);
                        updateInput('engagement_status', profile.engagement_status);
                        updateInput('reason_for_not_in_school', profile.reason_for_not_in_school);
                        updateInput('primary_skill', profile.primary_skill);
                        updateInput('skills', profile.skills);
                        updateInput('interests', profile.interests);
                        updateInput('govt_id_type', profile.govt_id_type);
                        updateInput('govt_id_number', profile.govt_id_number);

                        var photoSrc = data.photoSrc;
                        var preview = document.getElementById('profilePhotoPreview');
                        var placeholder = document.getElementById('profilePhotoPlaceholder');
                        if (preview) {
                            if (photoSrc) {
                                preview.src = photoSrc;
                                preview.classList.remove('hidden');
                                if (placeholder) placeholder.classList.add('hidden');
                            } else {
                                preview.removeAttribute('src');
                                preview.classList.add('hidden');
                                if (placeholder) placeholder.classList.remove('hidden');
                            }
                        }
                    } else {
                        var photoContainer = document.getElementById('profilePhotoContainer');
                        var photoSrc = data.photoSrc;
                        if (photoContainer && photoSrc) {
                            var profilePhoto = photoContainer.querySelector('img');
                            if (!profilePhoto) {
                                profilePhoto = document.createElement('img');
                                profilePhoto.alt = 'Profile photo';
                                profilePhoto.className = 'w-full h-full object-cover';
                                photoContainer.replaceChildren(profilePhoto);
                            }
                            profilePhoto.onerror = function() {
                                var placeholder = document.createElement('span');
                                placeholder.className = 'material-symbols-outlined text-5xl text-white/70';
                                placeholder.textContent = 'person';
                                photoContainer.replaceChildren(placeholder);
                            };
                            profilePhoto.src = photoSrc;
                        }

                        var dts = document.querySelectorAll('#real-content dt');
                        for (var i = 0; i < dts.length; i++) {
                            var dt = dts[i];
                            var dd = dt.nextElementSibling;
                            if (!dd || dd.tagName !== 'DD') continue;

                            var label = dt.textContent.trim().toLowerCase();
                            var val = '';
                            if (label === 'full name') val = profile.first_name + ' ' + (profile.middle_name ? profile.middle_name + ' ' : '') + profile.last_name + ' ' + (profile.suffix || '');
                            else if (label === 'suffix') val = profile.suffix;
                            else if (label === 'date of birth') {
                                if (profile.date_of_birth) {
                                    var d = new Date(profile.date_of_birth);
                                    val = d.toLocaleDateString('en-US', {
                                        month: 'long',
                                        day: 'numeric',
                                        year: 'numeric'
                                    });
                                }
                            } else if (label === 'age') val = profile.age;
                            else if (label === 'gender') val = profile.gender;
                            else if (label === 'civil status') val = profile.civil_status;
                            else if (label === 'phone') val = profile.phone;
                            else if (label === 'email') val = profile.email;
                            else if (label === 'purok') val = profile.purok || profile.address;
                            else if (label === 'barangay') val = profile.barangay;
                            else if (label === 'municipality') val = profile.municipality;
                            else if (label === 'province') val = profile.province;
                            else if (label === 'educational attainment') val = profile.education_level;
                            else if (label === 'occupation') val = profile.occupation;
                            else if (label === 'engagement') val = profile.engagement_status;
                            else if (label === 'reason not in school') val = profile.reason_for_not_in_school;
                            else if (label === 'primary skill') val = profile.primary_skill;
                            else if (label === 'skills / certifications') val = profile.skills;
                            else if (label === 'interests / career goals') val = profile.interests;

                            if (val) dd.textContent = val;
                        }

                        var h2 = document.querySelector('#real-content h2.truncate');
                        if (h2) h2.textContent = profile.first_name + ' ' + profile.last_name;
                        var pEmailPhone = document.querySelector('#real-content .text-blue-100');
                        if (pEmailPhone) pEmailPhone.textContent = (profile.email || 'Not provided') + ' · ' + (profile.phone || 'Not provided');
                    }
                })
                .catch(function(err) {
                    console.error(err);
                    if (loader) loader.style.display = 'none';
                    if (content) content.classList.remove('hidden');
                });
        })();
    </script>
<?php else: ?>
    <script>
        (function() {
            var loader = document.getElementById('skeleton-loader');
            var content = document.getElementById('real-content');
            if (loader) loader.style.display = 'none';
            if (content) content.classList.remove('hidden');
        })();
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>