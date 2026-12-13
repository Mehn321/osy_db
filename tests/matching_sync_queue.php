<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Matching.php';
require_once __DIR__ . '/../Classes/MatchingSyncQueue.php';

class MatchingSyncQueueTestDatabase extends Database
{
    public bool $enabled = false;
    public bool $settingExists = true;
    public array $executed = [];
    public array $fetchAllQueries = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'GET_LOCK(')) {
            return ['acquired' => 1];
        }
        if (str_contains($query, 'RELEASE_LOCK(')) {
            return ['released' => 1];
        }
        if (str_contains($query, "setting_key = 'automatic_matching_sync'")) {
            return $this->settingExists ? ['setting_value' => $this->enabled ? '1' : '0'] : null;
        }

        throw new RuntimeException('Unexpected query in matching sync queue test: ' . $query);
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->fetchAllQueries[] = $query;
        if (str_contains($query, 'FROM matching_score_sync_queue')) {
            return [];
        }

        throw new RuntimeException('Unexpected query in matching sync queue test: ' . $query);
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = [$query, $params, $types];
        return 1;
    }
}

class MatchingSyncQueueTestWorker extends MatchingSyncQueue
{
    public int $workerStarts = 0;

    public function startWorker(): bool
    {
        $this->workerStarts++;
        return true;
    }
}

function assertMatchingSyncQueue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new MatchingSyncQueueTestDatabase();
$queue = new MatchingSyncQueueTestWorker($database);
assertMatchingSyncQueue($queue->requestProfileSync(42), 'Disabled automatic sync should not fail profile updates.');
assertMatchingSyncQueue($queue->requestAllSync(), 'Disabled automatic sync should not fail opportunity updates.');
assertMatchingSyncQueue(
    $database->executed === [] && $queue->workerStarts === 0,
    'Profile and opportunity changes must not enqueue or start workers when automatic sync is disabled.'
);

$database->enabled = true;
assertMatchingSyncQueue($queue->requestProfileSync(42), 'Enabled automatic sync should accept profile updates.');
assertMatchingSyncQueue($queue->requestAllSync(), 'Enabled automatic sync should accept opportunity updates.');
assertMatchingSyncQueue(
    count($database->executed) === 2
        && $database->executed[0][1] === ['profile:42']
        && $database->executed[1][1] === ['all']
        && $queue->workerStarts === 2,
    'Enabled automatic sync must enqueue profile and all-profile work and start workers.'
);

$defaultDatabase = new MatchingSyncQueueTestDatabase();
$defaultDatabase->settingExists = false;
$defaultQueue = new MatchingSyncQueueTestWorker($defaultDatabase);
assertMatchingSyncQueue(
    $defaultQueue->requestProfileSync(84)
        && count($defaultDatabase->executed) === 1
        && $defaultDatabase->executed[0][1] === ['profile:84']
        && $defaultQueue->workerStarts === 1,
    'Automatic profile matching should be enabled when no setting has been saved.'
);

$idleDatabase = new MatchingSyncQueueTestDatabase();
$idleQueue = new MatchingSyncQueue($idleDatabase);
assertMatchingSyncQueue(
    $idleQueue->processPending(),
    'An empty matching queue should finish successfully.'
);
assertMatchingSyncQueue(
    count($idleDatabase->fetchAllQueries) === 1
        && str_contains($idleDatabase->fetchAllQueries[0], 'FROM matching_score_sync_queue')
        && $idleDatabase->executed === [],
    'An empty queue must not query Gemini settings or attempt fallback-match upgrades.'
);

echo "Matching sync queue checks passed.\n";
