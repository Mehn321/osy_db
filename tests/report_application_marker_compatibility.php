<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Report.php';

class ReportApplicationMarkerTestDatabase extends Database
{
    private array $columns;
    public array $queries = [];
    private array $lastParams = [];
    private string $lastTypes = '';

    public function __construct(array $columns)
    {
        $this->columns = $columns;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->lastParams = $params;
        $this->lastTypes = $types;
        if (strpos($query, 'SHOW COLUMNS FROM `osy_matches`') === 0) {
            return array_map(
                static fn(string $field): array => ['Field' => $field],
                $this->columns
            );
        }

        return [];
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->lastParams = $params;
        $this->lastTypes = $types;
        $this->queries[] = $query;
        return ['count' => 0];
    }
}

function assertReportApplicationMarker(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$legacyDatabase = new ReportApplicationMarkerTestDatabase(['id', 'status', 'match_score']);
(new Report($legacyDatabase))->generateMatchingStats();
$legacyApplicationQueries = array_values(array_filter(
    $legacyDatabase->queries,
    static fn(string $query): bool => strpos($query, "m.status IN ('Accepted', 'Rejected', 'In Progress', 'Completed')") !== false
));
assertReportApplicationMarker(
    count($legacyApplicationQueries) === 5,
    'Legacy schemas should use the approved status filter for all application counts.'
);
assertReportApplicationMarker(
    !array_filter($legacyDatabase->queries, static fn(string $query): bool => strpos($query, 'm.is_application') !== false),
    'Legacy schemas must not query the missing application marker.'
);
assertReportApplicationMarker(
    !array_filter($legacyApplicationQueries, static fn(string $query): bool => strpos($query, "'Pending'") !== false),
    'Ambiguous legacy Pending rows must remain excluded.'
);

$currentDatabase = new ReportApplicationMarkerTestDatabase([
    'id',
    'status',
    'match_score',
    'is_application',
]);
(new Report($currentDatabase))->generateMatchingStats();
$currentApplicationQueries = array_values(array_filter(
    $currentDatabase->queries,
    static fn(string $query): bool => strpos($query, 'm.is_application = 1') !== false
));
assertReportApplicationMarker(
    count($currentApplicationQueries) === 5,
    'Current schemas should use the application marker for all application counts.'
);
assertReportApplicationMarker(
    !array_filter(
        $currentDatabase->queries,
        static fn(string $query): bool => strpos($query, "m.status IN ('Accepted', 'Rejected', 'In Progress', 'Completed')") !== false
    ),
    'Current schemas should not use the legacy status filter.'
);

echo "Report application marker compatibility checks passed.\n";
