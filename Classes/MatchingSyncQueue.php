<?php

class MatchingSyncQueue
{
    private const LOCK_NAME = 'panaon_global_matching_sync';
    private const COLLECTION_WINDOW_SECONDS = 30;
    private Database $db;

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    public function enqueueProfile(int $profileId): void
    {
        if ($profileId < 1) {
            throw new InvalidArgumentException('A valid youth profile ID is required.');
        }

        $this->enqueue('profile:' . $profileId);
    }

    public function enqueueAll(): void
    {
        $this->enqueue('all');
    }

    public function requestProfileSync(int $profileId): bool
    {
        try {
            if (!$this->isAutomaticSyncEnabled()) {
                return true;
            }

            $this->enqueueProfile($profileId);
            return $this->startWorker();
        } catch (Throwable $e) {
            error_log("Matching sync queue: unable to queue profile {$profileId}: " . $e);
            return false;
        }
    }

    private static bool $workerStartedInThisRequest = false;

    public function requestAllSync(): bool
    {
        try {
            if (!$this->isAutomaticSyncEnabled()) {
                return true;
            }

            $this->enqueueAll();
            if (self::$workerStartedInThisRequest) {
                return true;
            }
            $started = $this->startWorker();
            if ($started) {
                self::$workerStartedInThisRequest = true;
            }
            return $started;
        } catch (Throwable $e) {
            error_log('Matching sync queue: unable to queue all profiles: ' . $e);
            return false;
        }
    }

    public function requestFallbackUpgrade(): bool
    {
        try {
            $matching = new Matching($this->db);
            if (!$matching->isAiAvailable()) {
                return false;
            }
            $upgraded = $matching->upgradeFallbackMatches(50);
            return $upgraded > 0;
        } catch (Throwable $e) {
            error_log('requestFallbackUpgrade error: ' . $e->getMessage());
            return false;
        }
    }

    public function startWorker(): bool
    {
        if (!function_exists('proc_open') && !function_exists('popen') && !function_exists('exec')) {
            error_log('Matching sync queue: unable to start worker because execution functions are disabled.');
            return false;
        }

        $scriptPath = realpath(__DIR__ . '/../api/process_matching_sync_queue.php');
        if ($scriptPath === false) {
            error_log('Matching sync queue: worker script could not be found.');
            return false;
        }

        $phpBinaryPath = PHP_BINARY;
        if (preg_match('/(apache|httpd)/i', $phpBinaryPath) || !preg_match('/php(\.exe)?$/i', $phpBinaryPath)) {
            if (defined('PHP_BINDIR') && file_exists(PHP_BINDIR . '/php')) {
                $phpBinaryPath = PHP_BINDIR . '/php';
            } elseif (defined('PHP_BINDIR') && file_exists(PHP_BINDIR . '/php.exe')) {
                $phpBinaryPath = PHP_BINDIR . '/php.exe';
            } elseif (file_exists('/usr/bin/php')) {
                $phpBinaryPath = '/usr/bin/php';
            } elseif (file_exists('/usr/local/bin/php')) {
                $phpBinaryPath = '/usr/local/bin/php';
            } else {
                $phpBinaryPath = 'php';
            }
        }

        $phpBinary = escapeshellarg($phpBinaryPath);
        $escapedScript = escapeshellarg($scriptPath);

        if (PHP_OS_FAMILY === 'Windows') {
            $process = popen('start /B "" ' . $phpBinary . ' ' . $escapedScript . ' >NUL 2>&1', 'r');
            if (!is_resource($process) || pclose($process) !== 0) {
                error_log('Matching sync queue: the background worker could not be launched.');
                return false;
            }
            return true;
        }

        $descriptorspec = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w']
        ];
        $pipes = [];
        $process = proc_open($phpBinary . ' ' . $escapedScript . ' > /dev/null 2>&1 &', $descriptorspec, $pipes);
        if (is_resource($process)) {
            proc_close($process);
            return true;
        }

