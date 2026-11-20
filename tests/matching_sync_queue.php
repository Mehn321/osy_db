<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/MatchingSyncQueue.php';

class MatchingSyncQueueTestDatabase extends Database
{
    public bool $enabled = false;
    public array $executed = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, "setting_key = 'automatic_matching_sync'")) {
            return ['setting_value' => $this->enabled ? '1' : '0'];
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
$queue = new MatchingSyncQueue($database);
$disabledMethods = [
    fn() => $queue->enqueueProfile(42),
    fn() => $queue->enqueueAll(),
    fn() => $queue->requestProfileSync(42),
    fn() => $queue->requestAllSync(),
    fn() => $queue->startWorker(),
    fn() => $queue->processPending(),
];
foreach ($disabledMethods as $disabledMethod) {
    try {
        $disabledMethod();
        assertMatchingSyncQueue(false, 'Background matching must be rejected.');
    } catch (LogicException $e) {
        assertMatchingSyncQueue(
            str_contains($e->getMessage(), 'calculated only when youth apply to job openings'),
            'Disabled matching must explain the application-only behavior.'
        );
    }
}
assertMatchingSyncQueue(
    $database->executed === [],
    'Disabled background matching must not enqueue or update database rows.'
);

echo "Matching sync queue disablement checks passed.\n";
