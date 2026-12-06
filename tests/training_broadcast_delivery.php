<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Notification.php';
require_once __DIR__ . '/../Classes/EmailService.php';
require_once __DIR__ . '/../Classes/SmsService.php';
require_once __DIR__ . '/../Classes/TrainingBroadcastService.php';

class TrainingBroadcastTestDatabase extends Database
{
    public function __construct()
    {
    }
}

class TrainingBroadcastTestNotification extends Notification
{
    public bool $succeeds = true;
    public array $messages = [];

    public function __construct()
    {
    }

    public function sendToUser(
        int $user_id,
        string $title,
        string $message,
        string $type = 'System',
        ?int $created_by = null
    ) {
        $this->messages[] = [$user_id, $title, $message, $type, $created_by];
        return ['success' => $this->succeeds, 'message' => $this->succeeds ? 'Saved.' : 'Failed.'];
    }
}

class TrainingBroadcastTestSms extends SmsService
{
    public bool $succeeds = true;
    public array $messages = [];

    public function __construct()
    {
    }

    public function send($to, $message, string $title = 'Notification')
    {
        $this->messages[] = [$to, $message, $title];
        return ['success' => $this->succeeds, 'message' => $this->succeeds ? 'Accepted.' : 'Failed.'];
    }
}

class TrainingBroadcastTestEmail extends EmailService
{
    public bool $succeeds = true;
    public array $messages = [];

    public function __construct()
    {
    }

    public function send(string $to, string $subject, string $message, array $attachments = []): array
    {
        $this->messages[] = [$to, $subject, $message, $attachments];
        return ['success' => $this->succeeds, 'message' => $this->succeeds ? 'Sent.' : 'Failed.'];
    }
}

class TestableTrainingBroadcastService extends TrainingBroadcastService
{
    public function __construct(
        Database $database,
        private TrainingBroadcastTestNotification $notification,
        private TrainingBroadcastTestSms $sms,
        private TrainingBroadcastTestEmail $email
    ) {
        parent::__construct($database);
    }

    protected function createNotificationService(): Notification
    {
        return $this->notification;
    }

    protected function createSmsService(): SmsService
    {
        return $this->sms;
    }

    protected function createEmailService(): EmailService
    {
        return $this->email;
    }
}

function assertTrainingBroadcast(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$notification = new TrainingBroadcastTestNotification();
$sms = new TrainingBroadcastTestSms();
$email = new TrainingBroadcastTestEmail();
$service = new TestableTrainingBroadcastService(new TrainingBroadcastTestDatabase(), $notification, $sms, $email);
$recipients = [
    [
        'id' => 101,
        'active_linked_user_id' => 5,
        'first_name' => 'Ari',
        'phone' => '09171234567',
        'email' => 'ari@example.test',
    ],
    [
        'id' => 102,
        'active_linked_user_id' => 5,
        'first_name' => 'Ari duplicate',
        'phone' => '09171234567',
        'email' => 'ari@example.test',
    ],
    [
        'id' => 103,
        'active_linked_user_id' => null,
        'first_name' => 'Bea',
        'phone' => '09179876543',
        'email' => 'bea@example.test',
    ],
];

$sent = $service->send(
    $recipients,
    'Welding Course',
    'Hello, apply for this training opportunity.',
    true,
    true,
    44
);
assertTrainingBroadcast(
    $sent['success']
        && $sent['recipients'] === 2
        && $sent['channels']['sms']['sent'] === 2
        && $sent['channels']['email']['sent'] === 2
        && $sent['channels']['in_app']['sent'] === 1
        && $sent['channels']['in_app']['skipped'] === 1,
    'Training broadcasts should report actual per-channel delivery and avoid sending twice to the same linked account.'
);
assertTrainingBroadcast(
    $notification->messages === [[5, 'Training Broadcast: Welding Course', 'Hello, apply for this training opportunity.', 'Opportunity', 44]],
    'In-app training notices should be targeted to each active linked youth account with the sender recorded.'
);
assertTrainingBroadcast(
    str_contains($sms->messages[1][1], 'Hello, apply for this training opportunity.')
        && str_contains($email->messages[1][2], 'Hello, apply for this training opportunity.'),
    'External training messages should use complete plain-text messages.'
);

$sms->succeeds = false;
$email->succeeds = false;
$partial = $service->send([$recipients[0]], 'Welding Course', 'There is a new training update.', true, true, 44);
assertTrainingBroadcast(
    $partial['success']
        && str_contains($partial['message'], 'partially delivered')
        && $partial['channels']['sms']['failed'] === 1
        && $partial['channels']['email']['failed'] === 1
        && $partial['channels']['in_app']['sent'] === 1,
    'A successful in-app send should be reported as partial when the selected external channels fail.'
);

$notification->succeeds = false;
$failed = $service->send([$recipients[2]], 'Welding Course', 'Update.', true, true, 44);
assertTrainingBroadcast(
    !$failed['success']
        && $failed['channels']['sms']['failed'] === 1
        && $failed['channels']['email']['failed'] === 1
        && $failed['channels']['in_app']['skipped'] === 1,
    'A broadcast with no successful delivery should be reported as a failure.'
);

$unavailable = $service->send([['id' => 104, 'first_name' => 'Cal']], 'Welding Course', 'Update.', true, true, 44);
assertTrainingBroadcast(
    !$unavailable['success']
        && $unavailable['channels']['sms']['skipped'] === 1
        && $unavailable['channels']['email']['skipped'] === 1
        && $unavailable['channels']['in_app']['skipped'] === 1,
    'Recipients without contact details or an active account should be reported as skipped, not delivered.'
);

echo "Training broadcast delivery checks passed.\n";
