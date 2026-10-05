<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/ProviderNotificationService.php';

class ProviderNotificationTestDatabase extends Database
{
    public bool $approvedProvider = true;
    public bool $ownsOpportunity = true;

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'FROM users WHERE id = ?')) {
            return $this->approvedProvider ? ['id' => 12] : null;
        }
        if (str_contains($query, 'FROM opportunities WHERE id = ?')) {
            return $this->ownsOpportunity ? ['id' => 44, 'title' => 'Training', 'status' => 'Open', 'deadline' => null] : null;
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
}

function assertNotificationRejected(array $result, string $expected): void
{
    if (!empty($result['success']) || !str_contains($result['message'] ?? '', $expected)) {
        throw new RuntimeException('Expected rejection containing: ' . $expected);
    }
}

$database = new ProviderNotificationTestDatabase();
$service = new ProviderNotificationService($database);
$channels = ['in_app' => true, 'push' => false, 'email' => false, 'sms' => false];

$database->approvedProvider = false;
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels), 'approved provider');

$database->approvedProvider = true;
$database->ownsOpportunity = false;
assertNotificationRejected($service->send(12, 44, 'applicants', [1], 'Update', 'Hello', $channels), 'own opportunity');

$database->ownsOpportunity = true;
assertNotificationRejected($service->send(12, 44, 'applicants', [999], 'Update', 'Hello', $channels), 'not eligible');

$sent = $service->send(12, 44, 'applicants', [1], 'Update', 'Hello {{name}} about {{opportunity}}', $channels);
if (empty($sent['success']) || ($sent['channels']['in_app']['sent'] ?? 0) !== 1) {
    throw new RuntimeException('Expected a valid in-system applicant notification to succeed.');
}

echo "Provider notification authorization checks passed.\n";