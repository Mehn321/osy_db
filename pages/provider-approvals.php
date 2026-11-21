<?php
$pageTitle = 'Official Provider Accounts';
require_once __DIR__ . '/../init.php';

requireLogin();
requireRole('lydo');

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-10">
    <nav class="mb-4 flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-slate-600">
        <span>Administration</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="font-bold text-blue-900">Official Providers</span>
    </nav>
    <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 dark:text-white">Official Provider Accounts</h1>
    <p class="mt-2 max-w-2xl text-slate-600 dark:text-slate-400">Review the contact and organization details currently saved in each provider's account profile.</p>
</div>

<div id="approvalsContainer" class="space-y-6">
    <div class="rounded-3xl border border-slate-200 bg-white p-8 text-sm text-slate-500 shadow-sm dark:border-slate-700 dark:bg-slate-800">
        Loading provider account profiles...
    </div>
</div>

<script>
(function() {
    const container = document.getElementById('approvalsContainer');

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
        const role = String(provider.role || '').toLowerCase();
        const isEmployer = role === 'employer';
        const roleLabel = isEmployer ? 'Employer' : 'Training Provider';
        const roleDetails = isEmployer
            ? detail('Industry', provider.industry) + detail('Hiring focus', provider.hiring_focus)
            : detail('Accreditation or designation', provider.accreditation) + detail('Training specializations', provider.training_specializations);
        const updatedAt = provider.profile_updated_at || provider.account_updated_at || provider.created_at || 'N/A';

        return `
            <article class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="flex flex-col gap-2 border-b border-slate-200 pb-4 dark:border-slate-700 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-blue-800">${roleLabel}</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900 dark:text-white">${escapeHtml(provider.fullname || 'N/A')}</h2>
                        <p class="mt-1 text-sm text-slate-500">Profile last updated ${escapeHtml(updatedAt)}</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold uppercase text-slate-700">${escapeHtml(provider.status || 'Unknown')}</span>
                </div>
                <div class="mt-5 grid gap-6 lg:grid-cols-2">
                    <section>
                        <h3 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-700 dark:text-slate-300">Account details</h3>
                        <dl class="space-y-3 text-sm text-slate-700 dark:text-slate-300">
                            ${detail('Username', provider.username)}
                            ${detail('Organization name', provider.organization_name || provider.fullname)}
                            ${detail('Email', provider.email)}
                            ${detail('Phone', provider.phone)}
                            ${detail('Organization address', provider.organization_address || provider.barangay)}
                            ${detail('Website', provider.website)}
                            ${roleDetails}
                        </dl>
                    </section>
                </div>
            </article>`;
    }

    fetch('../api/get_system_data.php?view=provider_approvals&status=')
        .then(response => {
            if (!response.ok) throw new Error('Unable to load provider account profiles.');
            return response.json();
        })
        .then(result => {
            if (!result.success) throw new Error(result.message || 'Unable to load provider account profiles.');
            if (!Array.isArray(result.providers) || result.providers.length === 0) {
                container.innerHTML = '<div class="rounded-3xl border border-slate-200 bg-white p-8 shadow-sm dark:border-slate-700 dark:bg-slate-800"><h2 class="text-xl font-bold text-slate-900 dark:text-white">No provider accounts found</h2><p class="mt-3 text-sm text-slate-500">There are currently no official provider accounts to display.</p></div>';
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
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
