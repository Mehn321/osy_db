<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Opportunity.php';

class OpportunityProviderFilterTestDatabase extends Database
{
    public array $queries = [];
    public array $executed = [];

    public function __construct()
    {
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = [$query, $params, $types];
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = [$query, $params, $types];
        return 0;
    }
}

function assertOpportunityProviderFilters(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new OpportunityProviderFilterTestDatabase();
$opportunity = new Opportunity($database);
$opportunity->getByProvider(42, 10, 20, [
    'allowed_type' => 'Vocational Training',
    'type' => 'training',
    'status' => 'Open',
    'search' => 'wood',
]);

[$query, $params, $types] = $database->queries[0];
assertOpportunityProviderFilters(
    str_contains($query, 'WHERE o.provider_id = ? AND o.type = ?'),
    'Provider ownership and allowed opportunity type should be filtered by SQL.'
);
assertOpportunityProviderFilters(
    str_contains($query, 'o.status = ?') && str_contains($query, 'LOWER(o.title)') && str_contains($query, 'LOWER(o.location)'),
    'Status and search filters should be pushed into the provider query.'
);
assertOpportunityProviderFilters(
    $params === [42, 'Vocational Training', 'training', 'Open', 'wood', 'wood', 10, 20],
    'Provider filter parameters should be bound in query order.'
);
assertOpportunityProviderFilters(
    $types === 'isssssii',
    'Provider filter parameter types should match their values.'
);

$database->queries = [];
$opportunity->getByProvider(8);
[$unfilteredQuery, $unfilteredParams] = $database->queries[0];
assertOpportunityProviderFilters(
    str_contains($unfilteredQuery, 'WHERE o.provider_id = ? ORDER BY o.created_at DESC'),
    'Existing unfiltered provider calls should retain their prior query behavior.'
);
assertOpportunityProviderFilters(
    $unfilteredParams === [8],
    'Existing unfiltered provider calls should retain their original parameters.'
);

echo "Provider opportunity filtering checks passed.\n";
