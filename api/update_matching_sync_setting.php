<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn() || ($_SESSION['role'] ?? '') !== 'lydo') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only LYDO can change automatic matching synchronization.']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required.']);
    exit;
}

$csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$enabled = is_array($input) ? ($input['enabled'] ?? null) : null;
if (!is_bool($enabled)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid enabled value is required.']);
    exit;
}

try {
    $database->execute(
        "INSERT INTO system_settings (setting_key, setting_value)
         VALUES ('automatic_matching_sync', ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
        [$enabled ? '1' : '0'],
        's'
    );

    $message = $enabled
        ? 'Automatic matching synchronization is enabled.'
        : 'Automatic matching synchronization is disabled.';
    if ($enabled) {
        $syncQueue = new MatchingSyncQueue($database);
        $syncQueue->enqueueAll();
        if ($syncQueue->startWorker()) {
            $message .= ' An initial full score recalculation has been queued; future profile and opportunity changes are collected for up to 30 seconds before grouped processing.';
        } else {
            $message .= ' An initial full score recalculation is queued and will run when the background scheduler next checks the queue.';
        }
    }

    echo json_encode([
        'success' => true,
        'enabled' => $enabled,
        'message' => $message
    ]);
} catch (Throwable $e) {
    error_log('Unable to update automatic matching synchronization setting: ' . $e);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to save the synchronization setting.']);
}
