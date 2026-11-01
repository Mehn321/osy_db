<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$role = (string) ($_SESSION['role'] ?? '');
session_write_close();

try {
    $push = new PushNotificationService($database);
    $delivered = $push->sendUnreadNotifications($userId, $role);
    echo json_encode(['success' => true, 'delivered' => $delivered]);
} catch (Throwable $e) {
    error_log('Unable to send unread push notifications: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to send unread notifications.']);
}
