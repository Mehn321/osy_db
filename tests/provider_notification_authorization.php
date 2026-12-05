<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/EmailService.php';
require_once __DIR__ . '/../Classes/SmsService.php';
require_once __DIR__ . '/../Classes/PushNotificationService.php';
require_once __DIR__ . '/../Classes/Notification.php';
require_once __DIR__ . '/../Classes/ProviderNotificationService.php';

class ProviderNotificationTestDatabase extends Database
{
    public bool $approvedProvider = true;
    public bool $ownsOpportunity = true;
    public bool $includeContacts = false;
    public string $officialProviderKey = 'peso';
    public string $opportunityType = 'Job Opening';
    public array $savedMessages = [];
    public array $savedTypes = [];
    public array $statusRecipients = [];
    public array $recipientQueries = [];
    public string $auditMetadata = '';

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'FROM users WHERE id = ?')) {
            return $this->approvedProvider ? ['id' => 12, 'official_provider_key' => $this->officialProviderKey] : null;
        }
        if (str_contains($query, 'FROM opportunities WHERE id = ?')) {
            return $this->ownsOpportunity ? ['id' => 44, 'title' => 'Training', 'type' => $this->opportunityType, 'status' => 'Open', 'deadline' => null] : null;
        }
        return null;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (str_contains($query, 'FROM osy_matches m')) {
            $this->recipientQueries[] = [$query, $params, $types];
            if (str_contains($query, 'm.status = ?')) {
                return $this->statusRecipients;
            }
            if (end($params) === 1) {
                return [[
                    'match_id' => 1,
                    'osy_id' => 21,
                    'first_name' => 'Alex',
                    'last_name' => 'Youth',
                    'profile_email' => null,
                    'profile_phone' => null,
                    'user_id' => 31,
                    'user_email' => $this->includeContacts ? 'youth@example.test' : null,
                    'user_phone' => $this->includeContacts ? '09171234567' : null,
                    'opportunity_title' => 'Training',
                ]];
            }
        }
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        if (str_contains($query, 'INSERT INTO notifications')) {
            $this->savedMessages[] = $params[1] ?? '';
            $this->savedTypes[] = $params[2] ?? '';
        }
        if (str_contains($query, 'INSERT INTO audit_logs')) {
            $this->auditMetadata = (string) ($params[5] ?? '');
        }
        return 0;
    }

    public function lastInsertId()
    {
        return 100;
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
}

class ProviderNotificationEmailTestDouble extends EmailService
{
    public bool $succeeds = true;
    public array $messages = [];

    public function __construct()
    {
    }

    public function buildStyledEmail(string $title, string $message, ?string $ctaText = null, ?string $ctaUrl = null): string
    {
        return $title . $message . (string) $ctaText . (string) $ctaUrl;
    }

    public function send(string $to, string $subject, string $message, array $attachments = []): array
    {
        $this->messages[] = [$to, $subject, $message, $attachments];
        return ['success' => $this->succeeds, 'message' => $this->succeeds ? 'Email delivered.' : 'Email failed.'];
    }
}

class ProviderNotificationSmsTestDouble extends SmsService
{
    public bool $succeeds = true;
    public array $messages = [];

    public function __construct()
    {
    }

    public function send($to, $message, string $title = 'Notification')
    {
        $this->messages[] = [$to, $message, $title];
        return ['success' => $this->succeeds, 'message' => $this->succeeds ? 'SMS delivered.' : 'SMS failed.'];
    }
}

class ProviderNotificationPushTestDouble extends PushNotificationService
{
    public int $sendCalls = 0;

    public function __construct()
    {
    }

    public function sendNotificationToAudience(
        int $notificationId,
        string $recipientType,
        ?int $recipientId,
        string $title,
        string $message,
        ?string $url = null
    ): int {
        $this->sendCalls++;
        return 0;
    }
}

class TestableProviderNotificationService extends ProviderNotificationService
{
    private Database $testDatabase;
    public ProviderNotificationEmailTestDouble $email;
    public ProviderNotificationSmsTestDouble $sms;
    public ProviderNotificationPushTestDouble $push;

    public function __construct(Database $database)
    {
        parent::__construct($database);
        $this->testDatabase = $database;
        $this->email = new ProviderNotificationEmailTestDouble();
        $this->sms = new ProviderNotificationSmsTestDouble();
        $this->push = new ProviderNotificationPushTestDouble();
    }

