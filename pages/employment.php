<?php
$pageTitle = 'Employment';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'Employment & Placement']];
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}
requireRole(['lydo', 'employer', 'training_provider']);

require_once __DIR__ . '/../includes/header.php';

$matching = new Matching($database);
$opportunityObj = new Opportunity($database);
$notification = new Notification($database);
$message = '';
$messageType = '';

function canManageMatchingOpportunity(?array $opportunity): bool
{
    if (!$opportunity) {
        return false;
    }

    return ($_SESSION['role'] ?? '') === 'lydo'
        || ((int) ($opportunity['provider_id'] ?? 0) === (int) ($_SESSION['user_id'] ?? 0));
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
        $messageType = 'error';
    } else {
        if (isset($_POST['accept_match'])) {
            $result = $matching->updateMatchStatus(intval($_POST['match_id']), 'Accepted');
            $message = $result['message'];
            $messageType = $result['success'] ? 'success' : 'error';
        } elseif (isset($_POST['reject_match'])) {
            $result = $matching->updateMatchStatus(intval($_POST['match_id']), 'Rejected');
            $message = $result['message'];
            $messageType = $result['success'] ? 'success' : 'error';
        } elseif (isset($_POST['generate_matches'])) {
            $targetOpportunity = $opportunityObj->getById(intval($_POST['opportunity_id']));
            $result = canManageMatchingOpportunity($targetOpportunity)
                ? $matching->generateMatches(intval($_POST['opportunity_id']))
                : ['success' => false, 'message' => 'You can only generate matches for your own opportunities.'];
            $message = $result['message'];
            $messageType = $result['success'] ? 'success' : 'error';
        } elseif (isset($_POST['create_broadcast_template'])) {
            $role = $_SESSION['role'] ?? '';
            $templateName = trim((string) ($_POST['template_name'] ?? ''));
            $templateSubject = trim((string) ($_POST['template_subject'] ?? ''));
            $templateBody = trim((string) ($_POST['template_body'] ?? ''));
            if (!in_array($role, ['employer', 'training_provider'], true)) {
                $message = 'Only opportunity providers can create broadcast templates here.';
                $messageType = 'error';
            } elseif (
                $templateName === ''
                || $templateBody === ''
                || mb_strlen($templateName) > 255
                || mb_strlen($templateSubject) > 255
                || mb_strlen($templateBody) > 5000
                || preg_match('/\{\{[^}]*\}\}/', $templateSubject . "\n" . $templateBody)
            ) {
                $message = 'Enter a template name, title, and message without placeholder variables.';
                $messageType = 'error';
            } else {
                $result = $notification->createTemplate([
                    'name' => $templateName,
                    'subject' => $templateSubject,
                    'body' => $templateBody,
                    'type' => 'SMS/Email',
                ]);
                $message = $result['message'];
                $messageType = $result['success'] ? 'success' : 'error';
            }
        } elseif (isset($_POST['broadcast_matches'])) {
            $opp_id = intval($_POST['opportunity_id']);
            $opp = $opportunityObj->getById($opp_id);
            $message_text = trim((string) ($_POST['custom_message'] ?? ''));
            $notification_title = trim((string) ($_POST['notification_title'] ?? ''));
            if ($notification_title === '' && $opp) {
                $notification_title = 'Match Alert: ' . $opp['title'];
            }
            $containsTemplateVariables = preg_match('/\{\{[^}]*\}\}/', $message_text) === 1;
            if (
                $opp
                && canManageMatchingOpportunity($opp)
                && $message_text !== ''
                && !$containsTemplateVariables
                && mb_strlen($message_text) <= 5000
                && mb_strlen($notification_title) <= 255
            ) {
                $send_sms = isset($_POST['send_sms']);
                $send_email = isset($_POST['send_email']);
                $send_in_app = isset($_POST['send_in_app']);
                $postedMatchIds = $_POST['broadcast_match_ids'] ?? [];
                $selectedMatchIds = array_values(array_unique(array_filter(
                    array_map('intval', is_array($postedMatchIds) ? $postedMatchIds : []),
                    fn($id) => $id > 0
                )));

                $matched = $matching->getMatchesForOpportunity($opp_id, 0, null, null, true);
                $selectedMatches = array_values(array_filter(
                    $matched,
                    static fn(array $match): bool => in_array((int) $match['id'], $selectedMatchIds, true)
                ));

                $sourceAttachments = [];
                $attachmentError = null;
                if ($selectedMatches && ($send_sms || $send_email || $send_in_app) && isset($_FILES['attachment'])) {
                    require_once __DIR__ . '/../Classes/AttachmentService.php';
                    $attachmentResult = (new AttachmentService($database))->storeUploadedFiles(
                        $_FILES['attachment'],
                        'notification',
                        $opp_id,
                        (int) $_SESSION['user_id']
                    );
                    if (!empty($attachmentResult['success'])) {
                        $sourceAttachments = $attachmentResult['attachments'];
                    } else {
                        $attachmentError = $attachmentResult['message'] ?? 'Unable to save the attachments.';
                    }
                }

                $role = $_SESSION['role'] ?? '';
                $providerAccount = in_array($role, ['employer', 'training_provider'], true)
                    ? $database->fetchOne(
                        'SELECT official_provider_key FROM users WHERE id = ? LIMIT 1',
                        [(int) $_SESSION['user_id']],
                        'i'
                    )
                    : null;
                $senderLabel = match ($_SESSION['role'] ?? '') {
                    'employer' => ($providerAccount['official_provider_key'] ?? '') === 'peso'
                        ? 'PESO'
                        : User::formatName($_SESSION, 'Employer'),
                    'training_provider' => ($providerAccount['official_provider_key'] ?? '') === 'tesda'
                        ? 'TESDA'
                        : User::formatName($_SESSION, 'Training Provider'),
                    'lydo' => 'LYDO',
                    'sk_chairman' => 'SK Chairman',
                    default => 'Opportunity Team',
                };
                $personalMessage = 'From: ' . $senderLabel . "\n\n" . trim((string) $message_text);
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
                $basePath = preg_replace('#/pages$#', '', $basePath) ?: '';
                $attachmentDownloadBaseUrl = $scheme . '://' . $host . $basePath . '/api/download_attachment.php?id=';

                if ($attachmentError !== null) {
                    $message = $attachmentError;
                    $messageType = 'error';
                } elseif (!$selectedMatchIds) {
                    $message = 'Select at least one applicant before sending a notification.';
                    $messageType = 'error';
                } elseif (!$send_sms && !$send_email && !$send_in_app) {
                    $message = 'Select at least one delivery method.';
                    $messageType = 'error';
                } else {
                    require_once __DIR__ . '/../Classes/EmploymentNotificationDeliveryService.php';
                    $delivery = (new EmploymentNotificationDeliveryService($database))->send(
                        $selectedMatches,
                        $notification_title,
                        $personalMessage,
                        ['sms' => $send_sms, 'email' => $send_email, 'in_app' => $send_in_app],
                        (int) $_SESSION['user_id'],
                        $sourceAttachments,
                        $attachmentDownloadBaseUrl
                    );

                    $channelSummaries = [];
                    $hasFailures = !empty($delivery['errors']);
                    $channelLabels = ['sms' => 'SMS', 'email' => 'Email', 'in_app' => 'In-app'];
                    $channelEnabled = ['sms' => $send_sms, 'email' => $send_email, 'in_app' => $send_in_app];
                    foreach ($channelLabels as $channel => $label) {
                        if (!$channelEnabled[$channel]) {
                            continue;
                        }
                        $counts = $delivery['channels'][$channel];
                        $channelSummaries[] = $label . ': ' . $counts['sent'] . ' sent, '
                            . $counts['failed'] . ' failed, ' . $counts['skipped'] . ' skipped';
                        $hasFailures = $hasFailures || $counts['failed'] > 0;
                    }

                    $message = !empty($delivery['success'])
                        ? 'Notification delivered to ' . $delivery['recipients_delivered'] . ' of '
                            . count($selectedMatches) . ' selected applicant(s).'
                        : 'No selected delivery channel successfully delivered the notification.';
                    if ($channelSummaries) {
                        $message .= ' ' . implode(' | ', $channelSummaries) . '.';
                    }
                    if (!empty($delivery['errors'])) {
                        $message .= ' Details: ' . implode(' ', $delivery['errors']);
                    }
                    $messageType = !empty($delivery['success']) && !$hasFailures ? 'success' : 'error';
                }
            } elseif ($opp && canManageMatchingOpportunity($opp)) {
                $message = $containsTemplateVariables
                    ? 'Remove placeholder variables from the message before sending.'
                    : 'Enter a notification message within the allowed length.';
                $messageType = 'error';
            } elseif (!$opp) {
                $message = 'Opportunity not found.';
                $messageType = 'error';
            } else {
                $message = 'You can only send match notifications for your own opportunities.';
                $messageType = 'error';
            }
        }
    }
}

// Fetch Templates
$templates = ($_SESSION['role'] ?? '') === 'lydo'
    ? $notification->getAllTemplates()
    : $database->fetchAll(
        'SELECT id, name, subject, body FROM notification_templates WHERE created_by = ? ORDER BY created_at DESC',
        [(int) $_SESSION['user_id']],
        'i'
    );

$filters = [
    'opportunity_id' => isset($_GET['opportunity_id']) ? intval($_GET['opportunity_id']) : null,
    'min_score' => isset($_GET['min_score']) ? intval($_GET['min_score']) : 75,
];
$allOpportunities = $_SESSION['role'] === 'lydo'
    ? $opportunityObj->getOpportunityOptions(null, 'Job Opening')
    : $opportunityObj->getOpportunityOptions((int) $_SESSION['user_id'], 'Job Opening');
$showOpportunityType = count(array_unique(array_column($allOpportunities, 'type'))) > 1;

$openOpportunities = array_values(array_filter($allOpportunities, fn($opp) => ($opp['status'] ?? '') === 'Open'));
$closedOpportunities = array_values(array_filter($allOpportunities, fn($opp) => ($opp['status'] ?? '') === 'Closed'));
$otherOpportunities = array_values(array_filter($allOpportunities, fn($opp) => !in_array($opp['status'] ?? '', ['Open', 'Closed'], true)));

$selectedOpportunityId = $filters['opportunity_id'] ?? ($openOpportunities[0]['id'] ?? ($allOpportunities[0]['id'] ?? null));
$selectedOpportunity = $selectedOpportunityId ? $opportunityObj->getById($selectedOpportunityId) : null;
if (!canManageMatchingOpportunity($selectedOpportunity)) {
    $selectedOpportunity = null;
    $selectedOpportunityId = null;
}
$hasJobOpportunity = ($selectedOpportunity['type'] ?? '') === 'Job Opening';
$selectedOpportunitySkills = [];
if ($selectedOpportunityId) {
    $skillsRaw = $database->fetchAll(
        "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
        [$selectedOpportunityId],
        'i'
    );
    $selectedOpportunitySkills = array_values(array_column($skillsRaw, 'skill'));
}
$minScore = $filters['min_score'];
?>

