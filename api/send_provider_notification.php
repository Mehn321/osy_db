<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!in_array($_SESSION['role'] ?? '', ['employer', 'training_provider'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only approved opportunity providers can send these notifications.']);
    exit;
}
try {
    (new User($database))->assertOfficialProvider((int) $_SESSION['user_id'], (string) $_SESSION['role']);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
}
if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Refresh the page and try again.']);
    exit;
}

$formNonce = $_POST['form_nonce'] ?? '';
if (!is_string($formNonce) || !validateFormNonce($formNonce)) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'This form has expired. Refresh the page and try again.']);
    exit;
}

$opportunityId = filter_var($_POST['opportunity_id'] ?? null, FILTER_VALIDATE_INT);
$audience = $_POST['audience'] ?? '';
$purpose = $_POST['purpose'] ?? '';
$rawTitle = $_POST['title'] ?? '';
$rawMessage = $_POST['message'] ?? '';
if (!is_string($audience) || !is_string($purpose) || !is_string($rawTitle) || !is_string($rawMessage)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid notification details.']);
    exit;
}
$title = trim($rawTitle);
$message = trim($rawMessage);
$rawMatchIds = $_POST['match_ids'] ?? [];
if (!is_array($rawMatchIds)) $rawMatchIds = [$rawMatchIds];
$matchIds = [];
foreach ($rawMatchIds as $rawId) {
    $matchId = filter_var($rawId, FILTER_VALIDATE_INT);
    if ($matchId === false || $matchId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid recipient selection.']);
        exit;
    }
    $matchIds[] = $matchId;
}

if (!$opportunityId || mb_strlen($title) > 255 || mb_strlen($message) > 5000 || $title === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid opportunity, title (up to 255 characters), and message (up to 5000 characters) are required.']);
    exit;
}

$channels = [
    'in_app' => !empty($_POST['send_in_app']),
    'email' => !empty($_POST['send_email']),
    'sms' => !empty($_POST['send_sms']),
];

require_once __DIR__ . '/../Classes/ProviderNotificationService.php';
try {
    $service = new ProviderNotificationService($database);
    $result = $service->send(
        (int) $_SESSION['user_id'],
        (int) $opportunityId,
        $audience,
        $matchIds,
        $title,
        $message,
        $channels,
        $purpose,
        isset($_FILES['attachment']) ? $_FILES['attachment'] : null
    );

    if (!empty($result['success'])) {
        unset($_SESSION['form_nonce']);
    } else {
        http_response_code(400);
    }
    echo json_encode($result);
} catch (Throwable $e) {
    error_log('Provider notification failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to process this notification right now.']);
}