<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/ProviderNotificationService.php';

class ProviderNotificationTestDatabase extends Database
{
    public bool $approvedProvider = true;
    public bool $ownsOpportunity = true;
    public string $opportunityType = 'Job Opening';

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'FROM users WHERE id = ?')) {
            return $this->approvedProvider ? ['id' => 12] : null;
        }
        if (str_contains($query, 'FROM opportunities WHERE id = ?')) {
            return $this->ownsOpportunity ? ['id' => 44, 'title' => 'Training', 'type' => $this->opportunityType, 'status' => 'Open', 'deadline' => null] : null;
        }
        return null;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (str_contains($query, 'FROM osy_matches m') && end($params) === 1) {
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
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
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
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, 'opportunity_outreach'), 'not available');
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, 'training_details'), 'vocational training');
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, 'scholarship_details'), 'scholarship opportunities');
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels, 'not_a_purpose'), 'not available');
assertNotificationRejected($service->send(12, 44, 'matched', [1], 'Update', 'Hello', $channels, 'application_update'), 'not available');
assertNotificationRejected($service->send(12, 44, 'applicants', [999], 'Update', 'Hello', $channels, 'application_update'), 'not eligible');

$sent = $service->send(12, 44, 'applicants', [1], 'Update', 'Hello {{name}} about {{opportunity}}', $channels, 'application_update');
if (empty($sent['success']) || ($sent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected a valid in-system applicant notification to succeed.');
}

$database->opportunityType = 'Vocational Training';
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Interview', 'Hello', $channels, 'interview_invitation'), 'Interview invitations');
$trainingSent = $service->send(12, 44, 'applicants', [1], 'Training update', 'Hello', $channels, 'training_details');
if (empty($trainingSent['success']) || ($trainingSent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected training details to be accepted for a training opportunity.');
}

$database->opportunityType = 'Scholarship';
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Training update', 'Hello', $channels, 'training_details'), 'vocational training');
$scholarshipSent = $service->send(12, 44, 'applicants', [1], 'Scholarship update', 'Hello', $channels, 'scholarship_details');
if (empty($scholarshipSent['success']) || ($scholarshipSent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected scholarship details to be accepted for a scholarship opportunity.');
}

echo "Provider notification authorization checks passed.\n";