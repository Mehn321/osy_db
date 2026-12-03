<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Matching.php';

class MatchingApplicationListTestDatabase extends Database
{
    public array $queries = [];

    public function __construct()
    {
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = [$query, $params, $types];
        return [];
    }
}

function assertMatchingApplicationList(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new MatchingApplicationListTestDatabase();
$matching = new Matching($database);
$matching->getApplicationsForOSY(24);

[$applicationQuery, $applicationParams, $applicationTypes] = $database->queries[0];
assertMatchingApplicationList(
    strpos($applicationQuery, 'm.is_application = 1') !== false,
    'The applications list must include only submitted applications.'
);
assertMatchingApplicationList(
    strpos($applicationQuery, "o.status = 'Open'") === false,
    'Open recommendations must not be presented as submitted applications.'
);
assertMatchingApplicationList(
    $applicationParams === [24] && $applicationTypes === 'i',
    'The applications query must be scoped to the logged-in youth profile.'
);

$matching->getMatchesForOSY(24);
[$matchesQuery] = $database->queries[1];
assertMatchingApplicationList(
    strpos($matchesQuery, "o.status = 'Open'") !== false,
    'The existing opportunity-match query must continue to include open recommendations.'
);

echo "Matching application list checks passed.\n";
