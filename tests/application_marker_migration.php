<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../includes/schema_updates.php';

class ApplicationMarkerMigrationTestDatabase extends Database
{
    public array $columns;
    public array $queries = [];
    public array $lastParams = [];
    public string $lastTypes = '';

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

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->lastParams = $params;
        $this->lastTypes = $types;
        $this->queries[] = $query;
        if (strpos($query, 'ALTER TABLE `osy_matches` ADD COLUMN `is_application`') === 0) {
            $this->columns[] = 'is_application';
        }

        return 1;
    }
}

function assertApplicationMarkerMigration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$missingColumnDatabase = new ApplicationMarkerMigrationTestDatabase(['id', 'match_score', 'status']);
ensureApplicationMarkerColumn($missingColumnDatabase);
assertApplicationMarkerMigration(
    count($missingColumnDatabase->queries) === 2,
    'A missing marker column should be added and historical decided statuses backfilled.'
);
assertApplicationMarkerMigration(
    strpos($missingColumnDatabase->queries[1], "IN ('Accepted', 'Rejected', 'In Progress', 'Completed')") !== false
        && strpos($missingColumnDatabase->queries[1], "'Pending'") === false,
    'Only statuses classified by the existing migration should be backfilled.'
);

$existingColumnDatabase = new ApplicationMarkerMigrationTestDatabase([
    'id',
    'match_score',
    'status',
    'is_application',
]);
ensureApplicationMarkerColumn($existingColumnDatabase);
assertApplicationMarkerMigration(
    $existingColumnDatabase->queries === [],
    'Existing application markers should not be modified or reclassified.'
);

echo "Application marker migration checks passed.\n";
