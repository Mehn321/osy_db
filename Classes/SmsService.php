<?php

/**
 * Sends SMS through the Semaphore API.
 */
class SmsService
{
    private $semaphoreApiKey;

    public function __construct(?Database $database = null)
    {
        $this->semaphoreApiKey = '';
        if ($database) {
            $setting = $database->fetchOne(
                "SELECT setting_value FROM system_settings WHERE setting_key = 'semaphore_api_key' LIMIT 1"
            );
            $this->semaphoreApiKey = trim((string) ($setting['setting_value'] ?? ''));
        }
        if ($this->semaphoreApiKey === '') {
            $this->semaphoreApiKey = trim(getenv('SEMAPHORE_API_KEY') ?: '');
        }
    }

    /**
     * Send SMS via the configured gateway.
     * 
     * @param string $to Phone number
     * @param string $message Message content
     * @return array Success status and message
     */
    public function send($to, $message)
    {

        if (empty($to)) {
            return ['success' => false, 'message' => 'Recipient phone number is missing.'];
        }

        if ($this->semaphoreApiKey === '') {
            return ['success' => false, 'message' => 'Semaphore SMS is not configured. Enter the API key in LYDO Settings or set SEMAPHORE_API_KEY in the hosting environment.'];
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
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'apikey' => $this->semaphoreApiKey,
            'number' => $cleanPhone,
            'message' => $message,
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'message' => 'SMS queued successfully via Semaphore.'];
        }

        $failure = $httpCode > 0
            ? 'Semaphore SMS request failed with HTTP ' . $httpCode . '.'
            : 'Could not connect to Semaphore to send the SMS.';
        if ($curlError !== '') {
            $failure .= ' ' . $curlError;
        }
        return ['success' => false, 'message' => $failure];
    }
}
