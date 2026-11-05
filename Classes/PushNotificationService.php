<?php

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class PushNotificationService
{
    private Database $db;
    private static bool $deliveryTableReady = false;
    private static bool $missingMathExtensionNoticeLogged = false;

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

    public function sendToUser(int $userId, string $title, string $message, ?string $url = null): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        try {
            $subscriptions = $this->db->fetchAll(
                'SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = ?',
                [$userId],
                'i'
            );
            if (!$subscriptions) {
                return false;
            }

            $webPush = $this->createWebPush([
                'VAPID' => [
                    'subject' => $this->configurationValue('VAPID_SUBJECT'),
                    'publicKey' => $this->configurationValue('VAPID_PUBLIC_KEY'),
                    'privateKey' => $this->configurationValue('VAPID_PRIVATE_KEY'),
                ],
            ]);
            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(
                    $this->createSubscription([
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

            $delivered = false;
            $subscriptionIds = [];
            foreach ($subscriptions as $subscription) {
                $subscriptionIds[$subscription['endpoint']] = (int) $subscription['id'];
            }
            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    $delivered = true;
                } else {
                    error_log('Web Push delivery failed: ' . $report->getReason());
                    if ($report->isSubscriptionExpired()) {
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
            }
            return $delivered;
        } catch (Throwable $e) {
            error_log('Push delivery failed: ' . $e->getMessage());
            return false;
        }
    }

    public function sendNotificationOnce(
        int $notificationId,
        int $userId,
        string $title,
        string $message,
        ?string $url = null
    ): bool {
        if ($notificationId < 1 || $userId < 1 || !$this->isConfigured()) {
            return false;
        }

        try {
            $this->ensureDeliveryTable();
            $this->db->execute(
                "DELETE FROM push_notification_deliveries
                 WHERE notification_id = ? AND user_id = ? AND status = 'processing'
                   AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)",
                [$notificationId, $userId],
                'ii'
            );
            $claimed = $this->db->execute(
                "INSERT IGNORE INTO push_notification_deliveries
                    (notification_id, user_id, status, updated_at)
                 VALUES (?, ?, 'processing', NOW())",
                [$notificationId, $userId],
                'ii'
            );
            if ($claimed !== 1) {
                return false;
            }

            if (!$this->sendToUser($userId, $title, $message, $url)) {
                $this->releaseDeliveryClaim($notificationId, $userId);
                return false;
            }

            $this->db->execute(
                "UPDATE push_notification_deliveries
                 SET status = 'sent', updated_at = NOW()
                 WHERE notification_id = ? AND user_id = ?",
                [$notificationId, $userId],
                'ii'
            );
            return true;
        } catch (Throwable $e) {
            error_log('Unable to deliver pending push notification: ' . $e->getMessage());
            $this->releaseDeliveryClaim($notificationId, $userId);
            return false;
        }
    }

    public function sendNotificationToAudience(
        int $notificationId,
        string $recipientType,
        ?int $recipientId,
        string $title,
        string $message,
        ?string $url = null
    ): int {
        if ($notificationId < 1 || !$this->isConfigured()) {
            return 0;
        }

        try {
            if ($recipientType === 'Specific') {
                $userIds = $recipientId !== null && $recipientId > 0 ? [$recipientId] : [];
            } elseif ($recipientType === 'OSY') {
                $userIds = array_column($this->db->fetchAll(
                    "SELECT DISTINCT ps.user_id
                     FROM push_subscriptions ps
                     JOIN users u ON u.id = ps.user_id
                     WHERE u.role = 'youth'
                       AND u.status = 'Active'
                       AND COALESCE(u.is_active, 1) = 1"
                ), 'user_id');
            } elseif ($recipientType === 'All') {
                $userIds = array_column($this->db->fetchAll(
                    "SELECT DISTINCT ps.user_id
                     FROM push_subscriptions ps
                     JOIN users u ON u.id = ps.user_id
                     WHERE u.status = 'Active'
                       AND COALESCE(u.is_active, 1) = 1"
                ), 'user_id');
            } elseif ($recipientType === 'Role') {
                $userIds = array_column($this->db->fetchAll(
                    "SELECT DISTINCT ps.user_id
                     FROM push_subscriptions ps
                     JOIN users u ON u.id = ps.user_id
                     JOIN notification_role_recipients nrr ON nrr.role = u.role
                     WHERE nrr.notification_id = ?
                       AND u.status = 'Active'
                       AND COALESCE(u.is_active, 1) = 1",
                    [$notificationId],
                    'i'
                ), 'user_id');
            } else {
                return 0;
            }

            $delivered = 0;
            foreach (array_unique(array_map('intval', $userIds)) as $userId) {
                if ($this->sendNotificationOnce($notificationId, $userId, $title, $message, $url)) {
                    $delivered++;
                }
            }
            return $delivered;
        } catch (Throwable $e) {
            error_log('Unable to deliver push notification to its audience: ' . $e->getMessage());
            return 0;
        }
    }

    public function sendUnreadNotifications(int $userId, string $role): int
    {
        if ($userId < 1 || !$this->isConfigured()) {
            return 0;
        }

        $this->ensureDeliveryTable();
        $this->db->execute(
            "DELETE FROM push_notification_deliveries
             WHERE user_id = ? AND status = 'processing'
               AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)",
            [$userId],
            'i'
        );

        $audienceCondition = $role === 'youth'
            ? "OR n.recipient_type IN ('OSY', 'All')"
            : "OR n.recipient_type = 'All'";
        $audienceCondition .= " OR (n.recipient_type = 'Role' AND EXISTS (
            SELECT 1 FROM notification_role_recipients nrr
            WHERE nrr.notification_id = n.id AND nrr.role = ?
        ))";
        $notifications = $this->db->fetchAll(
            "SELECT n.id, n.title, n.message
             FROM notifications n
             WHERE n.status = 'Sent'
               AND NOT EXISTS (
                   SELECT 1 FROM notification_reads nr
                   WHERE nr.notification_id = n.id AND nr.user_id = ?
               )
               AND NOT EXISTS (
                   SELECT 1 FROM push_notification_deliveries pd
                   WHERE pd.notification_id = n.id AND pd.user_id = ?
               )
               AND (
                   (n.recipient_type = 'Specific' AND n.recipient_id = ?)
                   {$audienceCondition}
               )
             ORDER BY n.created_at ASC, n.id ASC",
            [$userId, $userId, $userId, $role],
            'iiis'
        );

        $delivered = 0;
        foreach ($notifications as $notification) {
            if ($this->sendNotificationOnce(
                (int) $notification['id'],
                $userId,
                (string) $notification['title'],
                (string) $notification['message']
            )) {
                $delivered++;
            }
        }
        return $delivered;
    }

    protected function createWebPush(array $options): object
    {
        return $this->withOptionalMathNoticeHandler(static fn(): object => new WebPush($options));
    }

    protected function withOptionalMathNoticeHandler(callable $factory): object
    {
        $previousHandler = null;
        $previousHandler = set_error_handler(
            static function (int $severity, string $message, string $file, int $line) use (&$previousHandler): bool {
                if (
                    $severity === E_USER_NOTICE
                    && str_starts_with($message, 'It is highly recommended to install the GMP or BCMath extension')
                ) {
                    if (!self::$missingMathExtensionNoticeLogged) {
                        error_log('Web Push is using its built-in calculator; GMP or BCMath is optional.');
                        self::$missingMathExtensionNoticeLogged = true;
                    }
                    return true;
                }

                if (is_callable($previousHandler)) {
                    return (bool) $previousHandler($severity, $message, $file, $line);
                }
                return false;
            }
        );
        try {
            return $factory();
        } finally {
            restore_error_handler();
        }
    }

    protected function createSubscription(array $data): object
    {
        return Subscription::create($data);
    }

    private function ensureDeliveryTable(): void
    {
        if (self::$deliveryTableReady) {
            return;
        }

        $this->db->execute(
            "CREATE TABLE IF NOT EXISTS push_notification_deliveries (
                notification_id INT NOT NULL,
                user_id INT NOT NULL,
                status ENUM('processing', 'sent') NOT NULL DEFAULT 'processing',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (notification_id, user_id),
                KEY idx_push_delivery_user (user_id, status),
                CONSTRAINT fk_push_delivery_notification
                    FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
                CONSTRAINT fk_push_delivery_user
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::$deliveryTableReady = true;
    }

    private function releaseDeliveryClaim(int $notificationId, int $userId): void
    {
        try {
            $this->db->execute(
                "DELETE FROM push_notification_deliveries
                 WHERE notification_id = ? AND user_id = ? AND status = 'processing'",
                [$notificationId, $userId],
                'ii'
            );
        } catch (Throwable $e) {
            error_log('Unable to release push delivery claim: ' . $e->getMessage());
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