<?php

/**
 * API: Notifications Data
 * Serves notification lists for:
 *   - notifications.php (LYDO — sent notifications)
 *   - my-notifications.php (All users — their inbox)
 *   - notification-templates.php (LYDO — templates)
 */
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Cache.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role   = $_SESSION['role'] ?? '';
$userId = $_SESSION['user_id'] ?? 0;

session_write_close(); // Release session lock for parallel AJAX requests

$cache  = new Cache(20); // Short TTL — notifications should be near-realtime

$notification = new Notification($database);

try {
    $view = $_GET['view'] ?? 'inbox'; // 'inbox' | 'sent' | 'templates'
    if ($role === 'youth' && $view !== 'inbox') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You can only view your own notifications.']);
        exit;
    }

    if ($view === 'inbox') {
        // Every user fetches their own inbox — no cache (realtime)
        $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
        $includeAttachments = ($_GET['include_attachments'] ?? '1') !== '0';
        $notifications = $notification->getUserNotifications($userId, $limit);

        if ($includeAttachments && !empty($notifications)) {
            $notificationIds = array_values(array_unique(array_filter(array_map(
                static fn($n) => (int)($n['id'] ?? 0),
                $notifications
            ))));

            $attachmentsByNotification = [];
            if (!empty($notificationIds)) {
                $placeholders = implode(',', array_fill(0, count($notificationIds), '?'));
                $types = 's' . str_repeat('i', count($notificationIds));
                $attachmentRows = $database->fetchAll(
                    "SELECT id, entity_id, original_name, file_size FROM attachments WHERE entity_type = ? AND entity_id IN ($placeholders) ORDER BY id ASC",
                    array_merge(['notification'], $notificationIds),
                    $types
                ) ?: [];

                foreach ($attachmentRows as $att) {
                    $entityId = (int)($att['entity_id'] ?? 0);
                    $attachmentsByNotification[$entityId][] = [
                        'id' => $att['id'],
                        'original_name' => $att['original_name'],
                        'file_size' => $att['file_size'],
                    ];
                }
            }

            foreach ($notifications as &$inboxNotification) {
                $nid = (int)($inboxNotification['id'] ?? 0);
                $inboxNotification['attachments'] = $attachmentsByNotification[$nid] ?? [];
            }
            unset($inboxNotification);
        } else {
            foreach ($notifications as &$inboxNotification) {
                $inboxNotification['attachments'] = [];
            }
            unset($inboxNotification);
        }

        $unread_count = $notification->getUnreadCount($userId, (string) ($_SESSION['role'] ?? ''));

        echo json_encode([
            'success'      => true,
            'notifications' => $notifications,
            'unread_count' => $unread_count,
        ]);
        exit;
    }

    if ($view === 'sent' && $role === 'lydo') {
        $limit = 25;
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $cacheKey = 'notifications_sent_' . $offset;
        $data = $cache->remember($cacheKey, function () use ($database, $limit, $offset) {
            return $database->fetchAll(
                "SELECT n.*
                 FROM notifications n
                 ORDER BY n.created_at DESC, n.id DESC
                 LIMIT ? OFFSET ?",
                [$limit + 1, $offset],
                'ii'
            );
        }, 20);

        $hasMore = count($data) > $limit;
        if ($hasMore) {
            array_pop($data);
        }

        echo json_encode([
            'success' => true,
            'notifications' => $data,
            'total' => count($data),
            'has_more' => $hasMore,
            'next_offset' => $offset + count($data),
        ]);
        exit;
    }

    if ($view === 'templates' && $role === 'lydo') {
        $data = $database->fetchAll(
            "SELECT * FROM notification_templates ORDER BY created_at DESC"
        );

        echo json_encode(['success' => true, 'templates' => $data]);
        exit;
    }

    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid view or unauthorized']);
} catch (Throwable $e) {
    error_log('Notification data API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error fetching notifications']);
}
