<?php
$pageTitle = 'My Reports';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

requireRole(['employer', 'training_provider']);

$userRole   = $_SESSION['role'];
$isEmployer = ($userRole === 'employer');
$providerPostingLabel = $isEmployer ? 'Job Openings' : 'Training Programs';
$providerStatusOne = $isEmployer ? 'Hired' : 'Training Started';
$providerStatusTwo = $isEmployer ? 'Fired' : 'Training Completed';
$pageTitle = $isEmployer ? 'Employment Reports' : 'Training Reports';
$dateMode = ($_GET['date_mode'] ?? 'all_time') === 'date_range' ? 'date_range' : 'all_time';
$startDate = trim((string) ($_GET['start_date'] ?? ''));
$endDate = trim((string) ($_GET['end_date'] ?? ''));
$filterError = '';
foreach (['startDate' => $startDate, 'endDate' => $endDate] as $dateName => $dateValue) {
    if ($dateValue === '') {
        continue;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $dateValue);
    if (!$date || $date->format('Y-m-d') !== $dateValue) {
        $filterError = 'Please use valid dates in the date range.';
        $startDate = '';
        $endDate = '';
        break;
    }
}
if ($dateMode === 'date_range' && $startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $filterError = 'The start date cannot be later than the end date.';
    $startDate = '';
    $endDate = '';
}
$postingStatus = (string) ($_GET['posting_status'] ?? 'All Status');
$applicationStatus = (string) ($_GET['application_status'] ?? 'All Applications');
$exportFilters = [
    'date_mode' => $dateMode,
    'start_date' => $startDate,
    'end_date' => $endDate,
    'posting_status' => $postingStatus,
    'application_status' => $applicationStatus,
];
$summaryExportUrl = 'export-provider-report.php?' . http_build_query(['type' => 'summary'] + $exportFilters);
$applicantExportUrl = 'export-provider-report.php?' . http_build_query(['type' => 'applicants'] + $exportFilters);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-10">
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500 tracking-wider uppercase mb-3">
        <a href="dashboard.php" class="hover:text-blue-900 transition-colors">Dashboard</a>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-blue-900">Reports</span>
    </nav>
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h1 class="text-4xl font-extrabold text-slate-900 dark:text-white tracking-tight mb-2">
                <?= $isEmployer ? 'Employer Reports' : 'Training Provider Reports' ?>
            </h1>
            <p class="text-slate-600 dark:text-slate-400 font-medium max-w-2xl">
                <?= $isEmployer
                    ? 'Track your job postings, application volumes, and applicant skill breakdown.'
                    : 'Monitor your training programs, applicant progress, and skills across your TESDA listings.'
                ?>
            </p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="<?= $isEmployer ? 'job-openings.php' : 'training-programs.php' ?>"
                class="inline-flex items-center gap-2 px-5 py-3 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl font-semibold text-sm hover:bg-slate-200 dark:hover:bg-slate-700 transition-all">
                <span class="material-symbols-outlined text-base"><?= $isEmployer ? 'work' : 'school' ?></span>
                My <?= $isEmployer ? 'Job Openings' : 'Programs' ?>
            </a>
            <a href="opportunity-applications.php"
                class="inline-flex items-center gap-2 px-5 py-3 bg-blue-900 text-white rounded-xl font-semibold text-sm hover:bg-blue-800 transition-all shadow-lg shadow-blue-900/20">
                <span class="material-symbols-outlined text-base">group</span>
                <?= $isEmployer ? 'View Job Applicants' : 'View Program Applicants' ?>
            </a>
        </div>
    </div>
</div>

<?php if ($filterError !== ''): ?>
    <div role="alert" class="mb-6 p-4 bg-red-50 border border-red-200 text-red-800 rounded-xl">
        <?= htmlspecialchars($filterError) ?>
    </div>
<?php endif; ?>

