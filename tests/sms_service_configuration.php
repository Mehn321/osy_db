<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/SmsService.php';

class SmsSettingsTestDatabase extends Database
{
    private ?string $apiKey;

    public function __construct(?string $apiKey)
    {
        $this->apiKey = $apiKey;
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, "setting_key = 'semaphore_api_key'") && $this->apiKey !== null) {
            return ['setting_value' => $this->apiKey];
        }
        return null;
    }
}

function assertSmsConfiguration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

putenv('SEMAPHORE_API_KEY=');
$databaseConfigured = (new SmsService(new SmsSettingsTestDatabase('stored-key')))->send('invalid', 'test');
assertSmsConfiguration(
    str_contains($databaseConfigured['message'], 'valid recipient'),
    'SmsService should load a Semaphore key saved in system settings.'
);

putenv('SEMAPHORE_API_KEY=environment-key');
$environmentConfigured = (new SmsService())->send('invalid', 'test');
assertSmsConfiguration(
    str_contains($environmentConfigured['message'], 'valid recipient'),
    'SmsService should use the environment key when no database key is provided.'
);

putenv('SEMAPHORE_API_KEY=');
$notConfigured = (new SmsService(new SmsSettingsTestDatabase(null)))->send('09123456789', 'test');
assertSmsConfiguration(
    str_contains($notConfigured['message'], 'not configured'),
    'SmsService should clearly report missing credentials.'
);

echo "SMS configuration checks passed without sending requests.\n";
