<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

require_once __DIR__ . '/../Classes/Notification.php';
$notification = new Notification($database);
$result = $notification->markAllAsRead((int) $_SESSION['user_id']);

if ($result['success']) {
    $result['unread_count'] = $notification->getUnreadCount(
        (int) $_SESSION['user_id'],
        (string) ($_SESSION['role'] ?? '')
    );
}

echo json_encode($result);
