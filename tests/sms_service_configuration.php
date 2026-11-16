<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/SmsService.php';

class SmsSettingsTestDatabase extends Database
{
    private ?string $apiKey;
    private ?string $senderName;

    public function __construct(?string $apiKey, ?string $senderName = null)
    {
        $this->apiKey = $apiKey;
        $this->senderName = $senderName;
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, "setting_key = 'semaphore_api_key'") && $this->apiKey !== null) {
            return ['setting_value' => $this->apiKey];
        }
        if (str_contains($query, "setting_key = 'semaphore_sender_name'") && $this->senderName !== null) {
            return ['setting_value' => $this->senderName];
        }
        return null;
    }
}

class SmsServiceFallbackTestDouble extends SmsService
{
    public array $attempts = [];
    public array $sentMessages = [];
    public array $semaphoreResult = ['success' => false, 'message' => 'Semaphore rejected the sender name.'];

    protected function sendSemaphoreRequest(string $number, string $message): array
    {
        $this->attempts[] = 'semaphore';
        $this->sentMessages[] = $message;
        return $this->semaphoreResult;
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

putenv('SEMAPHORE_SENDER_NAME=');
$databaseSenderService = new SmsService(new SmsSettingsTestDatabase('stored-key', 'TestSender'));
$requestParameters = (new ReflectionMethod(SmsService::class, 'getRequestParameters'))
    ->invoke($databaseSenderService, '639123456789', 'Hello');
assertSmsConfiguration(
    !array_key_exists('sendername', $requestParameters),
    'SmsService should ignore a sender name saved in system settings.'
);

putenv('SEMAPHORE_SENDER_NAME=EnvSender');
$environmentSenderService = new SmsService();
$requestParameters = (new ReflectionMethod(SmsService::class, 'getRequestParameters'))
    ->invoke($environmentSenderService, '639123456789', 'Hello');
assertSmsConfiguration(
    ($requestParameters['sendername'] ?? '') === 'EnvSender',
    'SmsService should support an environment-configured sender name.'
);
putenv('SEMAPHORE_SENDER_NAME=');

$notConfigured = (new SmsService(new SmsSettingsTestDatabase(null)))->send('09123456789', 'test');
assertSmsConfiguration(
    str_contains($notConfigured['message'], 'not configured'),
    'SmsService should clearly report missing credentials.'
);

$semaphoreFirstService = new SmsServiceFallbackTestDouble(new SmsSettingsTestDatabase('stored-key'));
$semaphoreFirstService->semaphoreResult = ['success' => true, 'message' => 'SMS accepted by Semaphore for delivery.'];
$semaphoreFirstResult = $semaphoreFirstService->send('09123456789', 'Body text', 'Test Title');
assertSmsConfiguration(
    $semaphoreFirstResult['success']
        && $semaphoreFirstService->attempts === ['semaphore']
        && $semaphoreFirstService->sentMessages === ["PanaonYouthPortal:\n\nTest Title\n\nBody text"],
    'SmsService should not attempt another provider after Semaphore succeeds.'
);

$getProviderError = new ReflectionMethod(SmsService::class, 'getProviderError');
$validationError = $getProviderError->invoke(
    new SmsService(),
    '{"apikey":["The apikey field is invalid."],"sendername":["No sender name is registered."]}'
);
assertSmsConfiguration(
    str_contains($validationError, 'API key was rejected or is missing.')
        && str_contains($validationError, 'No sender name is registered.')
        && !str_contains($validationError, 'stored-key')
        && !str_contains($validationError, 'environment-key'),
    'Semaphore error details should be actionable without exposing API credentials.'
);

$interpretApiResponse = new ReflectionMethod(SmsService::class, 'interpretApiResponse');
$smsService = new SmsService();
foreach (['Queued', 'Pending', 'Sent'] as $status) {
    $result = $interpretApiResponse->invoke($smsService, json_encode([['status' => $status]]));
    assertSmsConfiguration(
        $result['success'],
        "Semaphore {$status} status should be treated as an accepted message."
    );
}

foreach (['Failed', 'Refunded'] as $status) {
    $result = $interpretApiResponse->invoke($smsService, json_encode([['status' => $status]]));
    assertSmsConfiguration(
        !$result['success'] && str_contains($result['message'], $status),
        "Semaphore {$status} status should be reported clearly as a failure."
    );
}

echo "SMS configuration checks passed without sending requests.\n";
