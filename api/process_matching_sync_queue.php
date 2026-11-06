<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

set_time_limit(0);
require_once __DIR__ . '/../init.php';

try {
    $queue = new MatchingSyncQueue($database);
    if (!$queue->processPending()) {
        error_log('Matching sync queue: another worker already holds the synchronization lock.');
    }
} catch (Throwable $e) {
    error_log('Matching sync queue worker failed: ' . $e);
    exit(1);
}
