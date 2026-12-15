<?php
$pageTitle = 'Reports';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'Reports']];
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Reference.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}
requireRole(['lydo', 'sk_chairman']);

$dateMode = $_GET['date_mode'] ?? ($_POST['date_mode'] ?? 'all_time');
$dateMode = $dateMode === 'date_range' ? 'date_range' : 'all_time';
$startDate = trim((string) ($_GET['start_date'] ?? ($_POST['start_date'] ?? '')));
$endDate = trim((string) ($_GET['end_date'] ?? ($_POST['end_date'] ?? '')));
if ($dateMode === 'all_time') {
    $startDate = '';
    $endDate = '';
}
$dateError = '';
if ($dateMode === 'date_range') {
    $startDateObject = $startDate !== '' ? DateTime::createFromFormat('!Y-m-d', $startDate) : false;
    $endDateObject = $endDate !== '' ? DateTime::createFromFormat('!Y-m-d', $endDate) : false;
    $startDateValid = $startDate === '' || ($startDateObject && $startDateObject->format('Y-m-d') === $startDate);
    $endDateValid = $endDate === '' || ($endDateObject && $endDateObject->format('Y-m-d') === $endDate);

    if (!$startDateValid || !$endDateValid) {
        $dateError = 'Please enter valid dates using the date fields.';
        $startDate = '';
        $endDate = '';
    } elseif ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
        $dateError = 'The start date cannot be later than the end date.';
    }
}
$filterBarangay = $_GET['barangay'] ?? ($_POST['barangay'] ?? 'All Barangays');
$filterGender = $_GET['gender'] ?? ($_POST['gender'] ?? 'All Genders');
$filterProfileType = $_GET['profile_type'] ?? ($_POST['profile_type'] ?? 'All Types');
$filterEducation = $_GET['education'] ?? ($_POST['education'] ?? 'Any Level');
$filterStatus = $_GET['status'] ?? ($_POST['status'] ?? 'All Status');
$filterVerification = $_GET['verification_status'] ?? ($_POST['verification_status'] ?? 'All Verification');
$filterYouthClassification = $_GET['youth_classification'] ?? ($_POST['youth_classification'] ?? 'All Classifications');
$filterWorkStatus = $_GET['work_status'] ?? ($_POST['work_status'] ?? 'All Work Status');
$filterYouthAgeGroup = $_GET['youth_age_group'] ?? ($_POST['youth_age_group'] ?? 'All Age Groups');
if (($_SESSION['role'] ?? '') === 'sk_chairman') {
    $filterBarangay = $_SESSION['barangay'] ?? '';
}

$profilingFilters = [
    'date_mode' => $dateMode,
    'start_date' => $startDate,
    'end_date' => $endDate,
    'barangay' => $filterBarangay,
    'gender' => $filterGender,
    'profile_type' => $filterProfileType,
    'education' => $filterEducation,
    'status' => $filterStatus,
    'verification_status' => $filterVerification,
    'youth_classification' => $filterYouthClassification,
    'work_status' => $filterWorkStatus,
    'youth_age_group' => $filterYouthAgeGroup,
];

$report = new Report($database);
$stats = [
    "total_youth" => "...",
    "total_job_opportunities" => "...",
    "total_training_opportunities" => "...",
    "total_applied" => "...",
    "accepted_matches" => "...",
    "hired_matches" => "...",
    "rejected_matches" => "...",
    "fired_matches" => "..."
];
$message = $dateError;
$messageType = $dateError !== '' ? 'error' : '';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['export_panaon_profiling'])) {
    $result = $report->exportPanaonYouthProfiling($profilingFilters);
    if (!empty($result['success']) && !empty($result['filepath']) && is_file($result['filepath'])) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
        header('Content-Length: ' . filesize($result['filepath']));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');
        readfile($result['filepath']);
        unlink($result['filepath']);
        exit;
    }
    $message = $result['message'] ?? 'Unable to generate the Panaon Youth Profiling report.';
    $messageType = 'error';
}

