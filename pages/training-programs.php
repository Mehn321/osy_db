<?php
$pageTitle = 'Training Programs';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}
requireRole(['lydo', 'training_provider']);

$opportunity = new Opportunity($database);
$osyProfile = new OSYProfile($database);
$notification = new Notification($database);
$templates = $notification->getAllTemplates();
$message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
    } else {
        if (isset($_POST['broadcast_training'])) {
            $opp_id = intval($_POST['opportunity_id']);
            $opp = $opportunity->getById($opp_id);

            if (!$opp) {
                $message = 'Training opportunity not found.';
            } elseif ($_SESSION['role'] !== 'lydo' && (int) $opp['provider_id'] !== (int) $_SESSION['user_id']) {
                $message = 'You can only send broadcasts for your own training programs.';
            } elseif ($opp['type'] === 'Job Opening') {
                $message = 'Broadcasts can only be sent for training programs.';
            } else {
                $message_text = trim((string) ($_POST['custom_message'] ?? ''));
                $rawTargetGroup = $_POST['target_group'] ?? '';
                $target_group = is_string($rawTargetGroup) ? trim($rawTargetGroup) : '';
                $send_sms = isset($_POST['send_sms']);
                $send_email = isset($_POST['send_email']);

                $validTargetGroups = ['All', 'OSY', 'Non-OSY', 'Unemployed', 'In Training', 'Employed', 'Specific'];
                if (!in_array($target_group, $validTargetGroups, true)) {
                    $message = 'Choose a valid training broadcast audience.';
                } elseif ($message_text === '') {
                    $message = 'Enter a message before sending the training broadcast.';
                } elseif ($target_group === 'Specific' && empty($_POST['specific_ids'])) {
                    $message = 'Select at least one youth profile for a specific broadcast.';
                } else {
                    $recipients = [];
                    if ($target_group === 'Specific') {
                        $specificIds = is_array($_POST['specific_ids']) ? $_POST['specific_ids'] : [];
                        foreach ($specificIds as $id) {
                            $profileId = filter_var($id, FILTER_VALIDATE_INT);
                            if ($profileId !== false && $profileId > 0) {
                                $profile = $osyProfile->getById($profileId);
                                if ($profile) {
                                    $recipients[] = $profile;
                                }
                            }
                        }
                    } else {
                        $filters = [];
                        if ($target_group === 'OSY') {
                            $filters['profile_type'] = 'OSY';
                        } elseif ($target_group === 'Non-OSY') {
                            $filters['profile_type'] = 'Regular';
                        } elseif (in_array($target_group, ['Unemployed', 'In Training', 'Employed'], true)) {
                            $filters['status'] = $target_group;
                        }
                        $recipients = $osyProfile->getAll($filters);
                    }

                    if (!$recipients) {
                        $message = 'No youth profiles were found for the selected training broadcast audience.';
                    } else {
                        require_once __DIR__ . '/../Classes/TrainingBroadcastService.php';
                        $result = (new TrainingBroadcastService($database))->send(
                            $recipients,
                            (string) $opp['title'],
                            $message_text,
                            $send_sms,
                            $send_email,
                            (int) $_SESSION['user_id']
                        );
                        $message = $result['message'];
                    }
                }
            }
        } elseif (isset($_POST['create_opportunity'])) {
            $result = $opportunity->create([
                'title' => $_POST['title'],
                'type' => $_POST['type'],
                'location' => $_POST['location'],
                'tuition_fee' => $_POST['tuition_fee'] ?? '0',
                'duration' => $_POST['duration'] ?? null,
                'modality' => $_POST['modality'] ?? null,
                'benefits' => $_POST['benefits'] ?? null,
                'certification' => $_POST['certification'] ?? null,
                'description' => $_POST['description'] ?? null,
                'total_slots' => $_POST['total_slots'],
                'deadline' => $_POST['deadline']
            ]);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: training-programs.php?success=created');
                exit;
            }
        } elseif (isset($_POST['update_opportunity'])) {
            $result = $opportunity->update($_POST['opportunity_id'], [
                'title' => $_POST['title'],
                'type' => $_POST['type'],
                'location' => $_POST['location'],
                'tuition_fee' => $_POST['tuition_fee'] ?? '0',
                'duration' => $_POST['duration'] ?? null,
                'modality' => $_POST['modality'] ?? null,
                'benefits' => $_POST['benefits'] ?? null,
                'certification' => $_POST['certification'] ?? null,
                'description' => $_POST['description'] ?? null,
                'total_slots' => $_POST['total_slots'],
                'deadline' => $_POST['deadline'],
                'status' => $_POST['status'],
                'completed_student_ids' => json_decode((string) ($_POST['completed_student_ids'] ?? '[]'), true)
            ]);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: training-programs.php?success=updated');
                exit;
            }
        } elseif (isset($_POST['close_opportunity'])) {
            $result = $opportunity->update((int) ($_POST['opportunity_id'] ?? 0), ['status' => 'Closed']);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: training-programs.php?success=closed');
                exit;
            }
        } elseif (isset($_POST['delete_opportunity'])) {
            $result = $opportunity->delete($_POST['opportunity_id']);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: training-programs.php?success=deleted');
                exit;
            }
        }
    }
}