    protected function createNotificationService(): Notification
    {
        return new Notification($this->testDatabase, $this->push);
    }

    protected function createEmailService(): EmailService
    {
        return $this->email;
    }

    protected function createSmsService(): SmsService
    {
        return $this->sms;
    }
}

function assertNotificationRejected(array $result, string $expected): void
{
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', $expected)) {
        throw new RuntimeException('Expected rejection containing: ' . $expected);
    }
}

$database = new ProviderNotificationTestDatabase();
$service = new TestableProviderNotificationService($database);
$channels = ['in_app' => true, 'email' => false, 'sms' => false];

$database->approvedProvider = false;
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, 'application_update'), 'approved provider');

$database->approvedProvider = true;
$database->ownsOpportunity = false;
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, 'application_update'), 'own opportunity');

$database->ownsOpportunity = true;
assertNotificationRejected($service->send(12, 44, 'invalid', [1], 'Update', 'Hello', $channels, 'Custom purpose'), 'Invalid provider notification audience');
assertNotificationRejected($service->send(12, 44, 'applicants', [999], 'Update', 'Hello', $channels, 'application_update'), 'not eligible');
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello {{name}}', $channels, 'application_update'), 'without placeholder variables');
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, '   '), 'purpose');
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, str_repeat('x', 256)), 'purpose');

