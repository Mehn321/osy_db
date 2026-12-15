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
$providerPostingLabel = $isEmployer ? 'Job Opportunities' : 'Training Programs';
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

<div class="provider-reports-page">
    <section class="mb-8 rounded-3xl border border-blue-100 bg-gradient-to-br from-white via-blue-50 to-indigo-50 p-6 shadow-sm dark:border-slate-700 dark:from-slate-900 dark:via-slate-900 dark:to-blue-950/40 sm:p-8">
        <div class="flex flex-col gap-6 xl:flex-row xl:items-center xl:justify-between">
            <div class="flex items-start gap-4">
                <div class="hidden h-14 w-14 shrink-0 items-center justify-center rounded-2xl border border-blue-100 bg-white text-blue-900 shadow-sm dark:border-slate-700 dark:bg-slate-800 dark:text-blue-300 sm:flex">
                    <span class="material-symbols-outlined text-3xl">analytics</span>
                </div>
                <div>
                    <nav class="mb-2 flex items-center gap-2 text-xs font-bold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                        <a href="dashboard.php" class="hover:text-blue-900 dark:hover:text-blue-300">Dashboard</a>
                        <span class="material-symbols-outlined text-sm">chevron_right</span>
                        <span class="text-blue-900 dark:text-blue-300">Reports</span>
                    </nav>
                    <p class="mb-1 text-xs font-extrabold uppercase tracking-[0.16em] text-blue-700 dark:text-blue-300">
                        <?= $isEmployer ? 'Employment analytics' : 'Training analytics' ?>
                    </p>
                    <h1 class="mb-2 text-3xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                        <?= $isEmployer ? 'Employer Reports' : 'Training Provider Reports' ?>
                    </h1>
                    <p class="max-w-2xl text-sm leading-relaxed text-slate-600 dark:text-slate-300 sm:text-base">
                        <?= $isEmployer
                            ? 'Track your job postings, application volumes, and applicant skill breakdown.'
                            : 'Monitor your training programs, applicant progress, and skills across your TESDA listings.'
                        ?>
                    </p>
                </div>
            </div>
            <div class="flex flex-col gap-3 sm:flex-row xl:shrink-0">
                <a href="<?= $isEmployer ? 'job-openings.php' : 'training-programs.php' ?>"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700 shadow-sm hover:border-blue-200 hover:bg-blue-50 hover:text-blue-900 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
                    <span class="material-symbols-outlined text-base"><?= $isEmployer ? 'work' : 'school' ?></span>
                    My <?= $isEmployer ? 'Job Opportunities' : 'Programs' ?>
                </a>
                <a href="opportunity-applications.php"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-blue-900 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-blue-900/15 hover:bg-blue-800">
                    <span class="material-symbols-outlined text-base">group</span>
                    <?= $isEmployer ? 'View Job Applicants' : 'View Program Applicants' ?>
                </a>
            </div>
        </div>
    </section>

    <?php if ($filterError !== ''): ?>
        <div role="alert" class="mb-6 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-medium text-red-800 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-200">
            <span class="material-symbols-outlined text-xl">error</span>
            <span><?= htmlspecialchars($filterError) ?></span>
        </div>
    <?php endif; ?>

    <form method="GET" action="provider-reports.php" id="provider-report-filter-form"
        class="report-surface mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-6">
        <div class="mb-5 flex items-center justify-between gap-4">
            <div>
                <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">Report filters</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Choose a date window and statuses to refine these results.</p>
            </div>
            <span class="hidden h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300 sm:flex">
                <span class="material-symbols-outlined">filter_alt</span>
            </span>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <div>
                <label for="provider-date-mode" class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date scope</label>
                <select name="date_mode" id="provider-date-mode" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-700" onchange="this.form.submit()">
                    <option value="all_time" <?= $dateMode === 'all_time' ? 'selected' : '' ?>>All time</option>
                    <option value="date_range" <?= $dateMode === 'date_range' ? 'selected' : '' ?>>Date range</option>
                </select>
            </div>
            <div>
                <label for="provider-start-date" class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Start date</label>
                <input type="date" name="start_date" id="provider-start-date" value="<?= htmlspecialchars($startDate) ?>"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-700" onchange="this.form.submit()">
            </div>
            <div>
                <label for="provider-end-date" class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">End date</label>
                <input type="date" name="end_date" id="provider-end-date" value="<?= htmlspecialchars($endDate) ?>"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-700" onchange="this.form.submit()">
            </div>
            <div>
                <label for="provider-posting-status" class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Posting status</label>
                <select name="posting_status" id="provider-posting-status" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-700" onchange="this.form.submit()">
                    <option value="All Status" <?= $postingStatus === 'All Status' ? 'selected' : '' ?>>All statuses</option>
                    <option value="Open" <?= $postingStatus === 'Open' ? 'selected' : '' ?>>Available now</option>
                    <option value="Closed" <?= $postingStatus === 'Closed' ? 'selected' : '' ?>>Closed</option>
                    <option value="Expired" <?= $postingStatus === 'Expired' ? 'selected' : '' ?>>Expired</option>
                    <option value="Pending" <?= $postingStatus === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <?php if (!$isEmployer): ?>
                        <option value="Training Started" <?= $postingStatus === 'Training Started' ? 'selected' : '' ?>>Training Started</option>
                        <option value="Training Completed" <?= $postingStatus === 'Training Completed' ? 'selected' : '' ?>>Training Completed</option>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label for="provider-application-status" class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Application status</label>
                <select name="application_status" id="provider-application-status" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm dark:border-slate-600 dark:bg-slate-700" onchange="this.form.submit()">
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

    <div id="reportsLoading" class="report-surface mb-8 flex flex-col items-center justify-center gap-4 rounded-2xl border border-slate-200 bg-white py-16 shadow-sm dark:border-slate-700 dark:bg-slate-800" role="status" aria-live="polite">
        <div class="h-11 w-11 animate-spin rounded-full border-4 border-blue-100 border-t-blue-900 dark:border-slate-700 dark:border-t-blue-400"></div>
        <div class="text-center">
            <p class="font-bold text-slate-800 dark:text-white">Preparing your reports</p>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Loading the latest available application data…</p>
        </div>
    </div>

    <div id="reportsContent" class="hidden">

        <div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6" id="summaryCards"></div>

        <div class="mb-8 grid grid-cols-1 gap-5 lg:grid-cols-3">

            <div class="report-surface flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-6">
                <div class="mb-4">
                    <h3 class="font-extrabold text-slate-900 dark:text-white">Application Status</h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Breakdown of all received applications</p>
                </div>
                <div class="flex flex-1 items-center justify-center" id="chartStatusDonut" style="min-height:220px;"></div>
            </div>

            <div class="report-surface flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800 lg:col-span-2 sm:p-6">
                <div class="mb-4">
                    <h3 class="font-extrabold text-slate-900 dark:text-white">Applications Over Time</h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Monthly applications received (last 6 months)</p>
                </div>
                <div class="flex-1" id="chartMonthly" style="min-height:220px;"></div>
            </div>
        </div>

        <div class="mb-8 grid grid-cols-1 gap-5 lg:grid-cols-5">

            <div class="report-surface flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800 lg:col-span-2 sm:p-6">
                <div class="mb-4">
                    <h3 class="font-extrabold text-slate-900 dark:text-white">Top Applicant Skills</h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Most common skills among your applicants</p>
                </div>
                <div class="flex-1" id="chartSkills" style="min-height:220px;"></div>
            </div>

            <div class="report-surface flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800 lg:col-span-3">
                <div class="border-b border-slate-200 p-5 dark:border-slate-700 sm:p-6">
                    <h3 class="font-extrabold text-slate-900 dark:text-white">
                        Applications per <?= $isEmployer ? 'Job Opportunity' : 'Training Program' ?>
                    </h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Breakdown of applications for each of your postings</p>
                </div>
                <div class="flex items-center gap-1.5 border-b border-slate-100 bg-slate-50 px-5 py-2 text-xs text-slate-500 dark:border-slate-700 dark:bg-slate-700/30 dark:text-slate-400 md:hidden">
                    <span class="material-symbols-outlined text-sm">swipe</span> Swipe horizontally to view all metrics
                </div>
                <div class="touch-scroll flex-1 overflow-x-auto">
                    <table class="table-sticky-first w-full text-left">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-700/50">
                                <th class="px-5 py-3 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    <?= $isEmployer ? 'Job Title' : 'Program Name' ?>
                                </th>
                                <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total</th>
                                <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Accepted</th>
                                <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400"><?= htmlspecialchars($providerStatusOne) ?></th>
                                <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400"><?= htmlspecialchars($providerStatusTwo) ?></th>
                                <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pending</th>
                                <th class="px-4 py-3 text-center text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                            </tr>
                        </thead>
                        <tbody id="perPostingBody" class="divide-y divide-slate-200 dark:divide-slate-700"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="report-surface mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <div class="flex items-center justify-between gap-4 border-b border-slate-200 p-5 dark:border-slate-700 sm:p-6">
                <div>
                    <h3 class="font-extrabold text-slate-900 dark:text-white">Recent Applications</h3>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Latest 10 applications across your <?= htmlspecialchars($providerPostingLabel) ?></p>
                </div>
                <a href="opportunity-applications.php"
                    class="inline-flex shrink-0 items-center gap-1 text-sm font-bold text-blue-900 hover:text-blue-700 dark:text-blue-300 dark:hover:text-blue-200">
                    View All <span class="material-symbols-outlined text-sm">arrow_forward</span>
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="responsive-table w-full text-left">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-700/50">
                            <th class="px-6 py-3 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Applicant</th>
                            <th class="px-6 py-3 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400"><?= $isEmployer ? 'Job Opportunity' : 'Program' ?></th>
                            <th class="px-6 py-3 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Skill</th>
                            <th class="px-6 py-3 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                            <th class="px-6 py-3 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Date Applied</th>
                        </tr>
                    </thead>
                    <tbody id="recentAppsBody" class="divide-y divide-slate-200 dark:divide-slate-700"></tbody>
                </table>
            </div>
        </div>

        <section class="rounded-3xl bg-gradient-to-br from-blue-950 via-blue-900 to-indigo-950 p-5 text-white shadow-lg shadow-blue-950/10 sm:p-8">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-white/10 bg-white/10">
                    <span class="material-symbols-outlined text-2xl">table_view</span>
                </div>
                <div>
                    <p class="mb-1 text-xs font-bold uppercase tracking-[0.14em] text-blue-200">Take your data with you</p>
                    <h3 class="text-xl font-extrabold sm:text-2xl">Download spreadsheets</h3>
                    <p class="mt-2 max-w-2xl text-sm leading-relaxed text-blue-100">
                        Export your data as CSV files that open in Microsoft Excel, Google Sheets, or any spreadsheet app.
                        Choose a posting summary or a full applicant list.
                    </p>
                </div>
            </div>

            <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article class="group rounded-2xl border border-white/15 bg-white/10 p-5 backdrop-blur-sm transition-colors hover:bg-white/[0.14]">
                    <div class="mb-4 flex items-start gap-3">
                        <div class="rounded-xl bg-white/10 p-2 text-blue-100">
                            <span class="material-symbols-outlined">summarize</span>
                        </div>
                        <div>
                            <h4 class="font-bold text-white"><?= $isEmployer ? 'Job Opportunities' : 'Programs' ?> Summary</h4>
                            <p class="mt-1 text-xs leading-relaxed text-blue-100">
                                One row per <?= $isEmployer ? 'job opportunity' : 'training program' ?> — total applications,
                                accepted, rejected, pending, and acceptance rate.
                            </p>
                        </div>
                    </div>
                    <ul class="mb-5 space-y-1.5 pl-1 text-xs text-blue-50">
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Posting title, type &amp; status</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Total slots &amp; deadline</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Application counts &amp; acceptance rate</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Grand totals row at the bottom</li>
                    </ul>
                    <a id="downloadSummaryCsv" href="<?= htmlspecialchars($summaryExportUrl, ENT_QUOTES, 'UTF-8') ?>"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-extrabold text-blue-950 hover:bg-blue-50">
                        <span class="material-symbols-outlined text-base">download</span>
                        Download Summary CSV
                    </a>
                </article>

                <article class="group rounded-2xl border border-white/15 bg-white/10 p-5 backdrop-blur-sm transition-colors hover:bg-white/[0.14]">
                    <div class="mb-4 flex items-start gap-3">
                        <div class="rounded-xl bg-white/10 p-2 text-blue-100">
                            <span class="material-symbols-outlined">group</span>
                        </div>
                        <div>
                            <h4 class="font-bold text-white">Full <?= $isEmployer ? 'Job Applicant' : 'Program Applicant' ?> List</h4>
                            <p class="mt-1 text-xs leading-relaxed text-blue-100">
                                One row per applicant across <em>all</em> your postings — complete profile
                                and application details.
                            </p>
                        </div>
                    </div>
                    <ul class="mb-5 space-y-1.5 pl-1 text-xs text-blue-50">
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Full name, age, sex, barangay</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Education level &amp; primary skill</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Email &amp; phone number</li>
                        <li class="flex items-center gap-2"><span class="material-symbols-outlined text-sm text-emerald-300">check</span> Application status, <?php if ($isEmployer): ?>match score &amp; <?php endif; ?>date applied</li>
                    </ul>
                    <a id="downloadApplicantsCsv" href="<?= htmlspecialchars($applicantExportUrl, ENT_QUOTES, 'UTF-8') ?>"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/25 bg-white/10 px-4 py-3 text-sm font-extrabold text-white hover:bg-white/20">
                        <span class="material-symbols-outlined text-base">download</span>
                        Download <?= $isEmployer ? 'Job Applicant' : 'Program Applicant' ?> List CSV
                    </a>
                </article>
            </div>

            <p class="mt-5 text-center text-xs text-blue-100">
                <span class="material-symbols-outlined align-middle text-sm">info</span>
                CSV files can be opened directly in Microsoft Excel or Google Sheets. Data is always filtered to your own postings.
            </p>
        </section>

    </div>

    <div id="reportsError" class="report-surface hidden rounded-2xl border border-red-200 bg-white py-16 text-center shadow-sm dark:border-red-900/60 dark:bg-slate-800">
        <span class="material-symbols-outlined mb-3 block text-5xl text-red-300">error</span>
        <p class="font-medium text-slate-600 dark:text-slate-300">Failed to load report data. Please refresh the page.</p>
    </div>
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
            const styles = {
                'Open': 'bg-green-100 text-green-700',
                'Closed': 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-400',
                'Expired': 'bg-red-100 text-red-700',
                'Pending': 'bg-amber-100 text-amber-700',
                'Training Started': 'bg-orange-100 text-orange-700',
                'Training Completed': 'bg-blue-100 text-blue-700'
            };
            const label = String(status || 'Unknown');
            return `<span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold ${styles[label] || 'bg-slate-100 text-slate-600'}">${label}</span>`;
        }

        function renderSummaryCards(s) {
            const availableCount = s.total_available ?? s.total_open ?? 0;
            const unavailableCount = s.total_not_available ?? s.total_closed ?? Math.max(0, s.total_posted - availableCount);
            const cards = [{
                    label: postingLabel,
                    value: s.total_posted,
                    sub: `${availableCount} available · ${unavailableCount} not available`,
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
            <article class="report-surface flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition-shadow hover:shadow-md dark:border-slate-700 dark:bg-slate-800 sm:gap-4 sm:p-5">
                <div class="shrink-0 rounded-xl p-2.5 ${c.color}">
                    <span class="material-symbols-outlined text-2xl">${c.icon}</span>
                </div>
                <div class="min-w-0">
                    <p class="mb-1 text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">${c.label}</p>
                    <h3 class="text-3xl font-black leading-none ${c.valcls}">${c.value}</h3>
                    <p class="mt-2 text-xs leading-snug text-slate-500 dark:text-slate-400">${c.sub}</p>
                </div>
            </article>`).join('');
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
                <td class="px-4 py-3 text-center">${postingStatusBadge(p.display_status)}</td>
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
    main .provider-reports-page .report-surface.bg-white.rounded-2xl {
        border-radius: 1rem !important;
        box-shadow: var(--shadow-card);
    }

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