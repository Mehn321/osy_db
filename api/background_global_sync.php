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
        $autoSetting = $database->fetchOne(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'automatic_matching_sync' LIMIT 1"
        );
        if (($autoSetting['setting_value'] ?? '0') !== '1') {
            exit(0);
        }

        $lastRun = $database->fetchOne(
            "SELECT TIMESTAMPDIFF(MINUTE, setting_value, NOW()) AS elapsed_minutes
             FROM system_settings
             WHERE setting_key = 'automatic_matching_sync_last_run'
             LIMIT 1"
        );
        if (isset($lastRun['elapsed_minutes']) && (int) $lastRun['elapsed_minutes'] < 10) {
            exit(0);
        }
        error_log('Automatic matching sync: queuing scheduled recovery recalculation.');
        $queue->enqueueAll();
        $database->execute(
            "INSERT INTO system_settings (setting_key, setting_value)
             VALUES ('automatic_matching_sync_last_run', NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
    } else {
        error_log('Global matching sync: queuing manual recalculation.');
        $queue->enqueueAll();
    }

    if (!$queue->processPending()) {
        error_log('Global matching sync: queued work will be handled by the active worker.');
    }
} catch (Throwable $e) {
    error_log('Global matching sync failed: ' . $e);
    exit(1);
}
