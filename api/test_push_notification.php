<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
session_write_close();

$push = new PushNotificationService($database);
if (!$push->isConfigured()) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'Browser push is not configured on the server.'
    ]);
    exit;
}

$delivered = $push->sendToUser(
    $userId,
    'Panaon Youth Portal test',
    'This is a test browser push notification.',
    '/pages/my-notifications.php'
);

if (!$delivered) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'No push was delivered. Re-enable browser notifications and check the server error log for delivery details.'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Test push sent. Check your browser or operating-system notifications.'
]);
