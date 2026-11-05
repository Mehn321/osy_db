<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/PushNotificationService.php';

class PushNotificationTestDatabase extends Database
{
    public array $subscriptions = [];
    public array $notifications = [];
    public array $audienceUsers = [];
    public array $calls = [];
    public ?array $existingSubscription = null;
    public int $claimResult = 1;

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->calls[] = ['fetchOne', $query, $params];
        if (str_contains($query, 'FROM push_subscriptions')) {
            return $this->existingSubscription;
        }
        return null;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->calls[] = ['fetchAll', $query, $params];
        if (str_contains($query, 'FROM push_subscriptions ps')) {
            return $this->audienceUsers;
        }
        if (str_contains($query, 'FROM push_subscriptions')) {
            $hasUserIds = array_filter($this->subscriptions, static fn(array $row): bool => isset($row['user_id']));
            if (isset($params[0]) && $hasUserIds) {
                return array_values(array_filter(
                    $this->subscriptions,
                    static fn(array $row): bool => (int) ($row['user_id'] ?? 0) === (int) $params[0]
                ));
            }
            return $this->subscriptions;
        }
        if (str_contains($query, 'FROM notifications')) {
            return $this->notifications;
        }
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->calls[] = ['execute', $query, $params];
        if (str_contains($query, 'INSERT IGNORE INTO push_notification_deliveries')) {
            return $this->claimResult;
        }
        return 1;
    }
}

