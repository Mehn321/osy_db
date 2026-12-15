<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role'] ?? '') === 'youth') {
    if (($_SESSION['status'] ?? '') === 'Action Required') {
        header('Location: my-profile.php?edit=1');
        exit;
    } elseif (($_SESSION['status'] ?? '') !== 'Active') {
        header('Location: opportunities.php');
        exit;
    }
}

$userRole = $_SESSION['role'] ?? 'staff';
$isEmployer = $userRole === 'employer';
if ($isEmployer) {
    $pageTitle = 'Employer Dashboard';
} elseif ($userRole === 'training_provider') {
    $pageTitle = 'Training Provider Dashboard';
}

require_once __DIR__ . '/../includes/header.php';

$userBarangay = $_SESSION['barangay'] ?? '';
$userId       = $_SESSION['user_id'];
$displayName = htmlspecialchars(User::formatName($_SESSION));
?>

<?php if ($userRole === 'lydo'): ?>
<!-- ═══════════════ LYDO DASHBOARD SKELETON ═══════════════ -->
<div class="mb-10">
    <h2 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight mb-2">Welcome back, <?= $displayName ?>!</h2>
    <p class="text-slate-600 dark:text-slate-400 font-medium">Monitor youth enrollment, training progress, and employment outcomes in the Youth Profiling System.</p>
</div>

<!-- Summary Cards (skeleton → filled by JS) -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10" id="statsGrid">
    <?php foreach (['Total Youth','OSY Members','Available Job Opportunities','Available Training Programs'] as $label): ?>
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between">
        <div class="w-full">
            <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1"><?= $label ?></p>
            <div class="skeleton-pulse h-10 w-24 rounded-lg mb-2"></div>
            <div class="skeleton-pulse h-3 w-32 rounded"></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Currently available opportunities -->
<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden mb-10">
    <div class="p-6 border-b border-slate-200 dark:border-slate-700 flex flex-wrap justify-between items-center gap-3">
        <div>
            <h4 class="text-lg font-bold text-slate-900 dark:text-white">Currently Available Opportunities</h4>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Open listings with active providers and valid deadlines.</p>
        </div>
        <a href="opportunities.php" class="text-sm font-semibold text-blue-900 dark:text-blue-400 hover:underline">View All Opportunities</a>
    </div>
    <div class="overflow-x-auto">
        <table class="responsive-table w-full text-left">
            <thead>
                <tr class="bg-slate-100 dark:bg-slate-700">
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Opportunity</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Type</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Provider / Location</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Deadline</th>
                </tr>
            </thead>
            <tbody id="lydoAvailableOpportunitiesBody" class="divide-y divide-slate-200 dark:divide-slate-700">
                <?php for ($i = 0; $i < 5; $i++): ?>
                <tr>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-40 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-24 rounded-full"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-32 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Charts Row -->
<div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-10">
    <div class="lg:col-span-2 bg-white dark:bg-slate-800 p-8 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
        <div class="flex justify-between items-center mb-4">
            <h4 class="text-lg font-bold text-slate-900 dark:text-white">Skill Category Distribution</h4>
            <a href="reports.php" class="text-sm font-semibold text-blue-900 dark:text-blue-400 flex items-center gap-1 hover:underline">View Full Report <span class="material-symbols-outlined text-sm">arrow_forward</span></a>
        </div>
        <div id="skillChart" class="w-full h-80">
            <!-- Skeleton bars while loading -->
            <div class="w-full h-full flex items-end gap-3 px-2 pb-6">
            <?php foreach ([60,90,45,70,55,40,80,35] as $h): ?>
                <div class="flex-1 flex flex-col items-center gap-4 min-w-[40px]">
                    <div class="skeleton-pulse w-full rounded-t-xl" style="height:<?= $h ?>%;"></div>
                    <div class="skeleton-pulse h-3 w-10 rounded"></div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="bg-white dark:bg-slate-800 p-8 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
        <h4 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Employment / Engagement Status</h4>
        <div id="statusBreakdown" class="w-full h-64 flex justify-center items-center">
            <!-- Skeleton circle -->
            <div class="skeleton-pulse w-48 h-48 rounded-full"></div>
        </div>
    </div>
    <div class="bg-white dark:bg-slate-800 p-8 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
        <h4 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Application Outcomes</h4>
        <div id="applicationOutcomes" class="w-full h-64 flex justify-center items-center">
            <div class="skeleton-pulse w-48 h-48 rounded-full"></div>
        </div>
    </div>
