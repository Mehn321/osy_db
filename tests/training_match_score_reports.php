<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Report.php';
require_once __DIR__ . '/../Classes/Dashboard.php';

class TrainingMatchScoreReportsTestDatabase extends Database
{
    public array $queries = [];

    public function __construct()
    {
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

function assertTrainingMatchScoreReport(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new TrainingMatchScoreReportsTestDatabase();
$report = new Report($database);
$report->generateOSYReport();
$osyReportQuery = $database->queries[0];
assertTrainingMatchScoreReport(
    strpos($osyReportQuery, "CASE WHEN o.type = 'Job Opening' THEN m.match_score END") !== false,
    'Youth report average scores should include job openings only.'
);

$database->queries = [];
$report->generateMatchingStats();
$scoreStatQueries = array_values(array_filter(
    $database->queries,
    static fn(string $query): bool => strpos($query, 'AVG(m.match_score)') !== false || strpos($query, 'MAX(m.match_score)') !== false
));
assertTrainingMatchScoreReport(
    count($scoreStatQueries) === 2
        && strpos($scoreStatQueries[0], "o.type = 'Job Opening'") !== false
        && strpos($scoreStatQueries[1], "o.type = 'Job Opening'") !== false,
    'Average and highest score statistics should exclude training opportunities.'
);

$database->queries = [];
$report->generateMatchingReport();
$matchingReportQuery = $database->queries[0];
assertTrainingMatchScoreReport(
    strpos($matchingReportQuery, "o.type = 'Job Opening'") !== false,
    'Matching score reports should contain job openings only.'
);

$database->queries = [];
(new Dashboard($database))->getTopMatchedOSY(5);
$dashboardQuery = $database->queries[0];
assertTrainingMatchScoreReport(
    strpos($dashboardQuery, "CASE WHEN o.type = 'Job Opening' THEN m.match_score END") !== false,
    'Dashboard match score summaries should aggregate job openings only.'
);

echo "Training match score report checks passed.\n";
