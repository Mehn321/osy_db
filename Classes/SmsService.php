 <?php

/**
 * Sends SMS through Semaphore, with Traccar Cloud as a fallback.
 */
class SmsService
{
    private string $semaphoreApiKey = '';
    private string $semaphoreSenderName = '';
    private string $traccarToken = '';

    public function __construct(?Database $database = null)
    {
        if ($database) {
            $setting = $database->fetchOne(
                "SELECT setting_value FROM system_settings WHERE setting_key = 'semaphore_api_key' LIMIT 1"
            );
            $this->semaphoreApiKey = trim((string) ($setting['setting_value'] ?? ''));

            $traccarSetting = $database->fetchOne(
                "SELECT setting_value FROM system_settings WHERE setting_key = 'traccar_token' LIMIT 1"
            );
            $this->traccarToken = trim((string) ($traccarSetting['setting_value'] ?? ''));
        }
        if ($this->semaphoreApiKey === '') {
            $this->semaphoreApiKey = trim((string) (getenv('SEMAPHORE_API_KEY') ?: ($_ENV['SEMAPHORE_API_KEY'] ?? $_SERVER['SEMAPHORE_API_KEY'] ?? '')));
        }
        if ($this->semaphoreSenderName === '') {
            $this->semaphoreSenderName = trim((string) (getenv('SEMAPHORE_SENDER_NAME') ?: ($_ENV['SEMAPHORE_SENDER_NAME'] ?? $_SERVER['SEMAPHORE_SENDER_NAME'] ?? '')));
        }
        if ($this->traccarToken === '') {
            $this->traccarToken = trim((string) (
                getenv('TRACCAR_SMS_TOKEN')
                ?: ($_ENV['TRACCAR_SMS_TOKEN'] ?? $_SERVER['TRACCAR_SMS_TOKEN'] ?? '')
                ?: getenv('SMS_API_TOKEN')
                ?: ($_ENV['SMS_API_TOKEN'] ?? $_SERVER['SMS_API_TOKEN'] ?? '')
            ));
        }
    }

    /**
     * Send SMS via the configured gateway.
     * 
     * @param string $to Phone number
     * @param string $message Message content
     * @return array Success status and message
     */
    public function send($to, $message, string $title = 'Notification')
    {

        if (empty($to)) {
            return ['success' => false, 'message' => 'Recipient phone number is missing.'];
        }

        $cleanPhone = preg_replace('/\D+/', '', $to) ?? '';
        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '63' . substr($cleanPhone, 1);
        } elseif (!str_starts_with($cleanPhone, '63')) {
            $cleanPhone = '63' . $cleanPhone;
        }

        if ($cleanPhone === '' || strlen($cleanPhone) < 10) {
            return ['success' => false, 'message' => 'Enter a valid recipient phone number.'];
        }

        $formattedMessage = $this->formatMessage((string) $title, (string) $message);

        if ($this->semaphoreApiKey !== '') {
            $semaphoreResult = $this->sendSemaphoreRequest($cleanPhone, $formattedMessage);
            if ($semaphoreResult['success']) {
                return $semaphoreResult;
            }
        } else {
            $semaphoreResult = [
                'success' => false,
                'message' => 'Semaphore SMS is not configured. Enter the API key in LYDO Settings or set SEMAPHORE_API_KEY in the hosting environment.',
            ];
        }

        if ($this->traccarToken === '') {
            return $semaphoreResult;
        }

        $traccarResult = $this->sendTraccarRequest($cleanPhone, $formattedMessage);
        if ($traccarResult['success']) {
            return [
                'success' => true,
                'message' => 'SMS accepted by Traccar fallback for delivery.',
            ];
        }

