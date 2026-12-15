<?php
$pageTitle = 'Opportunity Applications';
require_once __DIR__ . '/../init.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Only the listing owner or LYDO may view applicants or make decisions.
requireRole(['training_provider', 'employer', 'lydo']);

// Training providers may open the page without a selected program and choose one below.
$opportunityId = isset($_GET['opportunity_id']) && ctype_digit($_GET['opportunity_id'])
    ? (int)$_GET['opportunity_id']
    : 0;

$providerPrograms = [];
$isTrainingProvider = ($_SESSION['role'] === 'training_provider');
$isEmployer = ($_SESSION['role'] === 'employer');
$providerIdentity = $isEmployer
    ? $database->fetchOne(
        "SELECT official_provider_key, status, is_active
         FROM users
         WHERE id = ? AND role = 'employer'
         LIMIT 1",
        [(int) $_SESSION['user_id']],
        'i'
    )
    : null;
$isPesoEmployer = $providerIdentity
    && strtolower(trim((string) ($providerIdentity['official_provider_key'] ?? ''))) === 'peso'
    && ($providerIdentity['status'] ?? '') === 'Active'
    && (int) ($providerIdentity['is_active'] ?? 0) === 1;
if ($isEmployer) {
    $pageTitle = 'Job Applicants';
} elseif ($isTrainingProvider) {
    $pageTitle = 'Program Applicants';
}
$providerSelectorClasses = $isEmployer
    ? 'border-amber-100 bg-amber-50 dark:border-amber-900/40 dark:bg-amber-900/20'
    : 'border-indigo-100 bg-indigo-50 dark:border-indigo-900/40 dark:bg-indigo-900/20';
$providerLabelClasses = $isEmployer
    ? 'text-amber-900 dark:text-amber-300'
    : 'text-indigo-900 dark:text-indigo-300';

if ($isTrainingProvider) {
    $opportunityObj = new Opportunity($database);
    $providerPrograms = array_values(array_filter(
        $opportunityObj->getOpportunityOptions((int) $_SESSION['user_id']),
        static fn(array $program): bool => $program['type'] !== 'Job Opening'
    ));
    $trainingProgramStatusPriority = [
        'Open' => 0,
        'Training Started' => 1,
        'Pending' => 2,
        'Closed' => 3,
        'Training Completed' => 4,
    ];
    usort($providerPrograms, static function (array $left, array $right) use ($trainingProgramStatusPriority): int {
        $leftPriority = $trainingProgramStatusPriority[$left['status'] ?? ''] ?? 2;
        $rightPriority = $trainingProgramStatusPriority[$right['status'] ?? ''] ?? 2;
        if ($leftPriority !== $rightPriority) {
            return $leftPriority <=> $rightPriority;
        }
        return strcasecmp((string) ($left['title'] ?? ''), (string) ($right['title'] ?? ''));
    });
    if ($opportunityId <= 0) {
        $opportunityId = (int) ($providerPrograms[0]['id'] ?? 0);
    }
} elseif ($isEmployer) {
    $opportunityObj = new Opportunity($database);
    $providerPrograms = array_values(array_filter(
        $opportunityObj->getOpportunityOptions((int) $_SESSION['user_id']),
        static fn(array $program): bool => $program['type'] === 'Job Opening'
    ));
    if ($opportunityId <= 0) {
        $opportunityId = (int) ($providerPrograms[0]['id'] ?? 0);
    }
}