class PushNotificationTestReport
{
    public function __construct(
        private string $endpoint,
        private bool $success,
        private bool $expired = false
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function isSubscriptionExpired(): bool
    {
        return $this->expired;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getReason(): string
    {
        return $this->success ? '' : 'Test delivery failure';
    }
}

class PushNotificationTestWebPush
{
    public array $queued = [];

    public function __construct(public array $reports)
    {
    }

    public function queueNotification(object $subscription, string $payload): void
    {
        $this->queued[] = [$subscription, $payload];
    }

    public function flush(): array
    {
        return $this->reports;
    }
}

class PushNotificationTestService extends PushNotificationService
{
    public bool $configured = true;
    public array $reports = [];
    public array $webPushOptions = [];
    public array $subscriptionData = [];
    public ?PushNotificationTestWebPush $webPush = null;

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    protected function createWebPush(array $options): object
    {
        $this->webPushOptions = $options;
        $this->webPush = new PushNotificationTestWebPush($this->reports);
        return $this->webPush;
    }

    protected function createSubscription(array $data): object
    {
        $this->subscriptionData[] = $data;
        return (object) $data;
    }

    public function runWithOptionalMathNoticeHandler(callable $factory): object
    {
        return $this->withOptionalMathNoticeHandler($factory);
    }
}

function assertPushNotification(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new PushNotificationTestDatabase();
$service = new PushNotificationTestService($database);
$invalidSubscription = $service->saveSubscription(5, ['endpoint' => '']);
assertPushNotification(!$invalidSubscription['success'], 'Invalid push subscriptions must be rejected.');
assertPushNotification($database->calls === [], 'Invalid subscriptions must not access the database.');

$unconfiguredDatabase = new PushNotificationTestDatabase();
$unconfiguredService = new PushNotificationTestService($unconfiguredDatabase);
$unconfiguredService->configured = false;
assertPushNotification(
    !$unconfiguredService->sendToUser(5, 'Title', 'Message')
        && $unconfiguredDatabase->calls === [],
    'Push delivery should be skipped when the service is not configured.'
);

$database->existingSubscription = ['id' => 17];
$updatedSubscription = $service->saveSubscription(5, [
    'endpoint' => 'https://push.example.test/subscription',
    'keys' => ['p256dh' => 'updated-public-key', 'auth' => 'updated-auth-token'],
]);
assertPushNotification($updatedSubscription['success'], 'An existing subscription should be refreshed.');
$subscriptionUpdated = false;
foreach ($database->calls as $call) {
    if ($call[0] === 'execute' && str_contains($call[1], 'UPDATE push_subscriptions SET p256dh = ?, auth = ?')) {
        $subscriptionUpdated = true;
    }
}
assertPushNotification($subscriptionUpdated, 'Existing subscription keys should be updated.');
$database->existingSubscription = null;

$database->subscriptions = [[
    'id' => 17,
    'endpoint' => 'https://push.example.test/subscription',
    'p256dh' => 'test-public-key',
    'auth' => 'test-auth-token',
]];
$service->reports = [new PushNotificationTestReport('https://push.example.test/subscription', true)];
$sent = $service->sendToUser(5, 'Test title', 'Test message', '/test-target');
assertPushNotification($sent, 'A successful Web Push report should count as delivered.');
assertPushNotification(count($service->subscriptionData) === 1, 'The saved subscription should be used for delivery.');
assertPushNotification(
    isset($service->webPushOptions['VAPID']['subject'], $service->webPushOptions['VAPID']['publicKey'], $service->webPushOptions['VAPID']['privateKey']),
    'The Web Push client should receive VAPID configuration.'
);
$payload = json_decode($service->webPush->queued[0][1], true);
assertPushNotification(
    $payload === ['title' => 'Test title', 'message' => 'Test message', 'url' => '/test-target'],
    'The Web Push payload should contain the expected title, message, and URL.'
);

$failedDatabase = new PushNotificationTestDatabase();
$failedDatabase->subscriptions = $database->subscriptions;
$failedService = new PushNotificationTestService($failedDatabase);
$failedService->reports = [new PushNotificationTestReport('https://push.example.test/subscription', false)];
assertPushNotification(
    !$failedService->sendToUser(5, 'Title', 'Message'),
    'A failed Web Push report should not count as delivered.'
);

$noSubscriptionsDatabase = new PushNotificationTestDatabase();
$noSubscriptionsService = new PushNotificationTestService($noSubscriptionsDatabase);
assertPushNotification(
    !$noSubscriptionsService->sendToUser(5, 'Title', 'Message'),
    'Sending to a user with no subscriptions should return false.'
);

$expiredDatabase = new PushNotificationTestDatabase();
$expiredDatabase->subscriptions = [[
    'id' => 22,
    'endpoint' => 'https://push.example.test/expired',
    'p256dh' => 'test-public-key',
    'auth' => 'test-auth-token',
]];
$expiredService = new PushNotificationTestService($expiredDatabase);
$expiredService->reports = [new PushNotificationTestReport('https://push.example.test/expired', false, true)];
assertPushNotification(
    !$expiredService->sendToUser(5, 'Title', 'Message'),
    'Expired subscriptions should not count as delivered.'
);
$expiredSubscriptionRemoved = false;
foreach ($expiredDatabase->calls as $call) {
    if ($call[0] === 'execute' && str_contains($call[1], 'DELETE FROM push_subscriptions WHERE id = ?') && $call[2] === [22]) {
        $expiredSubscriptionRemoved = true;
    }
}
assertPushNotification($expiredSubscriptionRemoved, 'Expired subscriptions should be removed from storage.');

$onceDatabase = new PushNotificationTestDatabase();
$onceDatabase->subscriptions = $database->subscriptions;
$onceService = new PushNotificationTestService($onceDatabase);
$onceService->reports = [new PushNotificationTestReport('https://push.example.test/subscription', true)];
assertPushNotification(
    $onceService->sendNotificationOnce(101, 5, 'Once title', 'Once message'),
    'A successfully delivered notification should be marked as sent.'
);
$sentClaimUpdated = false;
foreach ($onceDatabase->calls as $call) {
    if ($call[0] === 'execute' && str_contains($call[1], "SET status = 'sent'")) {
        $sentClaimUpdated = true;
    }
}
assertPushNotification($sentClaimUpdated, 'A successful send should mark its delivery claim as sent.');

$duplicateDatabase = new PushNotificationTestDatabase();
$duplicateDatabase->claimResult = 0;
$duplicateService = new PushNotificationTestService($duplicateDatabase);
assertPushNotification(
    !$duplicateService->sendNotificationOnce(101, 5, 'Duplicate', 'Must not be resent'),
    'An existing delivery claim should prevent duplicate push notifications.'
);

$unreadDatabase = new PushNotificationTestDatabase();
$unreadDatabase->subscriptions = $database->subscriptions;
$unreadDatabase->notifications = [[
    'id' => 101,
    'title' => 'Unread title',
    'message' => 'Unread message',
]];
$unreadService = new PushNotificationTestService($unreadDatabase);
$unreadService->reports = [new PushNotificationTestReport('https://push.example.test/subscription', true)];
assertPushNotification(
    $unreadService->sendUnreadNotifications(5, 'youth') === 1,
    'Unread notifications should be sent to a configured subscriber.'
);
$youthAudienceQueryFound = false;
foreach ($unreadDatabase->calls as $call) {
    if ($call[0] === 'fetchAll' && str_contains($call[1], "OR n.recipient_type IN ('OSY', 'All')")) {
        $youthAudienceQueryFound = true;
    }
}
assertPushNotification($youthAudienceQueryFound, 'Youth unread pushes should include OSY-targeted notifications.');

$nonYouthDatabase = new PushNotificationTestDatabase();
$nonYouthDatabase->notifications = [];
$nonYouthService = new PushNotificationTestService($nonYouthDatabase);
assertPushNotification(
    $nonYouthService->sendUnreadNotifications(8, 'training_provider') === 0,
    'A user with no matching unread notifications should receive zero pushes.'
);
$nonYouthAudienceQueryFound = false;
foreach ($nonYouthDatabase->calls as $call) {
    if ($call[0] === 'fetchAll' && str_contains($call[1], "OR n.recipient_type = 'All'")) {
        $nonYouthAudienceQueryFound = true;
    }
}
assertPushNotification(
    $nonYouthAudienceQueryFound,
    'Non-youth unread pushes should include notifications addressed to all users.'
);

$allForYouthDatabase = new PushNotificationTestDatabase();
$allForYouthDatabase->subscriptions = $database->subscriptions;
$allForYouthDatabase->notifications = [[
    'id' => 102,
    'title' => 'All users title',
    'message' => 'All users message',
]];
$allForYouthService = new PushNotificationTestService($allForYouthDatabase);
$allForYouthService->reports = [new PushNotificationTestReport('https://push.example.test/subscription', true)];
assertPushNotification(
    $allForYouthService->sendUnreadNotifications(5, 'youth') === 1,
    'All-audience notifications should be delivered to youth subscribers too.'
);
$allYouthAudienceQueryFound = false;
foreach ($allForYouthDatabase->calls as $call) {
    if ($call[0] === 'fetchAll' && str_contains($call[1], "recipient_type IN ('OSY', 'All')")) {
        $allYouthAudienceQueryFound = true;
    }
}
assertPushNotification($allYouthAudienceQueryFound, 'Youth unread push query should include both OSY and All audiences.');

$audienceDatabase = new PushNotificationTestDatabase();
$audienceDatabase->audienceUsers = [['user_id' => 5], ['user_id' => 6]];
$audienceDatabase->subscriptions = [
    [
        'id' => 51,
        'user_id' => 5,
        'endpoint' => 'https://push.example.test/user-5',
        'p256dh' => 'key-5',
        'auth' => 'auth-5',
    ],
    [
        'id' => 61,
        'user_id' => 6,
        'endpoint' => 'https://push.example.test/user-6',
        'p256dh' => 'key-6',
        'auth' => 'auth-6',
    ],
];
$audienceService = new PushNotificationTestService($audienceDatabase);
$audienceDatabase->claimResult = 0;
$audienceService->reports = [
    new PushNotificationTestReport('https://push.example.test/user-5', true),
    new PushNotificationTestReport('https://push.example.test/user-6', true),
];
assertPushNotification(
    $audienceService->sendNotificationToAudience(202, 'All', null, 'All title', 'All message') === 2,
    'An All notification should use the direct push path for every active subscribed user even when a delivery claim is unavailable.'
);
$allAudienceQueryFound = false;
foreach ($audienceDatabase->calls as $call) {
    if ($call[0] === 'fetchAll' && str_contains($call[1], "u.status = 'Active'")) {
        $allAudienceQueryFound = true;
    }
}
assertPushNotification($allAudienceQueryFound, 'All audience push delivery should include active users of every role.');
$audiencePushCount = count(array_filter(
    $audienceDatabase->calls,
    static fn(array $call): bool => $call[0] === 'fetchAll' && str_contains($call[1], 'FROM push_subscriptions WHERE user_id = ?')
));
$audienceTrackingCount = count(array_filter(
    $audienceDatabase->calls,
    static fn(array $call): bool => $call[0] === 'execute' && str_contains($call[1], "VALUES (?, ?, 'sent', NOW())")
));
assertPushNotification(
    $audiencePushCount === 2 && $audienceTrackingCount === 2,
    'Audience pushes should call the same direct send method as the test push and then record successful delivery.'
);

$osyDatabase = new PushNotificationTestDatabase();
$osyDatabase->audienceUsers = [['user_id' => 5]];
$osyDatabase->subscriptions = [[
    'id' => 51,
    'user_id' => 5,
    'endpoint' => 'https://push.example.test/user-5',
    'p256dh' => 'key-5',
    'auth' => 'auth-5',
]];
$osyService = new PushNotificationTestService($osyDatabase);
$osyService->reports = [new PushNotificationTestReport('https://push.example.test/user-5', true)];
assertPushNotification(
    $osyService->sendNotificationToAudience(203, 'OSY', null, 'OSY title', 'OSY message') === 1,
    'An OSY notification should be pushed immediately to subscribed youth users.'
);
$osyAudienceQueryFound = false;
foreach ($osyDatabase->calls as $call) {
    if ($call[0] === 'fetchAll' && str_contains($call[1], "u.role = 'youth'")) {
        $osyAudienceQueryFound = true;
    }
}
assertPushNotification($osyAudienceQueryFound, 'OSY push delivery should match the youth in-app audience.');

$roleDatabase = new PushNotificationTestDatabase();
$roleDatabase->audienceUsers = [['user_id' => 5]];
$roleDatabase->subscriptions = [[
    'id' => 51,
    'user_id' => 5,
    'endpoint' => 'https://push.example.test/user-5',
    'p256dh' => 'key-5',
    'auth' => 'auth-5',
]];
$roleService = new PushNotificationTestService($roleDatabase);
$roleService->reports = [new PushNotificationTestReport('https://push.example.test/user-5', true)];
assertPushNotification(
    $roleService->sendNotificationToAudience(204, 'Role', null, 'Role title', 'Role message') === 1,
    'Role-targeted notifications should be pushed immediately to subscribed accounts in the selected roles.'
);
$roleAudienceQueryFound = false;
foreach ($roleDatabase->calls as $call) {
    if (
        $call[0] === 'fetchAll'
        && str_contains($call[1], 'JOIN notification_role_recipients nrr ON nrr.role = u.role')
        && ($call[2] ?? []) === [204]
    ) {
        $roleAudienceQueryFound = true;
    }
}
assertPushNotification($roleAudienceQueryFound, 'Immediate role pushes should use the stored notification-role relation.');

$roleUnreadDatabase = new PushNotificationTestDatabase();
$roleUnreadService = new PushNotificationTestService($roleUnreadDatabase);
assertPushNotification(
    $roleUnreadService->sendUnreadNotifications(8, 'training_provider') === 0,
    'Role-targeted unread notifications should be considered for later push delivery.'
);
$roleUnreadQueryFound = false;
foreach ($roleUnreadDatabase->calls as $call) {
    if (
        $call[0] === 'fetchAll'
        && str_contains($call[1], "n.recipient_type = 'Role'")
        && in_array('training_provider', $call[2], true)
    ) {
        $roleUnreadQueryFound = true;
    }
}
assertPushNotification($roleUnreadQueryFound, 'Missed pushes should include role-targeted notifications for the current role.');

$handledMessages = [];
set_error_handler(static function (int $severity, string $message) use (&$handledMessages): bool {
    $handledMessages[] = $message;
    return true;
});
try {
    $mathNoticeResult = $service->runWithOptionalMathNoticeHandler(static function (): object {
        trigger_error(
            'It is highly recommended to install the GMP or BCMath extension to speed up calculations.',
            E_USER_NOTICE
        );
        return new stdClass();
    });
    assertPushNotification($mathNoticeResult instanceof stdClass, 'The optional math notice should not abort push setup.');
    assertPushNotification($handledMessages === [], 'The optional math notice should be handled locally.');

    $otherNoticeResult = $service->runWithOptionalMathNoticeHandler(static function (): object {
        trigger_error('Unrelated notice test', E_USER_NOTICE);
        return new stdClass();
    });
    assertPushNotification($otherNoticeResult instanceof stdClass, 'Unrelated notices should not abort the factory in this test.');
    assertPushNotification(
        $handledMessages === ['Unrelated notice test'],
        'Unrelated notices should still reach the application error handler.'
    );
} finally {
    restore_error_handler();
}

echo "Push notification service checks passed without network requests.\n";