</div>

<!-- Recent Registrations -->
<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
    <div class="p-6 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center">
        <h4 class="text-lg font-bold text-slate-900 dark:text-white">Recent Registrations</h4>
        <a href="profiles.php" class="text-sm font-semibold text-blue-900 dark:text-blue-400 hover:underline">View All</a>
    </div>
    <div class="overflow-x-auto thin-scrollbar">
        <table class="responsive-table w-full text-left">
            <thead>
                <tr class="bg-slate-100 dark:bg-slate-700">
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Name</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Skill</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Status</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Date</th>
                </tr>
            </thead>
            <tbody id="recentRegistrationsBody" class="divide-y divide-slate-200 dark:divide-slate-700">
                <?php for ($i = 0; $i < 5; $i++): ?>
                <tr>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-32 rounded mb-1"></div><div class="skeleton-pulse h-3 w-24 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-16 rounded-full"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Loading indicator -->
<div id="dashboardLoading" class="flex items-center justify-center gap-2 mt-6 text-sm text-slate-500 dark:text-slate-400">
    <span class="material-symbols-outlined text-base animate-spin">refresh</span> Loading dashboard data…
</div>

<?php elseif ($userRole === 'sk_chairman'): ?>
<!-- ═══════════════ SK CHAIRMAN DASHBOARD SKELETON ═══════════════ -->
<div class="mb-10">
    <h2 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight mb-2">Barangay <?= htmlspecialchars($userBarangay) ?> Dashboard</h2>
    <p class="text-slate-600 dark:text-slate-400 font-medium">Manage youth verification and monitor registration progress for your barangay.</p>
</div>

<div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-10" id="skStatsGrid">
    <?php foreach (['Registered Youth','Awaiting Verification','Returned for Correction','Verified Members'] as $lbl): ?>
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between">
        <div class="w-full">
            <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1"><?= $lbl ?></p>
            <div class="skeleton-pulse h-10 w-20 rounded-lg mb-2"></div>
            <div class="skeleton-pulse h-3 w-28 rounded"></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
    <div class="p-6 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center">
        <h4 class="text-lg font-bold text-slate-900 dark:text-white">Recent Submissions (<?= htmlspecialchars($userBarangay) ?>)</h4>
        <a href="sk-barangay-youth.php" class="text-sm font-semibold text-blue-900 dark:text-blue-400 hover:underline">View Barangay Registry</a>
    </div>
    <div class="overflow-x-auto">
        <table class="responsive-table w-full text-left">
            <thead>
                <tr class="bg-slate-100 dark:bg-slate-700">
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Name</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Skill</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Status</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Action</th>
                </tr>
            </thead>
            <tbody id="skRecentBody" class="divide-y divide-slate-200 dark:divide-slate-700">
                <?php for ($i = 0; $i < 5; $i++): ?>
                <tr>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-32 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-16 rounded-full"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>
<div id="dashboardLoading" class="flex items-center justify-center gap-2 mt-6 text-sm text-slate-500 dark:text-slate-400">
    <span class="material-symbols-outlined text-base animate-spin">refresh</span> Loading dashboard data…
</div>

