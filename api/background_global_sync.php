<?php
/**
 * api/background_global_sync.php
 * 
 * background process to sync AI scores for all profiles against all jobs
 */

if (PHP_SAPI !== 'cli') {
    die("This script must be run from the command line.");
}

set_time_limit(0);
require_once __DIR__ . '/../init.php';

$automaticRun = in_array('--automatic', $argv ?? [], true);

try {
    $queue = new MatchingSyncQueue($database);
    if (!$queue->processPending()) {
        error_log('Global matching sync: another synchronization is already running.');
        exit(0);
    }

    if ($automaticRun) {
        exit(0);
    }

    error_log('Global matching sync: queuing manual recalculation.');
    $queue->enqueueAll();
    if (!$queue->processPending()) {
        error_log('Global matching sync: queued work will be handled by the active worker.');
    }
} catch (Throwable $e) {
    error_log('Global matching sync failed: ' . $e);
    exit(1);
}