if (isset($_GET['success'])) {
    $actions = [
        'created' => 'Training program created successfully!',
        'updated' => 'Training program updated successfully!',
        'closed' => 'Training program closed successfully!',
        'deleted' => 'Training program deleted successfully!'
    ];
    $message = $actions[$_GET['success']] ?? 'Action completed!';
}

$filters = [
    'search' => $_GET['search'] ?? '',
    'category' => 'training',
    'type' => $_GET['type'] ?? 'All',
    'status' => $_GET['status'] ?? 'All'
];

if ($_SESSION['role'] === 'lydo') {
    $opportunities = $opportunity->getAll($filters);
} else {
    $opportunities = array_filter($opportunity->getByProvider($_SESSION['user_id']), function ($opp) use ($filters) {
        if ($opp['type'] === 'Job Opening') {
            return false;
        }
        if ($filters['type'] !== 'All' && $opp['type'] !== $filters['type']) {
            return false;
        }
        if ($filters['status'] !== 'All' && $opp['status'] !== $filters['status']) {
            return false;
        }
        if (!empty($filters['search'])) {
            $search = strtolower($filters['search']);
            return strpos(strtolower($opp['title'] . ' ' . $opp['location']), $search) !== false;
        }
        return true;
    });
}
$allProfiles = $osyProfile->getAll(); // For the recipient selection
$templates = $notification->getAllTemplates();

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10">
    <div class="space-y-1">
        <nav class="flex items-center gap-2 text-xs font-semibold text-slate-600 tracking-wider uppercase mb-2">
            <span>Programs</span>
            <span class="material-symbols-outlined text-[14px]">chevron_right</span>
            <span class="text-blue-900">Training Programs</span>
        </nav>
        <h1 class="text-4xl font-extrabold text-blue-900 tracking-tight">Training Programs</h1>
        <p class="text-slate-600 max-w-2xl">Manage vocational training programs available for youth
            upskilling.</p>
    </div>
    <div class="flex flex-col sm:flex-row gap-3">
        <button onclick="openCreateModal('Vocational Training')"
            class="px-6 py-3 bg-gradient-to-r from-purple-600 to-purple-500 text-white rounded-xl font-bold text-sm shadow-lg hover:shadow-xl transition-all flex items-center gap-2">
            <span class="material-symbols-outlined">school</span>
            Encode New Training
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div
        class="mb-6 p-4 <?php echo strpos($message, 'successfully') !== false || strpos($message, 'success') !== false ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl">
        <p
            class="<?php echo strpos($message, 'successfully') !== false || strpos($message, 'success') !== false ? 'text-green-800' : 'text-red-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base">check_circle</span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<!-- Filter Bar -->
<div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm mb-8">
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-4 items-end">
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Search</label>
            <input type="text" id="train_search" data-target=".train-card" data-filter-type="search" placeholder="Search training programs..."
                class="client-filter w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all" />
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Type</label>
            <input type="text" id="train_type" placeholder="Filter by type..."
                class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all" />
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Status</label>
            <select id="train_status" data-target=".train-card" data-filter-type="exact" data-filter-attr="status"
                class="client-filter w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all">
                <option value="All">All Status</option>
                <option value="Open">Open</option>
                <option value="Training Started">Training Started</option>
                <option value="Pending">Pending</option>
                <option value="Closed">Closed</option>
                <option value="Training Completed">Training Completed</option>
            </select>
        </div>
        <div class="flex gap-3">
            <a href="training-programs.php"
                class="w-full py-3 bg-slate-100 dark:bg-slate-700 text-slate-900 dark:text-white rounded-xl font-bold text-sm text-center hover:bg-slate-200 dark:hover:bg-slate-600 transition-all">Reset
                List</a>
        </div>
    </div>
