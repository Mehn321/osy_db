<?php

ignore_user_abort(true);

require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (($_SESSION['role'] ?? '') !== 'lydo') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only LYDO can start global matching sync.']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
    exit;
}

session_write_close();

try {
    $matching = new Matching($database);
    $syncStats = $matching->getGlobalSyncStats();
    if ($syncStats['missing_matches'] === 0) {
        echo json_encode([
            'success' => true,
            'message' => 'No potential matches are missing scores. No calculation was queued.'
        ]);
        exit;
    }

    if (!$matching->isAiAvailable()) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'message' => 'Gemini is not configured. Add a Gemini API key in AI Settings before recalculating match scores.'
        ]);
        exit;
    }

    $syncQueue = new MatchingSyncQueue($database);
    $syncQueue->enqueueAll();
    if (!$syncQueue->startWorker()) {
        error_log('Unable to start the global matching sync queue worker.');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'The calculation is queued, but its background worker could not be started. Check the server configuration or logs.'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Match-score calculation was queued and started in the background. You can leave this page; processing will continue on the server. Gemini API failures are recorded in the server logs.'
    ]);
} catch (Throwable $e) {
    error_log('Unable to start global matching sync: ' . $e);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to queue match-score calculation. Check the server logs.']);
}