<?php elseif ($userRole === 'employer' || $userRole === 'training_provider'): ?>
<!-- ═══════════════ PROVIDER DASHBOARD SKELETON ═══════════════ -->
<div class="mb-10">
    <div class="flex flex-wrap items-center gap-3 mb-2">
        <h2 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">Welcome back, <?= $displayName ?>!</h2>
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider <?= $isEmployer ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 border border-amber-200 dark:border-amber-700' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-700' ?>">
            <span class="material-symbols-outlined text-[15px]"><?= $isEmployer ? 'business' : 'school' ?></span>
            <?= $isEmployer ? 'Employer' : 'Training Provider' ?>
        </span>
    </div>
    <p class="text-slate-600 dark:text-slate-400 font-medium"><?= $isEmployer
        ? 'Manage your job opportunities, review job applicants, and track employment outcomes.'
        : 'Manage your training programs, review applicants, and track training progress.' ?></p>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6 mb-10" id="providerStatsGrid">
    <?php foreach ([$isEmployer ? 'Job Opportunities' : 'Training Programs', 'Applications','Accepted','Hired','Rejected','Fired','Pending'] as $lbl): ?>
    <div class="bg-white dark:bg-slate-800 p-8 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between">
        <div class="w-full">
            <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1"><?= $lbl ?></p>
            <div class="skeleton-pulse h-12 w-20 rounded-lg mb-2"></div>
            <div class="skeleton-pulse h-3 w-40 rounded"></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
    <div class="p-6 border-b border-slate-200 dark:border-slate-700 flex justify-between items-center">
        <h4 class="text-lg font-bold text-slate-900 dark:text-white">Latest <?= $isEmployer ? 'Job Opportunities' : 'Training Programs' ?></h4>
        <a href="<?= $isEmployer ? 'job-openings.php' : 'training-programs.php' ?>" class="text-sm font-semibold text-blue-900 dark:text-blue-400 hover:underline">Manage <?= $isEmployer ? 'Jobs' : 'Programs' ?></a>
    </div>
    <div class="overflow-x-auto">
        <table class="responsive-table w-full text-left">
            <thead>
                <tr class="bg-slate-100 dark:bg-slate-700">
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase"><?= $isEmployer ? 'Job Title' : 'Program Name' ?></th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Deadline</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Status</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase"><?= $isEmployer ? 'Applicants' : 'Program Applicants' ?></th>
                </tr>
            </thead>
            <tbody id="providerOppBody" class="divide-y divide-slate-200 dark:divide-slate-700">
                <?php for ($i = 0; $i < 5; $i++): ?>
                <tr>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-40 rounded mb-1"></div><div class="skeleton-pulse h-3 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-16 rounded-full"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
</div>
<div id="dashboardLoading" class="flex items-center justify-center gap-2 mt-6 text-sm text-slate-500 dark:text-slate-400">
    <span class="material-symbols-outlined text-base animate-spin">refresh</span> Loading dashboard data…
</div>

<?php else: ?>
<!-- ═══════════════ YOUTH / DEFAULT (no heavy data, static) ═══════════════ -->
<div class="mb-10">
    <h2 class="text-3xl font-extrabold text-slate-950 dark:text-white tracking-tight mb-2">Welcome to the Portal</h2>
    <p class="text-slate-700 dark:text-slate-300 font-medium">Find the best opportunities matched for your skills.</p>
</div>
<div class="bg-blue-900 rounded-3xl p-12 text-white flex flex-col md:flex-row items-center justify-between gap-8">
    <div>
        <h3 class="text-3xl font-bold mb-4">Start Your Journey Today</h3>
        <p class="text-blue-100 text-lg max-w-xl mb-8">Browse available job opportunities and vocational training programs verified by your local government.</p>
        <a href="opportunities.php" class="inline-flex items-center gap-2 bg-white text-blue-900 px-8 py-4 rounded-2xl font-bold hover:bg-blue-50 transition-colors shadow-xl">
            Explore Opportunities <span class="material-symbols-outlined">explore</span>
        </a>
    </div>
    <div class="hidden lg:block opacity-20">
        <span class="material-symbols-outlined text-[200px]">rocket_launch</span>
    </div>
</div>
<?php endif; ?>