</div>

<!-- Training Cards Grid -->
<div id="progCardsGrid" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <?php for ($i=0; $i<4; $i++): ?>
        <div class="bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700">
            <div class="p-6 border-b border-slate-200 dark:border-slate-700"><div class="skeleton-pulse h-4 w-24 rounded mb-2"></div><div class="skeleton-pulse h-6 w-48 rounded"></div></div>
            <div class="p-6 space-y-4"><div class="skeleton-pulse h-4 w-full rounded"></div><div class="skeleton-pulse h-4 w-3/4 rounded"></div><div class="skeleton-pulse h-16 w-full rounded mt-4"></div></div>
        </div>
    <?php endfor; ?>
</div>
<div id="progsLoading" class="hidden flex items-center justify-center gap-2 mt-4 text-sm text-slate-500">
    <span class="material-symbols-outlined text-base animate-spin">refresh</span> Loading training programs...
</div>

<!-- Create/Edit Training Program Modal -->
<div id="opportunityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) closeModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] my-auto flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden transform transition-all">
        <div class="px-5 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between flex-shrink-0 bg-slate-50 dark:bg-slate-700/50">
            <h3 id="modalTitle" class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">Create New Training Program</h3>
            <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg transition-colors">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form id="opportunityForm" method="POST" class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" id="opportunityId" name="opportunity_id">
            <input type="hidden" id="isUpdate" name="update_opportunity" value="0">
            <input type="hidden" name="completed_student_ids" id="completedStudentIds" value="[]">

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Title</label>
                <input type="text" name="title" id="opp_title" required
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Type</label>
                <input type="text" name="type" id="opp_type" required placeholder="e.g., Vocational Training, Technical Skills..."
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Location</label>
                <input type="text" name="location" id="opp_location" required
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Total Slots</label>
                    <input type="number" name="total_slots" id="opp_total_slots" min="1" required
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Deadline</label>
                    <input type="date" name="deadline" id="opp_deadline" required
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Duration</label>
                    <input type="text" name="duration" id="opp_duration" placeholder="e.g., 6 Months, 4 Weeks"
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Modality</label>
                    <select name="modality" id="opp_modality"
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                        <option value="">Select Modality</option>
                        <option value="Face-to-Face">Face-to-Face</option>
                        <option value="Online">Online</option>
                        <option value="Blended">Blended (Online + On-site)</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="opp_tuition_fee" class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Tuition Fee (₱)</label>
                <input type="number" name="tuition_fee" id="opp_tuition_fee" min="0" max="99999999.99" step="0.01" value="0" required
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Enter 0 if the training is free.</p>
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Certification Granted</label>
                <input type="text" name="certification" id="opp_certification" placeholder="e.g., TESDA NCII"
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Program Description</label>
                <textarea name="description" id="opp_description" rows="3"
                    placeholder="Details about the training program..."
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"></textarea>
            </div>

            <div id="statusContainer" class="hidden">
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Status</label>
                <select name="status" id="opp_status"
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    <option value="Open">Open</option>
                    <option value="Closed">Closed</option>
                    <option value="Training Started">Training Started</option>
                    <option value="Training Completed">Training Completed</option>
                </select>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Start the program before marking it completed.</p>
            </div>

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-700/50">
                <button type="button" onclick="closeModal()"
                    class="w-full sm:w-auto px-6 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors">
                    Cancel
                </button>
                <button type="submit" id="submitBtn"
                    class="w-full sm:w-auto px-6 py-2.5 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800 transition-colors">
                    Create Training Program
                </button>
            </div>
        </form>
    </div>
</div>

