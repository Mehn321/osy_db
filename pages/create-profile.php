<?php
$pageTitle = 'Add New Profile';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../includes/staff-profile-helpers.php';

requireLogin();
requireRole(['lydo', 'sk_chairman']);

$message = '';
$messageType = '';
$requestedType = $_GET['type'] ?? 'OSY';
$profileType = in_array($requestedType, ['OSY', 'Regular'], true) ? $requestedType : 'OSY';
$ref = new Reference($database);

$draftProfile = [
    'profile_type' => $profileType,
    'region' => Location::DEFAULT_REGION,
    'province' => Location::DEFAULT_PROVINCE,
    'municipality' => Location::DEFAULT_MUNICIPALITY,
    'barangay' => ($_SESSION['role'] === 'sk_chairman') ? ($_SESSION['barangay'] ?? '') : '',
    'civil_status' => 'Single',
];

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_profile'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This form has already been submitted or the session expired. Please refresh the page and try again.';
        $messageType = 'error';
    } else {
        $osyProfile = new OSYProfile($database);
        $data = osy_collect_profile_post_data($_POST, $draftProfile, false);
        if ($_SESSION['role'] === 'sk_chairman') {
            $data['barangay'] = $_SESSION['barangay'] ?? '';
        }
        $data['profile_type'] = $data['profile_type'] ?: (
            ($data['youth_classification'] ?? '') === 'Out of School Youth' ? 'OSY' : $profileType
        );
        $data['created_by'] = $_SESSION['user_id'];
        $data['status'] = 'Active';
        $data['registration_status'] = 'Submitted';
        $data['verification_status'] = ($_SESSION['role'] === 'sk_chairman') ? 'Verified' : 'Pending';
        $data['consent_accepted'] = 1;
        $data['data_privacy_accepted'] = 1;

        $draftProfile = array_merge($draftProfile, $data);

        $validationError = osy_validate_staff_profile_data($data, false);
        if ($validationError !== null) {
            $message = $validationError;
            $messageType = 'error';
        } else {
            $result = $osyProfile->create($data);
            if ($result['success']) {
                $returnPage = ($_SESSION['role'] === 'sk_chairman') ? 'sk-barangay-youth.php' : 'profiles.php';
                header("Location: {$returnPage}?success=created");
                exit;
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
        }
    }
}

$formOptions = osy_staff_form_options($ref, $draftProfile);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-4xl mx-auto">
    <!-- Breadcrumb -->
    <nav class="text-sm text-slate-600 dark:text-slate-400 mb-6">
        <a href="dashboard.php" class="hover:text-blue-900">Dashboard</a>
        <span class="mx-2">›</span>
        <?php if ($_SESSION['role'] === 'sk_chairman'): ?>
            <a href="sk-barangay-youth.php" class="hover:text-blue-900">My Barangay</a>
        <?php else: ?>
            <a href="profiles.php" class="hover:text-blue-900">Profiles</a>
        <?php endif; ?>
        <span class="mx-2">›</span>
        <span class="text-blue-900 font-semibold">Add Profile</span>
    </nav>

    <?php if ($message): ?>
        <div class="mb-6 p-4 <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl text-sm">
            <p class="<?php echo $messageType === 'success' ? 'text-green-800' : 'text-red-800'; ?>"><?php echo htmlspecialchars($message); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="p-8 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">Register New <?php echo htmlspecialchars($profileType); ?></h2>
            <p class="text-slate-500 dark:text-slate-400 text-sm mt-1">Fill out the form below to add a new youth record to the system.</p>
        </div>

        <form method="POST" id="profile-form" class="p-8 space-y-6">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" name="create_profile" value="1">

            <?php
            $profile = $draftProfile;
            $isEditMode = false;
            $lockBarangay = ($_SESSION['role'] === 'sk_chairman') ? ($_SESSION['barangay'] ?? '') : null;
            $inputClass = 'w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white';
            $labelClass = 'block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2';
            require __DIR__ . '/../includes/staff-profile-fields.php';
            ?>

            <div class="flex justify-end gap-3 pt-6 border-t border-slate-200 dark:border-slate-700">
                <a href="<?php echo ($_SESSION['role'] === 'sk_chairman') ? 'sk-barangay-youth.php' : 'profiles.php'; ?>" class="px-6 py-3 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200">Cancel</a>
                <button type="submit" class="px-6 py-3 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800 shadow-lg shadow-blue-900/20 transition-all">Register Profile</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
