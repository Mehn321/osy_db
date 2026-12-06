<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Notification.php';

class NotificationAudienceTestDatabase extends Database
{
    public string $role = 'youth';
    public ?array $notification = null;
    public ?int $lydoUserId = 99;
    public array $queries = [];
    public bool $roleRecipientMatch = false;
    public array $executed = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = $query;
        if (str_contains($query, "role = 'lydo'")) {
            return $this->lydoUserId !== null ? ['id' => $this->lydoUserId] : null;
        }
        if (str_contains($query, 'SELECT role FROM users')) {
            return ['role' => $this->role];
        }
        if (str_contains($query, 'FROM notifications WHERE id =')) {
            return $this->notification;
        }
        if (str_contains($query, 'SELECT 1 AS can_access FROM notification_role_recipients')) {
            return $this->roleRecipientMatch ? ['can_access' => 1] : null;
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
        $this->executed[] = [$query, $params, $types];
        return 1;
    }

    public function beginTransaction()
    {
        return true;
    }

    public function commit()
    {
        return true;
    }

    public function rollback()
    {
        return true;
    }

    public function lastInsertId()
    {
        return 42;
    }
}

class NotificationAudienceTestPushService extends PushNotificationService
{
    public array $dispatched = [];

    public function sendNotificationToAudience(
        int $notificationId,
        string $recipientType,
        ?int $recipientId,
        string $title,
        string $message,
        ?string $url = null
    ): int {
        $this->dispatched[] = [$notificationId, $recipientType, $recipientId, $title, $message];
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
$pushService = new NotificationAudienceTestPushService($database);
$notification = new Notification($database, $pushService);

$roleCreateResult = $notification->create([
    'title' => 'Role audience',
    'message' => 'Targeted message',
    'type' => 'System',
    'recipient_type' => 'Role',
    'recipient_roles' => ['employer', 'training_provider', 'invalid-role', 'employer'],
    'created_by' => 1,
]);
assertNotificationAudience(
    $roleCreateResult['success'] && $roleCreateResult['push_delivered'] === 1,
    'A valid role-targeted notification should be created and pushed through the shared audience service.'
);
$roleRows = array_values(array_filter(
    $database->executed,
    static fn(array $call): bool => str_contains($call[0], 'INSERT INTO notification_role_recipients')
));
assertNotificationAudience(
    count($roleRows) === 2
        && $roleRows[0][1] === [42, 'employer']
        && $roleRows[1][1] === [42, 'training_provider'],
    'Only unique supported roles should be stored for a role-targeted notification.'
);
assertNotificationAudience(
    $pushService->dispatched === [[42, 'Role', null, 'Role audience', 'Targeted message']],
    'Creating a role-targeted notification should dispatch it through the shared push audience path.'
);

$database->executed = [];
$pushService->dispatched = [];
$invalidRoleCreate = $notification->create([
    'title' => 'Missing role',
    'message' => 'Should not be saved',
    'type' => 'System',
    'recipient_type' => 'Role',
    'recipient_roles' => [],
    'created_by' => 1,
]);
assertNotificationAudience(
    !$invalidRoleCreate['success'] && $database->executed === [] && $pushService->dispatched === [],
    'Role notifications without a role audience must be rejected before insertion or push dispatch.'
);

$notification->create([
    'title' => 'All users',
    'message' => 'Shared audience',
    'type' => 'System',
    'recipient_type' => 'All',
    'created_by' => 1,
]);
$notification->create([
    'title' => 'One user',
    'message' => 'Specific audience',
    'type' => 'System',
    'recipient_type' => 'Specific',
    'recipient_id' => 12,
    'created_by' => 1,
]);
assertNotificationAudience(
    $pushService->dispatched === [
        [42, 'All', null, 'All users', 'Shared audience'],
        [42, 'Specific', 12, 'One user', 'Specific audience'],
    ],
    'All and specific notifications should use the same push audience dispatcher as role notifications.'
);

$database->executed = [];
$pushService->dispatched = [];
foreach (Notification::supportedTypes() as $type) {
    $result = $notification->create([
        'title' => $type . ' notification',
        'message' => 'Type coverage',
        'type' => $type,
        'recipient_type' => 'Specific',
        'recipient_id' => 12,
        'created_by' => 1,
    ]);
    assertNotificationAudience($result['success'], "The {$type} notification type should be accepted.");
}
$storedTypes = array_values(array_map(
    static fn(array $call): string => (string) ($call[1][2] ?? ''),
    array_filter(
        $database->executed,
        static fn(array $call): bool => str_contains($call[0], 'INSERT INTO notifications')
    )
));
assertNotificationAudience(
    $storedTypes === Notification::supportedTypes(),
    'Every supported notification type should be stored using the canonical schema value.'
);
$aiCreditInsert = array_values(array_filter(
    $database->executed,
    static fn(array $call): bool => str_contains($call[0], 'INSERT INTO notifications') && ($call[1][2] ?? '') === 'AI_Credit'
))[0] ?? null;
assertNotificationAudience(
    is_array($aiCreditInsert) && ($aiCreditInsert[1][4] ?? null) === 99,
    'AI credit notifications should always be addressed only to the LYDO account.'
);
$aiCreditLookup = array_values(array_filter(
    $database->queries,
    static fn(string $query): bool => str_contains($query, "role = 'lydo'")
))[0] ?? '';
assertNotificationAudience(
    str_contains($aiCreditLookup, "status = 'Active'")
        && str_contains($aiCreditLookup, 'COALESCE(is_active, 1) = 1'),
    'AI credit notifications should only target an active LYDO account.'
);

$database->executed = [];
$dispatchesBeforeInvalidType = count($pushService->dispatched);
$invalidType = $notification->create([
    'title' => 'Unsupported',
    'message' => 'Should not be saved',
    'type' => 'Unsupported',
    'recipient_type' => 'All',
]);
assertNotificationAudience(
    !$invalidType['success']
        && $database->executed === []
        && count($pushService->dispatched) === $dispatchesBeforeInvalidType,
    'Unsupported notification types should fail before being stored or pushed.'
);
$invalidAudience = $notification->create([
    'title' => 'Unsupported audience',
    'message' => 'Should not be saved',
    'type' => 'System',
    'recipient_type' => 'Unknown',
]);
$missingRecipient = $notification->create([
    'title' => 'Missing recipient',
    'message' => 'Should not be saved',
    'type' => 'System',
    'recipient_type' => 'Specific',
]);
assertNotificationAudience(
    !$invalidAudience['success'] && !$missingRecipient['success'] && $database->executed === [],
    'Invalid audiences and missing specific recipients should fail before being stored.'
);

$database->lydoUserId = null;
$missingLydo = $notification->create([
    'title' => 'AI credit notice',
    'message' => 'Should not be broadcast',
    'type' => 'AI_Credit',
    'recipient_type' => 'All',
]);
assertNotificationAudience(
    !$missingLydo['success'] && $database->executed === [],
    'AI credit notifications must not fall back to another audience when the LYDO account is missing.'
);
$database->lydoUserId = 99;

$database->queries = [];
$matchBroadcast = $notification->broadcastToMatches(42, 'Matched opportunity', 'You may be interested.');
$matchQueries = array_values(array_filter(
    $database->queries,
    static fn(string $query): bool => str_contains($query, 'SELECT DISTINCT p.created_by AS user_id')
));
$matchQuery = $matchQueries[0] ?? null;
assertNotificationAudience(
    $matchBroadcast['success']
        && is_string($matchQuery)
        && str_contains($matchQuery, "u.role = 'youth'")
        && str_contains($matchQuery, "u.status = 'Active'")
        && str_contains($matchQuery, 'COALESCE(u.is_active, 1) = 1'),
    'Match broadcasts should only resolve active youth accounts linked to profiles.'
);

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
        && !str_contains(end($database->queries), "OR n.recipient_type = 'OSY'")
        && str_contains(end($database->queries), "n.recipient_type = 'Role'"),
    'Training provider inboxes should include All and matching role notifications.'
);

foreach (Notification::supportedRecipientRoles() as $role) {
    $database->queries = [];
    $database->role = $role;
    $notification->getUserNotifications(13);
    assertNotificationAudience(
        str_contains(end($database->queries), "n.recipient_type = 'Role'")
            && in_array($role, Notification::supportedRecipientRoles(), true),
        "The {$role} inbox should query its role-targeted notifications."
    );
}

$database->queries = [];
$database->notification = ['id' => 43, 'recipient_type' => 'Role', 'recipient_id' => null];
$database->roleRecipientMatch = true;
$roleReadResult = $notification->markAsRead(43, 13);
assertNotificationAudience($roleReadResult['success'], 'A user in the target role should be allowed to read the notification.');
$database->roleRecipientMatch = false;
$nonRoleReadResult = $notification->markAsRead(43, 13);
assertNotificationAudience(!$nonRoleReadResult['success'], 'A user outside the target roles must not mark the notification as read.');

$database->notification = null;
$database->queries = [];
$notification->getUnreadCount(13);
assertNotificationAudience(
    str_contains(end($database->queries), "n.recipient_type = 'Role'"),
    'Unread counts should include notifications targeting the account role.'
);

$database->queries = [];
$notification->getUnreadCount(13, 'training_provider');
assertNotificationAudience(
    count($database->queries) === 1
        && str_contains($database->queries[0], "n.recipient_type = 'Role'")
        && !str_contains($database->queries[0], 'SELECT role FROM users'),
    'A known session role should avoid an extra database lookup when counting unread notifications.'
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