<form method="GET" action="provider-reports.php" id="provider-report-filter-form"
    class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-5 mb-8">
    <div class="flex flex-col lg:flex-row lg:items-end gap-4">
        <div>
            <label for="provider-date-mode" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Date scope</label>
            <select name="date_mode" id="provider-date-mode" class="w-full lg:w-44 px-3 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm" onchange="this.form.submit()">
                <option value="all_time" <?= $dateMode === 'all_time' ? 'selected' : '' ?>>All time</option>
                <option value="date_range" <?= $dateMode === 'date_range' ? 'selected' : '' ?>>Date range</option>
            </select>
        </div>
        <div>
            <label for="provider-start-date" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Start date</label>
            <input type="date" name="start_date" id="provider-start-date" value="<?= htmlspecialchars($startDate) ?>"
                class="px-3 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm" onchange="this.form.submit()">
        </div>
        <div>
            <label for="provider-end-date" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">End date</label>
            <input type="date" name="end_date" id="provider-end-date" value="<?= htmlspecialchars($endDate) ?>"
                class="px-3 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm" onchange="this.form.submit()">
        </div>
        <div>
            <label for="provider-posting-status" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Posting status</label>
            <select name="posting_status" id="provider-posting-status" class="w-full lg:w-44 px-3 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm" onchange="this.form.submit()">
                <option value="All Status" <?= $postingStatus === 'All Status' ? 'selected' : '' ?>>All statuses</option>
                <option value="Open" <?= $postingStatus === 'Open' ? 'selected' : '' ?>>Open</option>
                <option value="Closed" <?= $postingStatus === 'Closed' ? 'selected' : '' ?>>Closed</option>
            </select>
        </div>
        <div>
            <label for="provider-application-status" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Application status</label>
            <select name="application_status" id="provider-application-status" class="w-full lg:w-48 px-3 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm" onchange="this.form.submit()">
                <option value="All Applications" <?= $applicationStatus === 'All Applications' ? 'selected' : '' ?>>All applications</option>
                <option value="Accepted" <?= $applicationStatus === 'Accepted' ? 'selected' : '' ?>>Accepted</option>
                <?php if ($isEmployer): ?>
                    <option value="Hired" <?= $applicationStatus === 'Hired' ? 'selected' : '' ?>>Hired</option>
                    <option value="Fired" <?= $applicationStatus === 'Fired' ? 'selected' : '' ?>>Fired</option>
                <?php else: ?>
                    <option value="Training Started" <?= $applicationStatus === 'Training Started' ? 'selected' : '' ?>>Training Started</option>
                    <option value="Training Completed" <?= $applicationStatus === 'Training Completed' ? 'selected' : '' ?>>Training Completed</option>
                    <option value="Cancelled" <?= $applicationStatus === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                <?php endif; ?>
                <option value="Pending" <?= $applicationStatus === 'Pending' ? 'selected' : '' ?>>Pending</option>
                <option value="Rejected" <?= $applicationStatus === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>
        </div>
    </div>
</form>

<!-- Loading State -->
<div id="reportsLoading" class="flex flex-col items-center justify-center py-20 gap-4">
    <div class="w-12 h-12 rounded-full border-4 border-blue-200 border-t-blue-900 animate-spin"></div>
    <p class="text-slate-500 dark:text-slate-400 font-medium">Loading your reports…</p>
</div>

