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
require_once __DIR__ . '/../Classes/Matching.php';

$automaticRun = in_array('--automatic', $argv ?? [], true);
$lock = $database->fetchOne("SELECT GET_LOCK('panaon_global_matching_sync', 0) AS acquired");
if ((int) ($lock['acquired'] ?? 0) !== 1) {
    error_log('Global matching sync: another synchronization is already running.');
    exit(0);
}

try {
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
        error_log('Automatic matching sync: starting scheduled recalculation.');
    } else {
        error_log('Global matching sync: starting manual recalculation.');
    }

    $database->execute(
        "INSERT INTO system_settings (setting_key, setting_value)
         VALUES ('automatic_matching_sync_last_run', NOW())
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );

    $matching = new Matching($database);
    $profiles = $database->fetchAll("SELECT id FROM osy_profiles");
    $failedProfiles = 0;
    foreach ($profiles as $profile) {
        $profileId = (int) $profile['id'];
        error_log("Global matching sync: processing profile {$profileId}.");
        if (!$matching->updateAllScoresForOSY($profileId)) {
            $failedProfiles++;
        }
        sleep(2);
    }

    $completionMessage = $failedProfiles === 0
        ? 'completed'
        : "completed with {$failedProfiles} profile failure(s)";
    $database->execute(
        "INSERT INTO system_settings (setting_key, setting_value)
         VALUES ('automatic_matching_sync_last_result', ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
        [$completionMessage],
        's'
    );
    error_log("Global matching sync: {$completionMessage}.");
} catch (Throwable $e) {
    error_log('Global matching sync failed: ' . $e);
    try {
        $database->execute(
            "INSERT INTO system_settings (setting_key, setting_value)
             VALUES ('automatic_matching_sync_last_result', 'failed')
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
        );
    } catch (Throwable $statusError) {
        error_log('Unable to record matching sync failure: ' . $statusError->getMessage());
    }
    exit(1);
} finally {
    $database->fetchOne("SELECT RELEASE_LOCK('panaon_global_matching_sync')");
}
