<?php
$pageTitle = 'Edit Profile';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../includes/staff-profile-helpers.php';

requireLogin();
requireRole(['lydo', 'sk_chairman']);

$profile_id = isset($_GET['id']) ? intval($_GET['id']) : intval($_POST['_profile_id'] ?? 0);
$osyProfile = new OSYProfile($database);
$message = '';
$messageType = '';

$profile = $profile_id > 0 ? $osyProfile->getById($profile_id) : null;
if (!$profile) {
    header('Location: dashboard.php?error=Profile not found');
    exit;
}

// Scoping check for SK Chairman on both GET and POST
if ($_SESSION['role'] === 'sk_chairman') {
    if (($profile['barangay'] ?? '') !== ($_SESSION['barangay'] ?? '')) {
        header('Location: sk-barangay-youth.php?error=unauthorized_barangay');
        exit;
    }
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
        $messageType = 'error';
    } else {
        $data = osy_collect_profile_post_data($_POST, $profile, true);
        if ($_SESSION['role'] === 'sk_chairman') {
            unset($data['barangay']);
        }

        $validationError = osy_validate_staff_profile_data($data, true);
        if ($validationError !== null) {
            $message = $validationError;
            $messageType = 'error';
            $profile = array_merge($profile, $data);
        } else {
            $result = $osyProfile->update($profile_id, $data);
            if ($result['success']) {
                $redirectTo = trim((string) ($_POST['_redirect_to'] ?? ''));
                if ($redirectTo === 'sk-barangay-youth.php' && $_SESSION['role'] === 'sk_chairman') {
                    header('Location: sk-barangay-youth.php?success=updated');
                } elseif ($redirectTo === 'profiles.php' && $_SESSION['role'] === 'lydo') {
                    header('Location: profiles.php?success=updated');
                } else {
                    header("Location: profile-detail.php?id={$profile_id}&success=updated");
                }
                exit;
            } else {
                $message = $result['message'];
                $messageType = 'error';
                $profile = array_merge($profile, $data);
            }
        }
    }
}

$ref = new Reference($database);
$formOptions = osy_staff_form_options($ref, $profile);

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
        <a href="profile-detail.php?id=<?php echo $profile_id; ?>" class="hover:text-blue-900"><?php echo htmlspecialchars(Location::formatFullName($profile)); ?></a>
        <span class="mx-2">›</span>
        <span class="text-blue-900 font-semibold">Edit</span>
    </nav>

    <?php if ($message): ?>
        <div class="mb-6 p-4 <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl text-sm">
            <p class="<?php echo $messageType === 'success' ? 'text-green-800' : 'text-red-800'; ?>"><?php echo htmlspecialchars($message); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="p-8 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
            <h2 class="text-2xl font-bold text-slate-900 dark:text-white">Edit Profile Details</h2>
            <p class="text-slate-500 dark:text-slate-400 text-sm mt-1">Update personal, demographic, and skills information for <?php echo htmlspecialchars($profile['first_name']); ?>.</p>
        </div>

        <form method="POST" id="edit-form" class="p-8 space-y-6">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" name="update_profile" value="1">
            <input type="hidden" name="_profile_id" value="<?php echo $profile_id; ?>">

            <?php
            $isEditMode = true;
            $lockBarangay = ($_SESSION['role'] === 'sk_chairman') ? ($profile['barangay'] ?? '') : null;
            $inputClass = 'w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white';
            $labelClass = 'block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2';
            require __DIR__ . '/../includes/staff-profile-fields.php';
            ?>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pt-6 border-t border-slate-200 dark:border-slate-700">
                <p class="text-sm text-slate-500 dark:text-slate-400">
                    Account / Profile Status: <strong class="text-slate-700 dark:text-slate-200"><?php echo htmlspecialchars($profile['display_status'] ?? $profile['status'] ?? 'Active'); ?></strong>
                </p>
                <div class="flex justify-end gap-3">
                    <a href="profile-detail.php?id=<?php echo $profile_id; ?>" class="px-6 py-3 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200">Cancel</a>
                    <button type="submit" class="px-6 py-3 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800 shadow-lg shadow-blue-900/20 transition-all">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
