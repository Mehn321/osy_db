<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Opportunity.php';

class OpportunityDeleteSafetyTestDatabase extends Database
{
    public array $opportunity = [];
    public array $executed = [];
    public array $linkedOpportunityIds = [];
    public array $transactions = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (strpos($query, 'FROM users') !== false) {
            return [
                'role' => $_SESSION['role'] ?? '',
                'official_provider_key' => 'peso',
                'status' => 'Active',
                'is_active' => 1,
            ];
        }
        if (strpos($query, 'FROM osy_matches') !== false) {
            return in_array((int) ($params[0] ?? 0), $this->linkedOpportunityIds, true)
                ? ['id' => 101]
                : null;
        }
        return $this->opportunity ?: null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = [$query, $params];
        return 1;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (strpos($query, 'FROM osy_matches') === false) {
            return [];
        }
        return array_map(
            static fn(int $id): array => ['opportunity_id' => $id],
            array_values(array_intersect($params, $this->linkedOpportunityIds))
        );
    }

    public function beginTransaction()
    {
        $this->transactions[] = 'begin';
        return true;
    }

    public function commit()
    {
        $this->transactions[] = 'commit';
        return true;
    }

    public function rollback()
    {
        $this->transactions[] = 'rollback';
        return true;
    }
}

function assertOpportunityDeleteSafety(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new OpportunityDeleteSafetyTestDatabase();
$opportunity = new Opportunity($database);
$_SESSION['role'] = 'employer';
$_SESSION['user_id'] = 8;
$database->opportunity = [
    'id' => 30,
    'type' => 'Job Opening',
    'provider_id' => 8,
];

$database->linkedOpportunityIds = [30];
$eligibility = $opportunity->getDeleteEligibility([30, 31]);
assertOpportunityDeleteSafety(
    $eligibility === [30 => false, 31 => true],
    'Delete eligibility should match the existence of linked matches for each opportunity.'
);
assertOpportunityDeleteSafety(
    $opportunity->getDeleteEligibility([]) === [],
    'An empty opportunity list should return no eligibility results.'
);

$blockedDelete = $opportunity->delete(30);
assertOpportunityDeleteSafety(!$blockedDelete['success'], 'An opportunity with linked youth matches must not be deleted.');
assertOpportunityDeleteSafety(
    strpos($blockedDelete['message'], 'Close it instead') !== false,
    'A blocked delete should explain that closing preserves linked history.'
);
assertOpportunityDeleteSafety(
    count(array_filter($database->executed, static fn(array $query): bool => strpos($query[0], 'DELETE FROM opportunities') !== false)) === 0,
    'A linked opportunity must not be deleted.'
);
assertOpportunityDeleteSafety(end($database->transactions) === 'rollback', 'A blocked delete should roll back its transaction.');

$database->linkedOpportunityIds = [];
$database->executed = [];
$deleted = $opportunity->delete(30);
assertOpportunityDeleteSafety($deleted['success'], 'An opportunity without linked youth matches should remain deletable.');
assertOpportunityDeleteSafety(
    count(array_filter($database->executed, static fn(array $query): bool => strpos($query[0], 'DELETE FROM opportunities') !== false)) === 1,
    'An opportunity without linked matches should be deleted.'
);
assertOpportunityDeleteSafety(end($database->transactions) === 'commit', 'A successful delete should commit its transaction.');

echo "Opportunity delete safety checks passed.\n";
