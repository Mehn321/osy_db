<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/Opportunity.php';
require_once __DIR__ . '/../Classes/Matching.php';

function assertFix(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// 1. Test Opportunity::update requires active and official provider
class OpportunityUpdateAuthTestDatabase extends Database
{
    public function __construct() {}
    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'FROM opportunities')) {
            return ['id' => 10, 'type' => 'Job Opening', 'provider_id' => 5];
        }
        if (str_contains($query, 'FROM users')) {
            return [
                'role' => 'employer',
                'official_provider_key' => 'unauthorized_key',
                'status' => 'Active',
                'is_active' => 1
            ];
        }
        return null;
    }
}

$db = new OpportunityUpdateAuthTestDatabase();
$opp = new Opportunity($db);
$_SESSION['role'] = 'employer';
$_SESSION['user_id'] = 5;
$_SESSION['status'] = 'Active';

$unauthorizedResult = $opp->update(10, ['title' => 'New Title']);
assertFix(
    !$unauthorizedResult['success'] && str_contains($unauthorizedResult['message'], 'Only the official PESO or TESDA account'),
    'Expected non-official provider key to be rejected on opportunity update.'
);

$_SESSION['status'] = 'Pending';
$inactiveResult = $opp->update(10, ['title' => 'New Title']);
assertFix(
    !$inactiveResult['success'] && str_contains($inactiveResult['message'], 'must be approved to update'),
    'Expected inactive provider status to be rejected on opportunity update.'
);

// 2. Test Matching::getGlobalSyncStats query structure
class MatchingSyncStatsTestDatabase extends Database
{
    public array $queries = [];
    public function __construct() {}
    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = $query;
        return ['count' => 5];
    }
}

$matchingDb = new MatchingSyncStatsTestDatabase();
$matching = new Matching($matchingDb);
$stats = $matching->getGlobalSyncStats();

assertFix(
    str_contains($matchingDb->queries[0], "verification_status = 'Verified'")
    && str_contains($matchingDb->queries[0], "eligibility_status, 'Eligible') = 'Eligible'"),
    'getGlobalSyncStats must filter profiles by verified and eligible status.'
);
assertFix(
    str_contains($matchingDb->queries[1], "type = 'Job Opening'"),
    'getGlobalSyncStats must filter opportunities by Job Opening.'
);
assertFix(
    str_contains($matchingDb->queries[2], 'COUNT(DISTINCT m.osy_id, m.opportunity_id)')
    && str_contains($matchingDb->queries[2], "p.verification_status = 'Verified'")
    && str_contains($matchingDb->queries[2], "o.status = 'Open'")
    && str_contains($matchingDb->queries[2], "o.type = 'Job Opening'"),
    'getGlobalSyncStats must count only existing matches for eligible profiles and open jobs.'
);
assertFix($stats['total_possible'] === 25, 'Expected 5 * 5 = 25 total possible.');
assertFix($stats['missing_matches'] === 20, 'Expected only eligible profile/open job pairs to count as missing.');

echo "All enhancement review regression checks passed successfully.\n";
