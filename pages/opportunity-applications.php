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
if ($_SESSION['role'] === 'training_provider') {
    $opportunityObj = new Opportunity($database);
    $providerPrograms = array_values(array_filter(
        $opportunityObj->getByProvider((int) $_SESSION['user_id']),
        static fn(array $program): bool => $program['type'] !== 'Job Opening'
    ));
    if ($opportunityId <= 0) {
        $opportunityId = (int) ($providerPrograms[0]['id'] ?? 0);
    }
}
if ($opportunityId <= 0) {
    die('No training program selected.');
}

// Handle status updates (Accept / Reject) submitted via POST
$updateMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $updateMessage = 'Invalid form submission.';
    } else {
        $matchId   = intval($_POST['match_id'] ?? 0);
        $newStatus = $_POST['new_status'] ?? '';
        if ($matchId > 0 && in_array($newStatus, ['Accepted', 'Rejected'])) {
            $matching = new Matching($database);
            $result   = $matching->updateMatchStatus($matchId, $newStatus);
            $updateMessage = $result['message'];
        } else {
            $updateMessage = 'Invalid data provided.';
        }
    }
}

// Fetch opportunity details (optional, for header)
$opportunity = $database->fetchOne('SELECT * FROM opportunities WHERE id = ?', [$opportunityId], 'i');
if (!$opportunity) {
    die('Opportunity not found');
}
if ($_SESSION['role'] !== 'lydo' && (int) $opportunity['provider_id'] !== (int) $_SESSION['user_id']) {
    http_response_code(403);
    exit('Access denied. You can only view applications for your own opportunities.');
}

