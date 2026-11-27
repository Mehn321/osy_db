<?php
$pageTitle = 'Activity Logs';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'Activity Logs']];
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
if (!empty($_GET['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($_GET['date_from']))) {
    $filters['date_from'] = trim($_GET['date_from']) . ' 00:00:00';
}
if (!empty($_GET['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($_GET['date_to']))) {
    $filters['date_to'] = trim($_GET['date_to']) . ' 23:59:59';
}

$logs = $auditLog->getAll($filters, 100, 0);

$decodeMetadata = static function ($metadata) {
    if (is_array($metadata)) {
        return $metadata;
    }
    $decoded = is_string($metadata) ? json_decode($metadata, true) : null;
    return is_array($decoded) ? $decoded : [];
};

$formatLogDate = static function ($createdAt) {
    $timestamp = strtotime((string) $createdAt);
    return $timestamp ? date('M j, Y', $timestamp) : (string) $createdAt;
};

$formatLogTime = static function ($createdAt) {
    $timestamp = strtotime((string) $createdAt);
    return $timestamp ? date('g:i A', $timestamp) : '';
};

$formatFieldLabel = static function ($key) {
    return ucwords(str_replace(['_', '-'], ' ', (string) $key));
};

require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-8">
    <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 tracking-wider uppercase mb-2">
        <span>Main</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-blue-900 dark:text-blue-300">Activity Logs</span>
    </div>
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h1 class="text-3xl md:text-4xl font-extrabold text-slate-900 dark:text-white tracking-tight">Activity Logs</h1>
            <p class="text-slate-600 dark:text-slate-400 mt-1">Review system actions and account changes.</p>
        </div>
        <div class="inline-flex items-center self-start gap-2 px-3 py-2 rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300 text-sm font-bold border border-blue-100 dark:border-blue-900">
            <span class="material-symbols-outlined text-lg">history</span>
            <?php echo count($logs); ?> recent entries
        </div>
    </div>
</div>

<div class="bg-white dark:bg-slate-800 p-5 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm mb-6">
    <form method="GET" id="activity-log-filters" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[minmax(130px,0.8fr)_minmax(180px,1.4fr)_minmax(135px,0.8fr)_minmax(135px,0.8fr)_auto] gap-3 items-end">
        <div>
            <label for="actor_role" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide mb-2">Role</label>
            <select id="actor_role" name="actor_role" class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm focus:ring-2 focus:ring-blue-900">
                <option value="">All roles</option>
                <?php foreach (['lydo', 'sk_chairman', 'employer', 'training_provider', 'youth'] as $role): ?>
                    <option value="<?php echo htmlspecialchars($role); ?>" <?php echo ($filters['actor_role'] ?? '') === $role ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $role))); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="action" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide mb-2">Search action</label>
            <div class="relative">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-lg">search</span>
                <input id="action" name="action" type="search" value="<?php echo htmlspecialchars($filters['action'] ?? ''); ?>"
                    placeholder="Search activity..."
                    class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 pl-10 pr-3 text-sm focus:ring-2 focus:ring-blue-900">
            </div>
        </div>
        <div>
            <label for="date_from" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide mb-2">From</label>
            <input id="date_from" name="date_from" type="date" value="<?php echo htmlspecialchars(substr($filters['date_from'] ?? '', 0, 10)); ?>"
                class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm">
        </div>
        <div>
            <label for="date_to" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide mb-2">To</label>
            <input id="date_to" name="date_to" type="date" value="<?php echo htmlspecialchars(substr($filters['date_to'] ?? '', 0, 10)); ?>"
                class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-700 px-3 text-sm">
        </div>
        <div class="flex gap-2">
            <?php if ($filters): ?>
                <a href="logs.php" class="h-11 w-11 rounded-xl border border-slate-200 dark:border-slate-600 text-slate-500 hover:text-red-600 hover:border-red-200 inline-flex items-center justify-center" title="Clear filters">
                    <span class="material-symbols-outlined text-xl">close</span>
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>
<script>
(function() {
    const form = document.getElementById('activity-log-filters');
    if (!form) return;

    let searchTimer;
    form.querySelectorAll('select, input[type="date"]').forEach(function(input) {
        input.addEventListener('change', function() {
            clearTimeout(searchTimer);
            form.requestSubmit();
        });
    });

    const actionInput = document.getElementById('action');
    if (actionInput) {
        actionInput.addEventListener('input', function() {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function() {
                form.requestSubmit();
            }, 450);
        });
    }
})();
</script>

