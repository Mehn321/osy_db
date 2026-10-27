<?php

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class PushNotificationService
{
    private Database $db;

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    public function isConfigured(): bool
    {
        return class_exists(WebPush::class)
            && $this->configurationValue('VAPID_SUBJECT') !== ''
            && $this->configurationValue('VAPID_PUBLIC_KEY') !== ''
            && $this->configurationValue('VAPID_PRIVATE_KEY') !== '';
    }

    public function getPublicKey(): ?string
    {
        return $this->isConfigured() ? $this->configurationValue('VAPID_PUBLIC_KEY') : null;
    }

    public function saveSubscription(int $userId, array $data): array
    {
        $endpoint = trim((string) ($data['endpoint'] ?? ''));
        $keys = $data['keys'] ?? [];
        $p256dh = trim((string) ($keys['p256dh'] ?? ''));
        $auth = trim((string) ($keys['auth'] ?? ''));

        if ($userId < 1 || $endpoint === '' || $p256dh === '' || $auth === '') {
            return ['success' => false, 'message' => 'A valid push subscription is required.'];
        }

        try {
            $existing = $this->db->fetchOne(
                'SELECT id FROM push_subscriptions WHERE user_id = ? AND endpoint = ? LIMIT 1',
                [$userId, $endpoint],
                'is'
            );
            if ($existing) {
                $this->db->execute(
                    'UPDATE push_subscriptions SET p256dh = ?, auth = ?, updated_at = NOW() WHERE id = ?',
                    [$p256dh, $auth, (int) $existing['id']],
                    'ssi'
                );
            } else {
                $this->db->execute(
                    'INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, created_at) VALUES (?, ?, ?, ?, NOW())',
                    [$userId, $endpoint, $p256dh, $auth],
                    'isss'
                );
            }
            return ['success' => true, 'message' => 'Push notifications enabled.'];
        } catch (Throwable $e) {
            error_log('Unable to save push subscription: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to save the push subscription.'];
        }
    }

    public function removeSubscription(int $userId, string $endpoint): array
    {
        if ($userId < 1 || trim($endpoint) === '') {
            return ['success' => false, 'message' => 'A valid push endpoint is required.'];
        }
        try {
            $this->db->execute(
                'DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?',
                [$userId, trim($endpoint)],
                'is'
            );
            return ['success' => true, 'message' => 'Push notifications disabled.'];
        } catch (Throwable $e) {
            error_log('Unable to remove push subscription: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to disable push notifications.'];
        }
    }

    public function sendToUser(int $userId, string $title, string $message, ?string $url = null): void
    {
        if (!$this->isConfigured()) {
            return;
        }

        $subscriptions = $this->db->fetchAll(
            'SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = ?',
            [$userId],
            'i'
        );
        if (!$subscriptions) {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => $this->configurationValue('VAPID_SUBJECT'),
                    'publicKey' => $this->configurationValue('VAPID_PUBLIC_KEY'),
                    'privateKey' => $this->configurationValue('VAPID_PRIVATE_KEY'),
                ],
            ]);
            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $subscription['endpoint'],
                        'publicKey' => $subscription['p256dh'],
                        'authToken' => $subscription['auth'],
                    ]),
                    json_encode([
                        'title' => $title,
                        'message' => $message,
                        'url' => $url ?: $this->notificationUrl(),
                    ], JSON_THROW_ON_ERROR)
                );
            }

            $subscriptionIds = [];
            foreach ($subscriptions as $subscription) {
                $subscriptionIds[$subscription['endpoint']] = (int) $subscription['id'];
            }
            foreach ($webPush->flush() as $report) {
                if (!$report->isSuccess() && $report->isSubscriptionExpired()) {
                    $subscriptionId = $subscriptionIds[$report->getEndpoint()] ?? 0;
                    if ($subscriptionId < 1) {
                        continue;
                    }
                    $this->db->execute(
                        'DELETE FROM push_subscriptions WHERE id = ?',
                        [$subscriptionId],
                        'i'
                    );
                }
            }
        } catch (Throwable $e) {
            error_log('Push delivery failed: ' . $e->getMessage());
        }
    }

    private function notificationUrl(): string
    {
        $path = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $base = preg_replace('#/(api|pages)$#', '', $path);
        return ($base ?: '') . '/pages/my-notifications.php';
    }

    private function configurationValue(string $key): string
    {
        if (function_exists('getConfiguredValue')) {
            return trim((string) getConfiguredValue($key, ''));
        }

        $value = getenv($key);
        return $value === false ? '' : trim((string) $value);
    }
}