<!-- Reports Content (hidden until loaded) -->
<div id="reportsContent" class="hidden">

    <!-- ── Summary Cards ─────────────────────────────────────────────────────── -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-5 mb-10" id="summaryCards"></div>

    <!-- ── Charts Row ────────────────────────────────────────────────────────── -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-10">

        <!-- Application Status Donut -->
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-6 flex flex-col">
            <div class="mb-4">
                <h3 class="font-bold text-slate-900 dark:text-white">Application Status</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Breakdown of all received applications</p>
            </div>
            <div class="flex-1 flex items-center justify-center" id="chartStatusDonut" style="min-height:220px;"></div>
        </div>

        <!-- Monthly Applications Trend -->
        <div class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-6 flex flex-col">
            <div class="mb-4">
                <h3 class="font-bold text-slate-900 dark:text-white">Applications Over Time</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Monthly applications received (last 6 months)</p>
            </div>
            <div class="flex-1" id="chartMonthly" style="min-height:220px;"></div>
        </div>
    </div>

    <!-- ── Skills & Per-posting Row ──────────────────────────────────────────── -->
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 mb-10">

        <!-- Top Applicant Skills -->
        <div class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 p-6 flex flex-col">
            <div class="mb-4">
                <h3 class="font-bold text-slate-900 dark:text-white">Top Applicant Skills</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Most common skills among your applicants</p>
            </div>
            <div class="flex-1" id="chartSkills" style="min-height:220px;"></div>
        </div>

        <!-- Per Posting Table -->
        <div class="lg:col-span-3 bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden flex flex-col">
            <div class="p-6 border-b border-slate-200 dark:border-slate-700">
                <h3 class="font-bold text-slate-900 dark:text-white">
                    Applications per <?= $isEmployer ? 'Job Opening' : 'Training Program' ?>
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Breakdown of applications for each of your postings</p>
            </div>
            <div class="md:hidden px-6 py-2 bg-slate-50 dark:bg-slate-700/30 text-xs text-slate-500 dark:text-slate-400 flex items-center gap-1.5 border-b border-slate-100 dark:border-slate-700">
                <span class="material-symbols-outlined text-sm">swipe</span> Swipe horizontally to view all metrics →
            </div>
            <div class="overflow-x-auto touch-scroll flex-1">
                <table class="w-full text-left table-sticky-first">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-700/50">
                            <th class="px-5 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                <?= $isEmployer ? 'Job Title' : 'Program Name' ?>
                            </th>
                            <th class="px-4 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-center">Total</th>
                            <th class="px-4 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-center">Accepted</th>
                            <th class="px-4 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-center"><?= htmlspecialchars($providerStatusOne) ?></th>
                            <th class="px-4 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-center"><?= htmlspecialchars($providerStatusTwo) ?></th>
                            <th class="px-4 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-center">Pending</th>
                            <th class="px-4 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody id="perPostingBody" class="divide-y divide-slate-200 dark:divide-slate-700"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ── Recent Applications Table ─────────────────────────────────────────── -->
    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="p-6 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">Recent Applications</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Latest 10 applications across your <?= htmlspecialchars($providerPostingLabel) ?></p>
            </div>
            <a href="opportunity-applications.php"
                class="text-sm font-semibold text-blue-900 dark:text-blue-400 hover:underline flex items-center gap-1">
                View All <span class="material-symbols-outlined text-sm">arrow_forward</span>
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="responsive-table w-full text-left">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-700/50">
                        <th class="px-6 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Applicant</th>
                        <th class="px-6 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider"><?= $isEmployer ? 'Job Opening' : 'Program' ?></th>
                        <th class="px-6 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Skill</th>
                        <th class="px-6 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Date Applied</th>
                    </tr>
                </thead>
                <tbody id="recentAppsBody" class="divide-y divide-slate-200 dark:divide-slate-700"></tbody>
            </table>
        </div>
    </div>

    <!-- ── Download Spreadsheets ─────────────────────────────────────────────── -->
    <div class="mt-10 bg-gradient-to-br from-blue-950 to-blue-900 rounded-2xl p-8 text-white">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="flex items-start gap-4">
                <div class="p-3 bg-white/10 rounded-xl shrink-0">
                    <span class="material-symbols-outlined text-3xl">table_view</span>
                </div>
                <div>
                    <h3 class="text-xl font-bold mb-1">Download Spreadsheets</h3>
                    <p class="text-blue-200 text-sm leading-relaxed max-w-xl">
                        Export your data as CSV files that open in Microsoft Excel, Google Sheets, or any spreadsheet app.
                        Two reports are available — a posting summary and a full applicant list.
                    </p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-8">

            <!-- Summary Report -->
            <div class="bg-white/10 backdrop-blur-sm rounded-xl p-5 border border-white/10 hover:bg-white/15 transition-all group">
                <div class="flex items-start gap-3 mb-4">
                    <div class="p-2 bg-amber-400/20 rounded-lg">
                        <span class="material-symbols-outlined text-amber-300">summarize</span>
                    </div>
                    <div>
                        <h4 class="font-bold text-white">
                            <?= $isEmployer ? 'Job Openings' : 'Programs' ?> Summary
                        </h4>
                        <p class="text-blue-200 text-xs mt-1">
                            One row per <?= $isEmployer ? 'job opening' : 'training program' ?> — total applications,
                            accepted, rejected, pending, and acceptance rate.
                        </p>
                    </div>
                </div>
                <ul class="text-xs text-blue-300 space-y-1 mb-5 pl-1">
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Posting title, type &amp; status</li>
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Total slots &amp; deadline</li>
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Application counts &amp; acceptance rate</li>
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Grand totals row at the bottom</li>
                </ul>
                <a id="downloadSummaryCsv" href="<?= htmlspecialchars($summaryExportUrl, ENT_QUOTES, 'UTF-8') ?>"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 bg-amber-500 hover:bg-amber-400 text-white rounded-xl font-bold text-sm transition-all group-hover:shadow-lg group-hover:shadow-amber-500/30">
                    <span class="material-symbols-outlined text-base">download</span>
                    Download Summary CSV
                </a>
            </div>

            <!-- Full Applicant List -->
            <div class="bg-white/10 backdrop-blur-sm rounded-xl p-5 border border-white/10 hover:bg-white/15 transition-all group">
                <div class="flex items-start gap-3 mb-4">
                    <div class="p-2 bg-purple-400/20 rounded-lg">
                        <span class="material-symbols-outlined text-purple-300">group</span>
                    </div>
                    <div>
                        <h4 class="font-bold text-white">
                            Full <?= $isEmployer ? 'Job Applicant' : 'Program Applicant' ?> List
                        </h4>
                        <p class="text-blue-200 text-xs mt-1">
                            One row per applicant across <em>all</em> your postings — complete profile
                            and application details.
                        </p>
                    </div>
                </div>
                <ul class="text-xs text-blue-300 space-y-1 mb-5 pl-1">
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Full name, age, sex, barangay</li>
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Education level &amp; primary skill</li>
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Email &amp; phone number</li>
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[14px] text-emerald-400">check</span> Application status, <?php if (!$isTrainingProvider): ?>match score &amp; <?php endif; ?>date applied</li>
                </ul>
                <a id="downloadApplicantsCsv" href="<?= htmlspecialchars($applicantExportUrl, ENT_QUOTES, 'UTF-8') ?>"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 bg-purple-600 hover:bg-purple-500 text-white rounded-xl font-bold text-sm transition-all group-hover:shadow-lg group-hover:shadow-purple-600/30">
                    <span class="material-symbols-outlined text-base">download</span>
                    Download <?= $isEmployer ? 'Job Applicant' : 'Program Applicant' ?> List CSV
                </a>
            </div>

        </div>

        <p class="text-blue-300 text-xs mt-4 text-center">
            <span class="material-symbols-outlined text-[13px] align-middle">info</span>
            CSV files can be opened directly in Microsoft Excel or Google Sheets. Data is always filtered to your own postings.
        </p>
    </div>