<style>
.skeleton-pulse {
    background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
    background-size: 200% 100%;
    animation: skeleton-shimmer 1.4s ease-in-out infinite;
}
.dark .skeleton-pulse {
    background: linear-gradient(90deg, #1e293b 25%, #334155 50%, #1e293b 75%);
    background-size: 200% 100%;
}
@keyframes skeleton-shimmer { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
</style>

<script>
(function () {
    const role = <?= json_encode($userRole) ?>;

    // ── Helpers ─────────────────────────────────────────────────────────────
    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[c]);
    }
    function statusBadge(status) {
        const map = {
            'Active':      'bg-green-100 text-green-700',
            'Employed':    'bg-blue-100 text-blue-700',
            'In Training': 'bg-orange-100 text-orange-700',
            'Deactivated': 'bg-slate-100 text-slate-700',
            'Inactive':    'bg-slate-100 text-slate-700',
            'Open':        'bg-green-100 text-green-700',
            'Closed':      'bg-red-100 text-red-700',
            'Expired':     'bg-red-100 text-red-700',
            'Pending':     'bg-yellow-100 text-yellow-700',
            'Training Started':   'bg-orange-100 text-orange-700',
            'Training Completed': 'bg-blue-100 text-blue-700',
        };
        const cls = map[status] || 'bg-yellow-100 text-yellow-700';
        return `<span class="inline-flex px-3 py-1 rounded-full text-xs font-bold ${cls}">${esc(status)}</span>`;
    }
    function fmt(d) { return d ? new Date(d).toLocaleDateString('en-US',{month:'short',day:'2-digit',year:'numeric'}) : 'N/A'; }
    function hiddenLoading() {
        const el = document.getElementById('dashboardLoading');
        if (el) el.style.display = 'none';
    }

    // ── Render Dashboard Data ────────────────────────────────────────────────
    function renderDashboardData(data) {
        if (!data) {
            hiddenLoading();
            return;
        }

        try {
            if (role === 'lydo') {
                const s = data.stats;

                // Stat cards
                const cards = [
                    { label:'Total Youth',      val: s.total_kk,               sub: 'All registered youth profiles', color: 'text-blue-900 dark:text-blue-200' },
                    { label:'OSY Members',       val: s.total_osy,              sub: (s.total_kk>0?Math.round(s.total_osy/s.total_kk*100):0)+'% of total KK', color:'text-orange-600' },
                    { label:'Available Job Opportunities', val: s.total_job_opportunities, sub:'Open to applications', color:'text-blue-900 dark:text-blue-200' },
                    { label:'Available Training Programs', val: s.total_training_opportunities, sub:'Open to applications', color:'text-indigo-600' },
                ];
                const icons = ['groups','person_off','work','school','how_to_reg','check_circle','badge','cancel','person_remove'];
                const iconBg = ['bg-blue-100 text-blue-900','bg-orange-100 text-orange-600','bg-blue-100 text-blue-900','bg-indigo-100 text-indigo-700','bg-orange-100 text-orange-900','bg-green-100 text-green-700','bg-blue-100 text-blue-700','bg-red-100 text-red-700','bg-rose-100 text-rose-700'];
                const grid = document.getElementById('statsGrid');
                if (grid) {
                    grid.innerHTML = cards.map((c,i) => `
                        <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">${c.label}</p>
                                <h3 class="text-4xl font-black ${c.color}">${c.val}</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-2">${c.sub}</p>
                            </div>
                            <div class="p-3 ${iconBg[i]} rounded-lg"><span class="material-symbols-outlined text-3xl">${icons[i]}</span></div>
                        </div>`).join('');
                }

                const availableBody = document.getElementById('lydoAvailableOpportunitiesBody');
                if (availableBody) {
                    const opportunities = data.available_opportunities || [];
                    availableBody.innerHTML = opportunities.length
                        ? opportunities.map(o => {
                            const typeLabel = o.type === 'Job Opening' ? 'Job Opportunity' : 'Training';
                            const typeClass = o.type === 'Job Opening'
                                ? 'bg-blue-100 text-blue-700'
                                : 'bg-indigo-100 text-indigo-700';
                            const providerLocation = [o.provider_name, o.location]
                                .filter(v => v && String(v).trim())
                                .join(' · ');
                            return `<tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                                <td data-label="Opportunity" class="px-6 py-4 font-bold text-slate-900 dark:text-white">${esc(o.title)}</td>
                                <td data-label="Type" class="px-6 py-4"><span class="inline-flex px-3 py-1 rounded-full text-xs font-bold ${typeClass}">${typeLabel}</span></td>
                                <td data-label="Provider / Location" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">${esc(providerLocation || 'Not specified')}</td>
                                <td data-label="Deadline" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">${esc(fmt(o.deadline))}</td>
                            </tr>`;
                        }).join('')
                        : '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-500">No job or training opportunities are currently open to applications.</td></tr>';
                }

                // Charts (lazy-load ApexCharts so non-chart pages pay 0 KB)
                const loadCharts = window.ensureApexCharts ? window.ensureApexCharts() : Promise.resolve();
                loadCharts.then(() => {
                    // Skill chart (ApexCharts)
                    const skills = data.skill_distribution || [];
                    const skillEl = document.getElementById('skillChart');
                    if (skillEl && skills.length) {
                        skillEl.innerHTML = '';
                        const options = {
                            series: [{
                                name: 'Youth Count',
                                data: skills.map(s => Number(s.count))
                            }],
                            chart: {
                                type: 'bar',
                                height: 320,
                                toolbar: { show: false },
                                fontFamily: 'Inter, sans-serif',
                                background: 'transparent'
                            },
                            colors: ['#00288e'],
                            plotOptions: {
                                bar: { borderRadius: 4, horizontal: false, columnWidth: '40%' }
                            },
                            dataLabels: { enabled: false },
                            xaxis: {
                                categories: skills.map(s => {
                                    const sk = s.primary_skill || 'Not Specified';
                                    return sk.length > 15 ? sk.slice(0,12) + '...' : sk;
                                }),
                                labels: { style: { colors: '#64748b', fontSize: '11px', fontWeight: 600 } }
                            },
                            yaxis: {
                                labels: { style: { colors: '#64748b', fontSize: '11px', fontWeight: 600 } }
                            },
                            grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
                            theme: { mode: window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light' }
                        };
                        const chart = new ApexCharts(skillEl, options);
                        chart.render();
                    }

                    // Status breakdown (ApexCharts)
                    const statusEl = document.getElementById('statusBreakdown');
                    if (statusEl) {
                        statusEl.innerHTML = '';
                        const dist = data.status_distribution || [];
                        const options = {
                            series: dist.map(d => Number(d.count)),
                            chart: { type: 'donut', height: 260, fontFamily: 'Inter, sans-serif', background: 'transparent' },
                            labels: dist.map(d => d.status),
                            colors: ['#1e3a8a', '#22c55e', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#64748b', '#ec4899'],
                            plotOptions: { pie: { donut: { size: '70%', labels: { show: true, name: { show: true }, value: { show: true } } } } },
                            dataLabels: { enabled: false },
                            legend: { position: 'bottom', fontSize: '13px', markers: { radius: 12 }, itemMargin: { horizontal: 10, vertical: 5 } },
                            stroke: { show: false },
                            theme: { mode: window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light' }
                        };
                        const chart2 = new ApexCharts(statusEl, options);
                        chart2.render();
                    }

                    const applicationEl = document.getElementById('applicationOutcomes');
                    if (applicationEl) {
                        applicationEl.innerHTML = '';
                        const applicationLabels = ['Applied', 'Accepted', 'Hired', 'Rejected', 'Fired'];
                        const applicationSeries = [
                            Number(s.total_applied || 0),
                            Number(s.accepted_matches || 0),
                            Number(s.hired_matches || 0),
                            Number(s.rejected_matches || 0),
                            Number(s.fired_matches || 0)
                        ];
                        const applicationChart = new ApexCharts(applicationEl, {
                            series: [{ name: 'Applications', data: applicationSeries }],
                            chart: { type: 'bar', height: 260, toolbar: { show: false }, fontFamily: 'Inter, sans-serif', background: 'transparent' },
                            plotOptions: { bar: { borderRadius: 4, horizontal: false, distributed: true, columnWidth: '45%' } },
                            colors: ['#f59e0b', '#22c55e', '#2563eb', '#ef4444', '#e11d48'],
                            dataLabels: { enabled: false },
                            xaxis: { categories: applicationLabels, labels: { style: { fontSize: '10px' } } },
                            yaxis: { labels: { style: { fontSize: '10px' } } },
                            legend: { show: false },
                            grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
                            theme: { mode: window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light' }
                        });
                        applicationChart.render();
                    }
                }).catch(err => console.warn('ApexCharts load failed:', err));

                // Recent registrations
                const fmtFullName = r => [r.first_name, r.middle_name, r.last_name, r.suffix].filter(v => v && String(v).trim()).join(' ');
                const tbody = document.getElementById('recentRegistrationsBody');
                if (tbody) {
                    const regs = data.recent_registrations || [];
                    tbody.innerHTML = regs.length
                        ? regs.map(r => `<tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                            <td data-label="Name" class="px-6 py-4"><p class="font-bold text-slate-900 dark:text-white">${esc(fmtFullName(r))}</p><p class="text-xs text-slate-500 break-all">${esc(r.email||'No email')}</p></td>
                            <td data-label="Skill" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">${esc(r.primary_skill||'N/A')}</td>
                            <td data-label="Status" class="px-6 py-4">${statusBadge(r.display_status || r.status)}</td>
                            <td data-label="Date" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-400">${esc(fmt(r.created_at))}</td>
                        </tr>`).join('')
                        : '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-500">No registrations yet</td></tr>';
                }

            } else if (role === 'sk_chairman') {
                const s = data.stats;
                const grid = document.getElementById('skStatsGrid');
                if (grid) {
                    const cards = [
                        { label:'Registered Youth',      val: s.total_kk,            sub: 'Total registered', color:'text-blue-900 dark:text-blue-200' },
                        { label:'Awaiting Verification', val: s.pending_verification, sub: 'Needs your review', color:'text-orange-600',
                          extra:`<a href="verify-youth.php" class="inline-flex items-center text-xs font-bold text-orange-600 hover:underline mt-2">Verify Now <span class="material-symbols-outlined text-xs">arrow_forward</span></a>` },
                        { label:'Returned for Correction', val: s.action_required, sub: 'Review updated submission', color:'text-amber-600',
                          extra:`<a href="verify-youth.php#returned-for-correction" class="inline-flex items-center text-xs font-bold text-amber-600 hover:underline mt-2">Review Returns <span class="material-symbols-outlined text-xs">arrow_forward</span></a>` },
                        { label:'Verified Members',      val: s.verified_youth,       sub: 'Ready for opportunities', color:'text-green-600' },
                    ];
                    const icons  = ['groups','verified_user','assignment_return','check_circle'];
                    const iconBg = ['bg-blue-100 text-blue-900','bg-orange-100 text-orange-600','bg-amber-100 text-amber-600','bg-green-100 text-green-600'];
                    grid.innerHTML = cards.map((c,i) => `
                        <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between${i===1?' border-l-4 border-l-orange-500':''}">
                            <div>
                                <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">${c.label}</p>
                                <h3 class="text-4xl font-black ${c.color}">${c.val}</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-2">${c.sub}</p>
                                ${c.extra||''}
                            </div>
                            <div class="p-3 ${iconBg[i]} rounded-lg"><span class="material-symbols-outlined text-3xl">${icons[i]}</span></div>
                        </div>`).join('');
                }
                const fmtSkName = r => [r.first_name, r.middle_name, r.last_name, r.suffix].filter(v => v && String(v).trim()).join(' ');
                const tbody = document.getElementById('skRecentBody');
                if (tbody) {
                    const regs = data.recent_registrations || [];
                    tbody.innerHTML = regs.length
                        ? regs.map(r => `<tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                            <td data-label="Name" class="px-6 py-4"><p class="font-bold text-slate-900 dark:text-white">${esc(fmtSkName(r))}</p><p class="text-xs text-slate-500">${esc(fmt(r.created_at))}</p></td>
                            <td data-label="Skill" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">${esc(r.primary_skill||'N/A')}</td>
                            <td data-label="Status" class="px-6 py-4">${statusBadge(r.display_status || r.status)}</td>
                            <td data-label="Action" class="table-actions px-6 py-4"><a href="profile-detail.php?id=${Number(r.id)}" class="text-blue-900 dark:text-blue-400 hover:underline text-sm font-bold flex items-center gap-1">View Profile <span class="material-symbols-outlined text-xs">visibility</span></a></td>
                        </tr>`).join('')
                        : '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-500">No youth registered in your barangay yet.</td></tr>';
                }

            } else if (role === 'employer' || role === 'training_provider') {
                const s = data.stats;
                const isEmployer = (role === 'employer');
                const postingLabel = isEmployer ? 'Job Opportunities' : 'Training Programs';
                const applicationLabel = isEmployer ? 'Job Applications' : 'Program Applications';
                const grid = document.getElementById('providerStatsGrid');
                if (grid) {
                    const availableOpps = s.available_opportunities ?? s.open_opportunities ?? s.total_open ?? 0;
                    grid.innerHTML = `
                        <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">${postingLabel}</p>
                                <h3 class="text-4xl font-black ${isEmployer ? 'text-amber-700 dark:text-amber-300' : 'text-indigo-700 dark:text-indigo-300'}">${s.total_posted}</h3>
                                <p class="text-xs text-slate-500 mt-2">${availableOpps} currently available</p>
                                <a href="${isEmployer?'job-openings.php':'training-programs.php'}" class="inline-flex items-center text-xs font-bold ${isEmployer ? 'text-amber-700 dark:text-amber-300' : 'text-indigo-700 dark:text-indigo-300'} hover:underline mt-4">Manage ${postingLabel} <span class="material-symbols-outlined text-xs">arrow_forward</span></a>
                            </div>
                            <div class="p-3 ${isEmployer ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300'} rounded-lg"><span class="material-symbols-outlined text-3xl">${isEmployer?'work':'school'}</span></div>
                        </div>
                        <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">${applicationLabel}</p>
                                <h3 class="text-4xl font-black ${isEmployer ? 'text-amber-700 dark:text-amber-300' : 'text-indigo-700 dark:text-indigo-300'}">${s.total_applications}</h3>
                                <p class="text-xs text-slate-500 mt-2">Received across your ${isEmployer ? 'job opportunities' : 'training programs'}</p>
                            </div>
                            <div class="p-3 ${isEmployer ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300'} rounded-lg"><span class="material-symbols-outlined text-3xl">${isEmployer ? 'work' : 'school'}</span></div>
                        </div>
                        ${[
                            ['Accepted','accepted_applications','text-green-600'],
                            ['Hired','hired_applications','text-blue-700'],
                            ['Rejected','rejected_applications','text-red-600'],
                            ['Fired','fired_applications','text-rose-600'],
                            ['Pending','pending_applications','text-orange-600']
                        ].map(([label,key,color]) => `
                        <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
                            <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1">${label}</p>
                            <h3 class="text-4xl font-black ${color}">${s[key]}</h3>
                            <p class="text-xs text-slate-500 mt-2">${applicationLabel}</p>
                        </div>`).join('')}`;
                }
                const tbody = document.getElementById('providerOppBody');
                if (tbody) {
                    const opps = data.recent_opportunities || [];
                    tbody.innerHTML = opps.length
                        ? opps.map(o => {
                            const appCount = Number(o.applicant_count ?? 0);
                            return `<tr class="hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                            <td data-label="Posting" class="px-6 py-4"><p class="font-bold text-slate-900 dark:text-white">${esc(o.title)}</p><p class="text-xs text-slate-500">${esc(o.type)}</p></td>
                            <td data-label="Deadline" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">${esc(fmt(o.deadline))}</td>
                            <td data-label="Status" class="px-6 py-4">${statusBadge(o.status)}</td>
                            <td data-label="Applicants" class="px-6 py-4 text-sm font-bold text-blue-900 dark:text-blue-400">${appCount} Applicant${appCount === 1 ? '' : 's'}</td>
                        </tr>`;
                        }).join('')
                        : `<tr><td colspan="4" class="px-6 py-12 text-center text-slate-500">You haven't posted any opportunities yet.</td></tr>`;
                }
            }
        } catch (err) {
            console.error('Error in renderDashboardData:', err);
        } finally {
            hiddenLoading();
        }
    }

    // ── Fetch with SWR Cache-First Strategy ─────────────────────────────────
    if (window.swr) {
        window.swr.fetch('../api/get_dashboard_data.php', {
            cacheKey: 'dashboard_' + role,
            ttl: 60000,
            onCacheHit: function(cached) {
                if (cached && cached.success && cached.data) {
                    renderDashboardData(cached.data);
                } else {
                    hiddenLoading();
                }
            },
            onFreshData: function(fresh) {
                if (fresh && fresh.success && fresh.data) {
                    renderDashboardData(fresh.data);
                } else {
                    hiddenLoading();
                }
            },
            onError: function(error) {
                hiddenLoading();
                const el = document.getElementById('dashboardLoading');
                if (el) {
                    el.style.display = 'block';
                    el.innerHTML = '<span class="text-red-500">Failed to load dashboard data. Please refresh.</span>';
                }
                console.error('Dashboard data error:', error);
            }
        });
    } else {
        fetch('../api/get_dashboard_data.php', { credentials: 'same-origin', cache: 'no-store' })
            .then(r => r.json())
            .then(res => {
                if (res.success && res.data) renderDashboardData(res.data);
                hiddenLoading();
            })
            .catch(() => hiddenLoading());
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>