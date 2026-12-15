<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Report.php';
require_once __DIR__ . '/../Classes/Dashboard.php';

class ReportSqlCompatibilityTestDatabase extends Database
{
    public array $queries = [];

    public function __construct()
    {
    }

    public function escape(string $string): string
    {
        return addslashes($string);
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = $query;
        return [];
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = $query;
        return ['count' => 0];
    }
}

$reportStatsSource = file_get_contents(__DIR__ . '/../api/report_stats.php');
if ($reportStatsSource === false) {
    throw new RuntimeException('Unable to read api/report_stats.php');
}

if (preg_match('/GROUP\s+BY\s+status\b/i', $reportStatsSource)) {
    throw new RuntimeException('api/report_stats.php must not GROUP BY the ambiguous status column.');
}

if (strpos($reportStatsSource, 'GROUP BY status_label') === false) {
    throw new RuntimeException('api/report_stats.php should group engagement status via status_label.');
}

$graduateEducationRule = "LOWER(TRIM(COALESCE(education_level, ''))) = 'college graduate'";
if (strpos($reportStatsSource, $graduateEducationRule) === false) {
    throw new RuntimeException('College Graduate report normalization should override student/unemployed labels.');
}

$database = new ReportSqlCompatibilityTestDatabase();
$report = new Report($database);
$report->generateOSYReport(['barangay' => 'Baga', 'profile_type' => 'OSY', 'education' => 'Vocational']);
$report->generateOpportunityReport(['status' => 'Deactivated']);
$dashboard = new Dashboard($database);
$dashboard->getStatusDistribution();
$dashboardQuery = end($database->queries);
if (strpos($dashboardQuery, $graduateEducationRule) === false) {
    throw new RuntimeException('Dashboard status distribution should normalize College Graduate statuses.');
}
if (strpos($dashboardQuery, "ELSE 'Unemployed'") === false) {
    throw new RuntimeException('Non-employed College Graduates should be reported as Unemployed.');
}

$database->queries = [];
$report->generateMatchingStats();
$opportunityCountQueries = array_values(array_filter(
    $database->queries,
    static fn(string $query): bool => strpos($query, 'FROM opportunities o') !== false
));
if (count($opportunityCountQueries) !== 2) {
    throw new RuntimeException('Matching report statistics should calculate job and training availability separately.');
}
foreach ($opportunityCountQueries as $query) {
    if (
        strpos($query, "o.status = 'Open'") === false
        || strpos($query, "(o.deadline IS NULL OR o.deadline >= CURDATE())") === false
        || strpos($query, "u.status = 'Active' AND u.is_active = 1") === false
    ) {
        throw new RuntimeException('LYDO report opportunity totals should only include currently available listings.');
    }
}

foreach ($database->queries as $query) {
    if (preg_match('/SELECT\s+[po]\.\*.*GROUP\s+BY\s+[po]\.id\b/is', $query)) {
        throw new RuntimeException('Report queries selecting full row aliases must pre-aggregate before joining.');
    }
}

echo "Report SQL compatibility checks passed.\n";