<!-- Page Header -->
<div>
    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Employment & Placement</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Review applicant matches, manage the candidate pipeline, and make hiring decisions.</p>
        </div>

        <?php
        $syncStats = $matching->getGlobalSyncStats();
        if (($_SESSION['role'] ?? '') === 'lydo' && $syncStats['missing_matches'] > 0):
        ?>
            <div id="syncAlert"
                class="flex items-center gap-3 px-4 py-2 bg-amber-50 border border-amber-200 rounded-lg text-amber-800 text-sm">
                <span class="material-symbols-outlined text-amber-600">warning</span>
                <span><strong>Data Gap:</strong> <?php echo $syncStats['missing_matches']; ?> potential matches are missing
                    AI scores.</span>
                <button onclick="triggerGlobalSync()"
                    class="ml-2 px-3 py-1 bg-amber-600 text-white rounded font-bold hover:bg-amber-700 transition-colors">Sync
                    All Now</button>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($message): ?>
    <div
        class="mb-6 p-4 <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200 dark:bg-emerald-950/30 dark:border-emerald-800' : 'bg-red-50 border border-red-200 dark:bg-rose-950/30 dark:border-rose-800'; ?> rounded-xl"
        role="<?php echo $messageType === 'success' ? 'status' : 'alert'; ?>" aria-live="polite" aria-atomic="true">
        <p class="<?php echo $messageType === 'success' ? 'text-green-800 dark:text-emerald-200' : 'text-red-800 dark:text-rose-200'; ?> flex items-center gap-2 font-semibold">
            <span
                class="material-symbols-outlined text-base"><?php echo $messageType === 'success' ? 'check_circle' : 'error'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<!-- Hero Section -->
<section class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-stretch mb-10 min-w-0">
    <!-- Active Opportunity Details Card -->
    <div class="lg:col-span-2 min-w-0 rounded-2xl bg-white dark:bg-slate-800 p-6 sm:p-7 border border-slate-200 dark:border-slate-700 shadow-sm relative overflow-hidden flex flex-col justify-between">
        <div>
            <!-- Top Badges / Status row -->
            <div class="flex flex-wrap items-center justify-between gap-2.5 mb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <?php
                    $initOppStatus = $selectedOpportunity['status'] ?? 'Open';
                    $initIsClosed = $initOppStatus === 'Closed';
                    $initBadgeClass = $initIsClosed
                        ? 'bg-slate-200 text-slate-800 dark:bg-slate-700 dark:text-slate-300'
                        : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300';
                    $initDotClass = $initIsClosed
                        ? 'bg-slate-500'
                        : 'bg-emerald-500 animate-pulse';
                    ?>
                    <span id="heroStatusBadge" class="inline-flex items-center gap-1.5 px-3 py-1 <?php echo $initBadgeClass; ?> font-bold text-xs rounded-full">
                        <span id="heroStatusDot" class="w-2 h-2 rounded-full <?php echo $initDotClass; ?>"></span>
                        <span id="heroStatusText"><?php echo htmlspecialchars($initOppStatus); ?></span>
                    </span>
                    <span id="heroTypeBadge" class="px-2.5 py-1 bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300 font-bold text-xs rounded-lg">
                        <?php echo htmlspecialchars(($selectedOpportunity['type'] ?? '') === 'Job Opening' ? 'Job Opportunity' : ($selectedOpportunity['type'] ?? 'Job Opportunity')); ?>
                    </span>
                    <span id="heroEmploymentTypeBadge" class="px-2.5 py-1 bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300 font-semibold text-xs rounded-lg <?php echo empty($selectedOpportunity['employment_type']) ? 'hidden' : ''; ?>">
                        <?php echo htmlspecialchars($selectedOpportunity['employment_type'] ?? ''); ?>
                    </span>
                    <span id="heroModalityBadge" class="px-2.5 py-1 bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300 font-semibold text-xs rounded-lg <?php echo empty($selectedOpportunity['modality']) ? 'hidden' : ''; ?>">
                        <?php echo htmlspecialchars($selectedOpportunity['modality'] ?? ''); ?>
                    </span>
                </div>
                <div id="heroSlotsBadge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-900 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                    <span class="material-symbols-outlined text-sm">groups</span>
                    <span id="heroTotalSlots"><?php echo !empty($selectedOpportunity['total_slots']) ? htmlspecialchars($selectedOpportunity['total_slots']) . ' Slots Available' : 'Open Slots'; ?></span>
                </div>
            </div>

            <!-- Title & Description -->
            <h1 id="heroTitle" class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white mb-2 break-words">
                <?php echo htmlspecialchars($selectedOpportunity['title'] ?? 'No active opportunity selected'); ?>
            </h1>
            <p id="heroDesc" class="text-slate-600 dark:text-slate-300 text-sm sm:text-base leading-relaxed mb-6 break-words">
                <?php echo htmlspecialchars($selectedOpportunity['description'] ?? 'Select a live opportunity from the panel to see matched candidates and score breakdowns.'); ?>
            </p>

            <!-- Specifications Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
                <!-- Compensation -->
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-700/50 border border-slate-100 dark:border-slate-700">
                    <div class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 mb-1">
                        <span class="material-symbols-outlined text-emerald-600 text-sm">payments</span>
                        <span class="font-medium uppercase tracking-wider text-[10px]">Compensation</span>
                    </div>
                    <p id="heroCompensation" class="font-bold text-sm text-slate-900 dark:text-white truncate">
                        <?php echo htmlspecialchars($selectedOpportunity['compensation'] ?? 'Not specified'); ?>
                    </p>
                </div>

                <!-- Schedule -->
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-700/50 border border-slate-100 dark:border-slate-700">
                    <div class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 mb-1">
                        <span class="material-symbols-outlined text-blue-600 text-sm">work_history</span>
                        <span class="font-medium uppercase tracking-wider text-[10px]">Schedule</span>
                    </div>
                    <p id="heroSchedule" class="font-bold text-sm text-slate-900 dark:text-white truncate">
                        <?php echo htmlspecialchars($selectedOpportunity['work_schedule'] ?? ($selectedOpportunity['employment_type'] ?? 'Flexible')); ?>
                    </p>
                </div>

                <!-- Location -->
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-700/50 border border-slate-100 dark:border-slate-700">
                    <div class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 mb-1">
                        <span class="material-symbols-outlined text-rose-500 text-sm">location_on</span>
                        <span class="font-medium uppercase tracking-wider text-[10px]">Location</span>
                    </div>
                    <p id="heroLocation" class="font-bold text-sm text-slate-900 dark:text-white truncate">
                        <?php echo htmlspecialchars($selectedOpportunity['location'] ?? 'Panaon'); ?>
                    </p>
                </div>

                <!-- Deadline -->
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-700/50 border border-slate-100 dark:border-slate-700">
                    <div class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 mb-1">
                        <span class="material-symbols-outlined text-amber-500 text-sm">event</span>
                        <span class="font-medium uppercase tracking-wider text-[10px]">Deadline</span>
                    </div>
                    <p id="heroDeadline" class="font-bold text-sm text-slate-900 dark:text-white truncate">
                        <?php echo !empty($selectedOpportunity['deadline']) ? date('M d, Y', strtotime($selectedOpportunity['deadline'])) : 'No deadline'; ?>
                    </p>
                </div>
            </div>

            <!-- Target Required Skills Tags -->
            <div class="mb-6">
                <div class="flex items-center gap-2 mb-2">
                    <span class="material-symbols-outlined text-blue-600 text-sm">psychology</span>
                    <span class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Required Skills for Matching</span>
                </div>
                <div id="heroSkillsContainer" class="flex flex-wrap gap-1.5">
                    <?php if (!empty($selectedOpportunitySkills)): ?>
                        <?php foreach ($selectedOpportunitySkills as $skill): ?>
                            <span class="px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300 border border-blue-100 dark:border-blue-800 text-xs font-semibold">
                                <?php echo htmlspecialchars($skill); ?>
                            </span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span class="text-xs text-slate-400 italic">No specific skills listed</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Bottom Pipeline Summary Strip -->
        <div class="pt-4 border-t border-slate-100 dark:border-slate-700 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="flex items-center gap-2 text-slate-600 dark:text-slate-400 font-medium">
                <span class="material-symbols-outlined text-blue-900 dark:text-blue-400 text-base">people</span>
                <span id="heroMatchCount"><strong id="totalMatchesCount">0</strong> applicants found</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 font-bold">
                <span class="px-2.5 py-1 rounded-md bg-blue-50 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-800">
                    Shortlisted: <span id="heroPendingCount">0</span>
                </span>
                <span class="px-2.5 py-1 rounded-md bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                    Accepted: <span id="heroAcceptedCount">0</span>
                </span>
                <span class="px-2.5 py-1 rounded-md bg-purple-50 dark:bg-purple-900/30 text-purple-800 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                    Hired: <span id="heroHiredCount">0</span>
                </span>
            </div>
        </div>
    </div>

    <!-- Matching Parameters Filter Panel -->
    <div class="min-w-0 rounded-2xl bg-gradient-to-br from-blue-900 via-blue-900 to-indigo-950 text-white p-6 shadow-xl flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between border-b border-blue-800/80 pb-3 mb-5">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-blue-300 text-xl">tune</span>
                    <h3 class="font-extrabold text-lg text-white">Matching Parameters</h3>
                </div>
                <span class="text-[11px] font-semibold text-blue-200 bg-blue-800/60 px-2.5 py-0.5 rounded-full border border-blue-700/60">
                    Filter &amp; Shortlist
                </span>
            </div>

            <!-- 1. Target Opportunity -->
            <div class="mb-5">
                <label for="oppSelect" class="flex items-center justify-between text-xs font-bold uppercase tracking-wide text-blue-200 mb-2">
                    <span>Target Opportunity</span>
                    <span class="text-[10px] text-blue-300 font-medium"><?php echo count($openOpportunities); ?> Open<?php if (count($closedOpportunities) > 0): ?> · <?php echo count($closedOpportunities); ?> Closed<?php endif; ?></span>
                </label>
                <div class="relative">
                    <select id="oppSelect" onchange="handleOpportunityChange(this.value)"
                        class="w-full bg-blue-950/60 border border-blue-600/70 rounded-xl py-3 pl-4 pr-10 text-sm text-white focus:ring-2 focus:ring-blue-400 focus:border-blue-400 transition-all cursor-pointer font-medium appearance-none">
                        <option value="">-- Choose Opportunity --</option>
                        <?php if (!empty($openOpportunities)): ?>
                            <optgroup label="Open Opportunities (<?php echo count($openOpportunities); ?>)">
                                <?php foreach ($openOpportunities as $opportunityList): ?>
                                    <option value="<?php echo $opportunityList['id']; ?>"
                                        <?php echo $selectedOpportunityId == $opportunityList['id'] ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($opportunityList['title']); ?><?php if ($showOpportunityType): ?> (<?php echo htmlspecialchars($opportunityList['type']); ?>)<?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($closedOpportunities)): ?>
                            <optgroup label="Closed Opportunities (<?php echo count($closedOpportunities); ?>)">
                                <?php foreach ($closedOpportunities as $opportunityList): ?>
                                    <option value="<?php echo $opportunityList['id']; ?>"
                                        <?php echo $selectedOpportunityId == $opportunityList['id'] ? ' selected' : ''; ?>>
                                        [Closed] <?php echo htmlspecialchars($opportunityList['title']); ?><?php if ($showOpportunityType): ?> (<?php echo htmlspecialchars($opportunityList['type']); ?>)<?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($otherOpportunities)): ?>
                            <optgroup label="Other Opportunities (<?php echo count($otherOpportunities); ?>)">
                                <?php foreach ($otherOpportunities as $opportunityList): ?>
                                    <option value="<?php echo $opportunityList['id']; ?>"
                                        <?php echo $selectedOpportunityId == $opportunityList['id'] ? ' selected' : ''; ?>>
                                        [<?php echo htmlspecialchars($opportunityList['status']); ?>] <?php echo htmlspecialchars($opportunityList['title']); ?><?php if ($showOpportunityType): ?> (<?php echo htmlspecialchars($opportunityList['type']); ?>)<?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-blue-300 pointer-events-none text-xl">expand_more</span>
                </div>
            </div>

            <!-- 2. Minimum Match Score with Presets -->
            <div id="matchScoreFilter" class="<?php echo $hasJobOpportunity ? '' : 'hidden'; ?> mb-5 bg-blue-950/40 p-4 rounded-xl border border-blue-800/60">
                <div class="flex justify-between items-center mb-2">
                    <label for="scoreRangeInput" class="text-xs font-bold uppercase tracking-wide text-blue-200">Minimum Match Score</label>
                    <span id="scoreBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-black bg-blue-500 text-white">
                        <span id="scoreDisplay"><?php echo $minScore; ?>%</span>
                    </span>
                </div>
                <input type="range" id="scoreRangeInput" name="min_score" min="0" max="100" value="<?php echo $minScore; ?>"
                    class="w-full h-2 bg-blue-800/80 rounded-lg appearance-none cursor-pointer accent-blue-400 mb-3"
                    oninput="updateScoreFilter(this.value)" />
                
                <!-- Quick Preset Buttons -->
                <div class="grid grid-cols-4 gap-1.5">
                    <button type="button" onclick="setScorePreset(0)"
                        class="score-preset-btn py-1.5 px-1.5 rounded-lg text-[11px] font-bold text-center transition-all bg-blue-800/60 text-blue-200 hover:bg-blue-700" data-preset="0">
                        All (0%)
                    </button>
                    <button type="button" onclick="setScorePreset(50)"
                        class="score-preset-btn py-1.5 px-1.5 rounded-lg text-[11px] font-bold text-center transition-all bg-blue-800/60 text-blue-200 hover:bg-blue-700" data-preset="50">
                        50%+
                    </button>
                    <button type="button" onclick="setScorePreset(70)"
                        class="score-preset-btn py-1.5 px-1.5 rounded-lg text-[11px] font-bold text-center transition-all bg-blue-800/60 text-blue-200 hover:bg-blue-700" data-preset="70">
                        70%+
                    </button>
                    <button type="button" onclick="setScorePreset(85)"
                        class="score-preset-btn py-1.5 px-1.5 rounded-lg text-[11px] font-bold text-center transition-all bg-blue-800/60 text-blue-200 hover:bg-blue-700" data-preset="85">
                        85%+
                    </button>
                </div>
            </div>

            <!-- 3. Smart Shortlist Selector -->
            <div id="shortlistSelector" class="<?php echo $hasJobOpportunity ? '' : 'hidden'; ?> mb-2 bg-blue-950/40 p-4 rounded-xl border border-blue-800/60">
                <div class="flex items-center justify-between mb-2">
                    <label for="shortlistTarget" class="text-xs font-bold uppercase tracking-wide text-blue-200">Shortlist Target</label>
                    <div class="flex items-center gap-1.5">
                        <input type="number" id="shortlistTarget" min="1" max="500" value="5"
                            oninput="selectTopShortlist()"
                            class="w-16 rounded-lg border border-blue-700 bg-blue-900/80 px-2 py-1 text-xs font-bold text-center text-white focus:ring-2 focus:ring-blue-400">
                        <span class="text-xs text-blue-300 font-medium">candidates</span>
                    </div>
                </div>

                <!-- Quick Selection Preset Buttons -->
                <div class="flex flex-wrap gap-1.5 mb-3">
                    <button type="button" onclick="setShortlistTarget(3)" class="flex-1 py-1 px-2 rounded-lg text-[11px] font-semibold bg-blue-800/50 hover:bg-blue-700 text-blue-100 transition">
                        Top 3
                    </button>
                    <button type="button" onclick="setShortlistTarget(5)" class="flex-1 py-1 px-2 rounded-lg text-[11px] font-semibold bg-blue-800/50 hover:bg-blue-700 text-blue-100 transition">
                        Top 5
                    </button>
                    <button type="button" onclick="setShortlistTarget(10)" class="flex-1 py-1 px-2 rounded-lg text-[11px] font-semibold bg-blue-800/50 hover:bg-blue-700 text-blue-100 transition">
                        Top 10
                    </button>
                    <button type="button" onclick="setShortlistTarget(999)" class="flex-1 py-1 px-2 rounded-lg text-[11px] font-semibold bg-blue-800/50 hover:bg-blue-700 text-blue-100 transition">
                        All
                    </button>
                    <button type="button" onclick="clearAllSelections()" class="py-1 px-2 rounded-lg text-[11px] font-semibold bg-rose-900/40 hover:bg-rose-800 text-rose-200 border border-rose-800/50 transition">
                        Clear
                    </button>
                </div>

                <!-- Selection Status Badge -->
                <div class="bg-blue-900/60 rounded-lg p-2.5 flex items-center justify-between text-xs border border-blue-800/50">
                    <span class="text-blue-200 flex items-center gap-1">
                        <span class="material-symbols-outlined text-sm text-blue-300">checklist</span> Selected:
                    </span>
                    <span id="shortlistSelectionStatus" class="font-extrabold text-emerald-300">0 of 0 visible selected</span>
                </div>
            </div>
        </div>

        <!-- Broadcast Action Button -->
        <div class="mt-6 pt-4 border-t border-blue-800/80">
            <button type="button" id="broadcastBtn"
                onclick="document.getElementById('broadcastModal').classList.remove('hidden')"
                class="w-full py-3.5 px-4 bg-white text-blue-900 font-extrabold rounded-xl flex items-center justify-center gap-2 hover:bg-blue-50 active:scale-[0.98] transition-all shadow-lg focus:outline-none disabled:opacity-50 disabled:pointer-events-none">
                <span class="material-symbols-outlined text-lg">campaign</span>
                <span id="broadcastBtnText">Broadcast Message (0 Selected)</span>
            </button>
            <p class="text-[11px] text-blue-300/80 text-center mt-2">
                Send SMS, Email, or In-app alert to selected candidates
            </p>
        </div>
    </div>