</div>

<!-- Error state -->
<div id="reportsError" class="hidden text-center py-20">
    <span class="material-symbols-outlined text-5xl text-red-300 mb-3 block">error</span>
    <p class="text-slate-600 dark:text-slate-400 font-medium">Failed to load report data. Please refresh the page.</p>
</div>

<script>
    (function() {
        const isEmployer = <?= $isEmployer ? 'true' : 'false' ?>;
        const postingLabel = <?= json_encode($providerPostingLabel) ?>;
        const progressStatusOne = <?= json_encode($providerStatusOne) ?>;
        const progressStatusTwo = <?= json_encode($providerStatusTwo) ?>;
        const isDark = () => window.matchMedia('(prefers-color-scheme: dark)').matches;
        const textColor = () => isDark() ? '#94a3b8' : '#64748b';
        let charts = {};
        const filterForm = document.getElementById('provider-report-filter-form');
        const filterQuery = filterForm ? new URLSearchParams(new FormData(filterForm)).toString() : '';

        function fmt(d) {
            return d ? new Date(d).toLocaleDateString('en-PH', {
                month: 'short',
                day: '2-digit',
                year: 'numeric'
            }) : '—';
        }

        function statusBadge(status) {
            const map = {
                'Accepted': 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
                'Hired': 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
                'Fired': 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400',
                'Training Started': 'bg-sky-100 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300',
                'Training Completed': 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                'Cancelled': 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300',
                'Rejected': 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400',
                'Pending': 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
            };
            const cls = map[status] || 'bg-slate-100 text-slate-600';
            return `<span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold ${cls}">${status}</span>`;
        }

        function postingStatusBadge(status) {
            return status === 'Open' ?
                '<span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold bg-green-100 text-green-700">Open</span>' :
                '<span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400">Closed</span>';
        }

        function renderSummaryCards(s) {
            const cards = [{
                    label: postingLabel,
                    value: s.total_posted,
                    sub: `${s.total_open} open · ${s.total_closed} closed`,
                    icon: isEmployer ? 'work' : 'school',
                    color: isEmployer ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/30 dark:text-amber-200' : 'bg-indigo-100 text-indigo-900 dark:bg-indigo-900/30 dark:text-indigo-200',
                    valcls: isEmployer ? 'text-amber-800 dark:text-amber-200' : 'text-indigo-800 dark:text-indigo-200',
                },
                {
                    label: 'Total Applications',
                    value: s.total_applications,
                    sub: 'Received through the system',
                    icon: 'how_to_reg',
                    color: 'bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300',
                    valcls: 'text-purple-700 dark:text-purple-300',
                },
                {
                    label: 'Accepted',
                    value: s.total_accepted,
                    sub: `${s.acceptance_rate}% acceptance rate`,
                    icon: 'check_circle',
                    color: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                    valcls: 'text-emerald-700 dark:text-emerald-300',
                },
                {
                    label: progressStatusOne,
                    value: isEmployer ? s.total_hired : s.total_training_started,
                    sub: isEmployer ? 'Applicants hired' : 'Applicants who started training',
                    icon: isEmployer ? 'work' : 'play_circle',
                    color: isEmployer ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' : 'bg-sky-100 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300',
                    valcls: isEmployer ? 'text-blue-700 dark:text-blue-300' : 'text-sky-700 dark:text-sky-300',
                },
                {
                    label: progressStatusTwo,
                    value: isEmployer ? s.total_fired : s.total_training_completed,
                    sub: isEmployer ? 'Former hires' : 'Applicants who completed training',
                    icon: isEmployer ? 'person_off' : 'school',
                    color: isEmployer ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
                    valcls: isEmployer ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300',
                },
                {
                    label: 'Pending Review',
                    value: s.total_pending,
                    sub: 'Awaiting your decision',
                    icon: 'pending',
                    color: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
                    valcls: 'text-amber-600 dark:text-amber-300',
                },
            ];

            document.getElementById('summaryCards').innerHTML = cards.map(c => `
            <div class="bg-white dark:bg-slate-800 p-5 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 flex items-start gap-4">
                <div class="p-3 rounded-xl ${c.color} shrink-0">
                    <span class="material-symbols-outlined text-2xl">${c.icon}</span>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">${c.label}</p>
                    <h3 class="text-3xl font-black ${c.valcls} leading-none">${c.value}</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-snug">${c.sub}</p>
                </div>
            </div>`).join('');
        }

        function renderStatusDonut(statusDist) {
            const el = document.getElementById('chartStatusDonut');
            if (!el) return;
            el.innerHTML = '';

            if (!statusDist || statusDist.length === 0) {
                el.innerHTML = '<div class="text-center text-slate-400 text-sm py-10">No application data yet</div>';
                return;
            }

            if (charts.statusDonut) charts.statusDonut.destroy();

            const labels = statusDist.map(d => d.status);
            const counts = statusDist.map(d => parseInt(d.count));
            const colors = statusDist.map(d =>
                d.status === 'Accepted' ? '#10b981' :
                d.status === 'Hired' ? '#2563eb' :
                d.status === 'Fired' ? '#e11d48' :
                d.status === 'Training Started' ? '#0284c7' :
                d.status === 'Training Completed' ? '#10b981' :
                d.status === 'Cancelled' ? '#64748b' :
                d.status === 'Rejected' ? '#f43f5e' :
                '#f59e0b'
            );

            charts.statusDonut = new ApexCharts(el, {
                series: counts,
                labels: labels,
                chart: {
                    type: 'donut',
                    height: 220,
                    fontFamily: 'Inter, sans-serif',
                    background: 'transparent'
                },
                colors: colors,
                plotOptions: {
                    pie: {
                        donut: {
                            size: '65%',
                            labels: {
                                show: true,
                                name: {
                                    show: true,
                                    fontSize: '13px'
                                },
                                value: {
                                    show: true,
                                    fontSize: '18px',
                                    fontWeight: 700
                                }
                            }
                        }
                    }
                },
                dataLabels: {
                    enabled: false
                },
                legend: {
                    position: 'bottom',
                    fontSize: '12px',
                    markers: {
                        radius: 10
                    },
                    itemMargin: {
                        horizontal: 8,
                        vertical: 4
                    }
                },
                stroke: {
                    show: false
                },
                theme: {
                    mode: isDark() ? 'dark' : 'light'
                },
            });
            charts.statusDonut.render();
        }

        function renderMonthlyChart(monthly) {
            const el = document.getElementById('chartMonthly');
            if (!el) return;
            el.innerHTML = '';

            if (!monthly || monthly.length === 0) {
                el.innerHTML = '<div class="text-center text-slate-400 text-sm py-10">No monthly data yet</div>';
                return;
            }

            if (charts.monthly) charts.monthly.destroy();

            charts.monthly = new ApexCharts(el, {
                series: [{
                    name: 'Applications',
                    data: monthly.map(m => parseInt(m.count))
                }],
                chart: {
                    type: 'area',
                    height: 230,
                    toolbar: {
                        show: false
                    },
                    fontFamily: 'Inter, sans-serif',
                    background: 'transparent'
                },
                colors: ['#1e3a8a'],
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.35,
                        opacityTo: 0.02,
                        stops: [0, 90, 100]
                    }
                },
                dataLabels: {
                    enabled: false
                },
                stroke: {
                    curve: 'smooth',
                    width: 3
                },
                xaxis: {
                    categories: monthly.map(m => m.month),
                    labels: {
                        style: {
                            colors: textColor(),
                            fontSize: '11px',
                            fontWeight: 600
                        }
                    }
                },
                yaxis: {
                    labels: {
                        style: {
                            colors: textColor(),
                            fontSize: '11px'
                        }
                    },
                    tickAmount: 4,
                    min: 0
                },
                grid: {
                    borderColor: isDark() ? '#334155' : '#e2e8f0',
                    strokeDashArray: 4
                },
                tooltip: {
                    theme: isDark() ? 'dark' : 'light'
                },
                theme: {
                    mode: isDark() ? 'dark' : 'light'
                },
            });
            charts.monthly.render();
        }

        function renderSkillsChart(topSkills) {
            const el = document.getElementById('chartSkills');
            if (!el) return;
            el.innerHTML = '';

            if (!topSkills || topSkills.length === 0) {
                el.innerHTML = '<div class="text-center text-slate-400 text-sm py-10">No skill data yet</div>';
                return;
            }

            if (charts.skills) charts.skills.destroy();

            const labels = topSkills.map(s => s.skill.length > 18 ? s.skill.slice(0, 16) + '…' : s.skill);
            const counts = topSkills.map(s => parseInt(s.count));

            charts.skills = new ApexCharts(el, {
                series: [{
                    name: 'Applicants',
                    data: counts
                }],
                chart: {
                    type: 'bar',
                    height: 230,
                    toolbar: {
                        show: false
                    },
                    fontFamily: 'Inter, sans-serif',
                    background: 'transparent'
                },
                colors: ['#7c3aed'],
                plotOptions: {
                    bar: {
                        borderRadius: 5,
                        horizontal: true,
                        barHeight: '55%'
                    }
                },
                dataLabels: {
                    enabled: false
                },
                xaxis: {
                    labels: {
                        style: {
                            colors: textColor(),
                            fontSize: '11px'
                        }
                    }
                },
                yaxis: {
                    categories: labels,
                    labels: {
                        style: {
                            colors: textColor(),
                            fontSize: '11px',
                            fontWeight: 600
                        }
                    }
                },
                grid: {
                    borderColor: isDark() ? '#334155' : '#e2e8f0',
                    strokeDashArray: 4
                },
                tooltip: {
                    theme: isDark() ? 'dark' : 'light'
                },
                theme: {
                    mode: isDark() ? 'dark' : 'light'
                },
            });
            charts.skills.render();
        }

        function renderPerPosting(perPosting) {
            const tbody = document.getElementById('perPostingBody');
            if (!perPosting || perPosting.length === 0) {
                tbody.innerHTML = `<tr><td colspan="7" class="px-5 py-12 text-center text-slate-500 dark:text-slate-400">
                <span class="material-symbols-outlined text-4xl opacity-20 block mb-2">${isEmployer ? 'work_off' : 'school'}</span>
                No postings found yet.
            </td></tr>`;
                return;
            }

            tbody.innerHTML = perPosting.map(p => `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40 transition-colors">
                <td class="px-5 py-3">
                    <p class="font-semibold text-slate-900 dark:text-white text-sm leading-snug line-clamp-2">${p.title}</p>
                    <p class="text-xs text-slate-400 mt-0.5">${p.deadline ? 'Deadline: ' + fmt(p.deadline) : 'No deadline'}</p>
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="font-bold text-slate-900 dark:text-white">${p.total_apps}</span>
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="font-bold text-emerald-600 dark:text-emerald-400">${p.accepted}</span>
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="font-bold ${isEmployer ? 'text-blue-600 dark:text-blue-400' : 'text-sky-600 dark:text-sky-400'}">${isEmployer ? p.hired : p.training_started}</span>
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="font-bold ${isEmployer ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'}">${isEmployer ? p.fired : p.training_completed}</span>
                </td>
                <td class="px-4 py-3 text-center">
                    <span class="font-bold text-amber-600 dark:text-amber-400">${p.pending}</span>
                </td>
                <td class="px-4 py-3 text-center">${postingStatusBadge(p.status)}</td>
            </tr>`).join('');
        }

        function renderRecentApps(recentApps) {
            const tbody = document.getElementById('recentAppsBody');
            if (!recentApps || recentApps.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="px-6 py-12 text-center text-slate-500 dark:text-slate-400">No applications received yet.</td></tr>';
                return;
            }

            tbody.innerHTML = recentApps.map(a => `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40 transition-colors">
                <td data-label="Applicant" class="px-6 py-4">
                    <p class="font-semibold text-slate-900 dark:text-white text-sm">${a.applicant_name}</p>
                </td>
                <td data-label="Posting" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300 max-w-[200px]">
                    <span class="line-clamp-2">${a.posting_title}</span>
                </td>
                <td data-label="Skill" class="px-6 py-4 text-sm text-slate-600 dark:text-slate-400">${a.primary_skill || '—'}</td>
                <td data-label="Status" class="px-6 py-4">${statusBadge(a.status)}</td>
                <td data-label="Date Applied" class="px-6 py-4 text-sm text-slate-500 dark:text-slate-400">${fmt(a.created_at)}</td>
            </tr>`).join('');
        }

        // ── Fetch with SWR Cache-First ─────────────────────────────────────────────
        const reportsUrl = '../api/get_provider_reports_data.php' + (filterQuery ? '?' + filterQuery : '');
        const reportsCacheKey = 'provider_reports' + (filterQuery ? '_' + filterQuery : '');

        function handleReportsData(res) {
            document.getElementById('reportsLoading')?.classList.add('hidden');
            if (!res || !res.success || !res.data) {
                document.getElementById('reportsError')?.classList.remove('hidden');
                return;
            }
            try {
                const d = res.data;
                document.getElementById('reportsContent')?.classList.remove('hidden');
                if (d.summary) renderSummaryCards(d.summary);
                if (d.per_posting) renderPerPosting(d.per_posting);
                if (d.recent_apps) renderRecentApps(d.recent_apps);
                const loadCharts = window.ensureApexCharts ? window.ensureApexCharts() : Promise.resolve();
                loadCharts.then(() => {
                    if (d.status_dist) renderStatusDonut(d.status_dist);
                    if (d.monthly) renderMonthlyChart(d.monthly);
                    if (d.top_skills) renderSkillsChart(d.top_skills);
                }).catch(err => console.warn('ApexCharts load failed:', err));
            } catch (err) {
                console.error('Error rendering provider reports:', err);
                document.getElementById('reportsError')?.classList.remove('hidden');
            } finally {
                document.getElementById('reportsLoading')?.classList.add('hidden');
            }
        }

        if (window.swr) {
            window.swr.fetch(reportsUrl, {
                cacheKey: reportsCacheKey,
                onCacheHit: handleReportsData,
                onFreshData: handleReportsData,
                onError: (error) => {
                    console.error('Unable to load provider reports.', error);
                    document.getElementById('reportsLoading').classList.add('hidden');
                    document.getElementById('reportsError').classList.remove('hidden');
                }
            });
        } else {
            fetch(reportsUrl)
                .then(r => r.json())
                .then(handleReportsData)
                .catch(error => {
                    console.error('Unable to load provider reports.', error);
                    document.getElementById('reportsLoading').classList.add('hidden');
                    document.getElementById('reportsError').classList.remove('hidden');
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