<?php
$pageTitle = 'Activity Logs';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

requireRole(['lydo']);

$auditLog = new AuditLog($database);
$filters = [];

if (!empty($_GET['actor_role'])) {
    $filters['actor_role'] = trim($_GET['actor_role']);
}
if (!empty($_GET['action'])) {
    $filters['action'] = trim($_GET['action']);
}

$logs = $auditLog->getAll($filters, 100, 0);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-8">
    <div class="flex items-center gap-2 text-xs font-semibold text-slate-600 tracking-wider uppercase mb-2">
        <span>Main</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-blue-900">Activity Logs</span>
    </div>
    <h1 class="text-4xl font-extrabold text-blue-900 tracking-tight">Activity Logs</h1>
    <p class="text-slate-600 max-w-2xl mt-1">Review recent system activity and account actions.</p>
</div>

<div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm mb-8">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
        <div>
            <label for="actor_role" class="block text-xs font-bold text-slate-600 dark:text-slate-400 uppercase mb-2">Role</label>
            <select id="actor_role" name="actor_role" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-700 px-3 py-2.5" onchange="this.form.submit()">
                <option value="">All roles</option>
                <?php foreach (['lydo', 'sk_chairman', 'employer', 'training_provider', 'youth'] as $role): ?>
                    <option value="<?php echo htmlspecialchars($role); ?>" <?php echo ($filters['actor_role'] ?? '') === $role ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $role))); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="action" class="block text-xs font-bold text-slate-600 dark:text-slate-400 uppercase mb-2">Action</label>
            <input id="action" name="action" type="search" value="<?php echo htmlspecialchars($filters['action'] ?? ''); ?>"
                placeholder="Search actions"
                class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-700 px-3 py-2.5">
        </div>
    </form>
</div>
<script>
(function() {
    const actionInput = document.getElementById('action');
    if (actionInput) {
        let t;
        actionInput.addEventListener('input', function() {
            clearTimeout(t);
            t = setTimeout(function() { actionInput.closest('form').submit(); }, 350);
        });
    }
})();
</script>

<div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
    <div class="p-6 border-b border-slate-200 dark:border-slate-700">
        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Recent Activity</h2>
        <p class="text-sm text-slate-500 mt-1">Showing the latest <?php echo count($logs); ?> entries.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="responsive-table w-full text-left">
            <thead>
                <tr class="bg-slate-100 dark:bg-slate-700">
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Date</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Role</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Action</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Target</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Details</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                <?php if (!$logs): ?>
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-slate-500">No activity logs found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td data-label="Date" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-300">
                                <?php echo htmlspecialchars($log['created_at'] ?? ''); ?>
                            </td>
                            <td data-label="Role" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-300">
                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $log['actor_role'] ?? ''))); ?>
                            </td>
                            <td data-label="Action" class="px-6 py-4 text-sm font-semibold text-slate-900 dark:text-white">
                                <?php echo htmlspecialchars($log['action'] ?? ''); ?>
                            </td>
                            <td data-label="Target" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-300">
                                <?php echo htmlspecialchars(($log['target_type'] ?? '') . (!empty($log['target_id']) ? ' #' . $log['target_id'] : '')); ?>
                            </td>
                            <td data-label="Details" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-300 max-w-sm break-words">
                                <?php echo htmlspecialchars($log['metadata'] ?? ''); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