if ($opportunityId <= 0) {
    require_once __DIR__ . '/../includes/header.php';
    $postingTypeLabel = $isEmployer ? 'Job Opportunities' : 'Training Programs';
    $createPage = $isEmployer ? 'job-openings.php' : 'training-programs.php';
    echo '<div class="max-w-4xl mx-auto py-16 px-4 text-center">
        <span class="material-symbols-outlined text-6xl text-slate-300 dark:text-slate-600 mb-3">folder_open</span>
        <h2 class="text-2xl font-bold text-slate-800 dark:text-white">No ' . htmlspecialchars($postingTypeLabel) . ' Found</h2>
        <p class="text-slate-500 dark:text-slate-400 mt-2 max-w-md mx-auto">You haven\'t posted any ' . strtolower($postingTypeLabel) . ' yet. Once you post one, applicants and recommendations will appear here.</p>
        <div class="mt-6">
            <a href="' . $createPage . '" class="inline-flex items-center gap-2 px-6 py-3 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800 transition-all shadow-md">
                <span class="material-symbols-outlined text-base">add</span>
                <span>Post ' . ($isEmployer ? 'a Job Opportunity' : 'a Training Program') . '</span>
            </a>
        </div>
    </div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// Fetch opportunity details (optional, for header)
$opportunity = $database->fetchOne('SELECT * FROM opportunities WHERE id = ?', [$opportunityId], 'i');
if (!$opportunity) {
    require_once __DIR__ . '/../includes/header.php';
    echo '<div class="max-w-4xl mx-auto py-16 px-4 text-center"><h2 class="text-xl font-bold text-slate-800 dark:text-white">Posting Not Found</h2></div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}
if ($_SESSION['role'] !== 'lydo' && (int) $opportunity['provider_id'] !== (int) $_SESSION['user_id']) {
    http_response_code(403);
    exit('Access denied. You can only view applications for your own postings.');
}
$isTrainingOpportunity = $opportunity['type'] !== 'Job Opening';
$trainingOpportunityStatusClasses = [
    'Open' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300',
    'Closed' => 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200',
    'Pending' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300',
    'Training Started' => 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800 dark:bg-sky-900/30 dark:text-sky-300',
    'Training Completed' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300',
];
$currentTrainingStatus = (string) ($opportunity['status'] ?? 'Unknown');
$selectedTrainingStatus = [
    'label' => $currentTrainingStatus,
    'class' => $trainingOpportunityStatusClasses[$currentTrainingStatus]
        ?? 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200',
];
$notificationApplicationStatuses = $isTrainingOpportunity
    ? ['Pending', 'Accepted', 'Rejected', 'Cancelled', 'Training Started', 'Training Completed', 'Did Not Pass']
    : ['Pending', 'Accepted', 'Rejected', 'Cancelled', 'Hired', 'Fired'];

// Retrieve applications query removed, using AJAX now
require_once __DIR__ . '/../Classes/Reference.php';
$refClass = new Reference($database);
$refBarangays = $refClass->getByCategory('barangay');
$refEduLevels = $refClass->getByCategory('education_level');

require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-5xl mx-auto py-6">
    <?php if ($isTrainingProvider || $isEmployer): ?>
        <div class="mb-6 rounded-xl border p-4 <?php echo $providerSelectorClasses; ?>">
            <label for="programSelector" class="block text-xs font-bold uppercase tracking-wide mb-2 <?php echo $providerLabelClasses; ?>">
                <?php echo $isEmployer ? 'Selected Job Opportunity' : 'Selected Training Program'; ?>
            </label>
            <div class="flex w-full items-center gap-3">
                <select id="programSelector" onchange="if (this.value) window.location.href = 'opportunity-applications.php?opportunity_id=' + this.value" class="w-full min-w-0 max-w-xl flex-1 rounded-lg border border-indigo-200 bg-white px-3 py-2.5 text-sm text-slate-900 dark:border-indigo-800 dark:bg-slate-800 dark:text-white">
                    <?php foreach ($providerPrograms as $program): ?>
                        <option value="<?php echo (int) $program['id']; ?>" <?php echo (int) $program['id'] === $opportunityId ? 'selected' : ''; ?>><?php echo htmlspecialchars($program['title']); ?><?php if ($isTrainingProvider): ?> (<?php echo htmlspecialchars((string) ($program['status'] ?? 'Unknown')); ?>)<?php endif; ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($isTrainingProvider): ?>
                    <div class="ml-auto shrink-0" role="status" aria-label="Selected training program status">
                        <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-bold <?php echo $selectedTrainingStatus['class']; ?>">
                            <?php echo htmlspecialchars($selectedTrainingStatus['label']); ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <p class="mt-2 text-xs <?php echo $providerLabelClasses; ?>">
                Review applicants and recommendations for the selected <?php echo $isEmployer ? 'job opportunity' : 'training program'; ?>.
            </p>
        </div>
    <?php endif; ?>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                <?= $isEmployer ? 'Job Applicants' : ($isTrainingProvider ? 'Program Applicants' : 'Opportunity Applications') ?> for "<?= htmlspecialchars($opportunity['title']) ?>"
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                <?= $isEmployer
                    ? 'Review applicants for your job opportunity, update hiring decisions, and send candidate notifications.'
                    : ($isTrainingProvider
                        ? 'Review applicants for your training program, track training progress, and send program updates.'
                        : 'Review candidate submissions, filter applicants, and send notifications.') ?>
            </p>
        </div>
        <?php if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)): ?>
            <div class="flex items-center gap-3">
                <button type="button" id="openNotifyModalBtn" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-900 text-white rounded-xl font-semibold text-sm hover:bg-blue-800 shadow-sm transition-all">
                    <span class="material-symbols-outlined text-base">send</span>
                    <span>Send Notification</span>
                    <span id="headerSelectedBadge" class="hidden px-2 py-0.5 text-xs bg-blue-700 text-white rounded-full font-bold">0</span>
                </button>
            </div>
        <?php endif; ?>
    </div>

    <?php if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)): ?>
        <!-- Notification Composer Modal -->
        <div id="notifyComposerModal" class="fixed inset-0 z-50 hidden bg-black/60 backdrop-blur-sm overflow-y-auto flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-2xl w-full shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="p-5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-blue-900 dark:text-blue-400 text-xl">forward_to_inbox</span>
                        <h3 class="font-bold text-slate-900 dark:text-white text-lg">Send Notification to Applicants</h3>
                    </div>
                    <button type="button" id="closeNotifyModalBtn" class="p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 rounded-lg">
                        <span class="material-symbols-outlined text-xl">close</span>
                    </button>
                </div>
                <form id="providerNotificationForm" class="p-6 space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
                    <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                    <input type="hidden" name="opportunity_id" value="<?php echo (int) $opportunityId; ?>">

                    <div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-xl p-3 flex items-center justify-between text-sm">
                        <span id="providerRecipientLabel" class="text-blue-900 dark:text-blue-300 font-medium">Selected Recipients:</span>
                        <span id="providerRecipientCount" class="font-bold text-blue-900 dark:text-blue-200">0 selected</span>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                            Audience
                            <select id="providerAudience" name="audience" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white text-sm">
                                <option value="applicants">Selected applicants from list</option>
                                <?php foreach ($notificationApplicationStatuses as $applicationStatus): ?>
                                    <option value="status:<?php echo htmlspecialchars($applicationStatus, ENT_QUOTES, 'UTF-8'); ?>">All applicants - <?php echo htmlspecialchars($applicationStatus); ?></option>
                                <?php endforeach; ?>
                                <?php if ($opportunity['type'] === 'Job Opening'): ?>
                                    <option value="matched">Selected matched youth (70%+)</option>
                                <?php endif; ?>
                            </select>
                        </label>
                        <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                            Purpose
                            <input id="providerPurpose" name="purpose" type="text" maxlength="255" required
                                class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white text-sm"
                                placeholder="e.g. Enrollment schedule update">
                            <span class="mt-1 block text-xs font-normal text-slate-500 dark:text-slate-400">This purpose is included in the LYDO activity log.</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1">
                            Subject
                        </label>
                        <input name="title" maxlength="255" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white text-sm" placeholder="e.g. Schedule Update or Requirements">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1">
                            Message (Plain Text)
                        </label>
                        <textarea name="message" maxlength="5000" rows="4" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white text-sm" placeholder="Enter your message here. All recipients will receive plain text without placeholder codes."></textarea>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 dark:text-slate-200 mb-1">Attachments</label>
                        <input type="file" name="attachment[]" multiple
                            accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png"
                            class="block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold hover:file:bg-slate-200">
                        <p class="mt-1 text-xs text-slate-500">Up to 3 files, 10 MB each. PDF, DOC, XLS, PPT, TXT, JPG, or PNG.</p>
                    </div>

                    <div id="providerNotificationResult" class="hidden items-start gap-2 rounded-xl border px-3 py-2.5 text-sm" role="status" aria-live="polite">
                        <span id="providerNotificationResultIcon" class="material-symbols-outlined text-lg" aria-hidden="true"></span>
                        <p id="providerNotificationResultText" class="font-medium"></p>
                    </div>

                    <div class="border-t border-slate-200 dark:border-slate-700 pt-4 space-y-4">
                        <fieldset class="text-sm text-slate-700 dark:text-slate-200">
                            <legend class="font-semibold mb-2">Delivery Channels (3 options)</legend>
                            <div class="flex flex-wrap gap-5">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="send_in_app" value="1" checked class="rounded text-blue-900">
                                    <span>In-app Notification</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="send_email" value="1" class="rounded text-blue-900">
                                    <span>Email</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="send_sms" value="1" class="rounded text-blue-900">
                                    <span>SMS</span>
                                </label>
                            </div>
                        </fieldset>

                        <div class="flex items-center justify-between pt-2">
                            <div class="flex items-center gap-3 ml-auto">
                                <button type="button" id="cancelNotifyModalBtn" class="px-4 py-2 border border-slate-300 dark:border-slate-600 rounded-xl text-sm font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700">Cancel</button>
                                <button type="submit" id="providerNotificationSubmit" class="inline-flex items-center gap-2 rounded-xl bg-blue-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800 shadow disabled:cursor-wait disabled:opacity-70">
                                    <span class="material-symbols-outlined text-base">send</span>
                                    <span id="providerNotificationSubmitText">Send Notification</span>
                                    <span id="providerNotificationSpinner" class="material-symbols-outlined animate-spin text-base" style="display: none;" aria-hidden="true">progress_activity</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <!-- Extended Filters -->
    <div class="mb-6 bg-white dark:bg-slate-800 p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="lg:col-span-2">
                <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1 block mb-1">Search by Name or Skill</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm">search</span>
                    <input type="text" id="applicant_search" placeholder="Search applicant name, email, skill..."
                        class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-2 pl-9 pr-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all" />
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1 block mb-1">Status</label>
                <select id="applicant_status"
                    class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-2 px-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all">
                    <option value="All">All Statuses</option>
                    <option value="Pending">Pending</option>
                    <option value="Accepted">Accepted</option>
                    <option value="Rejected">Rejected</option>
                    <option value="Cancelled">Cancelled</option>
                    <?php if ($isTrainingOpportunity): ?>
                        <option value="Training Started">Training Started</option>
                        <option value="Training Completed">Training Completed</option>
                        <option value="Did Not Pass">Did Not Pass</option>
                    <?php endif; ?>
                    <?php if ($isEmployer): ?>
                        <option value="Hired">Hired</option>
                        <option value="Fired">Fired</option>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1 block mb-1">Barangay</label>
                <select id="applicant_barangay"
                    class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-2 px-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all">
                    <option value="All">All Barangays</option>
                    <?php foreach ($refBarangays as $bgy): ?>
                        <option value="<?php echo htmlspecialchars($bgy); ?>"><?php echo htmlspecialchars($bgy); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1 block mb-1">Education</label>
                <select id="applicant_education"
                    class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-2 px-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all">
                    <option value="All">All Education</option>
                    <?php foreach ($refEduLevels as $edu): ?>
                        <option value="<?php echo htmlspecialchars($edu); ?>"><?php echo htmlspecialchars($edu); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100 dark:border-slate-700/50 text-xs text-slate-500">
            <div class="flex items-center gap-2">
                <span class="font-semibold text-slate-700 dark:text-slate-300">Filter applied date:</span>
                <input type="date" id="applicant_date" class="bg-slate-100 dark:bg-slate-700 rounded-lg py-1 px-2 text-xs text-slate-900 dark:text-white border border-transparent">
                <button type="button" id="clearFiltersBtn" class="text-blue-900 dark:text-blue-400 hover:underline font-bold">Clear Filters</button>
            </div>
            <div id="filterResultCount" class="font-medium">Showing all applicants</div>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="responsive-table w-full table-auto bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700">
            <thead class="bg-slate-50 dark:bg-slate-700">
                <tr>
                    <?php if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)): ?>
                        <th class="px-4 py-3 text-center text-xs font-bold text-slate-600 dark:text-slate-200 uppercase w-12">
                            <input type="checkbox" id="selectAllApplicants" class="h-4 w-4 rounded text-blue-900 cursor-pointer" title="Select all visible">
                        </th>
                    <?php endif; ?>
                    <th class="px-4 py-3 text-left text-xs font-bold text-slate-600 dark:text-slate-200 uppercase">Applicant</th>
                    <th class="px-4 py-3 text-left text-xs font-bold text-slate-600 dark:text-slate-200 uppercase">Details</th>
                    <th class="px-4 py-3 text-left text-xs font-bold text-slate-600 dark:text-slate-200 uppercase">Primary Skill</th>
                    <?php if ($isPesoEmployer): ?>
                        <th class="px-4 py-3 text-left text-xs font-bold text-slate-600 dark:text-slate-200 uppercase">Supporting Documents</th>
                    <?php endif; ?>
                    <th class="px-4 py-3 text-left text-xs font-bold text-slate-600 dark:text-slate-200 uppercase">Status</th>
                </tr>
            </thead>
            <tbody id="applicationsTableBody">
                <?php for ($i = 0; $i < 4; $i++): ?>
                    <tr class="skeleton-row border-b border-gray-200 dark:border-slate-700">
                        <td class="px-4 py-2">
                            <div class="skeleton-pulse h-4 w-32 rounded mb-1"></div>
                            <div class="skeleton-pulse h-3 w-48 rounded"></div>
                        </td>
                        <td class="px-4 py-2 text-center">
                            <div class="skeleton-pulse h-4 w-8 rounded mx-auto"></div>
                        </td>
                        <td class="px-4 py-2">
                            <div class="skeleton-pulse h-4 w-24 rounded"></div>
                        </td>
                        <td class="px-4 py-2">
                            <div class="skeleton-pulse h-6 w-16 rounded"></div>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>

