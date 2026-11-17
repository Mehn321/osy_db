<?php
$pageTitle = 'Official Provider Accounts';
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
    $message = 'Provider self-registration and approval are closed. Manage the official PESO and TESDA accounts through LYDO administration.';
    $messageType = 'error';
}
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-10">
    <nav class="mb-4 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600">
        <span>Administration</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="font-bold text-blue-900">Official Providers</span>
    </nav>
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Official Provider Accounts</h1>
    <p class="mt-2 max-w-2xl text-slate-600 dark:text-slate-400">PESO and TESDA are the designated provider accounts. Public provider registration and approval workflows are closed.</p>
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
        const providerKey = String(provider.official_provider_key || '').toLowerCase();
        const isPESO = providerKey === 'peso';
        const roleLabel = isPESO ? 'PESO Office' : 'TESDA Office';
        const roleDetails = isPESO
            ? detail('Office function', provider.industry) + detail('Employment services', provider.hiring_focus)
            : detail('Authority or office designation', provider.accreditation) + detail('Training and certification services', provider.training_specializations);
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
                            ${detail('Office name', provider.organization_name || provider.fullname)}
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
                <p class="mt-6 border-t border-slate-200 pt-5 text-sm font-semibold text-slate-600 dark:border-slate-700 dark:text-slate-300">
                    Official account key: ${escapeHtml(provider.official_provider_key || 'not configured')}
                </p>
            </article>`;
    }

    fetch('../api/get_system_data.php?view=provider_approvals&status=')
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