$sent = $service->send(12, 44, 'applicants', [1], 'Update', 'Your application status has been updated.', $channels, 'Registration confirmation and next steps');
if (empty($sent['success']) || ($sent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected a valid in-system applicant notification to succeed.');
}
if ($service->push->sendCalls !== 0) {
    throw new RuntimeException('Provider in-app notifications must not block on synchronous Web Push delivery.');
}
if (!str_starts_with($database->savedMessages[0] ?? '', "From: PESO\n\n")) {
    throw new RuntimeException('Expected provider notifications to identify PESO as the sender.');
}
$auditMetadata = json_decode($database->auditMetadata, true);
if (($auditMetadata['purpose'] ?? null) !== 'Registration confirmation and next steps') {
    throw new RuntimeException('Expected the custom notification purpose to remain visible in the activity-log metadata.');
}

$database->opportunityType = 'Vocational Training';
$trainingSent = $service->send(12, 44, 'applicants', [1], 'Training update', 'Hello', $channels, 'training_details');
if (empty($trainingSent['success']) || ($trainingSent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected training details to be accepted for a training opportunity.');
}
if (end($database->savedTypes) !== 'Opportunity') {
    throw new RuntimeException('Training applicant notices must be categorized as opportunity notifications.');
}

$database->officialProviderKey = 'tesda';
$database->includeContacts = true;
$allChannels = ['in_app' => true, 'email' => true, 'sms' => true];
$tesdaSent = $service->send(
    12,
    44,
    'applicants',
    [1],
    'Training update',
    'Your training schedule is ready.',
    $allChannels,
    'Training schedule'
);
if (
    empty($tesdaSent['success'])
    || ($tesdaSent['channels']['in_app']['sent'] ?? 0) !== 1
    || ($tesdaSent['channels']['email']['sent'] ?? 0) !== 1
    || ($tesdaSent['channels']['sms']['sent'] ?? 0) !== 1
    || !str_starts_with(end($database->savedMessages), "From: TESDA\n\n")
    || !str_contains(end($service->email->messages)[2], 'From: TESDA')
    || !str_contains(end($service->sms->messages)[1], 'From: TESDA')
) {
    throw new RuntimeException('TESDA applicant notifications must reach all selected delivery channels with the TESDA sender label.');
}

$database->opportunityType = 'Job Opening';
$database->officialProviderKey = 'peso';
$pesoSent = $service->send(
    12,
    44,
    'applicants',
    [1],
    'Job update',
    'Your application is being reviewed.',
    $allChannels,
    'Application progress'
);
if (
    empty($pesoSent['success'])
    || ($pesoSent['channels']['in_app']['sent'] ?? 0) !== 1
    || ($pesoSent['channels']['email']['sent'] ?? 0) !== 1
    || ($pesoSent['channels']['sms']['sent'] ?? 0) !== 1
    || !str_starts_with(end($database->savedMessages), "From: PESO\n\n")
) {
    throw new RuntimeException('PESO applicant notifications must reach all selected delivery channels with the PESO sender label.');
}

$service->email->succeeds = false;
$emailFailure = $service->send(12, 44, 'applicants', [1], 'Job update', 'Update', ['in_app' => false, 'email' => true, 'sms' => false], 'Email test');
if (!empty($emailFailure['success']) || ($emailFailure['channels']['email']['failed'] ?? 0) !== 1) {
    throw new RuntimeException('A failed email-only delivery must be reported as a failure.');
}
$service->email->succeeds = true;
$service->sms->succeeds = false;
$smsFailure = $service->send(12, 44, 'applicants', [1], 'Job update', 'Update', ['in_app' => false, 'email' => false, 'sms' => true], 'SMS test');
if (!empty($smsFailure['success']) || ($smsFailure['channels']['sms']['failed'] ?? 0) !== 1) {
    throw new RuntimeException('A failed SMS-only delivery must be reported as a failure.');
}
$service->sms->succeeds = true;

$matchedSent = $service->send(12, 44, 'matched', [1], 'Job update', 'A job may suit you.', $channels, 'Matched job outreach');
$matchedQuery = end($database->recipientQueries);
if (
    empty($matchedSent['success'])
    || end($database->savedTypes) !== 'Match'
    || !str_contains($matchedQuery[0], "m.is_application = 0 AND m.match_score >= 70 AND p.verification_status = 'Verified'")
    || !str_starts_with(end($database->savedMessages), "From: PESO\n\n")
) {
    throw new RuntimeException('PESO matched-youth notifications must target verified matches and be categorized as match notifications.');
}
$database->opportunityType = 'Vocational Training';
assertNotificationRejected(
    $service->send(12, 44, 'matched', [1], 'Training update', 'Hello', $channels, 'Invalid matched audience'),
    'only for job opportunities'
);

$database->opportunityType = 'Scholarship';
$database->statusRecipients = [[
    'match_id' => 1,
    'osy_id' => 21,
    'first_name' => 'Alex',
    'last_name' => 'Youth',
    'profile_email' => null,
    'profile_phone' => null,
    'user_id' => 31,
    'user_email' => null,
    'user_phone' => null,
    'opportunity_title' => 'Training',
]];
$statusSent = $service->send(12, 44, 'status:Training Started', [], 'Status update', 'Your training has started.', $channels, 'Training progress update');
if (empty($statusSent['success']) || ($statusSent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected a status audience to deliver to all eligible applicants at that status.');
}
if (end($database->savedTypes) !== 'Opportunity') {
    throw new RuntimeException('Status-targeted applicant notices must be categorized as opportunity notifications.');
}
$statusQuery = end($database->recipientQueries);
if (
    !str_contains($statusQuery[0], 'm.is_application = 1 AND m.status = ?')
    || str_contains($statusQuery[0], 'm.id IN')
    || array_slice($statusQuery[1], -1) !== ['Training Started']
    || $statusQuery[2] !== 'iis'
) {
    throw new RuntimeException('Status audiences must query all applications at the selected status without requiring selected match IDs.');
}
$database->statusRecipients = [];
assertNotificationRejected(
    $service->send(12, 44, 'status:Training Started', [], 'Status update', 'Hello', $channels, 'Training progress update'),
    'No eligible applicants'
);
$database->statusRecipients = array_fill(0, 101, [
    'match_id' => 1,
    'osy_id' => 21,
    'first_name' => 'Alex',
    'last_name' => 'Youth',
    'profile_email' => null,
    'profile_phone' => null,
    'user_id' => 31,
    'user_email' => null,
    'user_phone' => null,
    'opportunity_title' => 'Training',
]);
assertNotificationRejected(
    $service->send(12, 44, 'status:Training Started', [], 'Status update', 'Hello', $channels, 'Training progress update'),
    'limited to 100 recipients'
);
$database->opportunityType = 'Job Opening';
assertNotificationRejected(
    $service->send(12, 44, 'status:Training Started', [], 'Status update', 'Hello', $channels, 'Training progress update'),
    'Invalid provider notification audience'
);

echo "Provider notification authorization checks passed.\n";