// Retrieve applications query removed, using AJAX now
require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-5xl mx-auto py-6">
    <?php if ($_SESSION['role'] === 'training_provider'): ?>
        <div class="mb-6 rounded-xl border border-indigo-100 bg-indigo-50 dark:border-indigo-900/40 dark:bg-indigo-900/20 p-4">
            <label for="programSelector" class="block text-xs font-bold uppercase tracking-wide text-indigo-900 dark:text-indigo-300 mb-2">Training program</label>
            <select id="programSelector" onchange="if (this.value) window.location.href = 'opportunity-applications.php?opportunity_id=' + this.value" class="w-full max-w-xl rounded-lg border border-indigo-200 bg-white px-3 py-2.5 text-sm text-slate-900 dark:border-indigo-800 dark:bg-slate-800 dark:text-white">
                <?php foreach ($providerPrograms as $program): ?>
                    <option value="<?php echo (int) $program['id']; ?>" <?php echo (int) $program['id'] === $opportunityId ? 'selected' : ''; ?>><?php echo htmlspecialchars($program['title']); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="mt-2 text-xs text-indigo-800 dark:text-indigo-300">Review applicants for the selected program and accept or reject pending applications.</p>
        </div>
    <?php endif; ?>
    <h1 class="text-2xl font-bold mb-4">Applications for "<?= htmlspecialchars($opportunity['title']) ?>"</h1>

    <?php if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)): ?>
        <form id="providerNotificationForm" class="mb-6 space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" name="opportunity_id" value="<?php echo (int) $opportunityId; ?>">
            <div class="grid gap-4 md:grid-cols-2">
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                    Audience
                    <select id="providerAudience" name="audience" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white">
                        <option value="applicants">Applicants to this opportunity</option>
                        <?php if ($opportunity['type'] === 'Job Opening'): ?>
                            <option value="matched">Matched youth (70%+, open listing)</option>
                        <?php endif; ?>
                    </select>
                </label>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                    Purpose
                    <select id="providerPurpose" name="purpose" required class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white">
                        <option value="application_update" data-audience="applicants">Application status update</option>
                        <?php if ($opportunity['type'] === 'Job Opening'): ?>
                            <option value="interview_invitation" data-audience="applicants">Interview invitation or schedule</option>
                        <?php elseif ($opportunity['type'] === 'Vocational Training'): ?>
                            <option value="training_details" data-audience="applicants">Training or enrollment details</option>
                        <?php else: ?>
                            <option value="scholarship_details" data-audience="applicants">Scholarship details</option>
                        <?php endif; ?>
                        <option value="information_request" data-audience="applicants">Request more information</option>
                        <?php if ($opportunity['type'] === 'Job Opening'): ?>
                            <option value="opportunity_outreach" data-audience="matched">Job opportunity outreach</option>
                        <?php endif; ?>
                    </select>
                    <span id="providerPurposeHelp" class="mt-1 block text-xs font-normal text-slate-500 dark:text-slate-400"></span>
                </label>
                <label class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                    Subject
                    <input name="title" maxlength="255" required class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white" placeholder="Application update or opportunity details">
                </label>
            </div>
            <label class="block text-sm font-semibold text-slate-700 dark:text-slate-200">
                Message
                <textarea name="message" maxlength="5000" rows="3" required class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-slate-900 dark:border-slate-600 dark:bg-slate-700 dark:text-white" placeholder="Use {{name}}, {{opportunity}}, or {{provider}} for personalization."></textarea>
            </label>
            <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-4 dark:border-slate-700">
                <fieldset class="flex flex-wrap gap-5 text-sm text-slate-700 dark:text-slate-200">
                    <legend class="mb-2 font-semibold">Delivery channels</legend>
                    <label class="flex items-center gap-2"><input type="checkbox" name="send_in_app" value="1" checked> In-system inbox</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="send_push" value="1" checked> App notification</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="send_email" value="1"> Email</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="send_sms" value="1"> SMS</label>
                </fieldset>
                <div class="flex items-center gap-3">
                    <span id="providerRecipientCount" class="text-sm text-slate-500 dark:text-slate-400">0 selected</span>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-md bg-blue-900 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">
                        <span class="material-symbols-outlined text-base">send</span> Send update
                    </button>
                </div>
            </div>
            <p id="providerNotificationResult" class="hidden text-sm" role="status" aria-live="polite"></p>
        </form>
    <?php endif; ?>

    <?php if (!empty($updateMessage)): ?>
        <div class="p-4 mb-4 <?= strpos($updateMessage, 'success') !== false ? 'bg-green-100 border border-green-200' : 'bg-red-100 border border-red-200' ?> rounded">
            <p class="text-sm <?= strpos($updateMessage, 'success') !== false ? 'text-green-800' : 'text-red-800' ?>">
                <?= htmlspecialchars($updateMessage) ?>
            </p>
        </div>
    <?php endif; ?>

    <!-- Client-side Filters -->
    <div class="mb-6 bg-white dark:bg-slate-800 p-4 rounded-lg shadow border border-slate-200 dark:border-slate-700 flex flex-wrap gap-4 items-end">
        <div class="flex-1 min-w-[200px]">
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Search Applicants</label>
            <input type="text" id="applicant_search" placeholder="Search by name, email, phone or skill..."
                class="w-full bg-slate-100 dark:bg-slate-700 rounded-lg py-2 px-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all" />
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Filter by Status</label>
            <select id="applicant_status"
                class="bg-slate-100 dark:bg-slate-700 rounded-lg py-2 px-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all">
                <option value="All">All Statuses</option>
                <option value="Pending">Pending</option>
                <option value="Accepted">Accepted</option>
                <option value="Rejected">Rejected</option>
            </select>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full table-auto bg-white dark:bg-slate-800 rounded-lg overflow-hidden shadow">
            <thead class="bg-gray-50 dark:bg-slate-700">
                <tr>
                    <?php if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)): ?>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-700 dark:text-gray-200 uppercase">Notify</th>
                    <?php endif; ?>
                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-700 dark:text-gray-200 uppercase">Applicant</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-700 dark:text-gray-200 uppercase">Age</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-700 dark:text-gray-200 uppercase">Primary Skill</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-700 dark:text-gray-200 uppercase">Status</th>
                    <?php if ($_SESSION['role'] !== 'youth'): ?>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-700 dark:text-gray-200 uppercase">Action</th>
                    <?php endif; ?>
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
                        <?php if ($_SESSION['role'] !== 'youth'): ?>
                            <td class="px-4 py-2 flex justify-center gap-2">
                                <div class="skeleton-pulse h-6 w-12 rounded"></div>
                                <div class="skeleton-pulse h-6 w-12 rounded"></div>
                            </td>
                        <?php endif; ?>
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
        const csrfToken = "<?php echo htmlspecialchars(getCsrfToken()); ?>";
        let formNonce = "<?php echo htmlspecialchars(getFormNonce()); ?>";
        const canSendProviderNotifications = <?php echo in_array($_SESSION['role'], ['employer', 'training_provider'], true) ? 'true' : 'false'; ?>;
        let allApps = [];

        function renderApps() {
            const search = document.getElementById('applicant_search').value.toLowerCase();
            const status = document.getElementById('applicant_status').value;
            const tbody = document.getElementById('applicationsTableBody');

            const filtered = allApps.filter(app => {
                if (status !== 'All' && app.status !== status) return false;
                if (search) {
                    const text = `${app.first_name} ${app.last_name} ${app.email} ${app.phone} ${app.primary_skill}`.toLowerCase();
                    if (!text.includes(search)) return false;
                }
                return true;
            });

            if (filtered.length === 0) {
                tbody.innerHTML = `<tr><td colspan="${isYouth ? 4 : (canSendProviderNotifications ? 6 : 5)}" class="px-4 py-8 text-center text-gray-500">No applications or recommendations match your criteria.</td></tr>`;
                return;
            }

            let html = '';
            filtered.forEach(app => {
                const statusClass = app.status === 'Accepted' ? 'bg-emerald-100 text-emerald-800' : (app.status === 'Rejected' ? 'bg-rose-100 text-rose-800' : 'bg-yellow-100 text-yellow-800');
                const isApplication = Number(app.is_application) === 1;
                const score = Number(app.match_score || 0);
                const eligibleForAudience = document.getElementById('providerAudience')?.value === 'matched'
                    ? !isApplication && score >= 70
                    : isApplication;
                const notifySelector = canSendProviderNotifications
                    ? `<td class="px-4 py-2 text-center"><input type="checkbox" class="provider-recipient h-4 w-4" value="${app.id}" ${eligibleForAudience ? '' : 'disabled'} aria-label="Select ${app.first_name} ${app.last_name}"></td>`
                    : '';

                let actions = '—';
                if (!isYouth && app.status === 'Pending') {
                    actions = `
                <form method="POST" class="inline m-0">
                    <input type="hidden" name="csrf_token" value="${csrfToken}">
                    <input type="hidden" name="form_nonce" value="${formNonce}">
                    <input type="hidden" name="match_id" value="${app.id}">
                    <input type="hidden" name="new_status" value="Accepted">
                    <button type="submit" class="px-2 py-1 bg-emerald-600 text-white rounded hover:bg-emerald-700 text-xs">Accept</button>
                </form>
                <form method="POST" class="inline m-0">
                    <input type="hidden" name="csrf_token" value="${csrfToken}">
                    <input type="hidden" name="form_nonce" value="${formNonce}">
                    <input type="hidden" name="match_id" value="${app.id}">
                    <input type="hidden" name="new_status" value="Rejected">
                    <button type="submit" class="px-2 py-1 bg-rose-600 text-white rounded hover:bg-rose-700 text-xs">Reject</button>
                </form>`;
                }

                html += `
            <tr class="border-b border-gray-200 dark:border-slate-700">
                ${notifySelector}
                <td class="px-4 py-2">
                    ${app.first_name} ${app.last_name}<br>
                    ${isApplication
                        ? '<span class="text-xs font-semibold text-emerald-700">Applicant</span>'
                        : `<span class="text-xs font-semibold text-blue-700">Recommended · ${window.renderMatchFactorTooltip(score, app.match_factors, app.semantic_matching)}</span>`}<br>
                    <span class="text-sm text-gray-500 dark:text-gray-400">${app.email || ''} | ${app.phone || ''}</span>
                </td>
                <td class="px-4 py-2 text-center">${app.age || '-'}</td>
                <td class="px-4 py-2">${app.primary_skill || '-'}</td>
                <td class="px-4 py-2">
                    <span class="inline-block px-2 py-1 text-xs rounded ${statusClass}">${app.status}</span>
                </td>
                ${!isYouth ? `<td class="px-4 py-2 text-center">${actions}</td>` : ''}
            </tr>`;
            });
            tbody.innerHTML = html;
        }

        fetch(`../api/get_matching_data.php?opportunity_id=${oppId}`)
            .then(r => r.json())
            .then(res => {
                if (res.success && res.matches) {
                    allApps = res.matches;
                    renderApps();
                } else {
                    document.getElementById('applicationsTableBody').innerHTML = `<tr><td colspan="${isYouth ? 4 : (canSendProviderNotifications ? 6 : 5)}" class="px-4 py-8 text-center text-red-500">Failed to load data.</td></tr>`;
                }
            })
            .catch(() => {
                document.getElementById('applicationsTableBody').innerHTML = `<tr><td colspan="${isYouth ? 4 : (canSendProviderNotifications ? 6 : 5)}" class="px-4 py-8 text-center text-red-500">Network error.</td></tr>`;
            });

        document.getElementById('applicant_search').addEventListener('input', renderApps);
        document.getElementById('applicant_status').addEventListener('change', renderApps);

        if (canSendProviderNotifications) {
            const audienceSelect = document.getElementById('providerAudience');
            const purposeSelect = document.getElementById('providerPurpose');
            const purposeHelp = document.getElementById('providerPurposeHelp');
            const countLabel = document.getElementById('providerRecipientCount');
            const notificationForm = document.getElementById('providerNotificationForm');
            const resultLabel = document.getElementById('providerNotificationResult');
            const updateRecipientCount = () => {
                countLabel.textContent = `${document.querySelectorAll('.provider-recipient:checked').length} selected`;
            };
            const purposeHelpText = {
                application_update: 'Send a decision or progress update to people who applied.',
                interview_invitation: 'Share interview timing or next steps with job applicants.',
                information_request: 'Ask applicants for details needed to review their application.',
                training_details: 'Share training, enrollment, or program-start information with applicants.',
                scholarship_details: 'Share scholarship eligibility, funding, or next-step information with applicants.',
                opportunity_outreach: 'Invite eligible, verified matched youth who have not applied.',
            };
            const updatePurposeOptions = () => {
                const previousPurpose = purposeSelect.value;
                [...purposeSelect.options].forEach(option => {
                    option.hidden = option.dataset.audience !== audienceSelect.value;
                });
                if (purposeSelect.selectedOptions[0]?.hidden) {
                    const firstVisibleOption = [...purposeSelect.options].find(option => !option.hidden);
                    purposeSelect.value = firstVisibleOption ? firstVisibleOption.value : '';
                } else {
                    purposeSelect.value = previousPurpose;
                }
                purposeHelp.textContent = purposeHelpText[purposeSelect.value] || '';
            };
            updatePurposeOptions();
            audienceSelect.addEventListener('change', () => {
                updatePurposeOptions();
                renderApps();
                updateRecipientCount();
                notificationForm.querySelector('button[type="submit"]').lastChild.textContent = audienceSelect.value === 'matched' ? ' Notify matched youth' : ' Send update';
            });
            purposeSelect.addEventListener('change', () => {
                purposeHelp.textContent = purposeHelpText[purposeSelect.value] || '';
            });
            document.getElementById('applicationsTableBody').addEventListener('change', event => {
                if (event.target.matches('.provider-recipient')) updateRecipientCount();
            });
            notificationForm.addEventListener('submit', async event => {
                event.preventDefault();
                const selectedIds = [...document.querySelectorAll('.provider-recipient:checked')].map(input => input.value);
                if (selectedIds.length === 0) {
                    resultLabel.textContent = 'Select at least one eligible recipient.';
                    resultLabel.className = 'text-sm text-rose-700';
                    resultLabel.classList.remove('hidden');
                    return;
                }

                const formData = new FormData(notificationForm);
                formData.delete('match_ids[]');
                selectedIds.forEach(id => formData.append('match_ids[]', id));
                const button = notificationForm.querySelector('button[type="submit"]');
                button.disabled = true;
                try {
                    const response = await fetch('../api/send_provider_notification.php', { method: 'POST', body: formData });
                    const result = await response.json();
                    resultLabel.textContent = result.message || 'Notification request completed.';
                    if (result.channels) {
                        const labels = { in_app: 'Inbox', push: 'App', email: 'Email', sms: 'SMS' };
                        const summaries = Object.entries(result.channels).map(([name, stats]) => `${labels[name]} ${stats.sent} sent, ${stats.failed} failed, ${stats.skipped} skipped`);
                        resultLabel.textContent += ` ${summaries.join(' | ')}`;
                    }
                    resultLabel.className = `text-sm ${result.success ? 'text-emerald-700' : 'text-rose-700'}`;
                    resultLabel.classList.remove('hidden');
                    if (result.success) {
                        document.querySelectorAll('.provider-recipient:checked').forEach(input => { input.checked = false; });
                        updateRecipientCount();
                        const nonceResponse = await fetch('../api/get_form_nonce.php');
                        const nonceResult = await nonceResponse.json();
                        if (nonceResult.success) {
                            formNonce = nonceResult.form_nonce;
                            notificationForm.querySelector('[name="form_nonce"]').value = formNonce;
                            renderApps();
                        }
                    }
                } catch (error) {
                    resultLabel.textContent = 'Network error while sending notifications.';
                    resultLabel.className = 'text-sm text-rose-700';
                    resultLabel.classList.remove('hidden');
                } finally {
                    button.disabled = false;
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