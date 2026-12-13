<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Opportunity.php';

class OpportunityOptionsPerformanceTestDatabase extends Database
{
    public array $queries = [];

    public function __construct()
    {
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->queries[] = ['query' => $query, 'params' => $params, 'types' => $types];
        return 0;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = ['query' => $query, 'params' => $params, 'types' => $types];
        return [['id' => 3, 'title' => 'Sample', 'type' => 'Job Opening', 'status' => 'Open']];
    }
}

function assertOpportunityOptions(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new OpportunityOptionsPerformanceTestDatabase();
$opportunity = new Opportunity($database);
$options = $opportunity->getOpportunityOptions(42);

assertOpportunityOptions(count($options) === 1, 'Expected selector options to be returned.');
assertOpportunityOptions(
    str_contains($database->queries[1]['query'], 'SELECT id, title, type, status FROM opportunities WHERE provider_id = ? ORDER BY created_at DESC'),
    'Provider selectors should select only required fields and scope to the provider.'
);
assertOpportunityOptions(
    $database->queries[1]['params'] === [42] && $database->queries[1]['types'] === 'i',
    'Provider selector query should bind the provider ID as an integer.'
);

$database->queries = [];
$opportunity->getOpportunityOptions();
assertOpportunityOptions(
    str_contains($database->queries[1]['query'], 'SELECT id, title, type, status FROM opportunities ORDER BY created_at DESC')
        && $database->queries[1]['params'] === [],
    'Global selectors should select only required fields and preserve newest-first ordering.'
);

$database->queries = [];
$opportunity->getOpportunityOptions(null, 'Job Opening');
assertOpportunityOptions(
    str_contains($database->queries[1]['query'], "SELECT id, title, type, status FROM opportunities WHERE type = ? ORDER BY created_at DESC"),
    'Job-only selectors should filter opportunities by the Job Opening type.'
);
assertOpportunityOptions(
    $database->queries[1]['params'] === ['Job Opening'] && $database->queries[1]['types'] === 's',
    'Job-only selector should bind Job Opening as a string.'
);

echo "Opportunity selector query regression checks passed.\n";
