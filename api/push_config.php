<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$push = new PushNotificationService($database);
echo json_encode([
    'success' => true,
    'enabled' => $push->isConfigured(),
    'public_key' => $push->getPublicKey(),
    'diagnostics' => [
        'web_push_package_loaded' => class_exists(\Minishlink\WebPush\WebPush::class),
        'subject_present' => trim((string) getConfiguredValue('VAPID_SUBJECT', '')) !== '',
        'public_key_present' => trim((string) getConfiguredValue('VAPID_PUBLIC_KEY', '')) !== '',
        'private_key_present' => trim((string) getConfiguredValue('VAPID_PRIVATE_KEY', '')) !== '',
    ],
]);