        $process = popen('nohup ' . $phpBinary . ' ' . $escapedScript . ' >/dev/null 2>&1 &', 'r');
        if (!is_resource($process) || pclose($process) !== 0) {
            error_log('Matching sync queue: the fallback background worker could not be launched.');
            return false;
        }
        return true;
    }

    public function processPending(): bool
    {
        $lock = $this->db->fetchOne(
            "SELECT GET_LOCK('" . self::LOCK_NAME . "', 0) AS acquired"
        );
        if ((int) ($lock['acquired'] ?? 0) !== 1) {
            return false;
        }

        try {
            $matching = new Matching($this->db);
            while (true) {
                $workItems = $this->db->fetchAll(
                    "SELECT work_key, generation
                     FROM matching_score_sync_queue
                     ORDER BY CASE WHEN work_key = 'all' THEN 0 ELSE 1 END, requested_at"
                );
                if (!$workItems) {
                    // Before exiting, upgrade any pending fallback matches if AI is available
                    try {
                        $matching->upgradeFallbackMatches(25);
                    } catch (Throwable $e) {
                        // Non-blocking background upgrade error
                    }
                    return true;
                }

                $hasGlobalRequest = false;
                foreach ($workItems as $work) {
                    if (($work['work_key'] ?? '') === 'all') {
                        $hasGlobalRequest = true;
                        break;
                    }
                }
                if (!$hasGlobalRequest) {
                    $this->waitForCollectionWindow();
                    $workItems = $this->db->fetchAll(
                        "SELECT work_key, generation
                         FROM matching_score_sync_queue
                         ORDER BY CASE WHEN work_key = 'all' THEN 0 ELSE 1 END, requested_at"
                    );
                    if (!$workItems) {
                        continue;
                    }
                }

                $profileIds = [];
                $allProfilesRequested = false;
                foreach ($workItems as $work) {
                    $workKey = (string) $work['work_key'];
                    if ($workKey === 'all') {
                        $allProfilesRequested = true;
                    } elseif (preg_match('/^profile:([1-9][0-9]*)$/', $workKey, $matches) === 1) {
                        $profileIds[] = (int) $matches[1];
                    } else {
                        throw new RuntimeException('Matching sync queue contains an invalid work item.');
                    }
                }

                if ($allProfilesRequested) {
                    $profiles = $this->db->fetchAll("SELECT id FROM osy_profiles");
                    $profileIds = array_column($profiles, 'id');
                }
                $profileIds = array_values(array_unique(array_map('intval', $profileIds)));
                if ($profileIds && !$matching->updateScoresForProfiles($profileIds)) {
                    throw new RuntimeException('Unable to synchronize scores for the queued youth profiles.');
                }

                foreach ($workItems as $work) {
                    $this->db->execute(
                        "DELETE FROM matching_score_sync_queue WHERE work_key = ? AND generation = ?",
                        [(string) $work['work_key'], (int) $work['generation']],
                        'si'
                    );
                }
            }
        } finally {
            $this->db->fetchOne("SELECT RELEASE_LOCK('" . self::LOCK_NAME . "')");
        }
    }

    private function waitForCollectionWindow(): void
    {
        while (true) {
            $queueAge = $this->db->fetchOne(
                "SELECT TIMESTAMPDIFF(SECOND, MAX(requested_at), NOW()) AS elapsed_seconds
                 FROM matching_score_sync_queue"
            );
            $elapsedSeconds = $queueAge['elapsed_seconds'] ?? null;
            if ($elapsedSeconds === null || (int) $elapsedSeconds >= self::COLLECTION_WINDOW_SECONDS) {
                return;
            }

            sleep(max(1, min(5, self::COLLECTION_WINDOW_SECONDS - (int) $elapsedSeconds)));
        }
    }

    private function enqueue(string $workKey): void
    {
        $this->db->execute(
            "INSERT INTO matching_score_sync_queue (work_key, generation, requested_at)
             VALUES (?, 1, NOW())
             ON DUPLICATE KEY UPDATE generation = generation + 1, requested_at = NOW()",
            [$workKey],
            's'
        );
    }

    private function isAutomaticSyncEnabled(): bool
    {
        $setting = $this->db->fetchOne(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'automatic_matching_sync' LIMIT 1"
        );

        return ($setting['setting_value'] ?? '1') === '1';
    }
}