$reference = new Reference($database);
$barangays = $reference->getByCategory('barangay');
$eduLevels = $reference->getByCategory('education_level');
$profilingCount = 0;

// Handle CSV report generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['export_panaon_profiling'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Duplicate or invalid form submission detected.';
        $messageType = 'error';
    } else {
        if (isset($_POST['generate_report'])) {
            $reportType = $_POST['report_type'];
            $data = [];
            $filename = 'Report';

            switch ($reportType) {
                case 'profiles':
                    $data = $report->generateOSYReport($profilingFilters);
                    $filename = 'KK_Profile_Report';
                    break;
                case 'opportunities':
                    $data = $report->generateOpportunityReport($profilingFilters);
                    $filename = 'Opportunity_Report';
                    break;
                case 'matching':
                    $data = $report->generateMatchingReport($profilingFilters);
                    $filename = 'Matching_Report';
                    break;
                case 'monthly':
                    $data = $report->generateMonthlyRegistrationsReport($profilingFilters);
                    $filename = 'Monthly_Activity_Report';
                    break;
            }

            if (!empty($data)) {
                $result = $report->exportToCSV($filename, $data);
                if ($result['success']) {
                    // Send CSV for download
                    $filepath = $result['filepath'];

                    // Clear output buffer before sending headers
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }

                    // Set proper headers for CSV download
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
                    header('Content-Length: ' . filesize($filepath));
                    header('Cache-Control: no-cache, no-store, must-revalidate');
                    header('Pragma: no-cache');
                    header('Expires: 0');
                    header('X-Content-Type-Options: nosniff');

                    // Output file content
                    readfile($filepath);

                    // Clean up
                    unlink($filepath);
                    exit;
                }
                $message = $result['message'] ?? 'Unable to generate the CSV report.';
                $messageType = 'error';
            } else {
                $message = 'No data available for this report type.';
                $messageType = 'error';
            }
        }
    }
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<!-- Page Header -->
<div class="mb-10">
    <h2 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight mb-2">Reports & Analytics</h2>
    <p class="text-slate-600 dark:text-slate-400">Generate and view reports on youth profiles, opportunities, and matches.</p>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl">
        <p class="<?php echo $messageType === 'success' ? 'text-green-800' : 'text-red-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'success' ? 'check_circle' : 'error'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<!-- Date Filter Card -->
