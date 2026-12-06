<?php

/**
 * Notification Class
 * 
 * Handles notification management and broadcasting
 */

require_once __DIR__ . '/PushNotificationService.php';

class Notification
{
    private Database $db;
    private PushNotificationService $push;
    private $table = 'notifications';

    public function __construct(Database $database, ?PushNotificationService $push = null)
    {
        $this->db = $database;
        $this->push = $push ?? new PushNotificationService($database);
    }

    /**
     * Create notification
     */
    public function create(array $data, bool $sendPush = true)
    {
        $transactionStarted = false;
        try {
            $type = $data['type'] ?? 'System';
            $normalizedType = null;
            if (is_string($type)) {
                foreach (self::supportedTypes() as $supportedType) {
                    if (strcasecmp($type, $supportedType) === 0) {
                        $normalizedType = $supportedType;
                        break;
                    }
                }
            }
            if ($normalizedType === null) {
                throw new InvalidArgumentException('Choose a valid notification type.');
            }
            $data['type'] = $normalizedType;

            // Enforce LYDO-only for AI credit alerts
            if ($normalizedType === 'AI_Credit') {
                $lydoUser = $this->db->fetchOne(
                    "SELECT id FROM users
                     WHERE role = 'lydo' AND status = 'Active' AND COALESCE(is_active, 1) = 1
                     LIMIT 1"
                );
                $lydoId = $lydoUser['id'] ?? null;
                if (!$lydoId) {
                    throw new InvalidArgumentException('The LYDO account could not be found for this notification.');
                }
                $data['recipient_type'] = 'Specific';
                $data['recipient_id'] = (int) $lydoId;
            }
            $recipientType = (string) ($data['recipient_type'] ?? 'All');
            if (!in_array($recipientType, ['All', 'OSY', 'Specific', 'Role'], true)) {
                throw new InvalidArgumentException('Choose a valid notification audience.');
            }
            $recipientId = isset($data['recipient_id']) ? filter_var($data['recipient_id'], FILTER_VALIDATE_INT) : null;
            if ($recipientType === 'Specific' && ($recipientId === false || $recipientId === null || $recipientId < 1)) {
                throw new InvalidArgumentException('Choose a valid notification recipient.');
            }
            if ($recipientType !== 'Specific') {
                $recipientId = null;
            }
            $recipientRoles = array_values(array_unique(array_filter(
                is_array($data['recipient_roles'] ?? null) ? $data['recipient_roles'] : [],
                static fn($role): bool => in_array($role, self::supportedRecipientRoles(), true)
            )));
            if ($recipientType === 'Role' && !$recipientRoles) {
                throw new InvalidArgumentException('Choose at least one valid account role.');
            }
            $query = "INSERT INTO {$this->table} 
                     (title, message, type, recipient_type, recipient_id, status, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, 'Sent', ?, NOW())";

            $createdBy = $data['created_by'] ?? $_SESSION['user_id'] ?? null;

            $this->db->beginTransaction();
            $transactionStarted = true;
            $this->db->execute($query, [
                $data['title'],
                $data['message'],
                $data['type'], // 'Opportunity', 'Match', 'System', 'Reminder', 'AI_Credit'
                $recipientType,
                $recipientId,
                $createdBy
            ], "sssssi");

            $notificationId = (int) $this->db->lastInsertId();
            if ($recipientType === 'Role') {
                foreach ($recipientRoles as $role) {
                    $this->db->execute(
                        'INSERT INTO notification_role_recipients (notification_id, role) VALUES (?, ?)',
                        [$notificationId, $role],
                        'is'
                    );
                }
            }
            $this->db->commit();
            $transactionStarted = false;
            $pushDeliveries = $sendPush
                ? $this->push->sendNotificationToAudience(
                    $notificationId,
                    $recipientType,
                    $recipientId !== null ? (int) $recipientId : null,
                    (string) $data['title'],
                    (string) $data['message']
                )
                : 0;
            if ($sendPush && $pushDeliveries === 0 && $this->push->isConfigured()) {
                error_log("No Web Push delivery succeeded for notification {$notificationId}; in-app delivery remains available.");
            }

            return [
                'success' => true,
                'message' => 'Notification sent successfully',
                'id' => $notificationId,
                'push_delivered' => $pushDeliveries
            ];
        } catch (InvalidArgumentException $e) {
            if ($transactionStarted) {
                $this->db->rollback();
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        } catch (Throwable $e) {
            if ($transactionStarted) {
                $this->db->rollback();
            }
            error_log('Unable to create in-system notification: ' . $e);
            return [
                'success' => false,
                'message' => 'Unable to save the in-system notification. Please try again or contact support.'
            ];
        }
    }

    /**
     * Broadcast notification to matching candidates
     */
    public function broadcastToMatches(int $opportunity_id, string $title, string $message)
    {
        try {
            $recipients = $this->db->fetchAll(
                "SELECT DISTINCT p.created_by AS user_id
                     FROM osy_profiles p
                     JOIN osy_matches m ON p.id = m.osy_id
                     JOIN opportunities o ON o.id = m.opportunity_id AND o.type = 'Job Opening'
                     JOIN users u ON u.id = p.created_by
                       AND u.role = 'youth'
                       AND u.status = 'Active'
                       AND COALESCE(u.is_active, 1) = 1
                     WHERE m.opportunity_id = ? AND m.match_score >= 75
                       AND p.created_by IS NOT NULL",
                [$opportunity_id],
                'i'
            );
            $delivery = $this->createForUsers(
                $recipients,
                $title,
                $message,
                'Opportunity',
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            if ($delivery['failed'] > 0) {
                return ['success' => false, 'message' => "Failed to create {$delivery['failed']} notification(s)."];
            }

            return [
                'success' => true,
                'message' => 'Notification broadcast successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Delete notification
     */
    public function delete(int $id)
    {
        $transactionStarted = false;
        try {
            $this->db->beginTransaction();
            $transactionStarted = true;
            $this->db->execute('DELETE FROM notification_role_recipients WHERE notification_id = ?', [$id], 'i');
            $this->db->execute("DELETE FROM {$this->table} WHERE id = ?", [$id], 'i');
            $this->db->commit();
            $transactionStarted = false;

            return [
                'success' => true,
                'message' => 'Notification deleted successfully'
            ];
        } catch (Exception $e) {
            if ($transactionStarted) {
                $this->db->rollback();
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get all notifications
     */
    public function getAll($limit = 50)
    {
        $query = "SELECT * FROM {$this->table} ORDER BY created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$limit], "i");
    }

    /**
     * Get notification by ID
     */
    public function getById(int $id)
    {
        $query = "SELECT * FROM {$this->table} WHERE id = ? LIMIT 1";
        return $this->db->fetchOne($query, [$id], "i");
    }

    /**
     * Get total notifications
     */
    public function getTotalCount()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM {$this->table}");
        return $result['total'] ?? 0;
    }

    /**
     * Send notification to specific user
     */
    public function sendToUser(int $user_id, string $title, string $message, string $type = 'System', ?int $created_by = null)
    {
        return $this->create([
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'recipient_type' => 'Specific',
            'recipient_id' => $user_id,
            'created_by' => $created_by
        ]);
    }

    /**
     * Create notification for specific recipient (required by task spec)
     */
    public function createForRecipient(string $title, string $message, int $recipientId)
    {
        return $this->sendToUser($recipientId, $title, $message);
    }

    /**
     * Broadcast notification to all users with specific role
     */
    public function broadcastToRole(string $role, string $title, string $message, string $type = 'System')
    {
        // Enforce LYDO as the sole role recipient
        if (strtolower($role) !== 'lydo') {
            return ['success' => false, 'message' => 'Broadcast restricted to LYDO role only'];
        }
        try {
            $recipients = $this->db->fetchAll(
                "SELECT id AS user_id FROM users WHERE role = ? AND status = 'Active'",
                [$role],
                's'
            );
            $delivery = $this->createForUsers(
                $recipients,
                $title,
                $message,
                $type,
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            if ($delivery['failed'] > 0) {
                return ['success' => false, 'message' => "Failed to create {$delivery['failed']} notification(s)."];
            }

            return [
                'success' => true,
                'message' => 'Notification broadcast to LYDO role successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Broadcast notification to users in specific barangay
     */
    public function broadcastToBarangay(string $barangay, string $title, string $message, string $type = 'System')
    {
        try {
            $recipients = $this->db->fetchAll(
                "SELECT id AS user_id FROM users WHERE barangay = ? AND status = 'Active'",
                [$barangay],
                's'
            );
            $delivery = $this->createForUsers(
                $recipients,
                $title,
                $message,
                $type,
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            if ($delivery['failed'] > 0) {
                return ['success' => false, 'message' => "Failed to create {$delivery['failed']} notification(s)."];
            }

            return [
                'success' => true,
                'message' => 'Notification broadcast to barangay successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get the role for a user
     */
    private function getUserRole(int $user_id)
    {
        $result = $this->db->fetchOne("SELECT role FROM users WHERE id = ? LIMIT 1", [$user_id], "i");
        return $result['role'] ?? null;
    }

    public static function supportedRecipientRoles(): array
    {
        return ['youth', 'employer', 'training_provider', 'sk_chairman', 'lydo', 'admin'];
    }

    public static function supportedTypes(): array
    {
        return ['Opportunity', 'Match', 'System', 'Reminder', 'AI_Credit'];
    }

    private function createForUsers(
        array $recipients,
        string $title,
        string $message,
        string $type,
        ?int $createdBy
    ): array {
        $created = 0;
        $failed = 0;
        foreach ($recipients as $recipient) {
            $result = $this->sendToUser(
                (int) $recipient['user_id'],
                $title,
                $message,
                $type,
                $createdBy
            );
            $result['success'] ? $created++ : $failed++;
        }
        return ['created' => $created, 'failed' => $failed];
    }

    /**
     * Get notifications for current user
     */
    public function getUserNotifications(int $user_id, int $limit = 20)
    {
        $role = $this->getUserRole($user_id);
        $query = "SELECT n.*, 
                        CASE
                   WHEN n.created_by IS NULL THEN NULL
                   WHEN u.role = 'lydo' THEN 'LYDO'
                   WHEN u.role = 'sk_chairman' THEN 'SK Chairman'
                   WHEN u.role = 'employer' AND u.official_provider_key = 'peso' THEN 'PESO'
                   WHEN u.role = 'training_provider' AND u.official_provider_key = 'tesda' THEN 'TESDA'
                   ELSE u.fullname
                        END AS sender_name,
                        IF(nr.read_at IS NOT NULL, 'Read', n.status) as status
                 FROM {$this->table} n
                 LEFT JOIN users u ON n.created_by = u.id
                 LEFT JOIN notification_reads nr ON n.id = nr.notification_id AND nr.user_id = ?
                 WHERE ((n.recipient_type = 'Specific' AND n.recipient_id = ?)";
        $params = [$user_id, $user_id];
        $types = 'ii';

        if ($role === 'youth') {
            $query .= " OR n.recipient_type = 'OSY'";
        }
        $query .= " OR n.recipient_type = 'All'";
        $query .= " OR (n.recipient_type = 'Role' AND EXISTS (
            SELECT 1 FROM notification_role_recipients nrr
            WHERE nrr.notification_id = n.id AND nrr.role = ?
        ))";
        $params[] = (string) $role;
        $types .= 's';

        $query .= ") ORDER BY n.created_at DESC LIMIT ?";
        $params[] = $limit;
        $types .= 'i';

        return $this->db->fetchAll($query, $params, $types);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(int $notification_id, int $user_id)
    {
        try {
            $notification = $this->getById($notification_id);
            if (!$notification) {
                throw new Exception("Notification not found");
            }

            $role = $this->getUserRole($user_id);
            $canAccess = false;

            if ($notification['recipient_type'] === 'All') {
                $canAccess = true;
            } elseif ($notification['recipient_type'] === 'Specific' && $notification['recipient_id'] == $user_id) {
                $canAccess = true;
            } elseif ($notification['recipient_type'] === 'OSY' && $role === 'youth') {
                $canAccess = true;
            } elseif ($notification['recipient_type'] === 'Role' && $role !== null) {
                $matchingRole = $this->db->fetchOne(
                    'SELECT 1 AS can_access FROM notification_role_recipients WHERE notification_id = ? AND role = ? LIMIT 1',
                    [$notification_id, $role],
                    'is'
                );
                $canAccess = $matchingRole !== null;
            }

            if (!$canAccess) {
                throw new Exception("You do not have permission to mark this notification as read");
            }

            $query = "INSERT INTO notification_reads (notification_id, user_id, read_at)
                     VALUES (?, ?, NOW())
                     ON DUPLICATE KEY UPDATE read_at = NOW()";
            $this->db->execute($query, [$notification_id, $user_id], "ii");

            return [
                'success' => true,
                'message' => 'Notification marked as read'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Mark every notification accessible to a user as read
     */
    public function markAllAsRead(int $user_id)
    {
        $transactionStarted = false;
        try {
            $notifications = $this->getUserNotifications($user_id, 2147483647);
            $marked = 0;

            $this->db->beginTransaction();
            $transactionStarted = true;
            foreach ($notifications as $notification) {
                $notificationId = (int) $notification['id'];
                $existing = $this->db->fetchOne(
                    'SELECT 1 AS read_exists FROM notification_reads WHERE notification_id = ? AND user_id = ? LIMIT 1',
                    [$notificationId, $user_id],
                    'ii'
                );
                if ($existing) {
                    continue;
                }

                $this->db->execute(
                    'INSERT INTO notification_reads (notification_id, user_id, read_at)
                     VALUES (?, ?, NOW())',
                    [$notificationId, $user_id],
                    'ii'
                );
                $marked++;
            }
            $this->db->commit();

            return [
                'success' => true,
                'message' => $marked > 0
                    ? "{$marked} notification(s) marked as read"
                    : 'All notifications are already read',
                'unread_count' => 0,
                'marked_count' => $marked
            ];
        } catch (Exception $e) {
            if ($transactionStarted) {
                $this->db->rollback();
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get unread count for user
     */
    public function getUnreadCount(int $user_id, ?string $role = null)
    {
        $role = $role ?? $this->getUserRole($user_id);
        $query = "SELECT COUNT(*) as count
                 FROM {$this->table} n
                 WHERE NOT EXISTS (
                     SELECT 1 FROM notification_reads nr
                     WHERE nr.notification_id = n.id AND nr.user_id = ?
                 )
                   AND n.status = 'Sent'
                   AND ((n.recipient_type = 'Specific' AND n.recipient_id = ?)";
        $params = [$user_id, $user_id];
        $types = 'ii';

        if ($role === 'youth') {
            $query .= " OR n.recipient_type = 'OSY'";
        }
        $query .= " OR n.recipient_type = 'All'";
        $query .= " OR (n.recipient_type = 'Role' AND EXISTS (
            SELECT 1 FROM notification_role_recipients nrr
            WHERE nrr.notification_id = n.id AND nrr.role = ?
        ))";
        $params[] = (string) $role;
        $types .= 's';

        $query .= ")";

        $result = $this->db->fetchOne($query, $params, $types);
        return $result['count'] ?? 0;
    }

    // Template Management Methods

    /**
     * Create notification template
     */
    public function createTemplate(array $data)
    {
        try {
            foreach (['name', 'subject', 'body'] as $field) {
                if (isset($data[$field]) && preg_match('/\{\{[^}]+\}\}/', (string) $data[$field])) {
                    return [
                        'success' => false,
                        'message' => 'Remove placeholder variables from the template before saving.'
                    ];
                }
            }

            $query = "INSERT INTO notification_templates 
                     (name, subject, body, type, created_by, created_at) 
                     VALUES (?, ?, ?, ?, ?, NOW())";

            $this->db->execute($query, [
                $data['name'],
                $data['subject'] ?? null,
                $data['body'],
                $data['type'] ?? 'SMS',
                $_SESSION['user_id']
            ], "ssssi");

            return [
                'success' => true,
                'message' => 'Template created successfully',
                'id' => $this->db->lastInsertId()
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get all notification templates
     */
    public function getAllTemplates()
    {
        $query = "SELECT * FROM notification_templates ORDER BY created_at DESC";
        return $this->db->fetchAll($query);
    }

    /**
     * Get template by ID
     */
    public function getTemplateById(int $id)
    {
        $query = "SELECT * FROM notification_templates WHERE id = ? LIMIT 1";
        return $this->db->fetchOne($query, [$id], "i");
    }

    /**
     * Update notification template
     */
    public function updateTemplate(int $id, array $data)
    {
        try {
            foreach (['name', 'subject', 'body'] as $field) {
                if (isset($data[$field]) && preg_match('/\{\{[^}]+\}\}/', (string) $data[$field])) {
                    return [
                        'success' => false,
                        'message' => 'Remove placeholder variables from the template before saving.'
                    ];
                }
            }

            $query = "UPDATE notification_templates
                     SET name = ?, subject = ?, body = ?, updated_at = NOW()
                     WHERE id = ?";

            $this->db->execute($query, [
                $data['name'],
                $data['subject'] ?? null,
                $data['body'],
                $id
            ], "sssi");

            return [
                'success' => true,
                'message' => 'Template updated successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Delete notification template
     */
    public function deleteTemplate(int $id)
    {
        try {
            $query = "DELETE FROM notification_templates WHERE id = ?";
            $this->db->execute($query, [$id], "i");

            return [
                'success' => true,
                'message' => 'Template deleted successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

}