<div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
    <div class="px-5 md:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
        <div>
            <h2 class="text-base md:text-lg font-bold text-slate-900 dark:text-white">Recent Activity</h2>
            <p class="text-xs text-slate-500 mt-0.5">Latest system and account actions</p>
        </div>
        <span class="material-symbols-outlined text-slate-300 dark:text-slate-600">receipt_long</span>
    </div>

    <?php if (!$logs): ?>
        <div class="px-6 py-16 text-center">
            <div class="w-14 h-14 rounded-2xl bg-slate-100 dark:bg-slate-700 flex items-center justify-center mx-auto mb-4">
                <span class="material-symbols-outlined text-3xl text-slate-400">event_busy</span>
            </div>
            <h3 class="font-bold text-slate-900 dark:text-white">No activity found</h3>
            <p class="text-sm text-slate-500 mt-1">Try changing or clearing the current filters.</p>
        </div>
    <?php else: ?>
        <div class="divide-y divide-slate-100 dark:divide-slate-700">
            <?php foreach ($logs as $log): ?>
                <?php
                    $metadata = $decodeMetadata($log['metadata'] ?? '');
                    $actorName = trim((string) ($log['actor_name'] ?? ''));
                    $roleLabel = ucwords(str_replace('_', ' ', $log['actor_role'] ?? 'System'));
                    $actionText = str_ireplace('self-registered', 'registered', (string) ($log['action'] ?? 'System activity'));
                    $actionLower = strtolower($actionText);
                    $icon = 'history';
                    $iconClass = 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300';
                    if (strpos($actionLower, 'approved') !== false || strpos($actionLower, 'reactivat') !== false) {
                        $icon = 'check_circle';
                        $iconClass = 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300';
                    } elseif (strpos($actionLower, 'reject') !== false || strpos($actionLower, 'deactiv') !== false || strpos($actionLower, 'delete') !== false) {
                        $icon = 'block';
                        $iconClass = 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300';
                    } elseif (strpos($actionLower, 'create') !== false || strpos($actionLower, 'register') !== false) {
                        $icon = 'person_add';
                        $iconClass = 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300';
                    } elseif (strpos($actionLower, 'update') !== false || strpos($actionLower, 'return') !== false || strpos($actionLower, 'flag') !== false) {
                        $icon = 'edit_note';
                        $iconClass = 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300';
                    }
                    $targetLabel = trim(($log['target_type'] ?? '') . (!empty($log['target_id']) ? ' #' . $log['target_id'] : ''));
                ?>
                <article class="group px-4 md:px-5 py-2.5 hover:bg-slate-50/80 dark:hover:bg-slate-700/30 transition-colors">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 <?php echo $iconClass; ?>">
                            <span class="material-symbols-outlined text-lg"><?php echo $icon; ?></span>
                        </div>
                        <div class="min-w-0 flex-1 flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-x-3 gap-y-1">
                            <div class="flex flex-wrap items-center gap-x-1.5 text-xs">
                                <span class="font-bold text-slate-900 dark:text-white"><?php echo htmlspecialchars($actionText); ?></span>
                                <span class="text-slate-400">·</span>
                                <span class="text-slate-600 dark:text-slate-300"><?php echo htmlspecialchars($actorName !== '' ? $actorName : 'User #' . ($log['actor_id'] ?? '—')); ?></span>
                                <span class="text-slate-400">(<?php echo htmlspecialchars($roleLabel); ?>)</span>
                                <?php if ($targetLabel !== ''): ?>
                                    <span class="text-slate-400">·</span>
                                    <span class="text-slate-500 dark:text-slate-400"><?php echo htmlspecialchars($targetLabel); ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($metadata): ?>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <?php foreach ($metadata as $key => $value): ?>
                                        <?php
                                            $displayValue = is_array($value) ? json_encode($value) : (string) $value;
                                            $displayValue = trim($displayValue);
                                            if ($displayValue === '') {
                                                $displayValue = 'Not specified';
                                            }
                                            $isStatus = strtolower((string) $key) === 'status';
                                            $statusClass = 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200';
                                            if ($isStatus) {
                                                $statusValue = strtolower($displayValue);
                                                if (in_array($statusValue, ['active', 'verified', 'approved', 'success'], true)) {
                                                    $statusClass = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300';
                                                } elseif (in_array($statusValue, ['inactive', 'deactivated', 'suspended', 'rejected', 'failed'], true)) {
                                                    $statusClass = 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300';
                                                }
                                            }
                                        ?>
                                        <span class="inline-flex max-w-full items-baseline gap-1 rounded-md px-2 py-1 text-[11px] leading-tight <?php echo $isStatus ? $statusClass : 'bg-slate-100/80 text-slate-700 dark:bg-slate-700/70 dark:text-slate-200'; ?>">
                                            <span class="font-semibold text-slate-400 dark:text-slate-400"><?php echo htmlspecialchars($formatFieldLabel($key)); ?></span>
                                            <span class="font-semibold break-words"><?php echo htmlspecialchars($displayValue); ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <time datetime="<?php echo htmlspecialchars($log['created_at'] ?? ''); ?>" class="shrink-0 text-[11px] text-slate-500 dark:text-slate-400 whitespace-nowrap">
                            <?php echo htmlspecialchars($formatLogDate($log['created_at'] ?? '') . ' · ' . $formatLogTime($log['created_at'] ?? '')); ?>
                        </time>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
