<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Notification.php';
require_once __DIR__ . '/../Classes/EmailService.php';
require_once __DIR__ . '/../Classes/SmsService.php';
require_once __DIR__ . '/../Classes/AttachmentService.php';
require_once __DIR__ . '/../Classes/EmploymentNotificationDeliveryService.php';

class EmploymentNotificationTestDatabase extends Database
{
    public function __construct()
    {
    }
}

class EmploymentNotificationTestNotification extends Notification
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
        return [
            'success' => $this->succeeds,
            'id' => 81,
            'message' => $this->succeeds ? 'Saved.' : 'In-app write failed.',
        ];
    }
}

class EmploymentNotificationTestEmail extends EmailService
{
    public bool $succeeds = true;
    public bool $throws = false;
    public array $messages = [];

    public function __construct()
    {
    }

    public function send(string $to, string $subject, string $message, array $attachments = []): array
    {
        $this->messages[] = [$to, $subject, $message, $attachments];
        if ($this->throws) {
            throw new RuntimeException('Mock email transport failure.');
        }
        return [
            'success' => $this->succeeds,
            'message' => $this->succeeds ? 'Email delivered.' : 'Brevo credentials are not configured.',
        ];
    }
}

class EmploymentNotificationTestSms extends SmsService
{
    public bool $succeeds = true;
    public bool $throws = false;
    public array $messages = [];

    public function __construct()
    {
    }

    public function send($to, $message, string $title = 'Notification')
    {
        $this->messages[] = [$to, $message, $title];
        if ($this->throws) {
            throw new RuntimeException('Mock SMS transport failure.');
        }
        return [
            'success' => $this->succeeds,
            'message' => $this->succeeds ? 'SMS accepted.' : 'Semaphore is not configured.',
        ];
    }
}

class EmploymentNotificationTestAttachmentService extends AttachmentService
{
    public array $copies = [];

    public function __construct()
    {
    }

    public function copyForEntity(
        array $sourceAttachments,
        string $entityType,
        int $entityId,
        int $uploadedBy,
        ?int $recipientUserId = null,
        bool $createPublicLink = false
    ): array {
        $this->copies[] = [$sourceAttachments, $entityType, $entityId, $uploadedBy, $recipientUserId, $createPublicLink];
        return array_map(static function (array $attachment) use ($recipientUserId): array {
            $copy = $attachment;
            $copy['id'] = 19;
            $copy['recipient_user_id'] = $recipientUserId;
            $copy['share_token'] = str_repeat('a', 64);
            return $copy;
        }, $sourceAttachments);
    }
}

class TestableEmploymentNotificationDeliveryService extends EmploymentNotificationDeliveryService
{
    public EmploymentNotificationTestNotification $notification;
    public EmploymentNotificationTestEmail $email;
    public EmploymentNotificationTestSms $sms;
    public EmploymentNotificationTestAttachmentService $attachments;

    public function __construct(Database $database)
    {
        parent::__construct($database);
        $this->notification = new EmploymentNotificationTestNotification();
        $this->email = new EmploymentNotificationTestEmail();
        $this->sms = new EmploymentNotificationTestSms();
        $this->attachments = new EmploymentNotificationTestAttachmentService();
    }

    protected function createNotificationService(): Notification
    {
        return $this->notification;
    }

    protected function createEmailService(): EmailService
    {
        return $this->email;
    }

    protected function createSmsService(): SmsService
    {
        return $this->sms;
    }

    protected function createAttachmentService(): AttachmentService
    {
        return $this->attachments;
    }
}

function assertEmploymentNotification(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$service = new TestableEmploymentNotificationDeliveryService(new EmploymentNotificationTestDatabase());
$recipients = [
    ['phone' => '09171234567', 'email' => 'alex@example.test', 'active_linked_user_id' => 21],
    ['phone' => null, 'email' => null, 'active_linked_user_id' => null],
];
$sourceAttachments = [[
    'id' => 19,
    'original_name' => 'schedule.pdf',
    'path' => 'C:\\private\\schedule.pdf',
]];
$success = $service->send(
    $recipients,
    'Application update',
    "From: PESO\n\nYour schedule is ready.",
    ['sms' => true, 'email' => true, 'in_app' => true],
    12,
    $sourceAttachments,
    'https://portal.example.test/api/download_attachment.php?id='
);
assertEmploymentNotification(
    $success['success']
        && $success['recipients_delivered'] === 1
        && $success['channels']['sms'] === ['sent' => 1, 'failed' => 0, 'skipped' => 1]
        && $success['channels']['email'] === ['sent' => 1, 'failed' => 0, 'skipped' => 1]
        && $success['channels']['in_app'] === ['sent' => 1, 'failed' => 0, 'skipped' => 1],
    'Selected channels should report accepted deliveries and unavailable contacts separately.'
);
assertEmploymentNotification(
    str_contains($service->sms->messages[0][1], 'schedule.pdf: https://portal.example.test/api/download_attachment.php?id=19&token=' . str_repeat('a', 64))
        && $service->email->messages[0][3][0]['name'] === 'schedule.pdf'
        && $service->notification->messages[0] === [
            21,
            'Application update',
            "From: PESO\n\nYour schedule is ready.",
            'Match',
            12,
        ]
        && $service->attachments->copies[0][4] === 21
        && $service->attachments->copies[0][5] === true,
    'Email attachments, SMS links, and private in-app attachment copies should reach the intended recipients.'
);

$service->sms->succeeds = false;
$partial = $service->send(
    [$recipients[0]],
    'Application update',
    'Please review your application.',
    ['sms' => true, 'email' => true, 'in_app' => false],
    12
);
assertEmploymentNotification(
    $partial['success']
        && $partial['channels']['sms']['failed'] === 1
        && $partial['channels']['email']['sent'] === 1
        && count($partial['errors']) === 1
        && str_contains($partial['errors'][0], 'Semaphore is not configured.'),
    'One failed channel should not prevent another selected channel from delivering, and its error must be preserved.'
);

$service->sms->succeeds = false;
$service->email->succeeds = false;
$service->notification->succeeds = false;
$failed = $service->send(
    [$recipients[0]],
    'Application update',
    'Please review your application.',
    ['sms' => true, 'email' => true, 'in_app' => true],
    12
);
assertEmploymentNotification(
    !$failed['success']
        && $failed['channels']['sms']['failed'] === 1
        && $failed['channels']['email']['failed'] === 1
        && $failed['channels']['in_app']['failed'] === 1
        && count(array_filter($failed['errors'], static fn(string $error): bool => str_contains($error, 'not configured'))) === 2,
    'Failed channels should report service diagnostics instead of claiming delivery.'
);

$service->sms->throws = true;
$service->email->throws = true;
$thrown = $service->send(
    [$recipients[0]],
    'Application update',
    'Please review your application.',
    ['sms' => true, 'email' => true, 'in_app' => false],
    12
);
assertEmploymentNotification(
    !$thrown['success']
        && $thrown['channels']['sms']['failed'] === 1
        && $thrown['channels']['email']['failed'] === 1
        && count($thrown['errors']) === 2,
    'A thrown external transport error should be reported without aborting the other channel.'
);

echo "Employment notification delivery checks passed without network requests.\n";
