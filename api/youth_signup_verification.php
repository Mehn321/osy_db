<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'You are already signed in.']);
    exit;
}

$action = $_POST['action'] ?? '';
$channel = $_POST['channel'] ?? '';
$destination = $_POST['destination'] ?? '';
if (!is_string($action) || !is_string($channel) || !is_string($destination)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid verification request.']);
    exit;
}
$destination = trim($destination);

if ($action === 'send') {
    $result = $user->sendYouthSignupVerificationCode($channel, $destination);
} elseif ($action === 'verify') {
    $code = $_POST['code'] ?? '';
    if (!is_string($code)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Enter a valid verification code.']);
        exit;
    }
    $result = $user->verifyYouthSignupCode($channel, $destination, $code);
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Choose a valid verification action.']);
    exit;
}

if (empty($result['success'])) {
    http_response_code(400);
}
echo json_encode($result);