<div id="completionModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[60] overflow-y-auto p-3 sm:p-4 flex items-center justify-center">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-lg w-full max-h-[85vh] flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white">Record Training Outcomes</h3>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Select students who passed. Other students who started this program will be marked Did Not Pass.</p>
        </div>
        <div id="completionCandidates" class="p-5 overflow-y-auto flex-1 space-y-2" aria-live="polite">
            <p class="text-sm text-slate-500 dark:text-slate-400">Loading students...</p>
        </div>
        <div id="completionError" class="hidden px-5 pb-3 text-sm text-rose-700 dark:text-rose-300" role="alert"></div>
        <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-3">
            <button type="button" onclick="cancelTrainingCompletion()" class="px-4 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-sm font-bold">Cancel</button>
            <button type="button" id="retryCompletionLoad" onclick="loadCompletionCandidates()" class="hidden px-4 py-2.5 bg-amber-100 text-amber-800 rounded-xl text-sm font-bold">Retry</button>
            <button type="button" id="confirmTrainingCompletion" onclick="confirmTrainingCompletion()" class="px-4 py-2.5 bg-blue-900 text-white rounded-xl text-sm font-bold">Save Outcomes</button>
        </div>
    </div>
</div>

<!-- View Detail Modal -->
<div id="detailModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) document.getElementById('detailModal').classList.add('hidden')">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-lg w-full max-h-[90vh] my-auto flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden transform transition-all">
        <div class="px-5 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between flex-shrink-0 bg-slate-50 dark:bg-slate-700/50">
            <h3 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <span class="material-symbols-outlined text-blue-600 dark:text-blue-400">school</span>
                Training Program Details
            </h3>
            <button type="button" onclick="document.getElementById('detailModal').classList.add('hidden')"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg transition-colors">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 break-words min-w-0" id="detailContent"></div>
        <div class="px-5 sm:px-6 py-3.5 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-700/50 flex justify-end flex-shrink-0">
            <button type="button" onclick="document.getElementById('detailModal').classList.add('hidden')"
                class="w-full sm:w-auto px-5 py-2.5 bg-slate-200 dark:bg-slate-600 text-slate-800 dark:text-slate-200 rounded-xl text-sm font-semibold hover:bg-slate-300 dark:hover:bg-slate-500 transition-colors">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) closeDeleteModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full my-auto shadow-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6 transform transition-all">
        <div class="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 dark:bg-red-900/30 rounded-full mb-4">
            <span class="material-symbols-outlined text-red-600 dark:text-red-400">warning</span>
        </div>
        <h3 class="text-lg font-bold text-slate-900 dark:text-white text-center mb-2">Delete Training Program</h3>
        <p class="text-slate-600 dark:text-slate-300 text-center text-sm mb-6">Are you sure you want to delete this training program? This action cannot be undone.</p>
        <form method="POST" class="flex flex-col-reverse sm:flex-row gap-3">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" id="deleteOpportunityId" name="opportunity_id">
            <input type="hidden" name="delete_opportunity" value="1">
            <button type="button" onclick="closeDeleteModal()"
                class="w-full sm:flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors">
                Cancel
            </button>
            <button type="submit"
                class="w-full sm:flex-1 px-4 py-2.5 bg-red-600 text-white rounded-xl font-bold text-sm hover:bg-red-700 transition-colors">
                Delete
            </button>
        </form>
    </div>
</div>

<div id="closeOpportunityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) closeCloseModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full my-auto shadow-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6">
        <h3 class="text-lg font-bold text-slate-900 dark:text-white text-center mb-2">Close Training Program</h3>
        <p class="text-slate-600 dark:text-slate-300 text-center text-sm mb-6">This stops new registrations while keeping the program and its history.</p>
        <form method="POST" class="flex flex-col-reverse sm:flex-row gap-3">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" id="closeOpportunityId" name="opportunity_id">
            <input type="hidden" name="close_opportunity" value="1">
            <button type="button" onclick="closeCloseModal()" class="w-full sm:flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm">Cancel</button>
            <button type="submit" class="w-full sm:flex-1 px-4 py-2.5 bg-slate-700 text-white rounded-xl font-bold text-sm hover:bg-slate-800">Close Program</button>
        </form>
    </div>
</div>

