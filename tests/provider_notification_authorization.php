<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/ProviderNotificationService.php';

class ProviderNotificationTestDatabase extends Database
{
    public bool $approvedProvider = true;
    public bool $ownsOpportunity = true;
    public string $opportunityType = 'Job Opening';
    public array $savedMessages = [];
    public array $statusRecipients = [];
    public array $recipientQueries = [];
    public string $auditMetadata = '';

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'FROM users WHERE id = ?')) {
            return $this->approvedProvider ? ['id' => 12, 'official_provider_key' => 'peso'] : null;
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
                    'user_email' => null,
                    'user_phone' => null,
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

function assertNotificationRejected(array $result, string $expected): void
{
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', $expected)) {
        throw new RuntimeException('Expected rejection containing: ' . $expected);
    }
}

$database = new ProviderNotificationTestDatabase();
$service = new ProviderNotificationService($database);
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