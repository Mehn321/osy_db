<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Report.php';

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

$database = new ReportSqlCompatibilityTestDatabase();
$report = new Report($database);
$report->generateOSYReport(['barangay' => 'Baga', 'profile_type' => 'OSY', 'education' => 'Vocational']);
$report->generateOpportunityReport(['status' => 'Deactivated']);

foreach ($database->queries as $query) {
    if (preg_match('/SELECT\s+[po]\.\*.*GROUP\s+BY\s+[po]\.id\b/is', $query)) {
        throw new RuntimeException('Report queries selecting full row aliases must pre-aggregate before joining.');
    }
}

echo "Report SQL compatibility checks passed.\n";
