<?php

/**
 * api/trigger_global_sync.php
 * 
 * AJAX endpoint to trigger a background global sync
 */
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (($_SESSION['role'] ?? '') !== 'lydo') {
    echo json_encode(['success' => false, 'message' => 'Only LYDO can start global matching sync.']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$scriptPath = realpath(__DIR__ . '/background_global_sync.php');

if ($scriptPath && function_exists('exec')) {
    $phpBinary = escapeshellarg(PHP_BINARY);
    $escapedScript = escapeshellarg($scriptPath);
    if (PHP_OS_FAMILY === 'Windows') {
        $command = 'start /B "" ' . $phpBinary . ' ' . $escapedScript . ' >NUL 2>&1';
    } else {
        $command = 'nohup ' . $phpBinary . ' ' . $escapedScript . ' >/dev/null 2>&1 </dev/null &';
    }

    $startupOutput = [];
    $startupStatus = 0;
    exec($command, $startupOutput, $startupStatus);
    if ($startupStatus !== 0) {
        error_log('Unable to launch global matching sync: ' . implode("\n", $startupOutput));
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'The background synchronization process could not be started.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Global matching sync was started. Completion and failures are recorded in the server logs.'
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The background synchronization process is unavailable on this server.']);
}