<script>
    var opportunitiesData = {};
    var userRole = <?php echo json_encode($_SESSION['role']); ?>;
    let completionConfirmed = false;
    let completionOpportunityId = 0;

    function formatTuitionFee(value) {
        const amount = Number(value || 0);
        if (!Number.isFinite(amount) || amount <= 0) return 'Free';
        return `₱${amount.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    }

    function escapeCompletionText(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderProgCard(opp) {
        const statusClasses = {
            Open: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
            Closed: 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
            Pending: 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300',
            'Training Started': 'bg-sky-100 text-sky-800 dark:bg-sky-900/30 dark:text-sky-300',
            'Training Completed': 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300'
        };
        const statusCls = statusClasses[opp.status] || 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300';
        const statusLabel = opp.status || 'Unknown';
        const deadline = opp.deadline ? new Date(opp.deadline).toLocaleDateString('en-US', {month:'short',day:'numeric',year:'numeric'}) : 'No deadline';
        
        let html = `
            <div class="prog-card bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700 hover:shadow-lg transition-all">
                <div class="p-6 border-b border-slate-200 dark:border-slate-700">
                    <div class="flex items-start justify-between mb-3">
                        <div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">${opp.type}</p>
                            <h3 class="text-xl font-bold text-slate-900 dark:text-white">${opp.title}</h3>
                        </div>
                        <span class="px-2.5 py-1 ${statusCls} rounded-full text-xs font-bold">${statusLabel}</span>
                    </div>
                    <p class="text-sm text-slate-600 dark:text-slate-300 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">location_on</span> ${opp.location}
                    </p>
                </div>
                <div class="p-6 space-y-4">`;
                
        if (opp.description) html += `<p class="text-sm text-slate-600 dark:text-slate-300 line-clamp-2">${opp.description}</p>`;
        html += `<div><p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Tuition</p><p class="text-lg font-bold text-slate-900 dark:text-white">${formatTuitionFee(opp.tuition_fee)}</p></div>`;
        if (opp.certification) html += `<div><p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Certification</p><p class="text-sm text-slate-700 dark:text-slate-300">${opp.certification}</p></div>`;
        
        html += `
                    <div class="flex items-center justify-between pt-4 border-t border-slate-200 dark:border-slate-700">
                        <div>
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Deadline</p>
                            <p class="text-sm font-bold text-slate-900 dark:text-white">${deadline}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Slots</p>
                            <p class="text-sm font-bold text-slate-900 dark:text-white">${opp.total_slots} available</p>
                        </div>
                    </div>
                </div>
                <div class="px-6 py-4 bg-slate-100 dark:bg-slate-700 flex gap-2">
                    <button type="button" onclick="viewOpportunityDetail(${opp.id})" class="flex-1 py-2 px-3 bg-indigo-900 text-white rounded-lg text-sm font-semibold hover:bg-indigo-800 transition-colors flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-base">visibility</span> View Details
                    </button>`;
                    
        if (userRole !== 'lydo') {
            html += `<button type="button" onclick="openEditModal(${opp.id})" class="py-2 px-3 hover:bg-slate-200 dark:hover:bg-slate-600 rounded-lg text-slate-600 dark:text-slate-300 transition-colors"><span class="material-symbols-outlined">edit</span></button>`;
        }
        if (['Open', 'Pending'].includes(opp.status)) {
            html += `<button type="button" onclick="closeOpportunity(${opp.id})" title="Close training program" class="py-2 px-3 hover:bg-amber-100 dark:hover:bg-amber-900/20 rounded-lg text-amber-700 dark:text-amber-300 transition-colors"><span class="material-symbols-outlined">do_not_disturb_on</span></button>`;
        }
        html += `
                    <button type="button" onclick="deleteOpportunity(${opp.id})" title="Delete training program" class="py-2 px-3 hover:bg-red-100 dark:hover:bg-red-900/20 rounded-lg text-red-600 dark:text-red-400 transition-colors"><span class="material-symbols-outlined">delete</span></button>
                </div>
            </div>`;
        return html;
    }

    function renderProgResults(res) {
        const loader = document.getElementById('progsLoading');
        const container = document.getElementById('progCardsGrid');
        if (loader) loader.classList.add('hidden');
        if (!container) return;

        opportunitiesData = {};
        if (res.success && res.opportunities) {
            res.opportunities.forEach(opp => { opportunitiesData[opp.id] = opp; });
        }
        
        if (!res.success || !res.opportunities || !res.opportunities.length) {
            container.innerHTML = `<div class="lg:col-span-2 text-center py-16 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700"><span class="material-symbols-outlined text-5xl text-slate-300 mb-3">school</span><p class="text-slate-500 font-semibold text-lg">No training programs found</p></div>`;
            return;
        }
        
        const statusPriority = {
            Open: 0,
            'Training Started': 1,
            Pending: 2,
            Closed: 3,
            'Training Completed': 4
        };
        const prioritizedOpportunities = [...res.opportunities].sort((left, right) => {
            const leftPriority = statusPriority[left.status] ?? 2;
            const rightPriority = statusPriority[right.status] ?? 2;
            return leftPriority - rightPriority || String(left.title).localeCompare(String(right.title));
        });
        container.innerHTML = prioritizedOpportunities.map(renderProgCard).join('');
    }

    function loadProgs() {
        const searchVal = document.getElementById('train_search')?.value || '';
        const typeVal = document.getElementById('train_type')?.value || 'All';
        const statusVal = document.getElementById('train_status')?.value || 'All';
        
        const loader = document.getElementById('progsLoading');
        const container = document.getElementById('progCardsGrid');
        
        const skeletonHtml = `<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">` + 
            Array(4).fill(0).map(() => `
            <div class="bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700">
                <div class="p-6 border-b border-slate-200 dark:border-slate-700"><div class="skeleton-pulse h-4 w-24 rounded mb-2"></div><div class="skeleton-pulse h-6 w-48 rounded"></div></div>
                <div class="p-6 space-y-4"><div class="skeleton-pulse h-4 w-full rounded"></div><div class="skeleton-pulse h-4 w-3/4 rounded"></div><div class="skeleton-pulse h-16 w-full rounded mt-4"></div></div>
            </div>`).join('') + `</div>`;

        const url = `../api/get_opportunities_data.php?type=${encodeURIComponent(typeVal)}&search=${encodeURIComponent(searchVal)}&status=${encodeURIComponent(statusVal)}`;

        if (window.swr) {
            window.swr.fetch(url, {
                onSkeleton: () => {
                    if (loader) loader.classList.remove('hidden');
                    if (container) container.innerHTML = skeletonHtml;
                },
                onData: (res) => {
                    renderProgResults(res);
                },
                onError: (err) => {
                    console.error('Failed to load training programs:', err);
                    if (loader) loader.classList.add('hidden');
                    if (container) {
                        container.innerHTML = `<div class="lg:col-span-2 text-center py-16 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span class="material-symbols-outlined text-5xl text-rose-400 mb-3">error</span>
                            <p class="text-slate-600 font-semibold text-lg">Unable to load training programs</p>
                            <button onclick="loadProgs()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-lg text-sm font-semibold hover:bg-blue-800 transition">Try Again</button>
                        </div>`;
                    }
                }
            });
        } else {
            if (loader) loader.classList.remove('hidden');
            if (container) container.innerHTML = skeletonHtml;
            fetch(url)
                .then(r => r.json())
                .then(res => renderProgResults(res))
                .catch(err => {
                    console.error('Failed to load training programs:', err);
                    if (loader) loader.classList.add('hidden');
                    if (container) {
                        container.innerHTML = `<div class="lg:col-span-2 text-center py-16 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span class="material-symbols-outlined text-5xl text-rose-400 mb-3">error</span>
                            <p class="text-slate-600 font-semibold text-lg">Unable to load training programs</p>
                            <button onclick="loadProgs()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-lg text-sm font-semibold hover:bg-blue-800 transition">Try Again</button>
                        </div>`;
                    }
                });
        }
    }

    (function() {
        loadProgs();
        
        let debounce;
        var searchEl = document.getElementById('train_search');
        if (searchEl) {
            searchEl.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(loadProgs, 400); });
        }
        var typeEl = document.getElementById('train_type');
        if (typeEl) {
            typeEl.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(loadProgs, 400); });
            typeEl.addEventListener('change', loadProgs);
        }
        var statusEl = document.getElementById('train_status');
        if (statusEl) statusEl.addEventListener('change', loadProgs);
        
        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('create')) setTimeout(() => openCreateModal('Vocational Training'), 500);
        if (urlParams.get('edit_id')) setTimeout(() => openEditModal(parseInt(urlParams.get('edit_id'))), 500);
        if (urlParams.get('view_id')) setTimeout(() => viewOpportunityDetail(parseInt(urlParams.get('view_id'))), 500);
    })();


    function openCreateModal(type) {
            document.getElementById('modalTitle').textContent = 'Create New Training Program';
            document.getElementById('opp_type').value = type;
            document.getElementById('isUpdate').value = '0';
            document.getElementById('isUpdate').name = 'create_opportunity';
            document.getElementById('submitBtn').textContent = 'Create Training Program';
            document.getElementById('statusContainer').classList.add('hidden');
            document.getElementById('opportunityForm').reset();
            document.getElementById('opp_type').value = type;
            document.getElementById('completedStudentIds').value = '[]';
            completionConfirmed = false;
            document.getElementById('opportunityModal').classList.remove('hidden');
        }

        function openEditModal(id) {
            const opp = opportunitiesData[id];
            if (opp) {
                document.getElementById('modalTitle').textContent = 'Edit Training Program';
                document.getElementById('opportunityId').value = id;
                document.getElementById('isUpdate').value = '1';
                document.getElementById('isUpdate').name = 'update_opportunity';
                document.getElementById('submitBtn').textContent = 'Update Training Program';
                document.getElementById('statusContainer').classList.remove('hidden');

                document.getElementById('opp_title').value = opp.title;
                document.getElementById('opp_type').value = opp.type;
                document.getElementById('opp_location').value = opp.location;
                document.getElementById('opp_total_slots').value = opp.total_slots;
                document.getElementById('opp_deadline').value = opp.deadline;
                document.getElementById('opp_tuition_fee').value = Number(opp.tuition_fee || 0).toFixed(2);
                document.getElementById('opp_duration').value = opp.duration || '';
                document.getElementById('opp_modality').value = opp.modality || '';
                document.getElementById('opp_certification').value = opp.certification || '';
                document.getElementById('opp_description').value = opp.description || '';
                document.getElementById('opp_status').value = opp.status;
                document.querySelector('#opp_status option[value="Training Completed"]').disabled =
                    !['Training Started', 'Training Completed'].includes(opp.status);
                completionConfirmed = false;
                document.getElementById('completedStudentIds').value = '[]';

                document.getElementById('opportunityModal').classList.remove('hidden');
            }
        }

        function viewOpportunityDetail(id) {
            const opp = opportunitiesData[id];
            if (!opp) {
                console.error('Opportunity data not found for ID', id);
                return;
            }
            let html = `
                <div class="space-y-1">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider">Title</p>
                    <p class="font-bold text-slate-900 dark:text-white text-lg sm:text-xl leading-snug break-words">${opp.title}</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-3 border-t border-slate-100 dark:border-slate-700/50">
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Type</p>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200 mt-0.5 break-words">${opp.type}</p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Status</p>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200 mt-0.5">${opp.status}</p>
                    </div>
                </div>
                <div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Location</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 flex items-start gap-1 break-words">
                        <span class="material-symbols-outlined text-base flex-shrink-0 text-slate-400 mt-0.5">location_on</span>
                        <span>${opp.location}</span>
                    </p>
                </div>
            `;
            html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Tuition</p><p class="text-sm font-bold text-slate-800 dark:text-slate-200 mt-0.5 break-words">${formatTuitionFee(opp.tuition_fee)}</p></div>`;
            if (opp.duration || opp.modality) {
                html += `<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-2">
                    <div><p class="text-xs font-bold text-slate-500 uppercase">Duration</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.duration || 'N/A'}</p></div>
                    <div><p class="text-xs font-bold text-slate-500 uppercase">Modality</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.modality || 'N/A'}</p></div>
                </div>`;
            }
            if (opp.certification) html +=
                `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Certification Granted</p><p class="text-sm font-bold text-blue-900 dark:text-blue-400 mt-0.5 break-words">${opp.certification}</p></div>`;
            if (opp.description) html +=
                `<div class="pt-2"><p class="text-xs font-bold text-slate-500 uppercase mb-1">Program Description</p><div class="text-sm text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-700/30 p-3.5 rounded-xl border border-slate-100 dark:border-slate-700/50 whitespace-pre-wrap break-words leading-relaxed max-h-48 overflow-y-auto">${opp.description}</div></div>`;
            html += `
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Slots Available</p>
                        <p class="text-base font-bold text-slate-900 dark:text-white mt-0.5">${opp.total_slots}</p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Deadline</p>
                        <p class="text-base font-bold text-red-600 dark:text-red-400 mt-0.5">${opp.deadline}</p>
                    </div>
                </div>
            `;
            document.getElementById('detailContent').innerHTML = html;
            document.getElementById('detailModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('opportunityModal').classList.add('hidden');
        }

        function closeOpportunity(id) {
            document.getElementById('closeOpportunityId').value = id;
            document.getElementById('closeOpportunityModal').classList.remove('hidden');
        }

        function closeCloseModal() {
            document.getElementById('closeOpportunityModal').classList.add('hidden');
            document.getElementById('closeOpportunityId').value = '';
        }

        async function loadCompletionCandidates() {
            const list = document.getElementById('completionCandidates');
            const error = document.getElementById('completionError');
            const retry = document.getElementById('retryCompletionLoad');
            const confirm = document.getElementById('confirmTrainingCompletion');
            error.classList.add('hidden');
            retry.classList.add('hidden');
            confirm.disabled = true;
            list.innerHTML = '<p class="text-sm text-slate-500 dark:text-slate-400">Loading students...</p>';

            try {
                const response = await fetch(`../api/get_training_completion_candidates.php?opportunity_id=${completionOpportunityId}`, {
                    headers: {Accept: 'application/json'},
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (!response.ok || !result.success || !Array.isArray(result.candidates)) {
                    throw new Error(result.message || `Unable to load students (HTTP ${response.status}).`);
                }

                if (result.candidates.length === 0) {
                    list.innerHTML = '<p class="text-sm text-slate-500 dark:text-slate-400">No students are currently marked Training Started for this program.</p>';
                } else {
                    list.innerHTML = result.candidates.map(student => {
                        const fullName = `${student.first_name || ''} ${student.last_name || ''}`.trim();
                        const detail = student.barangay ? ` · ${escapeCompletionText(student.barangay)}` : '';
                        return `<label class="flex items-center gap-3 rounded-lg border border-slate-200 dark:border-slate-700 p-3 cursor-pointer">
                            <input type="checkbox" class="completion-pass-checkbox h-4 w-4 rounded text-blue-900" value="${Number(student.id)}">
                            <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">${escapeCompletionText(fullName)}${detail}</span>
                        </label>`;
                    }).join('');
                }
                confirm.disabled = false;
            } catch (loadError) {
                console.error('Failed to load training completion candidates:', loadError);
                list.innerHTML = '';
                error.textContent = loadError.message || 'Unable to load students. Please retry.';
                error.classList.remove('hidden');
                retry.classList.remove('hidden');
            }
        }

        function cancelTrainingCompletion() {
            const program = opportunitiesData[completionOpportunityId];
            if (program) {
                document.getElementById('opp_status').value = program.status;
            }
            document.getElementById('completedStudentIds').value = '[]';
            document.getElementById('completionModal').classList.add('hidden');
            completionConfirmed = false;
        }

        function confirmTrainingCompletion() {
            const selectedIds = Array.from(document.querySelectorAll('.completion-pass-checkbox:checked'))
                .map(checkbox => Number(checkbox.value))
                .filter(id => Number.isInteger(id) && id > 0);
            document.getElementById('completedStudentIds').value = JSON.stringify(selectedIds);
            completionConfirmed = true;
            document.getElementById('completionModal').classList.add('hidden');
            document.getElementById('opportunityForm').requestSubmit();
        }

        document.getElementById('opportunityForm')?.addEventListener('submit', function(event) {
            const submitBtn = document.getElementById('submitBtn');
            const opportunityId = Number(document.getElementById('opportunityId').value);
            const program = opportunitiesData[opportunityId];
            const isCompletingProgram = program
                && program.status !== 'Training Completed'
                && document.getElementById('opp_status').value === 'Training Completed';

            if (isCompletingProgram && !completionConfirmed) {
                event.preventDefault();
                completionOpportunityId = opportunityId;
                document.getElementById('completionModal').classList.remove('hidden');
                loadCompletionCandidates();
                return;
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving...';
            }
        });

        function deleteOpportunity(id) {
            const modal = document.getElementById('deleteModal');
            if (!modal.classList.contains('hidden')) {
                return;
            }

            document.getElementById('deleteOpportunityId').value = id;
            modal.classList.remove('hidden');
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.add('hidden');
            document.getElementById('deleteOpportunityId').value = '';
        }

    </script>
<style>.skeleton-pulse { background: linear-gradient(90deg,#e2e8f0 25%,#f1f5f9 50%,#e2e8f0 75%); background-size: 200% 100%; animation: skeleton-shimmer 1.4s ease-in-out infinite; display: block; } .dark .skeleton-pulse { background: linear-gradient(90deg,#1e293b 25%,#334155 50%,#1e293b 75%); background-size: 200% 100%; } @keyframes skeleton-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}</style>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