        return [
            'success' => false,
            'message' => $semaphoreResult['message'] . ' Traccar fallback also failed: ' . $traccarResult['message'],
        ];
    }

    private function formatMessage(string $title, string $message): string
    {
        $title = trim($title);
        $message = trim($message);

        return "PanaonYouthPortal:\n\n"
            . ($title !== '' ? $title : 'Notification')
            . "\n\n"
            . $message;
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function sendSemaphoreRequest(string $number, string $message): array
    {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'message' => 'SMS delivery is unavailable because the cURL extension is not enabled.'];
        }

        $ch = curl_init('https://api.semaphore.co/api/v4/messages');
        if ($ch === false) {
            return ['success' => false, 'message' => 'Unable to initialize the Semaphore SMS request.'];
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($this->getRequestParameters($number, $message)));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
            return $this->interpretApiResponse($response);
        }

        $failure = $httpCode > 0
            ? 'Semaphore SMS request failed with HTTP ' . $httpCode . '.'
            : 'Could not connect to Semaphore to send the SMS.';
        $providerError = $response !== false ? $this->getProviderError($response) : '';
        if ($providerError !== '') {
            $failure .= ' ' . $providerError;
        } elseif ($httpCode >= 500) {
            $failure .= ' Check the API key, registered sender name, and Semaphore account status, then try again.';
        }
        if ($curlError !== '') {
            $failure .= ' ' . $curlError;
        }
        return ['success' => false, 'message' => $failure];
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function sendTraccarRequest(string $number, string $message): array
    {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'message' => 'SMS delivery is unavailable because the cURL extension is not enabled.'];
        }

        $ch = curl_init('https://www.traccar.org/sms/');
        if ($ch === false) {
            return ['success' => false, 'message' => 'Unable to initialize the Traccar SMS request.'];
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            'to' => $number,
            'message' => $message,
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: ' . $this->traccarToken,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response !== false && ($httpCode === 200 || $httpCode === 202)) {
            return ['success' => true, 'message' => ''];
        }

        $failure = $httpCode > 0
            ? 'Traccar SMS request failed with HTTP ' . $httpCode . '.'
            : 'Could not connect to Traccar to send the SMS.';
        if ($curlError !== '') {
            $failure .= ' ' . $curlError;
        }
        return ['success' => false, 'message' => $failure];
    }

    /**
     * @return array{apikey: string, number: string, message: string, sendername?: string}
     */
    private function getRequestParameters(string $number, string $message): array
    {
        $parameters = [
            'apikey' => $this->semaphoreApiKey,
            'number' => $number,
            'message' => $message,
        ];
        if ($this->semaphoreSenderName !== '') {
            $parameters['sendername'] = $this->semaphoreSenderName;
        }
        return $parameters;
    }

    /**
     * Interpret Semaphore's documented array of per-message results.
     *
     * @return array{success: bool, message: string}
     */
    private function interpretApiResponse(string $response): array
    {
        $decodedResponse = json_decode($response, true);
        if (!is_array($decodedResponse) || !array_is_list($decodedResponse) || $decodedResponse === []) {
            $providerError = $this->getProviderError($response);
            return [
                'success' => false,
                'message' => $providerError !== ''
                    ? 'Semaphore rejected the SMS request: ' . $providerError
                    : 'Semaphore returned an unexpected response. Check the API key, sender name, and account status.',
            ];
        }

        $statuses = [];
        foreach ($decodedResponse as $messageResult) {
            if (!is_array($messageResult) || !isset($messageResult['status']) || !is_scalar($messageResult['status'])) {
                return [
                    'success' => false,
                    'message' => 'Semaphore returned an unexpected message status. Check the API key, sender name, and account status.',
                ];
            }
            $statuses[] = strtolower(trim((string) $messageResult['status']));
        }

        if (array_diff($statuses, ['queued', 'pending', 'sent']) === []) {
            return ['success' => true, 'message' => 'SMS accepted by Semaphore for delivery.'];
        }

        $failed = in_array('failed', $statuses, true);
        $refunded = in_array('refunded', $statuses, true);
        if ($failed || $refunded) {
            $statusMessage = $failed && $refunded
                ? 'Failed and refunded'
                : ($failed ? 'Failed' : 'Refunded');
            return [
                'success' => false,
                'message' => 'Semaphore reported SMS status ' . $statusMessage . '. Check the recipient number, sender name, and account status.',
            ];
        }

        return [
            'success' => false,
            'message' => 'Semaphore returned an unexpected message status. Check the API key, sender name, and account status.',
        ];
    }

    private function getProviderError(string $response): string
    {
        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return '';
        }

        $details = [];
        foreach (['message', 'error', 'errors'] as $key) {
            if (isset($decoded[$key])) {
                $value = $decoded[$key];
                $details[] = is_scalar($value)
                    ? (string) $value
                    : implode(', ', array_map('strval', array_filter((array) $value, 'is_scalar')));
            }
        }
        if ($details === [] && !array_is_list($decoded)) {
            foreach ($decoded as $field => $messages) {
                if (strtolower((string) $field) === 'apikey') {
                    $details[] = 'API key was rejected or is missing.';
                    continue;
                }
                $fieldMessages = is_array($messages) ? $messages : [$messages];
                foreach ($fieldMessages as $message) {
                    if (is_scalar($message)) {
                        $details[] = (string) $field . ': ' . (string) $message;
                    }
                }
            }
        }

        $detail = trim(strip_tags(implode('; ', $details)));
        $detail = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $detail) ?? '';
        return substr($detail, 0, 240);
    }
}