<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-6 mb-8">
    <form method="GET" action="reports.php" id="report-filter-form" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Date Scope</label>
                <select name="date_mode" id="date-mode" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="all_time" <?php echo $dateMode === 'all_time' ? 'selected' : ''; ?>>All time</option>
                    <option value="date_range" <?php echo $dateMode === 'date_range' ? 'selected' : ''; ?>>Specific date range</option>
                </select>
            </div>
            <div id="start-date-field">
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Start Date</label>
                <input type="date" name="start_date" id="filter-start-date" value="<?php echo htmlspecialchars($startDate); ?>" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()" />
            </div>
            <div id="end-date-field">
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">End Date</label>
                <input type="date" name="end_date" id="filter-end-date" value="<?php echo htmlspecialchars($endDate); ?>" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()" />
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Barangay</label>
                <select name="barangay" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Barangays" <?php echo $filterBarangay === 'All Barangays' ? 'selected' : ''; ?>>All Barangays</option>
                    <?php foreach ($barangays as $b): ?>
                        <option value="<?php echo htmlspecialchars($b); ?>" <?php echo $filterBarangay === $b ? 'selected' : ''; ?>><?php echo htmlspecialchars($b); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Sex</label>
                <select name="gender" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Genders" <?php echo $filterGender === 'All Genders' ? 'selected' : ''; ?>>All Sex</option>
                    <?php foreach (Location::genders() as $gOpt): ?>
                        <option value="<?php echo htmlspecialchars($gOpt); ?>" <?php echo $filterGender === $gOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($gOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Classification</label>
                <select name="profile_type" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Types" <?php echo $filterProfileType === 'All Types' ? 'selected' : ''; ?>>All Types</option>
                    <option value="OSY" <?php echo $filterProfileType === 'OSY' ? 'selected' : ''; ?>>OSY</option>
                    <option value="Regular" <?php echo $filterProfileType === 'Regular' ? 'selected' : ''; ?>>Regular</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Educational Attainment</label>
                <select name="education" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="Any Level" <?php echo $filterEducation === 'Any Level' ? 'selected' : ''; ?>>Any Level</option>
                    <?php foreach ($eduLevels as $e): ?>
                        <option value="<?php echo htmlspecialchars($e); ?>" <?php echo $filterEducation === $e ? 'selected' : ''; ?>><?php echo htmlspecialchars($e); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Status</label>
                <select name="status" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Status" <?php echo $filterStatus === 'All Status' ? 'selected' : ''; ?>>All Status</option>
                    <option value="Pending" <?php echo $filterStatus === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Active" <?php echo $filterStatus === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Employed" <?php echo $filterStatus === 'Employed' ? 'selected' : ''; ?>>Employed</option>
                    <option value="In Training" <?php echo $filterStatus === 'In Training' ? 'selected' : ''; ?>>In Training</option>
                    <option value="Deactivated" <?php echo in_array($filterStatus, ['Deactivated', 'Inactive'], true) ? 'selected' : ''; ?>>Deactivated</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Verification</label>
                <select name="verification_status" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Verification" <?php echo $filterVerification === 'All Verification' ? 'selected' : ''; ?>>All Verification</option>
                    <option value="Verified" <?php echo $filterVerification === 'Verified' ? 'selected' : ''; ?>>Verified</option>
                    <option value="Pending" <?php echo $filterVerification === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Action Required" <?php echo $filterVerification === 'Action Required' ? 'selected' : ''; ?>>Action Required</option>
                    <option value="Drafting" <?php echo $filterVerification === 'Drafting' ? 'selected' : ''; ?>>Drafting</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">KK Youth Classification</label>
                <select name="youth_classification" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Classifications" <?php echo $filterYouthClassification === 'All Classifications' ? 'selected' : ''; ?>>All Classifications</option>
                    <?php foreach (Location::youthClassifications() as $ycOpt): ?>
                        <option value="<?php echo htmlspecialchars($ycOpt); ?>" <?php echo $filterYouthClassification === $ycOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($ycOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Work Status</label>
                <select name="work_status" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Work Status" <?php echo $filterWorkStatus === 'All Work Status' ? 'selected' : ''; ?>>All Work Status</option>
                    <?php foreach (Location::workStatuses() as $wsOpt): ?>
                        <option value="<?php echo htmlspecialchars($wsOpt); ?>" <?php echo $filterWorkStatus === $wsOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($wsOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Youth Age Group</label>
                <select name="youth_age_group" class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-700 border border-slate-200 dark:border-slate-600 rounded-lg text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900" onchange="this.form.submit()">
                    <option value="All Age Groups" <?php echo $filterYouthAgeGroup === 'All Age Groups' ? 'selected' : ''; ?>>All Age Groups</option>
                    <option value="Child Youth (15-17 yrs old)" <?php echo $filterYouthAgeGroup === 'Child Youth (15-17 yrs old)' ? 'selected' : ''; ?>>Child Youth (15-17 yrs old)</option>
                    <option value="Core Youth (18-24 yrs old)" <?php echo $filterYouthAgeGroup === 'Core Youth (18-24 yrs old)' ? 'selected' : ''; ?>>Core Youth (18-24 yrs old)</option>
                    <option value="Young Adult (25-30 yrs old)" <?php echo $filterYouthAgeGroup === 'Young Adult (25-30 yrs old)' ? 'selected' : ''; ?>>Young Adult (25-30 yrs old)</option>
                </select>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (!empty($startDate) || !empty($endDate) || $filterBarangay !== 'All Barangays' || $filterGender !== 'All Genders' || $filterProfileType !== 'All Types' || $filterEducation !== 'Any Level' || $filterStatus !== 'All Status' || $filterVerification !== 'All Verification' || $filterYouthClassification !== 'All Classifications' || $filterWorkStatus !== 'All Work Status' || $filterYouthAgeGroup !== 'All Age Groups'): ?>
                <a href="reports.php" class="px-4 py-2 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-lg text-sm font-semibold hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors">
                    Clear
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8 mb-8">
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-lg bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center text-amber-800 dark:text-amber-300">
                <span class="material-symbols-outlined">table_view</span>
            </div>
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">Panaon Youth Profiling</h3>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">Download the official municipal spreadsheet template filled with youth profiles matching the filters above.</p>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-2"><span id="profilingCountSpan">...</span> profile<span id="profilingCountPlural">s</span> will be included.</p>
            </div>
        </div>
        <form method="GET" action="reports.php" class="w-full lg:w-auto">
            <input type="hidden" name="export_panaon_profiling" value="1">
            <input type="hidden" name="date_mode" value="<?php echo htmlspecialchars($dateMode); ?>">
            <input type="hidden" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
            <input type="hidden" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">
            <input type="hidden" name="barangay" value="<?php echo htmlspecialchars($filterBarangay); ?>">
            <input type="hidden" name="gender" value="<?php echo htmlspecialchars($filterGender); ?>">
            <input type="hidden" name="profile_type" value="<?php echo htmlspecialchars($filterProfileType); ?>">
            <input type="hidden" name="education" value="<?php echo htmlspecialchars($filterEducation); ?>">
            <input type="hidden" name="status" value="<?php echo htmlspecialchars($filterStatus); ?>">
            <input type="hidden" name="verification_status" value="<?php echo htmlspecialchars($filterVerification); ?>">
            <input type="hidden" name="youth_classification" value="<?php echo htmlspecialchars($filterYouthClassification); ?>">
            <input type="hidden" name="work_status" value="<?php echo htmlspecialchars($filterWorkStatus); ?>">
            <input type="hidden" name="youth_age_group" value="<?php echo htmlspecialchars($filterYouthAgeGroup); ?>">
            <button type="submit" class="w-full lg:w-auto py-3 px-6 bg-amber-700 text-white rounded-lg font-semibold hover:bg-amber-600 transition-colors flex items-center justify-center gap-2">
                <span class="material-symbols-outlined">download</span>
                Download Excel Report
            </button>
        </form>
    </div>
</div>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
        <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Total Youth</p>
        <h3 class="text-4xl font-black text-slate-900 dark:text-white"><span id="stat_total_youth">...</span></h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-2">Registered youth profiles</p>
    </div>

    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
        <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Available Job Opportunities</p>
        <h3 class="text-4xl font-black text-blue-900 dark:text-blue-400"><span id="stat_total_job_opportunities">...</span></h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-2">Open now within the selected date scope</p>
    </div>

    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
        <p class="text-sm font-semibold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-2">Available Training Programs</p>
        <h3 class="text-4xl font-black text-indigo-600 dark:text-indigo-400"><span id="stat_total_training_opportunities">...</span></h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-2">Open now within the selected date scope</p>
    </div>
</div>

<!-- Charts Grid -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-10">
    <!-- Chart 1: Profiles by Type -->
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex flex-col justify-between">
        <div>
            <h3 class="font-bold text-slate-900 dark:text-white mb-2">Youth Profiles by Type</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-6">Distribution of youth profile registrations</p>
        </div>
        <div class="relative h-[250px] w-full flex items-center justify-center" id="chart-profile-types"></div>
    </div>

    <!-- Chart 2: Application Outcomes -->
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex flex-col justify-between">
        <div>
            <h3 class="font-bold text-slate-900 dark:text-white mb-2">Youth Application Outcomes</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-6">Submitted applications only, excluding match recommendations</p>
        </div>
        <div class="relative h-[250px] w-full flex items-center justify-center" id="chart-application-outcomes"></div>
    </div>

    <!-- Chart 3: Employment Status -->
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex flex-col justify-between">
        <div>
            <h3 class="font-bold text-slate-900 dark:text-white mb-2">Employment / Engagement Status</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-6">Employed, unemployed, students, and other engagement statuses</p>
        </div>
        <div class="relative h-[250px] w-full flex items-center justify-center" id="chart-employment-status"></div>
    </div>

    <!-- Chart 3: Monthly Registrations -->
    <div class="bg-white dark:bg-slate-800 p-6 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 flex flex-col justify-between">
        <div>
            <h3 class="font-bold text-slate-900 dark:text-white mb-2">Registrations Over Time</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-6">Monthly trend of profile registrations</p>
        </div>
        <div class="relative h-[250px] w-full flex items-center justify-center" id="chart-monthly-registrations"></div>
    </div>
</div>

<!-- Report Options -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-10">
    <!-- OSY Report -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-12 h-12 rounded-lg bg-blue-100 dark:bg-blue-900/30 flex items-center justify-center text-blue-900 dark:text-blue-400">
                <span class="material-symbols-outlined">groups</span>
            </div>
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">KK Profile Report</h3>
                <p class="text-sm text-slate-600 dark:text-slate-400">Comprehensive youth member data and statistics</p>
            </div>
        </div>
        <form method="POST">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <?php foreach ($profilingFilters as $filterName => $filterValue): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($filterName); ?>" value="<?php echo htmlspecialchars($filterValue); ?>">
            <?php endforeach; ?>
            <input type="hidden" name="report_type" value="profiles">
            <button type="submit" name="generate_report" value="1" class="w-full py-3 px-4 bg-blue-900 text-white rounded-lg font-semibold hover:bg-blue-800 transition-colors flex items-center justify-center gap-2">
                <span class="material-symbols-outlined">download</span>
                Download CSV Report
            </button>
        </form>
    </div>

    <!-- Opportunity Report -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-12 h-12 rounded-lg bg-green-100 dark:bg-green-900/30 flex items-center justify-center text-green-700 dark:text-green-400">
                <span class="material-symbols-outlined">work</span>
            </div>
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">Opportunity Report</h3>
                <p class="text-sm text-slate-600 dark:text-slate-400">Job and training opportunity analysis</p>
            </div>
        </div>
        <form method="POST">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <?php foreach ($profilingFilters as $filterName => $filterValue): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($filterName); ?>" value="<?php echo htmlspecialchars($filterValue); ?>">
            <?php endforeach; ?>
            <input type="hidden" name="report_type" value="opportunities">
            <button type="submit" name="generate_report" value="1" class="w-full py-3 px-4 bg-green-700 text-white rounded-lg font-semibold hover:bg-green-600 transition-colors flex items-center justify-center gap-2">
                <span class="material-symbols-outlined">download</span>
                Download CSV Report
            </button>
        </form>
    </div>

    <!-- Matching Report -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-12 h-12 rounded-lg bg-purple-100 dark:bg-purple-900/30 flex items-center justify-center text-purple-700 dark:text-purple-400">
                <span class="material-symbols-outlined">handshake</span>
            </div>
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">Matching Report</h3>
                <p class="text-sm text-slate-600 dark:text-slate-400">Skills matching and placement data</p>
            </div>
        </div>
        <form method="POST">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <?php foreach ($profilingFilters as $filterName => $filterValue): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($filterName); ?>" value="<?php echo htmlspecialchars($filterValue); ?>">
            <?php endforeach; ?>
            <input type="hidden" name="report_type" value="matching">
            <button type="submit" name="generate_report" value="1" class="w-full py-3 px-4 bg-purple-700 text-white rounded-lg font-semibold hover:bg-purple-600 transition-colors flex items-center justify-center gap-2">
                <span class="material-symbols-outlined">download</span>
                Download CSV Report
            </button>
        </form>
    </div>

    <!-- Monthly Activity Report -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-12 h-12 rounded-lg bg-orange-100 dark:bg-orange-900/30 flex items-center justify-center text-orange-700 dark:text-orange-400">
                <span class="material-symbols-outlined">calendar_month</span>
            </div>
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">Monthly Activity</h3>
                <p class="text-sm text-slate-600 dark:text-slate-400">Monthly trends and activities</p>
            </div>
        </div>
        <form method="POST">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <?php foreach ($profilingFilters as $filterName => $filterValue): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($filterName); ?>" value="<?php echo htmlspecialchars($filterValue); ?>">
            <?php endforeach; ?>
            <input type="hidden" name="report_type" value="monthly">
            <button type="submit" name="generate_report" value="1" class="w-full py-3 px-4 bg-orange-700 text-white rounded-lg font-semibold hover:bg-orange-600 transition-colors flex items-center justify-center gap-2">
                <span class="material-symbols-outlined">download</span>
                Download CSV Report
            </button>
        </form>
    </div>
</div>

<script>
    (function() {
        const filterForm = document.getElementById('report-filter-form');

        const dateMode = document.getElementById('date-mode');
        const dateFields = [
            document.getElementById('start-date-field'),
            document.getElementById('end-date-field')
        ];
        const dateInputs = [
            document.getElementById('filter-start-date'),
            document.getElementById('filter-end-date')
        ];

        function updateDateFields() {
            const useDateRange = dateMode?.value === 'date_range';
            dateFields.forEach(field => field?.classList.toggle('opacity-50', !useDateRange));
            dateInputs.forEach(input => {
                if (input) input.disabled = !useDateRange;
            });
        }

        dateMode?.addEventListener('change', updateDateFields);
        updateDateFields();

        const startDate = document.getElementById('filter-start-date')?.value || '';
        const endDate = document.getElementById('filter-end-date')?.value || '';
        const params = new URLSearchParams();
        if (startDate) params.append('start_date', startDate);
        if (endDate) params.append('end_date', endDate);
        const filterNames = ['barangay', 'gender', 'profile_type', 'education', 'status', 'verification_status', 'youth_classification', 'work_status', 'youth_age_group'];
        filterNames.forEach(name => {
            const input = document.querySelector(`[name="${name}"]`);
            if (input?.value) params.append(name, input.value);
        });

        const pageSignal = window.__spaPageSignal || null;
        const statsRequest = new XMLHttpRequest();
        statsRequest.open('GET', `../api/report_stats.php?${params.toString()}`, true);
        statsRequest.setRequestHeader('Accept', 'application/json');
        statsRequest.timeout = 20000;
        if (pageSignal) {
            if (pageSignal.aborted) {
                return;
            }
            pageSignal.addEventListener('abort', () => {
                if (statsRequest.readyState !== XMLHttpRequest.DONE) {
                    statsRequest.abort();
                }
            }, { once: true });
        }

        function showReportLoadError(message) {
            if (pageSignal && pageSignal.aborted) return;
            ['stat_total_youth', 'stat_total_job_opportunities', 'stat_total_training_opportunities']
                .forEach(id => {
                    const element = document.getElementById(id);
                    if (element) element.textContent = 'N/A';
                });

            const profilingCount = document.getElementById('profilingCountSpan');
            if (profilingCount) profilingCount.textContent = 'N/A';

            [
                'chart-profile-types',
                'chart-application-outcomes',
                'chart-employment-status',
                'chart-monthly-registrations'
            ].forEach(id => {
                const element = document.getElementById(id);
                if (element) element.innerHTML = `<p class="text-sm text-slate-500 dark:text-slate-400 text-center px-4">${message}</p>`;
            });
        }

        statsRequest.onload = function() {
            if (pageSignal && pageSignal.aborted) return;
            if (statsRequest.status < 200 || statsRequest.status >= 300) {
                console.error(`Report statistics request failed: HTTP ${statsRequest.status}`);
                showReportLoadError('Report statistics could not be loaded.');
                return;
            }

            try {
                const data = JSON.parse(statsRequest.responseText);
                if (!data.success) {
                    console.error(data.message);
                    showReportLoadError(data.message || 'Report statistics could not be loaded.');
                    return;
                }
                if (data.stats) {
                    document.getElementById('stat_total_youth').textContent = data.stats.total_youth;
                    document.getElementById('stat_total_job_opportunities').textContent = data.stats.total_job_opportunities;
                    document.getElementById('stat_total_training_opportunities').textContent = data.stats.total_training_opportunities;
                }
                if (data.profilingCount !== undefined) {
                    document.getElementById('profilingCountSpan').textContent = data.profilingCount;
                    document.getElementById('profilingCountPlural').textContent = data.profilingCount === 1 ? '' : 's';
                }
                const loadCharts = window.ensureApexCharts ? window.ensureApexCharts() : Promise.resolve();
                loadCharts.then(() => {
                    if (pageSignal && pageSignal.aborted) return;
                    renderCharts(data);
                }).catch(err => {
                    if (pageSignal && pageSignal.aborted) return;
                    console.warn('ApexCharts load failed:', err);
                    ['chart-profile-types', 'chart-application-outcomes', 'chart-employment-status', 'chart-monthly-registrations']
                        .forEach(id => {
                            const element = document.getElementById(id);
                            if (element) element.innerHTML = '<p class="text-sm text-slate-500 dark:text-slate-400 text-center px-4">Charts could not be loaded.</p>';
                        });
                });
            } catch (error) {
                console.error('Unable to read report statistics response.', error);
                showReportLoadError('The report response was invalid.');
            }
        };
        statsRequest.onerror = function() {
            console.error('Report statistics request failed.');
            showReportLoadError('Report statistics could not be loaded.');
        };
        statsRequest.ontimeout = function() {
            console.error('Report statistics request timed out.');
            showReportLoadError('Loading report statistics took too long.');
        };
        statsRequest.onabort = function() {
            if (pageSignal && pageSignal.aborted) return;
            showReportLoadError('Report statistics loading was interrupted.');
        };
        statsRequest.send();

        let charts = {};

        function renderCharts(data) {
            // Destroy existing if any
            Object.keys(charts).forEach(key => {
                if (charts[key]) charts[key].destroy();
            });

            if (data.stats) {
                document.getElementById('stat_total_youth').textContent = data.stats.total_youth;
                document.getElementById('stat_total_job_opportunities').textContent = data.stats.total_job_opportunities;
                document.getElementById('stat_total_training_opportunities').textContent = data.stats.total_training_opportunities;
            }
            if (data.profilingCount !== undefined) {
                document.getElementById('profilingCountSpan').textContent = data.profilingCount;
                document.getElementById('profilingCountPlural').textContent = data.profilingCount === 1 ? '' : 's';
            }

            const isDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const textColor = isDark ? '#94a3b8' : '#64748b';

            // 1. Profile Types Chart
            const typeLabels = data.profile_types.map(item => item.type);
            const typeCounts = data.profile_types.map(item => item.count);
            const elTypes = document.getElementById('chart-profile-types');
            if (elTypes) {
                charts.profileTypes = new ApexCharts(elTypes, {
                    series: [{
                        name: 'Profiles',
                        data: typeCounts
                    }],
                    chart: {
                        type: 'bar',
                        height: 250,
                        toolbar: {
                            show: false
                        },
                        fontFamily: 'Inter, sans-serif'
                    },
                    colors: ['#1d4ed8'],
                    plotOptions: {
                        bar: {
                            borderRadius: 4,
                            horizontal: false,
                            columnWidth: '45%'
                        }
                    },
                    dataLabels: {
                        enabled: false
                    },
                    xaxis: {
                        categories: typeLabels,
                        labels: {
                            style: {
                                colors: textColor
                            }
                        }
                    },
                    yaxis: {
                        labels: {
                            style: {
                                colors: textColor
                            }
                        }
                    },
                    grid: {
                        borderColor: isDark ? '#334155' : '#e2e8f0',
                        strokeDashArray: 4
                    },
                    theme: {
                        mode: isDark ? 'dark' : 'light'
                    }
                });
                charts.profileTypes.render();
            }

            // 2. Application Outcomes Chart
            if (data.stats) {
                const elApplications = document.getElementById('chart-application-outcomes');
                if (elApplications) {
                    charts.applicationOutcomes = new ApexCharts(elApplications, {
                        series: [{
                            name: 'Applications',
                            data: [
                                Number(data.stats.total_applied || 0),
                                Number(data.stats.accepted_matches || 0),
                                Number(data.stats.hired_matches || 0),
                                Number(data.stats.rejected_matches || 0),
                                Number(data.stats.fired_matches || 0)
                            ]
                        }],
                        chart: {
                            type: 'bar',
                            height: 250,
                            toolbar: { show: false },
                            fontFamily: 'Inter, sans-serif'
                        },
                        plotOptions: {
                            bar: {
                                borderRadius: 4,
                                columnWidth: '45%',
                                distributed: true
                            }
                        },
                        colors: ['#f59e0b', '#10b981', '#2563eb', '#ef4444', '#e11d48'],
                        dataLabels: { enabled: true },
                        xaxis: {
                            categories: ['Applied', 'Accepted', 'Hired', 'Rejected', 'Fired'],
                            labels: { style: { colors: textColor } }
                        },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true,
                            labels: { style: { colors: textColor } }
                        },
                        legend: { show: false },
                        grid: {
                            borderColor: isDark ? '#334155' : '#e2e8f0',
                            strokeDashArray: 4
                        },
                        theme: { mode: isDark ? 'dark' : 'light' }
                    });
                    charts.applicationOutcomes.render();
                }
            }

            // 3. Employment Status Chart
            const statusLabels = data.employment_status.map(item => item.status);
            const statusCounts = data.employment_status.map(item => item.count);
            const elStatus = document.getElementById('chart-employment-status');
            if (elStatus) {
                charts.employmentStatus = new ApexCharts(elStatus, {
                    series: statusCounts,
                    labels: statusLabels,
                    chart: {
                        type: 'donut',
                        height: 250,
                        fontFamily: 'Inter, sans-serif'
                    },
                    colors: ['#10b981', '#f59e0b', '#3b82f6', '#ef4444', '#8b5cf6'],
                    plotOptions: {
                        pie: {
                            donut: {
                                size: '65%'
                            }
                        }
                    },
                    dataLabels: {
                        enabled: false
                    },
                    legend: {
                        position: 'bottom',
                        fontSize: '12px'
                    },
                    stroke: {
                        show: false
                    },
                    theme: {
                        mode: isDark ? 'dark' : 'light'
                    }
                });
                charts.employmentStatus.render();
            }

            // 3. Monthly Registrations Chart
            const monthlyLabels = data.monthly_registrations.map(item => item.month);
            const monthlyCounts = data.monthly_registrations.map(item => item.count);
            const elMonthly = document.getElementById('chart-monthly-registrations');
            if (elMonthly) {
                charts.monthlyRegs = new ApexCharts(elMonthly, {
                    series: [{
                        name: 'Registrations',
                        data: monthlyCounts
                    }],
                    chart: {
                        type: 'area',
                        height: 250,
                        toolbar: {
                            show: false
                        },
                        fontFamily: 'Inter, sans-serif'
                    },
                    colors: ['#f97316'],
                    fill: {
                        type: 'gradient',
                        gradient: {
                            shadeIntensity: 1,
                            opacityFrom: 0.4,
                            opacityTo: 0.05,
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
                        categories: monthlyLabels,
                        labels: {
                            style: {
                                colors: textColor
                            }
                        }
                    },
                    yaxis: {
                        labels: {
                            style: {
                                colors: textColor
                            }
                        }
                    },
                    grid: {
                        borderColor: isDark ? '#334155' : '#e2e8f0',
                        strokeDashArray: 4
                    },
                    theme: {
                        mode: isDark ? 'dark' : 'light'
                    }
                });
                charts.monthlyRegs.render();
            }
        }
    })();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
