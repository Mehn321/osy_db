<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Dashboard.php';
require_once __DIR__ . '/../Classes/Opportunity.php';

class LydoDashboardTestCache
{
    public function __construct(int $defaultTtl = 60)
    {
        unset($defaultTtl);
    }

    public function remember(string $key, callable $callback, ?int $ttl = null): mixed
    {
        unset($key, $ttl);
        return $callback();
    }
}

class LydoDashboardTestDatabase extends Database
{
    public array $queries = [];
    public array $executed = [];
    public array $availableRows = [
        ['id' => 1, 'title' => 'Current opening', 'type' => 'Job Opening'],
    ];

    public function __construct()
    {
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = [$query, $params, $types];
        return $this->availableRows;
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = [$query, $params, $types];
        return [
            'total_kk' => 0,
            'total_osy' => 0,
            'active_osy' => 0,
            'employed_osy' => 0,
            'total_job_opportunities' => 1,
            'total_training_opportunities' => 0,
            'total_applied' => 0,
            'accepted_matches' => 0,
            'hired_matches' => 0,
            'rejected_matches' => 0,
            'fired_matches' => 0,
            'total_notifications_sent' => 0,
        ];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = [$query, $params, $types];
        return 0;
    }
}

if (!class_exists('Cache')) {
    class_alias(LydoDashboardTestCache::class, 'Cache');
}

function assertLydoDashboard(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new LydoDashboardTestDatabase();
$dashboard = new Dashboard($database);
$stats = $dashboard->getStats();
[$statsQuery] = $database->queries[0];
assertLydoDashboard(
    str_contains($statsQuery, "o.status = 'Open'")
        && str_contains($statsQuery, "(o.deadline IS NULL OR o.deadline >= CURDATE())")
        && str_contains($statsQuery, "u.status = 'Active' AND u.is_active = 1"),
    'LYDO opportunity totals should only count listings currently available for applications.'
);
assertLydoDashboard(
    (int) $stats['total_job_opportunities'] === 1,
    'Dashboard availability totals should remain present in the stats response.'
);

$database->queries = [];
$opportunities = $dashboard->getAvailableOpportunities(8);
[$listQuery, $params, $types] = $database->queries[0];
assertLydoDashboard(
    str_contains($listQuery, "o.status = 'Open'")
        && str_contains($listQuery, "(o.deadline IS NULL OR o.deadline >= CURDATE())")
        && str_contains($listQuery, "u.status = 'Active' AND u.is_active = 1"),
    'The LYDO opportunities list should use the same availability filters as its totals.'
);
assertLydoDashboard(
    $params === [8] && $types === 'i' && count($opportunities) === 1,
    'The available listings should respect the requested limit and return database rows.'
);

$database->queries = [];
$dashboard->getProviderStats(42);
[$providerStatsQuery] = $database->queries[0];
assertLydoDashboard(
    str_contains($providerStatsQuery, 'AS available_opportunities')
        && str_contains($providerStatsQuery, "(o.deadline IS NULL OR o.deadline >= CURDATE())")
        && str_contains($providerStatsQuery, "u.status = 'Active' AND u.is_active = 1"),
    'Provider dashboard availability should exclude expired postings and inactive providers.'
);

$database->queries = [];
$dashboard->getRecentOpportunitiesByProvider(42);
[$recentProviderQuery] = $database->queries[0];
assertLydoDashboard(
    str_contains($recentProviderQuery, "THEN 'Expired' ELSE o.status END AS status"),
    'Provider dashboard listings should label expired open postings accurately.'
);

$database->queries = [];
$opportunity = new Opportunity($database);
$opportunity->getForYouth();
[$youthListingsQuery] = $database->queries[0];
assertLydoDashboard(
    str_contains($youthListingsQuery, 'u.is_active = 1')
        && str_contains($youthListingsQuery, "(o.deadline IS NULL OR o.deadline >= CURDATE())"),
    'Youth opportunity listings should match the application endpoint eligibility checks.'
);

echo "LYDO dashboard opportunity checks passed.\n";
