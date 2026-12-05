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
                $message_text = $_POST['custom_message'];
                $target_group = $_POST['target_group'];
                $send_sms = isset($_POST['send_sms']);
                $send_email = isset($_POST['send_email']);

                // Determine Recipients
                $recipients = [];
                if ($target_group === 'Specific' && !empty($_POST['specific_ids'])) {
                    foreach ($_POST['specific_ids'] as $id) {
                        $p = $osyProfile->getById(intval($id));
                        if ($p) $recipients[] = $p;
                    }
                } else {
                    // Map frontend groups to OSYProfile filters
                    $filters = [];
                    if ($target_group === 'OSY') {
                        $filters['profile_type'] = 'OSY';
                    } elseif ($target_group === 'Non-OSY') {
                        $filters['profile_type'] = 'Regular';
                    } elseif ($target_group === 'Unemployed') {
                        $filters['status'] = 'Unemployed';
                    } elseif ($target_group === 'In Training') {
                        $filters['status'] = 'In Training';
                    } elseif ($target_group === 'Employed') {
                        $filters['status'] = 'Employed';
                    }
                    $recipients = $osyProfile->getAll($filters);
                }

                require_once __DIR__ . '/../Classes/SmsService.php';
                require_once __DIR__ . '/../Classes/EmailService.php';
                $sms = new SmsService($database);
                $email = new EmailService($database);

                $sentCount = 0;
                foreach ($recipients as $r) {
                    $personalMsg = str_replace(['{{name}}', '{{opportunity}}'], [$r['first_name'], $opp['title']], $message_text);

                    if ($send_sms && !empty($r['phone'])) {
                        $sms->send($r['phone'], $personalMsg, 'New Vocational Opportunity: ' . $opp['title']);
                    }
                    if ($send_email && !empty($r['email'])) {
                        $email->send($r['email'], 'New Vocational Opportunity: ' . $opp['title'], "<p>" . nl2br(htmlspecialchars($personalMsg)) . "</p>");
                    }
                    $sentCount++;
                }

                if ($target_group === 'Specific') {
                    foreach ($recipients as $r) {
                        if (empty($r['active_linked_user_id'])) {
                            continue;
                        }
                        $notification->create([
                            'title' => 'Training Broadcast: ' . $opp['title'],
                            'message' => str_replace(['{{name}}', '{{opportunity}}'], [$r['first_name'], $opp['title']], $message_text),
                            'type' => 'Opportunity',
                            'recipient_type' => 'Specific',
                            'recipient_id' => $r['active_linked_user_id']
                        ]);
                    }
                } else {
                    $notification->create([
                        'title' => 'Training Broadcast: ' . $opp['title'],
                        'message' => $message_text,
                        'type' => 'Opportunity',
                        'recipient_type' => 'OSY'
                    ]);
                }

                $message = "Broadcast deployed to $sentCount recipients successfully!";
            }
        } elseif (isset($_POST['create_opportunity'])) {
            $result = $opportunity->create([
                'title' => $_POST['title'],
                'type' => $_POST['type'],
                'location' => $_POST['location'],
                'training_provider' => $_POST['training_provider'] ?? null,
                'duration' => $_POST['duration'] ?? null,
                'modality' => $_POST['modality'] ?? null,
                'compensation' => $_POST['compensation'] ?? null,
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
                'training_provider' => $_POST['training_provider'] ?? null,
                'duration' => $_POST['duration'] ?? null,
                'modality' => $_POST['modality'] ?? null,
                'compensation' => $_POST['compensation'] ?? null,
                'benefits' => $_POST['benefits'] ?? null,
                'certification' => $_POST['certification'] ?? null,
                'description' => $_POST['description'] ?? null,
                'total_slots' => $_POST['total_slots'],
                'deadline' => $_POST['deadline'],
                'status' => $_POST['status']
            ]);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: training-programs.php?success=updated');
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
                <option value="Open">Open — accepting applications</option>
                <option value="Training Started">In progress — training started</option>
                <option value="Pending">Pending — not open for applications</option>
                <option value="Closed">Closed — no longer accepting applications</option>
                <option value="Training Completed">Completed — training finished</option>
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

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Training Provider / Sponsor</label>
                <input type="text" name="training_provider" id="opp_training_provider"
                    placeholder="e.g., TESDA, LGU Mayor's Office, DOLE"
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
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
                    <option value="Open">Open — accepting applications</option>
                    <option value="Closed">Closed — no longer accepting applications</option>
                    <option value="Training Started">In progress — training started</option>
                    <option value="Training Completed">Completed — training finished</option>
                </select>
                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                    Closed stops new applications; it does not mean the training has ended. Use Completed when the training program is finished.
                </p>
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

<script>
    var opportunitiesData = {};
    var userRole = <?php echo json_encode($_SESSION['role']); ?>;

    function renderProgCard(opp) {
        const statusClasses = {
            Open: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
            Closed: 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
            'Training Started': 'bg-sky-100 text-sky-800 dark:bg-sky-900/30 dark:text-sky-300',
            'Training Completed': 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300'
        };
        const statusLabels = {
            Open: 'Open · accepting applications',
            Closed: 'Closed · applications ended',
            'Training Started': 'In progress · training started',
            'Training Completed': 'Completed · training finished',
            Pending: 'Pending · not open for applications'
        };
        const statusDescriptions = {
            Open: 'Youth can apply to this program.',
            Closed: 'Youth can no longer apply. The training itself may still be underway.',
            'Training Started': 'Training is underway for this program.',
            'Training Completed': 'The training program has been marked complete.',
            Pending: 'This program is pending and is not currently accepting applications.'
        };
        const statusCls = statusClasses[opp.status] || 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300';
        const statusLabel = statusLabels[opp.status] || opp.status;
        const deadline = opp.deadline ? new Date(opp.deadline).toLocaleDateString('en-US', {month:'short',day:'numeric',year:'numeric'}) : 'No deadline';
        
        let html = `
            <div class="prog-card bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700 hover:shadow-lg transition-all">
                <div class="p-6 border-b border-slate-200 dark:border-slate-700">
                    <div class="flex items-start justify-between mb-3">
                        <div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">${opp.type}</p>
                            <h3 class="text-xl font-bold text-slate-900 dark:text-white">${opp.title}</h3>
                        </div>
                        <span title="${statusDescriptions[opp.status] || 'Current program status.'}" class="px-3 py-1 ${statusCls} rounded-full text-xs font-bold">${statusLabel}</span>
                    </div>
                    <p class="text-sm text-slate-600 dark:text-slate-300 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">location_on</span> ${opp.location}
                    </p>
                </div>
                <div class="p-6 space-y-4">`;
                
        if (opp.description) html += `<p class="text-sm text-slate-600 dark:text-slate-300 line-clamp-2">${opp.description}</p>`;
        if (opp.training_provider) html += `<div><p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Provider</p><p class="text-lg font-bold text-slate-900 dark:text-white">${opp.training_provider}</p></div>`;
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
        html += `
                    <button type="button" onclick="deleteOpportunity(${opp.id})" class="py-2 px-3 hover:bg-red-100 dark:hover:bg-red-900/20 rounded-lg text-red-600 dark:text-red-400 transition-colors"><span class="material-symbols-outlined">delete</span></button>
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
                document.getElementById('opp_training_provider').value = opp.training_provider || '';
                document.getElementById('opp_duration').value = opp.duration || '';
                document.getElementById('opp_modality').value = opp.modality || '';
                document.getElementById('opp_certification').value = opp.certification || '';
                document.getElementById('opp_description').value = opp.description || '';
                document.getElementById('opp_status').value = opp.status;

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
            if (opp.training_provider) html +=
                `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Training Provider</p><p class="text-sm font-medium text-slate-800 dark:text-slate-200 mt-0.5 break-words">${opp.training_provider}</p></div>`;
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

        

        document.getElementById('opportunityForm')?.addEventListener('submit', function() {
            const submitBtn = document.getElementById('submitBtn');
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