</div>

<link rel="stylesheet" href="../assets/css/match-tooltip.css">
<script src="../assets/js/match-tooltip.js"></script>
<script>
    (function() {
        const oppId = <?php echo $opportunityId; ?>;
        const isYouth = <?php echo $_SESSION['role'] === 'youth' ? 'true' : 'false'; ?>;
        const isTrainingProvider = <?php echo $isTrainingProvider ? 'true' : 'false'; ?>;
        const isTrainingOpportunity = <?php echo $isTrainingOpportunity ? 'true' : 'false'; ?>;
        const canViewYouthDocuments = <?php echo $isPesoEmployer ? 'true' : 'false'; ?>;
        const currentRole = <?php echo json_encode((string) $_SESSION['role']); ?>;
        const csrfToken = "<?php echo htmlspecialchars(getCsrfToken()); ?>";
        let formNonce = "<?php echo htmlspecialchars(getFormNonce()); ?>";
        const canSendProviderNotifications = <?php echo in_array($_SESSION['role'], ['employer', 'training_provider'], true) ? 'true' : 'false'; ?>;
        const tableColumnCount = isYouth ? 4 : (canSendProviderNotifications ? (canViewYouthDocuments ? 6 : 5) : 4);
        let allApps = [];

        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        const countLabel = document.getElementById('providerRecipientCount');
        const headerBadge = document.getElementById('headerSelectedBadge');
        const selectAllCb = document.getElementById('selectAllApplicants');

        function getStatusOptions(status) {
            if (isTrainingOpportunity) {
                const trainingTransitions = {
                    Pending: [
                        { value: 'Pending', label: 'Pending' },
                        { value: 'Accepted', label: 'Accepted' },
                        { value: 'Rejected', label: 'Rejected' }
                    ],
                    Accepted: [
                        { value: 'Accepted', label: 'Accepted' },
                        { value: 'Training Started', label: 'Training Started' },
                        { value: 'Cancelled', label: 'Cancelled' }
                    ],
                    'Training Started': [
                        { value: 'Training Started', label: 'Training Started' },
                        { value: 'Training Completed', label: 'Training Completed' }
                    ],
                    'Did Not Pass': [
                        { value: 'Did Not Pass', label: 'Did Not Pass' },
                        { value: 'Training Completed', label: 'Training Completed (Passed retake)' }
                    ]
                };
                return trainingTransitions[status] || [{ value: status, label: status }];
            }

            if (currentRole === 'employer' || currentRole === 'lydo') {
                const transitions = {
                    Pending: [
                        { value: 'Pending', label: 'Pending' },
                        { value: 'Accepted', label: 'Accepted' },
                        { value: 'Rejected', label: 'Rejected' }
                    ],
                    Accepted: [
                        { value: 'Accepted', label: 'Accepted' },
                        { value: 'Rejected', label: 'Rejected' },
                        { value: 'Hired', label: 'Hired' }
                    ],
                    Hired: [
                        { value: 'Hired', label: 'Hired' },
                        { value: 'Fired', label: 'Fired' }
                    ],
                    Fired: [
                        { value: 'Fired', label: 'Fired' },
                        { value: 'Hired', label: 'Hired' }
                    ]
                };
                return transitions[status] || [{ value: status, label: status }];
            }
            return [{ value: status, label: status }];
        }

        function renderStatusControl(app) {
            const options = getStatusOptions(app.status);
            const statusClass = app.status === 'Accepted' || app.status === 'Hired' || app.status === 'Training Completed' ?
                'border-emerald-300 bg-emerald-50 text-emerald-800 focus:border-emerald-500 focus:ring-emerald-500/20 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200' :
                (app.status === 'Rejected' || app.status === 'Cancelled' || app.status === 'Did Not Pass' || app.status === 'Fired' ?
                    'border-rose-300 bg-rose-50 text-rose-800 focus:border-rose-500 focus:ring-rose-500/20 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200' :
                    (app.status === 'Training Started' ?
                        'border-sky-300 bg-sky-50 text-sky-800 focus:border-sky-500 focus:ring-sky-500/20 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-200' :
                        'border-amber-300 bg-amber-50 text-amber-800 focus:border-amber-500 focus:ring-amber-500/20 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200'));
            if (isYouth || options.length <= 1) {
                const badgeClass = app.status === 'Accepted' || app.status === 'Hired' || app.status === 'Training Completed' ?
                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300' :
                    (app.status === 'Rejected' || app.status === 'Cancelled' || app.status === 'Did Not Pass' || app.status === 'Fired' ?
                        'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-300' :
                        (app.status === 'Training Started' ?
                            'bg-sky-100 text-sky-800 dark:bg-sky-900/30 dark:text-sky-300' :
                            'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300'));
                return `<span class="inline-block px-2.5 py-1 text-xs font-semibold rounded-full ${badgeClass}">${escapeHtml(app.status)}</span>`;
            }

            return `<div class="w-full sm:min-w-36"><select class="application-status-select w-full cursor-pointer appearance-none rounded-lg border px-3 py-2 text-xs font-bold shadow-sm outline-none transition focus:ring-2 disabled:cursor-wait disabled:opacity-60 ${statusClass}" data-match-id="${app.id}" data-current-status="${escapeHtml(app.status)}" aria-label="Change application status for ${escapeHtml(app.first_name)} ${escapeHtml(app.last_name)}">${options.map(option => `<option value="${option.value}" ${app.status === option.value ? 'selected' : ''}>${option.label}</option>`).join('')}</select><span class="status-feedback mt-1 block text-[11px]" role="status"></span></div>`;
        }

        function updateRecipientCount() {
            const audience = document.getElementById('providerAudience')?.value || 'applicants';
            const isStatusAudience = audience.indexOf('status:') === 0;
            const statusName = isStatusAudience ? audience.substring('status:'.length) : '';
            const checkboxes = Array.from(document.querySelectorAll('.provider-recipient'));
            const recipientLabel = document.getElementById('providerRecipientLabel');

            checkboxes.forEach((checkbox) => {
                const isApplication = checkbox.dataset.isApplication === '1';
                const eligible = audience === 'applicants'
                    ? isApplication
                    : audience === 'matched'
                        ? !isApplication
                            && Number(checkbox.dataset.matchScore) >= 70
                            && checkbox.dataset.verificationStatus === 'Verified'
                        : false;
                checkbox.disabled = !eligible;
                if (!eligible) checkbox.checked = false;
            });

            const eligibleBoxes = checkboxes.filter((checkbox) => !checkbox.disabled);
            const checkedBoxes = eligibleBoxes.filter((checkbox) => checkbox.checked);
            const count = checkedBoxes.length;

            if (countLabel) {
                countLabel.textContent = isStatusAudience
                    ? `All applicants with status: ${statusName}`
                    : `${count} selected`;
            }
            if (recipientLabel) {
                recipientLabel.textContent = isStatusAudience ? 'Audience:' : 'Selected Recipients:';
            }
            if (headerBadge) {
                headerBadge.textContent = count;
                if (!isStatusAudience && count > 0) {
                    headerBadge.classList.remove('hidden');
                } else {
                    headerBadge.classList.add('hidden');
                }
            }
            if (selectAllCb) {
                selectAllCb.disabled = isStatusAudience || eligibleBoxes.length === 0;
                if (!selectAllCb.disabled && checkedBoxes.length === eligibleBoxes.length) {
                    selectAllCb.checked = true;
                    selectAllCb.indeterminate = false;
                } else if (count > 0) {
                    selectAllCb.checked = false;
                    selectAllCb.indeterminate = true;
                } else {
                    selectAllCb.checked = false;
                    selectAllCb.indeterminate = false;
                }
            }
        }

        function renderApps() {
            const search = (document.getElementById('applicant_search')?.value || '').toLowerCase().trim();
            const status = document.getElementById('applicant_status')?.value || 'All';
            const bgy = document.getElementById('applicant_barangay')?.value || 'All';
            const edu = document.getElementById('applicant_education')?.value || 'All';
            const dateVal = document.getElementById('applicant_date')?.value || '';
            const tbody = document.getElementById('applicationsTableBody');

            const filtered = allApps.filter(app => {
                if (status !== 'All' && app.status !== status) return false;
                if (bgy !== 'All' && (app.barangay || '') !== bgy) return false;
                if (edu !== 'All' && (app.education_level || '') !== edu) return false;
                if (dateVal) {
                    const appliedDate = (app.applied_at || app.created_at || '').substring(0, 10);
                    if (appliedDate !== dateVal) return false;
                }
                if (search) {
                    const haystack = `${app.first_name || ''} ${app.middle_name || ''} ${app.last_name || ''} ${app.suffix || ''} ${app.email || ''} ${app.phone || ''} ${app.primary_skill || ''} ${app.skills || ''} ${app.certificates || ''} ${app.course || ''} ${app.barangay || ''}`.toLowerCase();
                    if (!haystack.includes(search)) return false;
                }
                return true;
            });

            const filterCountEl = document.getElementById('filterResultCount');
            if (filterCountEl) {
                filterCountEl.textContent = `Showing ${filtered.length} of ${allApps.length} applicants`;
            }

            if (filtered.length === 0) {
                tbody.innerHTML = `<tr><td colspan="${tableColumnCount}" class="px-4 py-8 text-center text-gray-500">No applications or recommendations match your criteria.</td></tr>`;
                updateRecipientCount();
                return;
            }

            let html = '';
            filtered.forEach(app => {
                const isApplication = Number(app.is_application) === 1;
                const fullName = [app.first_name, app.middle_name, app.last_name, app.suffix]
                    .filter(v => v !== null && v !== undefined && String(v).trim() !== '')
                    .join(' ');
                const hasJobMatchScore = app.type === 'Job Opening'
                    && app.match_score !== null
                    && app.match_score !== undefined
                    && Number.isFinite(Number(app.match_score));
                const score = hasJobMatchScore ? Number(app.match_score) : null;
                const recommendationScore = hasJobMatchScore
                    ? ` · ${typeof window.renderMatchFactorTooltip === 'function' ? window.renderMatchFactorTooltip(score, app.match_factors, app.semantic_matching) : score + '%'}`
                    : '';
                const applicantInitial = String(app.first_name || '?').charAt(0).toUpperCase();
                const applicantPhoto = app.image_path
                    ? `<img src="../api/thumb.php?w=96&src=${encodeURIComponent(String(app.image_path).replace(/^\/+/, ''))}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">`
                    : '';
                const notifySelector = canSendProviderNotifications ?
                    `<td data-label="Select" class="table-checkbox px-4 py-3 text-center"><input type="checkbox" class="provider-recipient h-4 w-4 rounded text-blue-900 cursor-pointer" value="${app.id}" data-is-application="${isApplication ? '1' : '0'}" data-match-score="${Number(app.match_score || 0)}" data-verification-status="${escapeHtml(app.verification_status || '')}" aria-label="Select ${escapeHtml(fullName)}"></td>` :
                    '';

                const statusControl = renderStatusControl(app);
                const supportingDocumentCount = Number(app.supporting_document_count || 0);
                let docLinksHtml = '';
                if (canViewYouthDocuments && isApplication) {
                    const parts = [];
                    for (let index = 0; index < supportingDocumentCount; index++) {
                        parts.push(`<a href="youth-document.php?type=certification&profile_id=${Number(app.osy_id)}&opportunity_id=${oppId}&index=${index}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-xs font-semibold text-blue-700 hover:underline dark:text-blue-400"><span class="material-symbols-outlined text-sm">description</span>View document ${index + 1}</a>`);
                    }
                    if (app.certificate_document_available) {
                        parts.push(`<a href="youth-document.php?type=certificate&profile_id=${Number(app.osy_id)}&opportunity_id=${oppId}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:underline dark:text-emerald-400"><span class="material-symbols-outlined text-sm">verified</span>View certificate file</a>`);
                    }
                    docLinksHtml = parts.length
                        ? `<div class="space-y-1">${parts.join('')}</div>`
                        : '<span class="text-xs text-slate-400">None uploaded</span>';
                }

                const appliedStr = (app.applied_at || app.created_at || '').substring(0, 10);
                const expText = (app.experience_years !== null && app.experience_years !== undefined && app.experience_years !== '')
                    ? `${escapeHtml(String(app.experience_years))} yr(s)`
                    : '—';
                const locationText = [app.barangay, app.municipality, app.province].filter(Boolean).join(', ') || '—';

                html += `
            <tr class="border-b border-gray-100 dark:border-slate-700 hover:bg-slate-50/50 dark:hover:bg-slate-700/30 transition-colors">
                ${notifySelector}
                <td data-label="Applicant" class="px-4 py-3">
                    <div class="flex items-center gap-3">
                        <div class="h-9 w-9 shrink-0 overflow-hidden rounded-full bg-blue-100 text-blue-900 flex items-center justify-center font-bold">
                            ${applicantPhoto}<span class="${applicantPhoto ? 'hidden' : ''}">${escapeHtml(applicantInitial)}</span>
                        </div>
                        <div>
                            <div class="font-semibold text-slate-900 dark:text-white">${escapeHtml(fullName)}</div>
                    <div class="mt-0.5">
                        ${isApplication
                            ? '<span class="inline-block px-2 py-0.5 text-[11px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 rounded">Applicant</span>'
                            : `<span class="inline-block px-2 py-0.5 text-[11px] font-semibold bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 rounded">Recommended${recommendationScore}</span>`}
                    </div>
                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-1 break-all">${escapeHtml(app.email || '')}${app.email && app.phone ? ' | ' : ''}${escapeHtml(app.phone || '')}</div>
                        </div>
                    </div>
                </td>
                <td data-label="Details" class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300 space-y-0.5">
                    <div><span class="font-semibold text-slate-700 dark:text-slate-200">Age / Sex:</span> ${escapeHtml(String(app.age || '—'))} · ${escapeHtml(app.gender || '—')}</div>
                    <div><span class="font-semibold text-slate-700 dark:text-slate-200">Location:</span> ${escapeHtml(locationText)}</div>
                    <div><span class="font-semibold text-slate-700 dark:text-slate-200">Education:</span> ${escapeHtml(app.education_level || '—')}${app.course ? ' · ' + escapeHtml(app.course) : ''}</div>
                    <div><span class="font-semibold text-slate-700 dark:text-slate-200">Experience / Work:</span> ${expText} · ${escapeHtml(app.work_status || app.engagement_status || '—')}</div>
                    ${appliedStr ? `<div class="text-slate-400 text-[11px] pt-0.5">Applied: ${escapeHtml(appliedStr)}</div>` : ''}
                </td>
                <td data-label="Primary Skill" class="px-4 py-3 text-xs text-slate-800 dark:text-slate-200 space-y-1">
                    <div class="text-sm font-semibold">${escapeHtml(app.primary_skill || '—')}</div>
                    ${app.skills ? `<div><span class="text-slate-500">Skills:</span> ${escapeHtml(app.skills)}</div>` : ''}
                    ${app.certificates ? `<div><span class="text-slate-500">Certs:</span> ${escapeHtml(app.certificates)}</div>` : ''}
                    ${app.interests ? `<div><span class="text-slate-500">Interests:</span> ${escapeHtml(app.interests)}</div>` : ''}
                </td>
                ${canViewYouthDocuments ? `<td data-label="Supporting Documents" class="px-4 py-3">${docLinksHtml || '<span class="text-xs text-slate-400">—</span>'}</td>` : ''}
                <td data-label="Status" class="px-4 py-3">${statusControl}</td>
            </tr>`;
            });
            tbody.innerHTML = html;
            updateRecipientCount();
        }

        // Fetch data with SWR
        function handleAppsData(res) {
            try {
                if (res && res.success && (res.matches || res.data)) {
                    allApps = res.matches || res.data;
                    renderApps();
                } else {
                    const message = (res && res.message) ? res.message : 'No applications found.';
                    document.getElementById('applicationsTableBody').innerHTML = `<tr><td colspan="${tableColumnCount}" class="px-4 py-8 text-center text-slate-500">${escapeHtml(message)}</td></tr>`;
                }
            } catch (err) {
                console.error('Error rendering applications:', err);
                document.getElementById('applicationsTableBody').innerHTML = `<tr><td colspan="${tableColumnCount}" class="px-4 py-8 text-center text-red-500">Failed to render applicants. Please refresh.</td></tr>`;
            }
        }

        const oppDataUrl = `../api/get_matching_data.php?opportunity_id=${oppId}`;
        if (window.swr) {
            window.swr.fetch(oppDataUrl, {
                cacheKey: `opp_apps_${oppId}`,
                onCacheHit: handleAppsData,
                onFreshData: handleAppsData,
                onError: (err) => {
                    console.error('Fetch matching data error:', err);
                    if (!allApps.length) {
                        document.getElementById('applicationsTableBody').innerHTML = `<tr><td colspan="${tableColumnCount}" class="px-4 py-8 text-center text-red-500">Failed to load applicants. Please refresh or try again.</td></tr>`;
                    }
                }
            });
        } else {
            fetch(oppDataUrl)
                .then(r => r.json())
                .then(handleAppsData)
                .catch((err) => {
                    console.error('Fetch matching data error:', err);
                    document.getElementById('applicationsTableBody').innerHTML = `<tr><td colspan="${tableColumnCount}" class="px-4 py-8 text-center text-red-500">Failed to load applicants. Please refresh or try again.</td></tr>`;
                });
        }

            document.getElementById('applicationsTableBody')?.addEventListener('change', async event => {
                const select = event.target.closest('.application-status-select');
                if (!select) return;

                const matchId = Number(select.dataset.matchId);
                const previousStatus = select.dataset.currentStatus;
                const newStatus = select.value;
                if (newStatus === previousStatus) return;
                if (
                    isTrainingOpportunity &&
                    previousStatus === 'Accepted' &&
                    newStatus === 'Cancelled'
                ) {
                    if (typeof window.customConfirm !== 'function') {
                        select.value = previousStatus;
                        console.error('The application cancellation confirmation dialog is unavailable.');
                        return;
                    }
                    window.customConfirm(
                        'Cancel this accepted applicant?',
                        confirmed => {
                            if (confirmed) {
                                saveApplicationStatus(select, matchId, previousStatus, newStatus);
                            } else {
                                select.value = previousStatus;
                            }
                        },
                        'Cancel Accepted Applicant',
                        'event_busy',
                        'bg-rose-600 hover:bg-rose-700',
                        'Cancel Application'
                    );
                    return;
                }

                await saveApplicationStatus(select, matchId, previousStatus, newStatus);
            });

            async function saveApplicationStatus(select, matchId, previousStatus, newStatus) {
                const feedback = select.parentElement.querySelector('.status-feedback');
                select.disabled = true;
                if (feedback) {
                    feedback.textContent = 'Saving…';
                    feedback.classList.remove('text-rose-600', 'dark:text-rose-400');
                    feedback.classList.add('text-slate-500', 'dark:text-slate-400');
                }

                try {
                    const response = await fetch('../api/update_match_status.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': csrfToken
                        },
                        body: JSON.stringify({
                            match_id: matchId,
                            status: newStatus,
                            csrf_token: csrfToken
                        })
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        throw new Error(result.message || 'Unable to update application status.');
                    }

                    const app = allApps.find(item => Number(item.id) === matchId);
                    if (app) {
                        app.status = newStatus;
                        select.parentElement.outerHTML = renderStatusControl(app);
                        if (window.swr) window.swr.delete(`opp_apps_${oppId}`);
                    }
                } catch (error) {
                    select.disabled = false;
                    select.value = previousStatus;
                    if (feedback) {
                        feedback.textContent = error.message || 'Unable to update application status.';
                        feedback.classList.remove('text-slate-500', 'dark:text-slate-400');
                        feedback.classList.add('text-rose-600', 'dark:text-rose-400');
                    }
                }
            }

        // Filter event listeners
        ['applicant_search', 'applicant_status', 'applicant_barangay', 'applicant_education', 'applicant_date'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                const evt = (el.tagName === 'INPUT' && el.type === 'text') ? 'input' : 'change';
                el.addEventListener(evt, renderApps);
            }
        });

        // Clear filters
        document.getElementById('clearFiltersBtn')?.addEventListener('click', () => {
            const s = document.getElementById('applicant_search');
            if (s) s.value = '';
            const st = document.getElementById('applicant_status');
            if (st) st.value = 'All';
            const b = document.getElementById('applicant_barangay');
            if (b) b.value = 'All';
            const ed = document.getElementById('applicant_education');
            if (ed) ed.value = 'All';
            const d = document.getElementById('applicant_date');
            if (d) d.value = '';
            renderApps();
        });

        if (canSendProviderNotifications) {
            const modal = document.getElementById('notifyComposerModal');
            const openModalBtn = document.getElementById('openNotifyModalBtn');
            const closeModalBtn = document.getElementById('closeNotifyModalBtn');
            const cancelModalBtn = document.getElementById('cancelNotifyModalBtn');
            const audienceSelect = document.getElementById('providerAudience');
            const notificationForm = document.getElementById('providerNotificationForm');
            const resultLabel = document.getElementById('providerNotificationResult');
            const resultIcon = document.getElementById('providerNotificationResultIcon');
            const resultText = document.getElementById('providerNotificationResultText');
            const submitButton = document.getElementById('providerNotificationSubmit');
            const submitText = document.getElementById('providerNotificationSubmitText');
            const spinner = document.getElementById('providerNotificationSpinner');

            const getSubmitLabel = () => {
                const audience = audienceSelect?.value || 'applicants';
                if (audience === 'matched') return 'Notify matched youth';
                if (audience.indexOf('status:') === 0) {
                    return `Notify all ${audience.substring('status:'.length)} applicants`;
                }
                return 'Send Notification';
            };

            const showResult = (message, state) => {
                const stateStyles = {
                    info: {
                        icon: 'progress_activity',
                        classes: 'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-200'
                    },
                    success: {
                        icon: 'check_circle',
                        classes: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200'
                    },
                    error: {
                        icon: 'error',
                        classes: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-900/30 dark:text-rose-200'
                    }
                };
                const style = stateStyles[state];
                resultIcon.textContent = style.icon;
                resultText.textContent = message;
                resultLabel.setAttribute('role', state === 'error' ? 'alert' : 'status');
                resultLabel.setAttribute('aria-live', state === 'error' ? 'assertive' : 'polite');
                resultLabel.className = `flex items-start gap-2 rounded-xl border px-3 py-2.5 text-sm ${style.classes}`;
            };

            const clearResult = () => {
                resultLabel.className = 'hidden';
                resultLabel.setAttribute('role', 'status');
                resultLabel.setAttribute('aria-live', 'polite');
                resultIcon.textContent = '';
                resultText.textContent = '';
            };

            const setSubmitting = (isSubmitting) => {
                submitButton.disabled = isSubmitting;
                submitButton.setAttribute('aria-busy', isSubmitting ? 'true' : 'false');
                submitText.textContent = isSubmitting ? 'Sending...' : getSubmitLabel();
                spinner.style.display = isSubmitting ? 'inline-block' : 'none';
            };

            const openModal = () => {
                if (modal) {
                    modal.classList.remove('hidden');
                    clearResult();
                    updateRecipientCount();
                }
            };

            const closeModal = () => {
                if (modal) modal.classList.add('hidden');
            };

            openModalBtn?.addEventListener('click', openModal);
            closeModalBtn?.addEventListener('click', closeModal);
            cancelModalBtn?.addEventListener('click', closeModal);

            if (modal) {
                modal.addEventListener('click', (e) => {
                    if (e.target === modal) closeModal();
                });
            }

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });

            // Select all checkbox
            if (selectAllCb) {
                selectAllCb.addEventListener('change', () => {
                    const checkboxes = document.querySelectorAll('.provider-recipient');
                    checkboxes.forEach(cb => {
                        if (!cb.disabled) cb.checked = selectAllCb.checked;
                    });
                    updateRecipientCount();
                });
            }

            if (audienceSelect) {
                audienceSelect.addEventListener('change', () => {
                    updateRecipientCount();
                    if (submitButton && !submitButton.disabled) submitText.textContent = getSubmitLabel();
                });
            }

            document.getElementById('applicationsTableBody')?.addEventListener('change', event => {
                if (event.target.matches('.provider-recipient')) {
                    updateRecipientCount();
                }
            });

            notificationForm?.addEventListener('submit', async event => {
                event.preventDefault();
                const audience = audienceSelect?.value || 'applicants';
                const isStatusAudience = audience.indexOf('status:') === 0;
                const selectedIds = [...document.querySelectorAll('.provider-recipient:checked:not(:disabled)')].map(input => input.value);
                if (!isStatusAudience && selectedIds.length === 0) {
                    showResult('Select at least one eligible recipient.', 'error');
                    return;
                }

                const formData = new FormData(notificationForm);
                formData.delete('match_ids[]');
                if (!isStatusAudience) {
                    selectedIds.forEach(id => formData.append('match_ids[]', id));
                }
                setSubmitting(true);
                showResult('Sending notification...', 'info');
                try {
                    const response = await fetch('../api/send_provider_notification.php', {
                        method: 'POST',
                        body: formData
                    });
                    let result;
                    try {
                        result = await response.json();
                    } catch (error) {
                        console.error('Unable to read provider notification response:', error);
                        showResult(`The server returned an invalid response (HTTP ${response.status}).`, 'error');
                        return;
                    }

                    const succeeded = response.ok && Boolean(result.success);
                    let resultMessage = result.message || (succeeded ? 'Notification sent successfully.' : 'Notification was not sent.');
                    if (Number.isFinite(Number(result.recipients))) {
                        resultMessage += ` Recipients: ${Number(result.recipients)}.`;
                    }
                    if (result.channels) {
                        const labels = {
                            in_app: 'Inbox',
                            email: 'Email',
                            sms: 'SMS'
                        };
                        const summaries = Object.entries(result.channels).map(([name, stats]) => `${labels[name]} ${stats.sent} sent, ${stats.failed} failed, ${stats.skipped} skipped`);
                        resultMessage += ` (${summaries.join(' | ')})`;
                    }
                    showResult(resultMessage, succeeded ? 'success' : 'error');
                    if (succeeded) {
                        document.querySelectorAll('.provider-recipient:checked').forEach(input => {
                            input.checked = false;
                        });
                        updateRecipientCount();
                        try {
                            const nonceResponse = await fetch('../api/get_form_nonce.php');
                            if (!nonceResponse.ok) throw new Error(`HTTP ${nonceResponse.status}`);
                            const nonceResult = await nonceResponse.json();
                            if (!nonceResult.success) throw new Error('The server did not issue a new form token.');
                            formNonce = nonceResult.form_nonce;
                            notificationForm.querySelector('[name="form_nonce"]').value = formNonce;
                        } catch (error) {
                            console.error('Unable to refresh provider notification form token:', error);
                            showResult(`${resultMessage} Refresh the page before sending another notification.`, 'success');
                        }
                    }
                } catch (error) {
                    console.error('Provider notification request failed:', error);
                    showResult('Unable to reach the server. Check your connection and try again.', 'error');
                } finally {
                    setSubmitting(false);
                }
            });
        }
    })();
</script>

<style>
    .skeleton-pulse {
        background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
        background-size: 200% 100%;
        animation: skeleton-shimmer 1.4s ease-in-out infinite;
        display: block;
    }

    .dark .skeleton-pulse {
        background: linear-gradient(90deg, #1e293b 25%, #334155 50%, #1e293b 75%);
        background-size: 200% 100%;
    }

    @keyframes skeleton-shimmer {
        0% {
            background-position: 200% 0
        }

        100% {
            background-position: -200% 0
        }
    }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>