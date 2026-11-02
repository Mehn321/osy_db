<?php
$pageTitle = 'Provider Approvals';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/Notification.php';

requireLogin();
requireRole('lydo');

$userModel = new User($database);
$auditLog = new AuditLog($database);
$notification = new Notification($database);

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['provider_action'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
        $messageType = 'error';
    } else {
        $providerId = intval($_POST['provider_id']);
        $action = $_POST['provider_action'] === 'approve' ? 'Active' : 'Declined';
        $remark = trim($_POST['remark'] ?? '');

        $result = $userModel->approveProvider($providerId, $action, $remark);
        if ($result['success']) {
            $message = 'Provider account has been ' . ($action === 'Active' ? 'approved' : 'declined') . '.';
            $messageType = 'success';

            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                $action === 'Active' ? 'Approved provider account' : 'Declined provider account',
                'User',
                $providerId,
                json_encode(['status' => $action, 'remark' => $remark])
            );

            $notification->create([
                'title' => 'Provider Account ' . ($action === 'Active' ? 'Approved' : 'Declined'),
                'message' => 'Your provider registration has been ' . strtolower($action) . ($remark ? ': ' . $remark : ''),
                'type' => 'System',
                'recipient_type' => 'Specific',
                'recipient_id' => $providerId
            ]);
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }
}
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-10">
    <nav class="mb-4 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600">
        <span>Administration</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="font-bold text-blue-900">Provider Approvals</span>
    </nav>
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Provider Account Approval</h1>
    <p class="mt-2 max-w-2xl text-slate-600 dark:text-slate-400">Review employer and training provider signup details and legitimacy documents before approving their accounts.</p>
</div>

<?php if ($message): ?>
    <div class="mb-6 rounded-xl <?php echo $messageType === 'error' ? 'border border-red-200 bg-red-50' : 'border border-green-200 bg-green-50'; ?> p-4">
        <p class="<?php echo $messageType === 'error' ? 'text-red-800' : 'text-green-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'error' ? 'error' : 'check_circle'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<div id="approvalsContainer" class="space-y-6">
    <div class="rounded-3xl border border-slate-200 bg-white p-8 text-sm text-slate-500 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        Loading provider registrations...
    </div>
</div>

<script>
(function() {
    const container = document.getElementById('approvalsContainer');
    const csrf = <?php echo json_encode(getCsrfToken()); ?>;
    const nonce = <?php echo json_encode(getFormNonce()); ?>;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[character]);
    }

    function detail(label, value) {
        if (!value) return '';
        return `<div class="flex flex-col gap-1 sm:flex-row sm:justify-between sm:gap-4"><dt class="font-medium text-slate-500">${escapeHtml(label)}</dt><dd class="break-words sm:text-right">${escapeHtml(value)}</dd></div>`;
    }

    function renderProvider(provider) {
        const isEmployer = provider.role === 'employer';
        const roleLabel = isEmployer ? 'Employer' : 'Training Provider';
        const roleDetails = isEmployer
            ? detail('Industry', provider.industry) + detail('Hiring focus', provider.hiring_focus)
            : detail('Accreditation / category', provider.accreditation) + detail('Training specializations', provider.training_specializations);
        const documents = Array.isArray(provider.documents) ? provider.documents : [];
        const proofHtml = documents.length
            ? documents.map((document, index) => {
                const documentIndex = Number(document.index ?? index);
                const documentUrl = `provider-document.php?provider_id=${Number(provider.id)}&index=${documentIndex}`;
                return document.is_image
                    ? `<figure class="w-full max-w-sm"><img src="${documentUrl}" alt="Proof of legitimacy document ${index + 1}" data-approval-image role="button" tabindex="0" class="max-h-64 w-full cursor-zoom-in rounded-xl border border-slate-200 bg-white object-contain p-1 shadow-sm" loading="lazy"><figcaption class="mt-1 text-xs text-slate-500">Proof document ${index + 1} — click to enlarge</figcaption></figure>`
                    : `<a class="text-sm font-semibold text-blue-700 hover:underline" href="${documentUrl}" target="_blank" rel="noopener noreferrer">View PDF proof document ${index + 1}</a>`;
            }).join('')
            : '<span class="text-sm font-semibold text-red-600">No proof documents available</span>';

        return `
            <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="flex flex-col gap-2 border-b border-slate-200 pb-4 dark:border-slate-700 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-blue-800">${roleLabel}</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900 dark:text-white">${escapeHtml(provider.fullname || 'N/A')}</h2>
                        <p class="mt-1 text-sm text-slate-500">Submitted ${escapeHtml(provider.created_at || 'N/A')}</p>
                    </div>
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold uppercase text-amber-800">Pending approval</span>
                </div>
                <div class="mt-5 grid gap-6 lg:grid-cols-2">
                    <section>
                        <h3 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-700 dark:text-slate-300">Registration details</h3>
                        <dl class="space-y-3 text-sm text-slate-700 dark:text-slate-300">
                            ${detail('Organization / name', provider.organization_name || provider.fullname)}
                            ${detail('Email', provider.email)}
                            ${detail('Phone', provider.phone)}
                            ${detail('Address', provider.organization_address || provider.barangay)}
                            ${detail('Website', provider.website)}
                            ${roleDetails}
                        </dl>
                    </section>
                    <section>
                        <h3 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-700 dark:text-slate-300">Proof of legitimacy</h3>
                        <div class="flex flex-col items-start gap-2">${proofHtml}</div>
                    </section>
                </div>
                <form method="POST" class="mt-6 space-y-3 border-t border-slate-200 pt-5 dark:border-slate-700">
                    <input type="hidden" name="provider_id" value="${Number(provider.id)}">
                    <input type="hidden" name="csrf_token" value="${escapeHtml(csrf)}">
                    <input type="hidden" name="form_nonce" value="${escapeHtml(nonce)}">
                    <label class="sr-only" for="provider-remark-${Number(provider.id)}">Optional review remark</label>
                    <textarea id="provider-remark-${Number(provider.id)}" name="remark" rows="2" placeholder="Optional review remark" class="w-full rounded-2xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"></textarea>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" name="provider_action" value="approve" class="rounded-2xl bg-green-700 px-5 py-2 text-sm font-semibold text-white hover:bg-green-600">Approve</button>
                        <button type="submit" name="provider_action" value="decline" class="rounded-2xl bg-red-700 px-5 py-2 text-sm font-semibold text-white hover:bg-red-600">Decline</button>
                    </div>
                </form>
            </article>`;
    }

    fetch('../api/get_system_data.php?view=provider_approvals&status=Pending')
        .then(response => {
            if (!response.ok) throw new Error('Unable to load provider registrations.');
            return response.json();
        })
        .then(result => {
            if (!result.success) throw new Error(result.message || 'Unable to load provider registrations.');
            if (!Array.isArray(result.providers) || result.providers.length === 0) {
                container.innerHTML = '<div class="rounded-3xl border border-slate-200 bg-white p-8 shadow-sm dark:border-slate-700 dark:bg-slate-800"><h2 class="text-xl font-bold text-slate-900 dark:text-white">No pending provider accounts</h2><p class="mt-3 text-sm text-slate-500">There are currently no employer or training provider accounts awaiting approval.</p></div>';
                return;
            }
            container.innerHTML = result.providers.map(renderProvider).join('');
        })
        .catch(error => {
            console.error(error);
            container.innerHTML = '<div class="rounded-3xl border border-red-200 bg-red-50 p-8 text-sm text-red-800">Provider registrations could not be loaded. Please refresh the page and try again.</div>';
        });
})();
</script>

<script src="../assets/js/approval-image-viewer.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
