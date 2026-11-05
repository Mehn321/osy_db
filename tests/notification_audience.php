<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Notification.php';

class NotificationAudienceTestDatabase extends Database
{
    public string $role = 'youth';
    public ?array $notification = null;
    public array $queries = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = $query;
        if (str_contains($query, 'SELECT role FROM users')) {
            return ['role' => $this->role];
        }
        if (str_contains($query, 'FROM notifications WHERE id =')) {
            return $this->notification;
        }
        if (str_contains($query, 'COUNT(*) as count')) {
            return ['count' => 1];
        }
        return null;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = $query;
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->queries[] = $query;
        return 1;
    }
}

function assertNotificationAudience(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new NotificationAudienceTestDatabase();
$notification = new Notification($database);

$notification->getUserNotifications(12);
assertNotificationAudience(
    str_contains(end($database->queries), "OR n.recipient_type = 'All'")
        && str_contains(end($database->queries), "OR n.recipient_type = 'OSY'"),
    'Youth inboxes should include All and OSY audience notifications.'
);

$database->queries = [];
$database->role = 'training_provider';
$notification->getUserNotifications(13);
assertNotificationAudience(
    str_contains(end($database->queries), "OR n.recipient_type = 'All'")
        && !str_contains(end($database->queries), "OR n.recipient_type = 'OSY'"),
    'Member registry inboxes should include All audience notifications.'
);

$database->queries = [];
$database->notification = [
    'id' => 42,
    'recipient_type' => 'All',
    'recipient_id' => null,
];
$readResult = $notification->markAsRead(42, 13);
assertNotificationAudience($readResult['success'], 'Registry members should be allowed to read All notifications.');
assertNotificationAudience(
    count(array_filter($database->queries, static fn(string $query): bool => str_contains($query, 'INSERT INTO notification_reads'))) === 1,
    'Reading an All notification should be persisted.'
);

$database->queries = [];
$database->role = 'youth';
$youthReadResult = $notification->markAsRead(42, 12);
assertNotificationAudience($youthReadResult['success'], 'Youth should be allowed to read All notifications.');

echo "Notification audience checks passed.\n";
