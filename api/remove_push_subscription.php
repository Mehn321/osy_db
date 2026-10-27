<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$subscription = new PushNotificationService($database);
$result = $subscription->removeSubscription(
    (int) $_SESSION['user_id'],
    (string) ($input['endpoint'] ?? '')
);
echo json_encode($result);