</section>

<!-- Broadcast Modal -->
<div id="broadcastModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-3 sm:p-4 md:p-6 overflow-y-auto" onclick="if(event.target === this) document.getElementById('broadcastModal').classList.add('hidden')">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] my-auto overflow-y-auto shadow-2xl border border-slate-200 dark:border-slate-700">
        <div class="p-6 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 rounded-t-2xl">
            <h3 class="text-xl font-bold text-slate-900 dark:text-white flex items-center gap-2"><span
                    class="material-symbols-outlined text-blue-600">campaign</span> Send Notification</h3>
            <p class="text-sm text-slate-500 mt-1">Send an alert to the applicants selected for <span
                    id="broadcastOppName"><?php echo htmlspecialchars($selectedOpportunity['title'] ?? ''); ?></span>.
            </p>
        </div>
        <form id="broadcastNotificationForm" method="POST" enctype="multipart/form-data" class="p-6 space-y-6" onsubmit="return prepareBroadcastRecipients()">
            <input type="hidden" name="broadcast_matches" value="1">
            <input type="hidden" name="opportunity_id" id="broadcastOppId"
                value="<?php echo $selectedOpportunityId ?? ''; ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">

            <div class="space-y-4">
                <div>
                    <div class="flex items-center justify-between gap-3 mb-2">
                        <label for="templateSelect" class="text-sm font-bold text-slate-700 dark:text-slate-300">Choose a Template (Optional)</label>
                        <?php if (in_array($_SESSION['role'] ?? '', ['employer', 'training_provider'], true)): ?>
                            <button type="button" onclick="document.getElementById('createBroadcastTemplateModal').classList.remove('hidden')"
                                class="text-sm font-bold text-blue-900 dark:text-blue-300 hover:underline">Create Template</button>
                        <?php endif; ?>
                    </div>
                    <select id="templateSelect"
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"
                        onchange="applyTemplate()">
                        <option value="">-- Custom Message --</option>
                        <?php foreach ($templates as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>"
                                data-subject="<?php echo htmlspecialchars($t['subject'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                data-body="<?php echo htmlspecialchars($t['body'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($t['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="notificationTitle" class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Notification Title</label>
                    <input id="notificationTitle" name="notification_title" maxlength="255"
                        value="<?php echo htmlspecialchars('Match Alert: ' . ($selectedOpportunity['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"
                        placeholder="Notification title" required>
                </div>
                <div>
                    <div class="flex justify-between mb-2">
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 block">Message Body</label>
                    </div>
                    <textarea id="customMessageArea" name="custom_message" rows="5" required
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white font-mono"
                        placeholder="Write the message recipients should receive.">You have been shortlisted for this opportunity. Please prepare for next steps.</textarea>
                </div>
                <div>
                    <label for="broadcastAttachments" class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Attachments</label>
                    <input id="broadcastAttachments" type="file" name="attachment[]" multiple
                        accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png"
                        class="block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold hover:file:bg-slate-200">
                    <p class="mt-1 text-xs text-slate-500">Up to 3 files, 10 MB each. Files over 10 MB are rejected before upload. PDF, DOC, XLS, PPT, TXT, JPG, or PNG.</p>
                    <p id="broadcastAttachmentStatus" class="mt-1 text-sm font-semibold text-rose-700 dark:text-rose-300" role="alert" aria-live="polite"></p>
                </div>
            </div>

            <!-- Delivery Methods -->
            <div class="pt-4 border-t border-slate-200 dark:border-slate-700">
                <h4 class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-3">External Delivery Hooks</h4>
                <div class="flex flex-wrap gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="send_sms"
                            class="w-4 h-4 text-blue-900 bg-slate-100 border-slate-300 rounded focus:ring-blue-900"
                            checked>
                        <span class="text-sm text-slate-600 dark:text-slate-300 font-medium">Auto-send SMS (Semaphore)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="send_email"
                            class="w-4 h-4 text-blue-900 bg-slate-100 border-slate-300 rounded focus:ring-blue-900"
                            checked>
                        <span class="text-sm text-slate-600 dark:text-slate-300 font-medium">Auto-send Email (Brevo)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="send_in_app"
                            class="w-4 h-4 text-blue-900 bg-slate-100 border-slate-300 rounded focus:ring-blue-900"
                            checked>
                        <span class="text-sm text-slate-600 dark:text-slate-300 font-medium">In-system inbox</span>
                    </label>
                </div>
            </div>

            <div id="broadcastRecipients"></div>

            <div class="flex justify-end gap-3 pt-4 border-t border-slate-200 dark:border-slate-700 mt-6">
                <button type="button" onclick="document.getElementById('broadcastModal').classList.add('hidden')"
                    class="px-6 py-3 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600">
                    Cancel
                </button>
                <button type="submit" id="broadcastNotificationSubmit"
                    class="inline-flex items-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-xl font-bold text-sm hover:bg-blue-700 shadow-md disabled:cursor-wait disabled:opacity-70">
                    <span id="broadcastNotificationSubmitText">Send Notification</span>
                    <span id="broadcastNotificationSpinner" class="material-symbols-outlined animate-spin text-base" aria-hidden="true" hidden style="display:none">progress_activity</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php if (in_array($_SESSION['role'] ?? '', ['employer', 'training_provider'], true)): ?>
    <div id="createBroadcastTemplateModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[60] flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-xl w-full shadow-2xl border border-slate-200 dark:border-slate-700">
            <div class="p-6 border-b border-slate-200 dark:border-slate-700">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">Create Message Template</h3>
                <p class="text-sm text-slate-500 mt-1">Templates are private to your provider account and use plain text without variables.</p>
            </div>
            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                <input type="hidden" name="opportunity_id" value="<?php echo (int) ($selectedOpportunityId ?? 0); ?>">
                <div>
                    <label for="templateName" class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">Template Name</label>
                    <input id="templateName" name="template_name" maxlength="255" required
                        class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="templateSubject" class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">Notification Title</label>
                    <input id="templateSubject" name="template_subject" maxlength="255"
                        class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="templateBody" class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">Message Body</label>
                    <textarea id="templateBody" name="template_body" maxlength="5000" rows="4" required
                        class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="document.getElementById('createBroadcastTemplateModal').classList.add('hidden')"
                        class="px-5 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm">Cancel</button>
                    <button type="submit" name="create_broadcast_template" value="1"
                        class="px-5 py-2.5 bg-blue-900 text-white rounded-xl font-bold text-sm">Save Template</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    (function() {
        window.applyTemplate = function() {
            const sel = document.getElementById('templateSelect');
            const selected = sel.options[sel.selectedIndex];
            if (sel.value) {
                document.getElementById('customMessageArea').value = selected.dataset.body || '';
                if (selected.dataset.subject) {
                    document.getElementById('notificationTitle').value = selected.dataset.subject;
                }
            }
        }
    })();
</script>




<section class="mb-10">
    <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-4 mb-6">
        <div class="flex items-center gap-3">
            <div
                class="w-10 h-10 rounded-full bg-green-100 dark:bg-green-900/30 flex items-center justify-center text-green-700 dark:text-green-400 shadow-sm">
                <span class="material-symbols-outlined">work</span>
            </div>
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Employment Pipeline</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 font-medium">Real-time candidate sorting and
                    shortlisting.</p>
            </div>
        </div>
        <span class="text-sm font-bold text-slate-500 bg-slate-100 py-1 px-3 rounded-full"><span
        id="totalMatchesCount">0</span> total applicants</span>
    </div>

    <div class="mb-5">
        <label for="applicantSearch" class="sr-only">Search applicants across all statuses</label>
        <input type="search" id="applicantSearch" oninput="filterMatchesBySearch()"
            placeholder="Search applicants across all statuses..."
            class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200 dark:border-slate-600 dark:bg-slate-800 dark:text-white">
        <p id="applicantSearchStatus" class="mt-1 text-xs text-slate-500 dark:text-slate-400" aria-live="polite"></p>
    </div>

    <!-- Kanban Grid -->
    <div class="kanban-board grid grid-cols-1 xl:grid-cols-2 gap-8">

        <!-- LEFT COLUMN: SHORTLISTED / REJECTED TABS -->
        <div
            class="bg-slate-50 dark:bg-slate-800/50 rounded-2xl p-4 border border-slate-200 dark:border-slate-700 min-h-[480px] max-h-[75vh] xl:h-[800px] xl:max-h-none flex flex-col relative">
            <div class="flex border-b border-slate-200 dark:border-slate-700 mb-4">
                <button onclick="switchTab('shortlisted')" id="tabShortlisted"
                    class="flex-1 py-2 text-sm font-bold border-b-2 border-blue-600 text-blue-600">Shortlisted (<span
                        id="pendingCount">0</span>)</button>
                <button onclick="switchTab('rejected')" id="tabRejected"
                    class="flex-1 py-2 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300">Rejected
                    (<span id="rejectedCount">0</span>)</button>
            </div>


            <div id="pendingSelectionControls" class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    <input type="checkbox" id="selectAllPending" onchange="toggleStageSelection('Pending', this.checked)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600">
                    Select all shortlisted
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="bulkUpdateStage('Pending', 'Accepted')"
                        class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-bold text-white">Accept selected</button>
                    <button type="button" onclick="bulkUpdateStage('Pending', 'Rejected')"
                        class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-bold text-white">Reject selected</button>
                </div>
            </div>
            <div id="rejectedSelectionControls" class="hidden flex flex-wrap items-center justify-between gap-2 mb-3">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    <input type="checkbox" id="selectAllRejected" onchange="toggleStageSelection('Rejected', this.checked)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600">
                    Select all rejected
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="bulkUpdateStage('Rejected', 'Pending')"
                        class="rounded-md bg-blue-600 px-3 py-1.5 text-xs font-bold text-white">Shortlist selected</button>
                    <button type="button" onclick="bulkUpdateStage('Rejected', 'Accepted')"
                        class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-bold text-white">Accept selected</button>
                </div>
            </div>
            <div id="colPending" class="flex-1 overflow-y-auto space-y-4 pr-2 pb-4">
                <?php if ($selectedOpportunityId): ?>
                    <div class="skeleton-pulse h-32 w-full rounded-xl"></div>
                    <div class="skeleton-pulse h-32 w-full rounded-xl"></div>
                <?php else: ?>
                    <div class="p-8 text-center text-slate-400 dark:text-slate-500 text-sm">
                        <span class="material-symbols-outlined text-4xl mb-2 opacity-30 block">touch_app</span>
                        Please select an opportunity above to view candidates.
                    </div>
                <?php endif; ?>
            </div>
            <div id="colRejected" class="flex-1 overflow-y-auto space-y-4 pr-2 pb-4 hidden"></div>
        </div>

        <!-- RIGHT COLUMN: ACCEPTED / HIRED / FIRED -->
        <div
            class="bg-blue-50/50 dark:bg-blue-900/10 rounded-2xl p-4 border border-blue-100 dark:border-blue-800/50 min-h-[480px] max-h-[75vh] xl:h-[800px] xl:max-h-none flex flex-col">
            <div class="flex border-b border-blue-100 dark:border-blue-800/50 mb-4">
                <button onclick="switchOutcomeTab('Accepted')" id="tabAccepted"
                    class="flex-1 py-2 text-sm font-bold border-b-2 border-blue-600 text-blue-600">Accepted (<span id="acceptedCount">0</span>)</button>
                <button onclick="switchOutcomeTab('Hired')" id="tabHired"
                    class="flex-1 py-2 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400">Hired (<span id="hiredCount">0</span>)</button>
                <button onclick="switchOutcomeTab('Fired')" id="tabFired"
                    class="flex-1 py-2 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400">Fired (<span id="firedCount">0</span>)</button>
            </div>

            <div id="acceptedSelectionControls" class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    <input type="checkbox" id="selectAllAccepted" onchange="toggleStageSelection('Accepted', this.checked)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600">
                    Select all accepted
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="bulkUpdateStage('Accepted', 'Rejected')"
                        class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-bold text-white">Reject selected</button>
                    <button type="button" onclick="bulkUpdateStage('Accepted', 'Hired')"
                        class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-bold text-white">Hire selected</button>
                </div>
            </div>
            <div id="hiredSelectionControls" class="hidden flex flex-wrap items-center justify-between gap-2 mb-3">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    <input type="checkbox" id="selectAllHired" onchange="toggleStageSelection('Hired', this.checked)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600">
                    Select all hired
                </label>
                <button type="button" onclick="bulkUpdateStage('Hired', 'Fired')"
                    class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-bold text-white">Fire selected</button>
            </div>
            <div id="firedSelectionControls" class="hidden flex flex-wrap items-center justify-between gap-2 mb-3">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    <input type="checkbox" id="selectAllFired" onchange="toggleStageSelection('Fired', this.checked)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600">
                    Select all fired
                </label>
                <button type="button" onclick="bulkUpdateStage('Fired', 'Hired')"
                    class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-bold text-white">Rehire selected</button>
            </div>
            <div id="colAccepted" class="flex-1 overflow-y-auto space-y-4 pr-2 pb-4">
                <?php if ($selectedOpportunityId): ?>
                    <div class="skeleton-pulse h-32 w-full rounded-xl"></div>
                    <div class="skeleton-pulse h-32 w-full rounded-xl"></div>
                <?php else: ?>
                    <div class="p-8 text-center text-slate-400 dark:text-slate-500 text-sm">
                        <span class="material-symbols-outlined text-4xl mb-2 opacity-30 block">touch_app</span>
                        Please select an opportunity above to view candidates.
                    </div>
                <?php endif; ?>
            </div>
            <div id="colHired" class="hidden flex-1 overflow-y-auto space-y-4 pr-2 pb-4"></div>
            <div id="colFired" class="hidden flex-1 overflow-y-auto space-y-4 pr-2 pb-4"></div>
        </div>
    </div>
</section>

<!-- Details Modal -->
<div id="detailsModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 flex items-center justify-center p-3 sm:p-4 md:p-6 overflow-y-auto" onclick="if(event.target === this) document.getElementById('detailsModal').classList.add('hidden')">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-lg w-full max-h-[90vh] my-auto overflow-y-auto shadow-2xl border border-slate-200 dark:border-slate-700">
        <div class="p-5 sm:p-6 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center">
            <h3 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">Candidate Details</h3>
            <button onclick="document.getElementById('detailsModal').classList.add('hidden')"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg transition-colors">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <div class="p-5 sm:p-6 space-y-4 break-words">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 text-sm">
                <div><span class="block text-slate-500 text-xs">Name</span> <span id="mdlName"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div><span class="block text-slate-500 text-xs">Age</span> <span id="mdlAge"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div><span class="block text-slate-500 text-xs">Sex</span> <span id="mdlGender"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div><span class="block text-slate-500 text-xs">Barangay</span> <span id="mdlBarangay"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Location</span> <span id="mdlLocation"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Educational Attainment</span> <span
                        id="mdlEdu" class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Course / Field of Study</span> <span
                        id="mdlCourse" class="font-bold text-slate-900 dark:text-white"></span></div>
                <div><span class="block text-slate-500 text-xs">Experience</span> <span id="mdlExperience"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div><span class="block text-slate-500 text-xs">Occupation</span> <span id="mdlOccupation"
                        class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Current Work Status</span> <span
                        id="mdlWorkStatus" class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Primary Skill</span> <span
                        id="mdlPrimarySkill" class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Skills / Certifications</span> <span
                        id="mdlSkills" class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Interests</span> <span
                        id="mdlInterests" class="font-bold text-slate-900 dark:text-white"></span></div>
                <div class="col-span-2 hidden" id="mdlContactRow"><span class="block text-slate-500 text-xs">Contact</span> <span
                        id="mdlContact" class="font-bold text-slate-900 dark:text-white break-all"></span></div>
                <div class="col-span-2"><span class="block text-slate-500 text-xs">Uploaded Certificate Documents</span>
                    <div id="mdlCertificateDocuments" class="mt-1 flex flex-col items-start gap-1"></div>
                </div>
            </div>
        </div>
    </div>
</div>



<!-- Real-time Logic -->
<link rel="stylesheet" href="../assets/css/match-tooltip.css">
<script src="../assets/js/match-tooltip.js"></script>
<script>
    (function() {
        let broadcastSubmitting = false;
        const broadcastFileInput = document.getElementById('broadcastAttachments');
        const broadcastAttachmentStatus = document.getElementById('broadcastAttachmentStatus');
        const maxBroadcastFileSize = 10 * 1024 * 1024;
        const maxBroadcastFiles = 3;

        function resetBroadcastSubmissionUi() {
            const submitButton = document.getElementById('broadcastNotificationSubmit');
            const submitText = document.getElementById('broadcastNotificationSubmitText');
            const spinner = document.getElementById('broadcastNotificationSpinner');
            if (!submitButton || !submitText || !spinner) return;

            broadcastSubmitting = false;
            submitButton.disabled = false;
            submitButton.removeAttribute('aria-busy');
            submitText.textContent = 'Send Notification';
            spinner.hidden = true;
            spinner.style.display = 'none';
        }

        resetBroadcastSubmissionUi();
        window.addEventListener('pageshow', resetBroadcastSubmissionUi);

        if (broadcastFileInput) {
            broadcastFileInput.addEventListener('change', function() {
                const files = Array.from(broadcastFileInput.files || []);
                const oversizedFile = files.find((file) => file.size > maxBroadcastFileSize);
                let errorMessage = '';

                if (files.length > maxBroadcastFiles) {
                    errorMessage = 'You can attach up to 3 files per notification. Remove the extra files before continuing.';
                } else if (oversizedFile) {
                    errorMessage = `${oversizedFile.name} is larger than 10 MB. Choose a smaller file; it was not uploaded.`;
                }

                if (errorMessage) {
                    broadcastFileInput.value = '';
                    if (broadcastAttachmentStatus) broadcastAttachmentStatus.textContent = errorMessage;
                    customAlert(errorMessage, 'Attachment not accepted', 'error');
                    return;
                }

                if (broadcastAttachmentStatus) broadcastAttachmentStatus.textContent = '';
            });
        }

        window.switchTab = function(tab) {
            if (tab === 'shortlisted') {
                document.getElementById('tabShortlisted').className =
                    'flex-1 py-2 text-sm font-bold border-b-2 border-blue-600 text-blue-600';
                document.getElementById('tabRejected').className =
                    'flex-1 py-2 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300';
                document.getElementById('colPending').classList.remove('hidden');
                document.getElementById('colRejected').classList.add('hidden');
            } else {
                document.getElementById('tabRejected').className =
                    'flex-1 py-2 text-sm font-bold border-b-2 border-red-600 text-red-600';
                document.getElementById('tabShortlisted').className =
                    'flex-1 py-2 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300';
                document.getElementById('colRejected').classList.remove('hidden');
                document.getElementById('colPending').classList.add('hidden');
            }
            document.getElementById('pendingSelectionControls').classList.toggle('hidden', tab !== 'shortlisted');
            document.getElementById('rejectedSelectionControls').classList.toggle('hidden', tab !== 'rejected');
            syncSelectAllCheckboxes();
        }

        window.switchOutcomeTab = function(status) {
            ['Accepted', 'Hired', 'Fired'].forEach((stage) => {
                const active = stage === status;
                document.getElementById(`tab${stage}`).className = active ?
                    'flex-1 py-2 text-sm font-bold border-b-2 border-blue-600 text-blue-600' :
                    'flex-1 py-2 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400';
                document.getElementById(`col${stage}`).classList.toggle('hidden', !active);
                document.getElementById(`${stage.toLowerCase()}SelectionControls`).classList.toggle('hidden', !active);
            });
            syncSelectAllCheckboxes();
        }

        window.showDetailsModal = function(match) {
            const fullName = [match.first_name, match.middle_name, match.last_name, match.suffix]
                .filter((value) => value !== null && value !== undefined && String(value).trim() !== '')
                .join(' ');
            document.getElementById('mdlName').textContent = fullName;
            document.getElementById('mdlAge').textContent = match.age || 'N/A';
            document.getElementById('mdlGender').textContent = match.gender || 'N/A';
            document.getElementById('mdlBarangay').textContent = match.barangay || 'N/A';
            document.getElementById('mdlLocation').textContent = [match.municipality, match.province].filter(Boolean).join(', ') || 'N/A';
            document.getElementById('mdlEdu').textContent = match.education_level || 'N/A';
            document.getElementById('mdlCourse').textContent = match.course || 'N/A';
            document.getElementById('mdlExperience').textContent = match.experience_years === null || match.experience_years === undefined || match.experience_years === ''
                ? 'N/A'
                : `${match.experience_years} year(s)`;
            document.getElementById('mdlOccupation').textContent = match.occupation || 'N/A';
            document.getElementById('mdlWorkStatus').textContent = match.work_status || match.engagement_status || 'N/A';
            document.getElementById('mdlPrimarySkill').textContent = match.primary_skill || 'N/A';
            const skillsAndCertificates = [match.skills, match.certificates]
                .map((value) => String(value || '').trim())
                .filter((value, index, values) => value !== '' && values.indexOf(value) === index);
            document.getElementById('mdlSkills').textContent = skillsAndCertificates.join('; ') || 'N/A';
            document.getElementById('mdlInterests').textContent = match.interests || 'N/A';
            const contactRow = document.getElementById('mdlContactRow');
            const contactVal = [match.email, match.phone].map((v) => String(v || '').trim()).filter(Boolean).join(' · ');
            if (contactRow && contactVal) {
                document.getElementById('mdlContact').textContent = contactVal;
                contactRow.classList.remove('hidden');
            } else if (contactRow) {
                contactRow.classList.add('hidden');
            }

            const certificateDocuments = document.getElementById('mdlCertificateDocuments');
            certificateDocuments.replaceChildren();
            const documentCount = Math.max(0, Number(match.supporting_document_count) || 0);
            const profileId = Number(match.osy_id);
            const opportunityId = Number(window.currentOpportunityId);
            const addDocumentLink = (type, index, label) => {
                const params = new URLSearchParams({
                    type,
                    profile_id: String(profileId),
                    opportunity_id: String(opportunityId),
                });
                if (index !== null) params.set('index', String(index));
                const documentUrl = `youth-document.php?${params.toString()}`;
                const documentItem = document.createElement('div');
                documentItem.className = 'flex flex-col items-start gap-1';

                const link = document.createElement('a');
                link.href = documentUrl;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.className = 'text-sm font-semibold text-blue-700 hover:underline dark:text-blue-400';

                if (type === 'certification') {
                    const previewParams = new URLSearchParams(params);
                    previewParams.set('w', '480');
                    const preview = document.createElement('img');
                    preview.src = `youth-document.php?${previewParams.toString()}`;
                    preview.alt = `${label} preview`;
                    link.setAttribute('aria-label', label);
                    preview.loading = 'lazy';
                    preview.decoding = 'async';
                    preview.className = 'max-h-40 max-w-full rounded-lg border border-slate-200 object-contain dark:border-slate-600';
                    preview.addEventListener('error', () => {
                        link.textContent = label;
                        link.removeAttribute('aria-label');
                    }, { once: true });
                    link.appendChild(preview);
                } else {
                    link.textContent = label;
                }

                documentItem.appendChild(link);
                certificateDocuments.appendChild(documentItem);
            };

            for (let index = 0; index < documentCount; index++) {
                addDocumentLink('certification', index, `View certificate document ${index + 1}`);
            }
            if (match.certificate_document_available) {
                addDocumentLink('certificate', null, 'View certificate file');
            }
            if (!certificateDocuments.childElementCount) {
                certificateDocuments.textContent = 'No uploaded certificate documents.';
            }
            document.getElementById('detailsModal').classList.remove('hidden');
        }

        window.currentOpportunityId = <?php echo $selectedOpportunityId ?: 'null'; ?>;
        window.currentOpportunityTitle = "<?php echo addslashes($selectedOpportunity['title'] ?? ''); ?>";
        window.isJobOpportunity = <?php echo $hasJobOpportunity ? 'true' : 'false'; ?>;
        window.autoSelectShortlistAfterLoad = window.isJobOpportunity;
        window.switchOutcomeTab('Accepted');

        window.toggleStageSelection = function(status, checked) {
            document.querySelectorAll(`.match-select[data-status="${status}"]`).forEach((input) => {
                const card = input.closest('.match-card');
                if (card && card.style.display !== 'none' && !card.classList.contains('hidden')) {
                    input.checked = checked;
                }
            });
            syncSelectAllCheckboxes();
        }

        window.setShortlistTarget = function(count) {
            const targetInput = document.getElementById('shortlistTarget');
            if (targetInput) {
                targetInput.value = count;
                selectTopShortlist();
            }
        };

        window.clearAllSelections = function() {
            document.querySelectorAll('.match-select').forEach((cb) => { cb.checked = false; });
            syncSelectAllCheckboxes();
        };

        function updateShortlistSelectionUI() {
            const allVisiblePending = Array.from(document.querySelectorAll('#colPending .match-card'))
                .filter((card) => getComputedStyle(card).display !== 'none');
            const checkedPending = allVisiblePending.filter((card) => {
                const cb = card.querySelector('.match-select');
                return cb && cb.checked;
            });
            const totalCheckedAllStages = document.querySelectorAll('.match-select:checked').length;

            const status = document.getElementById('shortlistSelectionStatus');
            if (status) {
                status.textContent = `${checkedPending.length} of ${allVisiblePending.length} visible selected`;
            }

            const broadcastBtn = document.getElementById('broadcastBtn');
            const broadcastBtnText = document.getElementById('broadcastBtnText');
            if (broadcastBtn && broadcastBtnText) {
                if (totalCheckedAllStages > 0) {
                    broadcastBtn.disabled = false;
                    broadcastBtnText.textContent = `Broadcast Message (${totalCheckedAllStages} Selected)`;
                } else {
                    broadcastBtn.disabled = true;
                    broadcastBtnText.textContent = 'Broadcast Message (0 Selected)';
                }
            }
        }

        window.selectTopShortlist = function() {
            if (!window.isJobOpportunity) return;
            const targetInput = document.getElementById('shortlistTarget');
            const target = Math.min(500, Math.max(1, parseInt(targetInput.value, 10) || 1));
            targetInput.value = target;
            const pending = Array.from(document.querySelectorAll('#colPending .match-card'))
                .filter((card) => getComputedStyle(card).display !== 'none')
                .sort((a, b) => {
                    const scoreA = Number(a.dataset.score);
                    const scoreB = Number(b.dataset.score);
                    return (Number.isFinite(scoreB) ? scoreB : -1) - (Number.isFinite(scoreA) ? scoreA : -1);
                });
            document.querySelectorAll('.match-select[data-status="Pending"]').forEach((input) => input.checked = false);
            pending.slice(0, target).forEach((card) => {
                const checkbox = card.querySelector('.match-select');
                if (checkbox) checkbox.checked = true;
            });
            syncSelectAllCheckboxes();
        }

        window.filterMatchesBySearch = function() {
            const query = document.getElementById('applicantSearch').value.trim().toLocaleLowerCase();
            const threshold = parseInt(document.querySelector('input[name="min_score"]')?.value, 10) || 0;
            const isJobOpportunity = window.isJobOpportunity;
            const matchingCards = [];

            document.querySelectorAll('.match-card').forEach((card) => {
                const name = card.querySelector('h3')?.textContent.trim().toLocaleLowerCase() || '';
                const skill = card.querySelector('h3 + p')?.textContent.trim().toLocaleLowerCase() || '';
                const searchableText = `${name} ${skill}`;
                const matchesQuery = !query || searchableText.includes(query);
                const hasScore = card.dataset.score !== '';
                const matchesScore = !isJobOpportunity || !hasScore || Number(card.dataset.score) >= threshold;
                const visible = matchesQuery && matchesScore;
                card.style.display = visible ? '' : 'none';
                if (visible) {
                    matchingCards.push({
                        card,
                        name,
                        status: card.querySelector('.match-select')?.dataset.status || ''
                    });
                }
            });

            updateCounts();
            syncSelectAllCheckboxes();
            const statusMessage = document.getElementById('applicantSearchStatus');
            if (query && matchingCards.length) {
                matchingCards.sort((first, second) => {
                    const firstExact = first.name === query ? 0 : 1;
                    const secondExact = second.name === query ? 0 : 1;
                    return firstExact - secondExact;
                });
                const match = matchingCards[0];
                if (match.status === 'Pending' || match.status === 'Rejected') {
                    switchTab(match.status === 'Pending' ? 'shortlisted' : 'rejected');
                } else {
                    switchOutcomeTab(match.status);
                }
                statusMessage.textContent = `${matchingCards.length} matching applicant(s). Showing ${match.status}.`;
            } else if (query) {
                statusMessage.textContent = 'No applicants match this search.';
            } else {
                statusMessage.textContent = '';
            }
        }

        function syncSelectAllCheckboxes() {
            [
                ['Pending', 'selectAllPending'],
                ['Rejected', 'selectAllRejected'],
                ['Accepted', 'selectAllAccepted'],
                ['Hired', 'selectAllHired'],
                ['Fired', 'selectAllFired']
            ]
            .forEach(([status, id]) => {
                const visible = Array.from(document.querySelectorAll(`.match-select[data-status="${status}"]`))
                    .filter((input) => {
                        const card = input.closest('.match-card');
                        const col = card?.parentElement;
                        return card && card.style.display !== 'none' && !card.classList.contains('hidden') && !col?.classList.contains('hidden');
                    });
                const master = document.getElementById(id);
                if (master) {
                    const checkedCount = visible.filter((input) => input.checked).length;
                    master.checked = visible.length > 0 && checkedCount === visible.length;
                    master.indeterminate = visible.length > 0 && checkedCount > 0 && checkedCount < visible.length;
                }
            });
            updateShortlistSelectionUI();
        }

        document.addEventListener('change', (event) => {
            if (event.target.matches('.match-select')) syncSelectAllCheckboxes();
        });

        window.setScorePreset = function(score) {
            const range = document.getElementById('scoreRangeInput');
            if (range) range.value = score;
            updateScoreFilter(score);
        };

        window.updateScoreFilter = function(val) {
            const num = parseInt(val, 10) || 0;
            const scoreDisplay = document.getElementById('scoreDisplay');
            const scoreBadge = document.getElementById('scoreBadge');
            if (scoreDisplay) scoreDisplay.textContent = num + '%';
            if (scoreBadge) {
                scoreBadge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-black ' +
                    (num >= 85 ? 'bg-emerald-500 text-white' :
                     num >= 70 ? 'bg-sky-500 text-white' :
                     num >= 50 ? 'bg-amber-500 text-white' :
                     'bg-slate-600 text-white');
            }
            document.querySelectorAll('.score-preset-btn').forEach(btn => {
                const presetVal = Number(btn.dataset.preset);
                const active = presetVal === num;
                btn.classList.toggle('bg-blue-500', active);
                btn.classList.toggle('text-white', active);
                btn.classList.toggle('bg-blue-800/60', !active);
                btn.classList.toggle('text-blue-200', !active);
            });
            filterMatchesBySearch();
        };

        window.bulkUpdateStage = async function(fromStatus, toStatus) {
            const selected = Array.from(document.querySelectorAll(`.match-select[data-status="${fromStatus}"]:checked`));
            if (!selected.length) {
                customAlert('Select at least one applicant first.', 'No applicants selected', 'error');
                return;
            }
            for (const checkbox of selected) {
                const result = await updateMatchStatus(checkbox.value, toStatus, false);
                if (!result) return;
            }
            await loadMatchesAJAX(currentOpportunityId);
        }

        window.prepareBroadcastRecipients = function() {
            if (broadcastSubmitting) return false;
            const fileInput = document.getElementById('broadcastAttachments');
            const files = Array.from(fileInput ? fileInput.files : []);
            if (files.length > maxBroadcastFiles || files.some((file) => file.size > maxBroadcastFileSize)) {
                const message = files.length > maxBroadcastFiles
                    ? 'You can attach up to 3 files per notification.'
                    : 'Attachments must be 10 MB or smaller each.';
                if (fileInput) fileInput.value = '';
                if (broadcastAttachmentStatus) broadcastAttachmentStatus.textContent = message;
                customAlert(message, 'Attachment not accepted', 'error');
                return false;
            }
            const selectedIds = Array.from(document.querySelectorAll('.match-select:checked'))
                .map((input) => input.value);
            if (!selectedIds.length) {
                customAlert('Select applicants using the checkboxes before sending.', 'No recipients selected', 'error');
                return false;
            }
            const recipientFields = document.getElementById('broadcastRecipients');
            recipientFields.replaceChildren(...selectedIds.map((id) => {
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'broadcast_match_ids[]';
                field.value = id;
                return field;
            }));
            broadcastSubmitting = true;
            const submitButton = document.getElementById('broadcastNotificationSubmit');
            submitButton.disabled = true;
            submitButton.setAttribute('aria-busy', 'true');
            document.getElementById('broadcastNotificationSubmitText').textContent = 'Sending...';
            const spinner = document.getElementById('broadcastNotificationSpinner');
            spinner.hidden = false;
            spinner.style.display = 'inline-block';
            return true;
        }

        function renderNoOpportunitySelected() {
            const noOppHtml = `<div class="p-8 text-center text-slate-400 dark:text-slate-500 text-sm">
                <span class="material-symbols-outlined text-4xl mb-2 opacity-30 block">touch_app</span>
                Please select an opportunity above to view candidates.
            </div>`;
            const colPending = document.getElementById('colPending');
            const colAccepted = document.getElementById('colAccepted');
            const colRejected = document.getElementById('colRejected');
            const colHired = document.getElementById('colHired');
            const colFired = document.getElementById('colFired');
            if (colPending) colPending.innerHTML = noOppHtml;
            if (colAccepted) colAccepted.innerHTML = noOppHtml;
            if (colRejected) colRejected.innerHTML = noOppHtml;
            if (colHired) colHired.innerHTML = noOppHtml;
            if (colFired) colFired.innerHTML = noOppHtml;

            const heroTitle = document.getElementById('heroTitle');
            if (heroTitle) heroTitle.textContent = 'No active opportunity selected';
            const heroDesc = document.getElementById('heroDesc');
            if (heroDesc) heroDesc.textContent = 'Select a live opportunity from the panel to view matched candidates and manage the placement pipeline.';
            const heroCompensation = document.getElementById('heroCompensation');
            if (heroCompensation) heroCompensation.textContent = '—';
            const heroSchedule = document.getElementById('heroSchedule');
            if (heroSchedule) heroSchedule.textContent = '—';
            const heroLocation = document.getElementById('heroLocation');
            if (heroLocation) heroLocation.textContent = '—';
            const heroDeadline = document.getElementById('heroDeadline');
            if (heroDeadline) heroDeadline.textContent = '—';
            const heroTotalSlots = document.getElementById('heroTotalSlots');
            if (heroTotalSlots) heroTotalSlots.textContent = 'Open Slots';
            const heroSkillsContainer = document.getElementById('heroSkillsContainer');
            if (heroSkillsContainer) heroSkillsContainer.innerHTML = '<span class="text-xs text-slate-400 italic">Select an opportunity to view requirements</span>';
            const heroStatusBadge = document.getElementById('heroStatusBadge');
            const heroStatusDot = document.getElementById('heroStatusDot');
            const heroStatusText = document.getElementById('heroStatusText');
            if (heroStatusText) heroStatusText.textContent = 'Select Opportunity';
            if (heroStatusBadge) {
                heroStatusBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400 font-bold text-xs rounded-full';
            }
            if (heroStatusDot) {
                heroStatusDot.className = 'w-2 h-2 rounded-full bg-slate-400';
            }

            document.getElementById('totalMatchesCount').textContent = '0';
            document.getElementById('heroPendingCount').textContent = '0';
            document.getElementById('heroAcceptedCount').textContent = '0';
            document.getElementById('heroHiredCount').textContent = '0';
            document.getElementById('pendingCount').textContent = '0';
            const rejEl = document.getElementById('rejectedCount');
            if (rejEl) rejEl.textContent = '0';
            document.getElementById('acceptedCount').textContent = '0';
            document.getElementById('hiredCount').textContent = '0';
            document.getElementById('firedCount').textContent = '0';

            const status = document.getElementById('shortlistSelectionStatus');
            if (status) status.textContent = '0 of 0 visible selected';
            const bBtn = document.getElementById('broadcastBtn');
            const bBtnText = document.getElementById('broadcastBtnText');
            if (bBtn) bBtn.disabled = true;
            if (bBtnText) bBtnText.textContent = 'Broadcast Message (0 Selected)';
        }

        window.handleOpportunityChange = function(id) {
            if (!id) {
                window.currentOpportunityId = null;
                renderNoOpportunitySelected();
                return;
            }
            window.currentOpportunityId = id;
            window.autoSelectShortlistAfterLoad = true;

            const colPending = document.getElementById('colPending');
            const colAccepted = document.getElementById('colAccepted');
            if (colPending) colPending.innerHTML = '<div class="skeleton-pulse h-32 w-full rounded-xl mb-4"></div><div class="skeleton-pulse h-32 w-full rounded-xl"></div>';
            if (colAccepted) colAccepted.innerHTML = '<div class="skeleton-pulse h-32 w-full rounded-xl mb-4"></div><div class="skeleton-pulse h-32 w-full rounded-xl"></div>';

            // Update URL without reload for state persistence
            const url = new URL(window.location);
            url.searchParams.set('opportunity_id', id);
            window.history.pushState({}, '', url);

            loadMatchesAJAX(id);
        }

        window.loadMatchesAJAX = async function(id) {
            const colPending = document.getElementById('colPending');
            const colRejected = document.getElementById('colRejected');
            const colAccepted = document.getElementById('colAccepted');
            const colHired = document.getElementById('colHired');
            const colFired = document.getElementById('colFired');

            // Loading state
            colPending.style.opacity = '0.5';
            if (colRejected) colRejected.style.opacity = '0.5';
            colAccepted.style.opacity = '0.5';
            colHired.style.opacity = '0.5';
            colFired.style.opacity = '0.5';

            const showLoadError = (message) => {
                // Clear all columns
                [colPending, colRejected, colAccepted, colHired, colFired].forEach(col => {
                    if (col) col.innerHTML = '';
                });
                // Show a friendly, actionable error card only in the first (Pending) column
                if (colPending) {
                    colPending.innerHTML = `
                        <div class="flex flex-col items-center justify-center py-12 px-4 text-center gap-3">
                            <span class="material-symbols-outlined text-5xl text-red-400">cloud_off</span>
                            <p class="font-semibold text-slate-700 dark:text-slate-200">Could not load applicants</p>
                            <p class="text-sm text-slate-500 dark:text-slate-400 max-w-xs">${escapeMatchHtml(message)}</p>
                            <button
                                onclick="if(window.currentOpportunityId){loadMatchesAJAX(window.currentOpportunityId);}"
                                class="mt-2 inline-flex items-center gap-1.5 px-4 py-2 bg-blue-900 text-white rounded-lg text-sm font-semibold hover:bg-blue-800 transition">
                                <span class="material-symbols-outlined text-sm" style="font-size:16px">refresh</span>
                                Retry
                            </button>
                        </div>`;
                }
            };

            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 45000);

            try {
                const res = await fetch(`../api/get_opportunity_matches.php?opportunity_id=${encodeURIComponent(id)}`, {
                    signal: controller.signal
                });
                const result = await res.json();

                if (!result.success || !Array.isArray(result.data)) {
                    throw new Error(result.message || `Request failed (HTTP ${res.status}).`);
                }
                if (!res.ok) {
                    throw new Error(`Request failed (HTTP ${res.status}).`);
                }

                // Update Hero information if present
                if (result.opportunity) {
                    const opp = result.opportunity;
                    window.isJobOpportunity = opp.type === 'Job Opening';
                    document.getElementById('matchScoreFilter')?.classList.toggle('hidden', !window.isJobOpportunity);
                    document.getElementById('shortlistSelector')?.classList.toggle('hidden', !window.isJobOpportunity);
                    if (!window.isJobOpportunity) {
                        window.autoSelectShortlistAfterLoad = false;
                    }
                    document.getElementById('heroTitle').textContent = opp.title || 'Untitled Opportunity';
                    document.getElementById('heroDesc').textContent = opp.description || 'No description provided.';
                    document.getElementById('heroLocation').textContent = opp.location || 'Panaon';
                    document.getElementById('heroDeadline').textContent = opp.deadline ?
                        new Date(opp.deadline).toLocaleDateString('en-US', {
                            month: 'short',
                            day: 'numeric',
                            year: 'numeric'
                        }) : 'No deadline';
                    document.getElementById('heroCompensation').textContent = opp.compensation || 'Not specified';
                    document.getElementById('heroSchedule').textContent = opp.work_schedule || (opp.employment_type || 'Flexible');
                    
                    const heroStatusBadge = document.getElementById('heroStatusBadge');
                    const heroStatusDot = document.getElementById('heroStatusDot');
                    const heroStatusText = document.getElementById('heroStatusText');
                    const oppStatus = opp.status || 'Open';
                    if (heroStatusText) heroStatusText.textContent = oppStatus;
                    if (heroStatusBadge) {
                        if (oppStatus === 'Closed') {
                            heroStatusBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 bg-slate-200 text-slate-800 dark:bg-slate-700 dark:text-slate-300 font-bold text-xs rounded-full';
                            if (heroStatusDot) heroStatusDot.className = 'w-2 h-2 rounded-full bg-slate-500';
                        } else {
                            heroStatusBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 font-bold text-xs rounded-full';
                            if (heroStatusDot) heroStatusDot.className = 'w-2 h-2 rounded-full bg-emerald-500 animate-pulse';
                        }
                    }
                    
                    const heroTotalSlots = document.getElementById('heroTotalSlots');
                    if (heroTotalSlots) heroTotalSlots.textContent = opp.total_slots ? (opp.total_slots + ' Slots Available') : 'Open Slots';
                    
                    const empTypeBadge = document.getElementById('heroEmploymentTypeBadge');
                    if (empTypeBadge) {
                        empTypeBadge.textContent = opp.employment_type || '';
                        empTypeBadge.classList.toggle('hidden', !opp.employment_type);
                    }
                    const modalityBadge = document.getElementById('heroModalityBadge');
                    if (modalityBadge) {
                        modalityBadge.textContent = opp.modality || '';
                        modalityBadge.classList.toggle('hidden', !opp.modality);
                    }
                    const typeBadge = document.getElementById('heroTypeBadge');
                    if (typeBadge) {
                        typeBadge.textContent = opp.type === 'Job Opening' ? 'Job Opportunity' : (opp.type || 'Job Opportunity');
                    }

                    const skillsContainer = document.getElementById('heroSkillsContainer');
                    if (skillsContainer) {
                        const skills = Array.isArray(opp.required_skills) ? opp.required_skills : [];
                        if (skills.length > 0) {
                            skillsContainer.innerHTML = skills.map(s => 
                                `<span class="px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300 border border-blue-100 dark:border-blue-800 text-xs font-semibold">${escapeMatchHtml(s)}</span>`
                            ).join('');
                        } else {
                            skillsContainer.innerHTML = `<span class="text-xs text-slate-400 italic">No specific skills listed</span>`;
                        }
                    }

                    const pendingCount = result.data.filter(m => m.status === 'Pending').length;
                    const rejectedCount = result.data.filter(m => m.status === 'Rejected').length;
                    const acceptedCount = result.data.filter(m => m.status === 'Accepted').length;
                    const hiredCount = result.data.filter(m => m.status === 'Hired').length;
                    const firedCount = result.data.filter(m => m.status === 'Fired').length;
                    const totalMatches = result.data.length;

                    document.getElementById('heroMatchCount').innerHTML = `<strong id="totalMatchesCount">${totalMatches}</strong> applicants found`;
                    document.getElementById('totalMatchesCount').textContent = totalMatches;
                    document.getElementById('heroPendingCount').textContent = pendingCount;
                    document.getElementById('heroAcceptedCount').textContent = acceptedCount;
                    document.getElementById('heroHiredCount').textContent = hiredCount;

                    document.getElementById('pendingCount').textContent = pendingCount;
                    const rejEl = document.getElementById('rejectedCount');
                    if (rejEl) rejEl.textContent = rejectedCount;
                    document.getElementById('acceptedCount').textContent = acceptedCount;
                    document.getElementById('hiredCount').textContent = hiredCount;
                    document.getElementById('firedCount').textContent = firedCount;

                    // Check if initial load
                    if (!window.initialMatchLoaded && currentOpportunityId) {
                        window.initialMatchLoaded = true;
                    }

                    // Broadcast info
                    const bOppName = document.getElementById('broadcastOppName');
                    const bOppId = document.getElementById('broadcastOppId');
                    if (bOppName) bOppName.textContent = opp.title;
                    if (bOppId) bOppId.value = opp.id;
                    window.oppName = opp.title;
                    const titleInput = document.getElementById('notificationTitle');
                    if (titleInput && !document.getElementById('templateSelect')?.value) {
                        titleInput.value = 'Match Alert: ' + opp.title;
                    }
                }

                // Clear columns
                colPending.innerHTML = result.data.filter(m => m.status === 'Pending').length ? '' :
                    '<p id="pendingEmptyMsg" class="text-xs text-center text-slate-400 mt-10">No applicants are pending review.</p>';
                if (colRejected) colRejected.innerHTML = result.data.filter(m => m.status === 'Rejected')
                    .length ? '' :
                    '<p id="rejectedEmptyMsg" class="text-xs text-center text-slate-400 mt-10">No rejected candidates.</p>';
                colAccepted.innerHTML = result.data.filter(m => m.status === 'Accepted').length ? '' :
                    '<p id="acceptedEmptyMsg" class="text-xs text-center text-slate-400 mt-10">No candidates accepted yet.</p>';
                colHired.innerHTML = result.data.filter(m => m.status === 'Hired').length ? '' :
                    '<p id="hiredEmptyMsg" class="text-xs text-center text-slate-400 mt-10">No hired applicants yet.</p>';
                colFired.innerHTML = result.data.filter(m => m.status === 'Fired').length ? '' :
                    '<p id="firedEmptyMsg" class="text-xs text-center text-slate-400 mt-10">No fired applicants.</p>';

                result.data.forEach(match => {
                    const html = renderMatchCardJS(match, match.status);
                    if (match.status === 'Pending') {
                        colPending.insertAdjacentHTML('beforeend', html);
                    } else if (match.status === 'Rejected' && colRejected) {
                        colRejected.insertAdjacentHTML('beforeend', html);
                    } else if (match.status === 'Accepted') {
                        colAccepted.insertAdjacentHTML('beforeend', html);
                    } else if (match.status === 'Hired') {
                        colHired.insertAdjacentHTML('beforeend', html);
                    } else if (match.status === 'Fired') {
                        colFired.insertAdjacentHTML('beforeend', html);
                    }
                });

                // Update broadcast button visibility
                const broadcastBtn = document.getElementById('broadcastBtn');
                if (broadcastBtn) broadcastBtn.style.display = 'flex';

                // Refresh count and score filter
                const scoreInput = document.querySelector('input[name="min_score"]');
                if (scoreInput) updateScoreFilter(scoreInput.value);
                if (window.autoSelectShortlistAfterLoad) {
                    window.autoSelectShortlistAfterLoad = false;
                    selectTopShortlist();
                } else {
                    syncSelectAllCheckboxes();
                }
            } catch (e) {
                console.error('Failed to load matches:', e);
                const safeApiMessages = {
                    'Unauthorized': 'Your session may have expired. Refresh the page and sign in again.',
                    'Access denied': 'This account is not authorized to view applicants.',
                    'Only the official PESO or TESDA account may perform this action.': 'This account is not recognized as the active official PESO or TESDA account. Contact LYDO to verify the provider account setup.',
                    'Opportunity not found or not owned by this provider': 'This opportunity is not assigned to the signed-in provider account. Contact LYDO to verify its owner.',
                };
                const message = e.name === 'AbortError'
                    ? 'The request took too long. Please check your connection and retry.'
                    : (Object.prototype.hasOwnProperty.call(safeApiMessages, e.message)
                        ? safeApiMessages[e.message]
                        : 'The applicant list could not be loaded. Please retry or refresh the page.');
                showLoadError(message);
            } finally {
                clearTimeout(timeoutId);
                colPending.style.opacity = '1';
                if (colRejected) colRejected.style.opacity = '1';
                colAccepted.style.opacity = '1';
                colHired.style.opacity = '1';
                colFired.style.opacity = '1';
            }
        }

        window.renderMatchCardJS = function(match, status) {
            if (!match) return '';
            const hasJobMatchScore = match.type === 'Job Opening' && match.match_score !== null && match.match_score !== undefined;
            const scoreClass = match.match_score >= 85 ? 'text-green-600' : (match.match_score >= 70 ?
                'text-yellow-600' : 'text-orange-600');
            const scoreHtml = hasJobMatchScore
                ? (typeof window.renderMatchFactorTooltip === 'function'
                    ? window.renderMatchFactorTooltip(match.match_score, match.match_factors, match.semantic_matching)
                    : (match.match_score + '%'))
                : '';
            const firstLetter = match.first_name ? match.first_name.charAt(0).toUpperCase() : '?';
            const profilePhoto = match.image_path
                ? `<img src="../api/thumb.php?w=96&src=${encodeURIComponent(String(match.image_path).replace(/^\/+/, ''))}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">`
                : '';
            const matchData = JSON.stringify(match).replace(/"/g, '&quot;');

            let actionBtns = '';
            if (status === 'Pending') {
                actionBtns = `
                <button onclick="updateMatchStatus(${match.id}, 'Accepted')" class="flex-1 py-1.5 px-3 bg-green-50 text-green-700 hover:bg-green-600 hover:text-white border border-green-200 hover:border-green-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">how_to_reg</span> Accept
                </button>
                <button onclick="updateMatchStatus(${match.id}, 'Rejected')" class="flex-1 py-1.5 px-3 bg-slate-50 text-slate-600 hover:bg-red-500 hover:text-white border border-slate-200 hover:border-red-500 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">cancel</span> Reject
                </button>
            `;
            } else if (status === 'Rejected') {
                actionBtns = `
                <button onclick="updateMatchStatus(${match.id}, 'Accepted')" class="flex-1 py-1.5 px-3 bg-green-50 text-green-700 hover:bg-green-600 hover:text-white border border-green-200 hover:border-green-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">how_to_reg</span> Accept
                </button>
            `;
            } else if (status === 'Accepted') {
                actionBtns = `
                <button onclick="updateMatchStatus(${match.id}, 'Rejected')" class="flex-1 py-1.5 px-3 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white border border-red-200 hover:border-red-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">cancel</span> Reject
                </button>
                <button onclick="updateMatchStatus(${match.id}, 'Hired')" class="flex-1 py-1.5 px-3 bg-green-50 text-green-700 hover:bg-green-600 hover:text-white border border-green-200 hover:border-green-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">work</span> Hired
                </button>
            `;
            } else if (status === 'Hired') {
                actionBtns = `
                <button onclick="updateMatchStatus(${match.id}, 'Fired')" class="flex-1 py-1.5 px-3 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white border border-red-200 hover:border-red-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">person_off</span> Fired
                </button>
            `;
            } else if (status === 'Fired') {
                actionBtns = `
                <button onclick="updateMatchStatus(${match.id}, 'Hired')" class="flex-1 py-1.5 px-3 bg-green-50 text-green-700 hover:bg-green-600 hover:text-white border border-green-200 hover:border-green-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">work</span> Rehire
                </button>
            `;
            }

            const actionHtml = `
            <div id="actionBtns-${match.id}" class="flex flex-wrap gap-2 mt-4 pt-4 border-t border-slate-100 dark:border-slate-700">
                <button onclick="showDetailsModal(${matchData})" class="flex-1 py-1.5 px-3 bg-blue-50 text-blue-700 hover:bg-blue-600 hover:text-white border border-blue-200 hover:border-blue-600 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-1 active:scale-95">
                    <span class="material-symbols-outlined text-[16px]">visibility</span> Details
                </button>
                ${actionBtns}
            </div>
        `;

            const fullName = [match.first_name, match.middle_name, match.last_name, match.suffix]
                .filter(v => v !== null && v !== undefined && String(v).trim() !== '')
                .join(' ');
            return `
            <div id="matchCard-${Number(match.id)}" class="match-card min-w-0 w-full bg-white dark:bg-slate-800 p-4 sm:p-5 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm transition-all duration-300 relative overflow-visible group" data-score="${hasJobMatchScore ? Number(match.match_score) : ''}">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                    <div class="flex min-w-0 items-start gap-3 sm:gap-4">
                        <input type="checkbox" value="${Number(match.id)}" data-status="${escapeMatchHtml(status)}" aria-label="Select ${escapeMatchHtml(fullName)}" class="match-select mt-1 h-4 w-4 shrink-0 rounded border-slate-300 text-blue-600 cursor-pointer">
                        <div class="w-10 h-10 shrink-0 overflow-hidden rounded-full bg-gradient-to-br from-blue-500 to-blue-700 flex items-center justify-center text-white font-bold text-base shadow-sm">
                            ${profilePhoto}<span class="${profilePhoto ? 'hidden' : ''}">${escapeMatchHtml(firstLetter)}</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-bold text-sm text-slate-900 dark:text-white break-words">${escapeMatchHtml(fullName)}</h3>
                            <p class="text-[11px] text-slate-500 font-medium tracking-wide uppercase mt-0.5 break-words">${escapeMatchHtml(match.primary_skill || '')}</p>
                        </div>
                    </div>
                    <div class="text-right">
                        ${hasJobMatchScore ? `<div class="text-sm font-black ${scoreClass} tracking-tighter">${scoreHtml}</div>` : ''}
                    </div>
                </div>
                ${actionHtml}
                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-700">
                    <button onclick="analyzeMatchAI(${match.id})" id="aiBtn-${match.id}" class="w-full py-2 px-3 bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-400 hover:bg-blue-600 hover:text-white border border-blue-200 dark:border-blue-800 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[18px] animate-pulse">auto_awesome</span> ${match.ai_insight ? 'View AI Rationale' : 'Analyze with AI'}
                    </button>
                    <div id="aiInsight-${match.id}" class="${match.ai_insight ? '' : 'hidden'} mt-3 p-3 bg-slate-50 dark:bg-slate-900/50 rounded-lg border-l-4 border-blue-500 text-[12px] text-slate-600 dark:text-slate-300 italic leading-relaxed">
                        ${escapeMatchHtml(formatAIInsight(match.ai_insight)).replace(/\n\n/g, '<br><br>').replace(/\n/g, '<br>')}
                    </div>
                </div>
            </div>
            `;
        }

        function escapeMatchHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, char => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[char]);
        }

        function updateCounts() {
            const pendingVisible = document.querySelectorAll('#colPending .match-card:not([style*="display: none"])');
            const rejectedVisible = document.querySelectorAll('#colRejected .match-card:not([style*="display: none"])');
            const acceptedVisible = document.querySelectorAll('#colAccepted .match-card:not([style*="display: none"])');
            const hiredVisible = document.querySelectorAll('#colHired .match-card:not([style*="display: none"])');
            const firedVisible = document.querySelectorAll('#colFired .match-card:not([style*="display: none"])');

            if (document.getElementById('pendingCount')) document.getElementById('pendingCount').textContent =
                pendingVisible.length;
            if (document.getElementById('rejectedCount')) document.getElementById('rejectedCount').textContent =
                rejectedVisible.length;
            if (document.getElementById('acceptedCount')) document.getElementById('acceptedCount').textContent =
                acceptedVisible.length;
            if (document.getElementById('hiredCount')) document.getElementById('hiredCount').textContent = hiredVisible.length;
            if (document.getElementById('firedCount')) document.getElementById('firedCount').textContent = firedVisible.length;

            const pMsg = document.getElementById('pendingEmptyMsg');
            const rMsg = document.getElementById('rejectedEmptyMsg');
            const aMsg = document.getElementById('acceptedEmptyMsg');
            const hMsg = document.getElementById('hiredEmptyMsg');
            const fMsg = document.getElementById('firedEmptyMsg');

            if (pMsg) pMsg.style.display = pendingVisible.length ? 'none' : 'block';
            if (rMsg) rMsg.style.display = rejectedVisible.length ? 'none' : 'block';
            if (aMsg) aMsg.style.display = acceptedVisible.length ? 'none' : 'block';
            if (hMsg) hMsg.style.display = hiredVisible.length ? 'none' : 'block';
            if (fMsg) fMsg.style.display = firedVisible.length ? 'none' : 'block';
        };
        // Update match status (accept/reject/pending) with UI feedback
        async function updateMatchStatus(matchId, status, reload = true) {
            const card = document.getElementById('matchCard-' + matchId);
            const actionBtns = document.getElementById('actionBtns-' + matchId);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
            if (card) {
                card.style.opacity = '0.5';
                card.style.pointerEvents = 'none';
            }
            try {
                const res = await fetch('../api/update_match_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    body: JSON.stringify({
                        match_id: matchId,
                        status: status,
                        csrf_token: csrfToken
                    })
                });
                const data = await res.json();
                if (data.success) {
                    if (actionBtns) actionBtns.remove();
                    if (card) {
                        card.style.transform = 'scale(0.95)';
                        if (reload) await loadMatchesAJAX(currentOpportunityId);
                    }
                    return true;
                } else {
                    customAlert('Failed to update status: ' + data.message, "Error", "error");
                    if (card) {
                        card.style.opacity = '1';
                        card.style.pointerEvents = 'auto';
                    }
                    return false;
                }
            } catch (e) {
                customAlert('Network error. Please try again.', "Error", "error");
                if (card) {
                    card.style.opacity = '1';
                    card.style.pointerEvents = 'auto';
                }
                return false;
            }
        }

        window.updateMatchStatus = updateMatchStatus;

        function formatAIInsight(insight) {
            const raw = String(insight ?? '').trim();
            if (!raw) return '';

            let parsed = null;
            try {
                parsed = JSON.parse(raw.replace(/^```(?:json)?\s*/i, '').replace(/\s*```$/, ''));
            } catch (_) {}

            if (parsed && typeof parsed === 'object') {
                const summary = String(parsed.summary ?? '').trim();
                const benefit = String(parsed.specific_benefit ?? parsed.specificBenefit ?? '').trim();
                return [summary, benefit].filter(Boolean).join('\n\n');
            }

            return raw;
        }

        async function analyzeMatchAI(matchId) {
            const btn = document.getElementById('aiBtn-' + matchId);
            const insightBox = document.getElementById('aiInsight-' + matchId);
            if (!btn || !insightBox) return;

            if (!insightBox.classList.contains('hidden') && insightBox.textContent.trim() !== '') {
                insightBox.classList.add('hidden');
                return;
            }

            const originalHtml = btn.innerHTML;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 100000);
            btn.disabled = true;
            btn.innerHTML =
                '<span class="material-symbols-outlined text-[18px] animate-spin">sync</span> Analyzing...';

            try {
                const res = await fetch('../api/ai_analyze_match.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    signal: controller.signal,
                    body: JSON.stringify({
                        match_id: matchId,
                        csrf_token: csrfToken
                    })
                });
                const data = await res.json();

                if (data.success) {
                    const formattedInsight = formatAIInsight(data.insight);
                    insightBox.replaceChildren();
                    formattedInsight.split('\n\n').forEach((paragraph, index) => {
                        if (index > 0) insightBox.appendChild(document.createElement('br'));
                        insightBox.append(document.createTextNode(paragraph));
                    });
                    insightBox.classList.remove('hidden');
                    btn.innerHTML =
                        '<span class="material-symbols-outlined text-[18px]">auto_awesome</span> View AI Rationale';
                } else {
                    customAlert('AI Analysis failed: ' + data.message, "Error", "error");
                    btn.innerHTML = originalHtml;
                }
            } catch (e) {
                const message = e.name === 'AbortError' ?
                    'AI analysis timed out. Please try again.' :
                    'Network error. Could not reach AI service.';
                customAlert(message, "Error", "error");
                btn.innerHTML = originalHtml;
            } finally {
                clearTimeout(timeoutId);
                btn.disabled = false;
            }
        }

        window.analyzeMatchAI = analyzeMatchAI;

        async function triggerGlobalSync() {
            customConfirm(
                "This will start a background process to calculate AI scores for all profiles against all jobs. This may take several minutes. Proceed?",
                async (confirmed) => {
                    if (!confirmed) return;

                    const alertBox = document.getElementById('syncAlert');
                    try {
                        const res = await fetch('../api/trigger_global_sync.php');
                        const data = await res.json();
                        if (data.success) {
                            alertBox.innerHTML =
                                `<span class="material-symbols-outlined text-blue-600 animate-spin">sync</span><span class="text-blue-800">Background sync started. Scores will populate automatically over the next few minutes.</span>`;
                            alertBox.className =
                                "flex items-center gap-3 px-4 py-2 bg-blue-50 border border-blue-200 rounded-lg text-sm";
                        } else {
                            customAlert(data.message, "Error", "error");
                        }
                    } catch (e) {
                        customAlert("Failed to trigger sync.", "Error", "error");
                    }
                });
        }

        if (window.currentOpportunityId) {
            window.loadMatchesAJAX(window.currentOpportunityId);
        } else {
            renderNoOpportunitySelected();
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