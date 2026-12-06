<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

if (($_SESSION['role'] ?? '') !== 'lydo') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only LYDO can use this notification workflow.']);
    exit;
}

$input = $_POST;
if (!$input) {
    $jsonInput = json_decode(file_get_contents('php://input'), true);
    $input = is_array($jsonInput) ? $jsonInput : [];
}

$csrfToken = $_POST['csrf_token'] ?? $input['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Refresh the page and try again.']);
    exit;
}

if (
    !is_string($input['title'] ?? null)
    || !is_string($input['message'] ?? null)
    || ($recipientId = filter_var($input['recipient_id'] ?? null, FILTER_VALIDATE_INT)) === false
    || $recipientId === null
    || $recipientId < 1
) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing required parameters: title, message, and recipient_id']);
    exit;
}

$title = trim($input['title']);
$message = trim($input['message']);
if ($title === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Title and message are required.']);
    exit;
}

require_once __DIR__ . '/../Classes/Notification.php';
$notification = new Notification($database);

$result = $notification->createForRecipient($title, $message, $recipientId);

echo json_encode($result);
