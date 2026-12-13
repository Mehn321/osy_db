<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This synthetic application seeder is available from the command line only.\n");
}

$apply = false;
$confirmedDatabase = null;
$targetPerListing = 15;
$configPath = __DIR__ . '/.env.bak';
$databaseHost = null;
$databasePort = null;
$providerFilter = 'all';

foreach (array_slice($argv, 1) as $option) {
    if ($option === '--apply') {
        $apply = true;
        continue;
    }
    if ($option === '--help') {
        echo "Usage: php seed_synthetic_applications.php [--target-per-listing=15] [--provider=all|tesda|peso] [--config=PATH] [--host=HOST] [--port=PORT] [--apply --confirm-db=defaultdb]\n";
        echo "Preview is the default. Applies only to Aiven defaultdb and only existing verified synthetic profiles.\n";
        exit(0);
    }
    if (str_starts_with($option, '--confirm-db=')) {
        $confirmedDatabase = substr($option, strlen('--confirm-db='));
        continue;
    }
    if (str_starts_with($option, '--target-per-listing=')) {
        $targetPerListing = filter_var(
            substr($option, strlen('--target-per-listing=')),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 100]]
        );
        if ($targetPerListing === false) {
            fwrite(STDERR, "Target per listing must be a whole number between 1 and 100.\n");
            exit(2);
        }
        continue;
    }
    if (str_starts_with($option, '--config=')) {
        $configPath = substr($option, strlen('--config='));
        continue;
    }
    if (str_starts_with($option, '--host=')) {
        $databaseHost = trim(substr($option, strlen('--host=')));
        continue;
    }
    if (str_starts_with($option, '--port=')) {
        $databasePort = filter_var(
            substr($option, strlen('--port=')),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 65535]]
        );
        if ($databasePort === false) {
            fwrite(STDERR, "Database port must be a whole number between 1 and 65535.\n");
            exit(2);
        }
        continue;
    }
    if (str_starts_with($option, '--provider=')) {
        $providerFilter = strtolower(trim(substr($option, strlen('--provider='))));
        if (!in_array($providerFilter, ['all', 'tesda', 'peso'], true)) {
            fwrite(STDERR, "Provider must be all, tesda, or peso.\n");
            exit(2);
        }
        continue;
    }

    fwrite(STDERR, "Unknown option: {$option}\nUse --help for usage.\n");
    exit(2);
}

if (!$apply && $confirmedDatabase !== null) {
    fwrite(STDERR, "--confirm-db can only be used together with --apply.\n");
    exit(2);
}
if ($apply && $confirmedDatabase !== 'defaultdb') {
    fwrite(STDERR, "Refusing to apply: pass --confirm-db=defaultdb to confirm the Aiven target.\n");
    exit(3);
}

function syntheticApplicationLoadConfig(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('The selected database configuration file is unavailable.');
    }

    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || strpos($line, '=') === false) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if (
            strlen($value) >= 2
            && (($value[0] === '"' && substr($value, -1) === '"')
                || ($value[0] === "'" && substr($value, -1) === "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        $values[$name] = $value;
    }

    foreach (['DB_HOST', 'DB_USER', 'DB_NAME', 'DB_PORT'] as $required) {
        if (!isset($values[$required]) || $values[$required] === '') {
            throw new RuntimeException("Database configuration is missing {$required}.");
        }
    }
    if ($values['DB_NAME'] !== 'defaultdb' || stripos($values['DB_HOST'], 'aivencloud.com') === false) {
        throw new RuntimeException('This seeder only supports the configured Aiven defaultdb target.');
    }

    return $values;
}

function syntheticApplicationConnect(array $config): mysqli
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $database = mysqli_init();
    $database->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
    $database->ssl_set(null, null, null, null, null);
    if (!@$database->real_connect(
        $config['DB_HOST'],
        $config['DB_USER'],
        $config['DB_PASS'] ?? '',
        $config['DB_NAME'],
        (int) $config['DB_PORT'],
        null,
        MYSQLI_CLIENT_SSL
    )) {
        throw new RuntimeException(
            'Database connection failed (MySQL error '
            . $database->connect_errno
            . ': '
            . $database->connect_error
            . ').'
        );
    }
    if (!$database->set_charset('utf8mb4')) {
        throw new RuntimeException('Could not set the database character set.');
    }
    return $database;
}

function syntheticApplicationConfigWithOverrides(array $config, ?string $host, ?int $port): array
{
    if ($host !== null) {
        if ($host === '' || stripos($host, 'aivencloud.com') === false) {
            throw new RuntimeException('The host override must be an Aiven cloud host.');
        }
        $config['DB_HOST'] = $host;
    }
    if ($port !== null) {
        $config['DB_PORT'] = (string) $port;
    }
    return $config;
}

function syntheticApplicationColumns(mysqli $database, string $table): array
{
    $result = $database->query('SHOW COLUMNS FROM `' . $database->real_escape_string($table) . '`');
    if (!$result) {
        throw new RuntimeException("Could not inspect the {$table} schema.");
    }

    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }
    return $columns;
}

function syntheticApplicationListings(
    mysqli $database,
    bool $lockRows = false,
    string $providerFilter = 'all'
): array
{
    $providerCondition = match ($providerFilter) {
        'tesda' => "AND LOWER(u.official_provider_key) = 'tesda'",
        'peso' => "AND LOWER(u.official_provider_key) = 'peso'",
        'all' => '',
        default => throw new InvalidArgumentException('Choose all, tesda, or peso as the provider filter.'),
    };
    $lockClause = $lockRows ? ' FOR UPDATE' : '';
    $query = "SELECT o.id, o.title, o.type, o.provider_id, u.official_provider_key
              FROM opportunities o
              INNER JOIN users u ON u.id = o.provider_id
              WHERE o.status = 'Open'
                AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                AND u.status = 'Active'
                AND u.is_active = 1
                AND (
                    (LOWER(u.official_provider_key) = 'tesda' AND u.role = 'training_provider' AND o.type = 'Vocational Training')
                    OR (LOWER(u.official_provider_key) = 'peso' AND u.role = 'employer' AND o.type = 'Job Opening')
                )
                {$providerCondition}
              ORDER BY u.official_provider_key, o.id{$lockClause}";
    $result = $database->query($query);
    if (!$result) {
        throw new RuntimeException('Could not inspect active TESDA/PESO listings.');
    }

    $listings = [];
    while ($row = $result->fetch_assoc()) {
        $listings[] = $row;
    }
    return $listings;
}

function syntheticApplicationProfileMarker(): string
{
    return 'Synthetic test profile; not a real youth record. No identity or consent is asserted.';
}

function syntheticApplicationExistingCount(mysqli $database, int $opportunityId, string $marker): int
{
    $statement = $database->prepare(
        "SELECT COUNT(*) AS application_count
         FROM osy_matches m
         INNER JOIN osy_profiles p ON p.id = m.osy_id
         WHERE m.opportunity_id = ? AND m.is_application = 1
           AND m.status = 'Pending'
           AND p.verification_remark LIKE CONCAT(?, '%')"
    );
    if (!$statement) {
        throw new RuntimeException('Could not prepare the existing-application count query.');
    }
    $statement->bind_param('is', $opportunityId, $marker);
    if (!$statement->execute()) {
        throw new RuntimeException('Could not count existing synthetic applications.');
    }
    $row = $statement->get_result()->fetch_assoc();
    return (int) ($row['application_count'] ?? 0);
}

function syntheticApplicationCandidates(
    mysqli $database,
    int $opportunityId,
    string $marker,
    bool $hasEligibilityStatus,
    bool $lockRows = false
): array
{
    $eligibilityFilter = $hasEligibilityStatus
        ? "AND COALESCE(p.eligibility_status, 'Eligible') = 'Eligible'"
        : '';
    $query = "SELECT p.id
              FROM osy_profiles p
              WHERE p.status = 'Active'
                AND p.verification_status = 'Verified'
                AND p.verification_remark LIKE CONCAT(?, '%')
                {$eligibilityFilter}
                AND NOT EXISTS (
                    SELECT 1 FROM osy_matches m
                    WHERE m.osy_id = p.id AND m.opportunity_id = ?
                )
              ORDER BY p.id" . ($lockRows ? ' FOR UPDATE' : '');
    $statement = $database->prepare($query);
    if (!$statement) {
        throw new RuntimeException('Could not prepare the synthetic youth selection query.');
    }
    $statement->bind_param('si', $marker, $opportunityId);
    if (!$statement->execute()) {
        throw new RuntimeException('Could not select eligible synthetic youth.');
    }

    $result = $statement->get_result();
    $profileIds = [];
    while ($row = $result->fetch_assoc()) {
        $profileIds[] = (int) $row['id'];
    }
    return $profileIds;
}

function syntheticApplicationRecommendations(
    mysqli $database,
    int $opportunityId,
    string $marker,
    bool $hasEligibilityStatus,
    bool $lockRows = false
): array {
    $eligibilityFilter = $hasEligibilityStatus
        ? "AND COALESCE(p.eligibility_status, 'Eligible') = 'Eligible'"
        : '';
    $query = "SELECT m.id AS match_id, p.id AS profile_id
              FROM osy_matches m
              INNER JOIN osy_profiles p ON p.id = m.osy_id
              WHERE m.opportunity_id = ?
                AND m.is_application = 0
                AND m.status = 'Pending'
                AND p.status = 'Active'
                AND p.verification_status = 'Verified'
                AND p.verification_remark LIKE CONCAT(?, '%')
                {$eligibilityFilter}
              ORDER BY m.id" . ($lockRows ? ' FOR UPDATE' : '');
    $statement = $database->prepare($query);
    if (!$statement) {
        throw new RuntimeException('Could not prepare the synthetic recommendation selection query.');
    }
    $statement->bind_param('is', $opportunityId, $marker);
    if (!$statement->execute()) {
        throw new RuntimeException('Could not select eligible synthetic recommendations.');
    }

    $result = $statement->get_result();
    $recommendations = [];
    while ($row = $result->fetch_assoc()) {
        $recommendations[] = [
            'match_id' => (int) $row['match_id'],
            'profile_id' => (int) $row['profile_id'],
        ];
    }
    return $recommendations;
}

try {
    $config = syntheticApplicationConfigWithOverrides(
        syntheticApplicationLoadConfig($configPath),
        $databaseHost,
        $databasePort
    );
    $database = syntheticApplicationConnect($config);
    $matchColumns = syntheticApplicationColumns($database, 'osy_matches');
    $profileColumns = syntheticApplicationColumns($database, 'osy_profiles');
    $userColumns = syntheticApplicationColumns($database, 'users');
    $opportunityColumns = syntheticApplicationColumns($database, 'opportunities');

    foreach (['osy_id', 'opportunity_id', 'status', 'is_application', 'notes', 'updated_at'] as $required) {
        if (!isset($matchColumns[$required])) {
            throw new RuntimeException("osy_matches is missing required column {$required}; no data was changed.");
        }
    }
    foreach (['id', 'title', 'message', 'type', 'recipient_type', 'recipient_id', 'status', 'created_by'] as $required) {
        if (!isset(syntheticApplicationColumns($database, 'notifications')[$required])) {
            throw new RuntimeException("notifications is missing required column {$required}; no data was changed.");
        }
    }
    foreach (['status', 'verification_status', 'verification_remark'] as $required) {
        if (!isset($profileColumns[$required])) {
            throw new RuntimeException("osy_profiles is missing required column {$required}; no data was changed.");
        }
    }
    foreach (['status', 'is_active', 'official_provider_key', 'role'] as $required) {
        if (!isset($userColumns[$required])) {
            throw new RuntimeException("users is missing required column {$required}; no data was changed.");
        }
    }
    foreach (['status', 'deadline', 'provider_id', 'type'] as $required) {
        if (!isset($opportunityColumns[$required])) {
            throw new RuntimeException("opportunities is missing required column {$required}; no data was changed.");
        }
    }

    $marker = syntheticApplicationProfileMarker();
    $listings = syntheticApplicationListings($database, false, $providerFilter);
    if ($listings === []) {
        throw new RuntimeException('No currently open listings were found for the selected provider scope.');
    }

    $planned = [];
    $insufficientProfiles = [];
    foreach ($listings as $listing) {
        $opportunityId = (int) $listing['id'];
        $existing = syntheticApplicationExistingCount($database, $opportunityId, $marker);
        $needed = max(0, $targetPerListing - $existing);
        $convertingRecommendations = $listing['type'] === 'Job Opening';
        $candidateRows = $convertingRecommendations
            ? syntheticApplicationRecommendations(
                $database,
                $opportunityId,
                $marker,
                isset($profileColumns['eligibility_status'])
            )
            : array_map(
                static fn(int $profileId): array => ['profile_id' => $profileId, 'match_id' => null],
                syntheticApplicationCandidates(
                    $database,
                    $opportunityId,
                    $marker,
                    isset($profileColumns['eligibility_status'])
                )
            );
        $listingPlan = [
            'listing' => $listing,
            'existing' => $existing,
            'needed' => $needed,
            'converting_recommendations' => $convertingRecommendations,
            'available' => count($candidateRows),
            'candidates' => [],
        ];

        if (count($candidateRows) < $needed) {
            $insufficientProfiles[] = $listing['title'];
        } elseif ($needed > 0) {
            usort(
                $candidateRows,
                static fn(array $left, array $right): int => strcmp(
                    hash('sha256', $opportunityId . ':' . $left['profile_id'] . ':synthetic-application-seed'),
                    hash('sha256', $opportunityId . ':' . $right['profile_id'] . ':synthetic-application-seed')
                )
            );
            $listingPlan['candidates'] = array_slice($candidateRows, 0, $needed);
        }
        $planned[] = $listingPlan;
    }

    echo "Target: {$config['DB_NAME']} (Aiven port {$config['DB_PORT']})\n";
    echo "Provider scope: " . strtoupper($providerFilter) . "\n";
    echo "Pending synthetic applications per open listing: {$targetPerListing}\n";
    foreach ($planned as $entry) {
        $listing = $entry['listing'];
        $provider = strtoupper((string) $listing['official_provider_key']);
        printf(
            "- %s #%d %s: %d pending synthetic application(s), %d eligible %s, %d to %s\n",
            $provider,
            (int) $listing['id'],
            $listing['title'],
            $entry['existing'],
            $entry['available'],
            $entry['converting_recommendations'] ? 'recommendation(s)' : 'profile(s)',
            $entry['needed'],
            $entry['converting_recommendations'] ? 'convert' : 'add'
        );
    }
    $totalToAdd = array_sum(array_column($planned, 'needed'));
    echo "Total to add: {$totalToAdd}\n";

    if (!$apply) {
        echo "Preview only; no application rows or notifications were written.\n";
        exit($insufficientProfiles === [] ? 0 : 4);
    }
    if ($insufficientProfiles !== []) {
        throw new RuntimeException(
            'Insufficient eligible synthetic youth for: ' . implode(', ', $insufficientProfiles) . '. No rows were written.'
        );
    }
    if ($totalToAdd === 0) {
        echo "All open listings in the selected provider scope already meet the requested synthetic application target.\n";
        exit(0);
    }

    if (!$database->begin_transaction()) {
        throw new RuntimeException('Could not start the application transaction.');
    }
    try {
        $lockedListings = syntheticApplicationListings($database, true, $providerFilter);
        $expectedListings = array_map(
            static fn(array $row): array => [
                (int) $row['id'],
                $row['title'],
                $row['type'],
                (int) $row['provider_id'],
                strtolower((string) $row['official_provider_key']),
            ],
            $listings
        );
        $currentListings = array_map(
            static fn(array $row): array => [
                (int) $row['id'],
                $row['title'],
                $row['type'],
                (int) $row['provider_id'],
                strtolower((string) $row['official_provider_key']),
            ],
            $lockedListings
        );
        if ($expectedListings !== $currentListings) {
            throw new RuntimeException('The open TESDA/PESO listings changed after preview; no rows were committed.');
        }
        foreach ($planned as $entry) {
            $opportunityId = (int) $entry['listing']['id'];
            if (syntheticApplicationExistingCount($database, $opportunityId, $marker) !== $entry['existing']) {
                throw new RuntimeException('An existing application count changed after preview; no rows were committed.');
            }
            $currentCandidateRows = $entry['converting_recommendations']
                ? syntheticApplicationRecommendations(
                    $database,
                    $opportunityId,
                    $marker,
                    isset($profileColumns['eligibility_status']),
                    true
                )
                : array_map(
                    static fn(int $profileId): array => ['profile_id' => $profileId, 'match_id' => null],
                    syntheticApplicationCandidates(
                        $database,
                        $opportunityId,
                        $marker,
                        isset($profileColumns['eligibility_status']),
                        true
                    )
                );
            $currentCandidateIds = [];
            foreach ($currentCandidateRows as $candidateRow) {
                $key = $candidateRow['match_id'] === null
                    ? (string) $candidateRow['profile_id']
                    : $candidateRow['match_id'] . ':' . $candidateRow['profile_id'];
                $currentCandidateIds[$key] = true;
            }
            foreach ($entry['candidates'] as $candidate) {
                $key = $candidate['match_id'] === null
                    ? (string) $candidate['profile_id']
                    : $candidate['match_id'] . ':' . $candidate['profile_id'];
                if (!isset($currentCandidateIds[$key])) {
                    throw new RuntimeException('A selected synthetic youth or recommendation is no longer eligible; no rows were committed.');
                }
            }
        }

        $conversion = $database->prepare(
            "UPDATE osy_matches
             SET is_application = 1,
                 status = 'Pending',
                 notes = CASE
                     WHEN notes IS NULL OR notes = '' THEN ?
                     ELSE CONCAT(notes, '\n', ?)
                 END,
                 updated_at = NOW()
             WHERE id = ? AND opportunity_id = ?
               AND is_application = 0 AND status = 'Pending'"
        );
        if (!$conversion) {
            throw new RuntimeException('Could not prepare synthetic recommendation conversions.');
        }

        $insertColumns = ['osy_id', 'opportunity_id'];
        $valueExpressions = ['?', '?'];
        if (isset($matchColumns['match_score'])) {
            $insertColumns[] = 'match_score';
            $valueExpressions[] = 'NULL';
        }
        if (isset($matchColumns['semantic_status'])) {
            $insertColumns[] = 'semantic_status';
            $valueExpressions[] = "'not_applicable'";
        }
        if (isset($matchColumns['score_breakdown'])) {
            $insertColumns[] = 'score_breakdown';
            $valueExpressions[] = 'NULL';
        }
        $insertColumns[] = 'status';
        $valueExpressions[] = '?';
        $insertColumns[] = 'is_application';
        $valueExpressions[] = '1';
        $insertColumns[] = 'notes';
        $valueExpressions[] = '?';
        if (isset($matchColumns['created_at'])) {
            $insertColumns[] = 'created_at';
            $valueExpressions[] = 'NOW()';
        }
        if (isset($matchColumns['updated_at'])) {
            $insertColumns[] = 'updated_at';
            $valueExpressions[] = 'NOW()';
        }
        $insertSql = 'INSERT INTO osy_matches (`' . implode('`, `', $insertColumns) . '`) VALUES ('
            . implode(', ', $valueExpressions) . ')';
        $insert = $database->prepare($insertSql);
        if (!$insert) {
            throw new RuntimeException('Could not prepare application inserts.');
        }

        $syntheticNote = 'Synthetic test application; generated automatically and not a real application submission.';
        foreach ($planned as $entry) {
            foreach ($entry['candidates'] as $candidate) {
                if ($entry['converting_recommendations']) {
                    $conversion->bind_param(
                        'ssii',
                        $syntheticNote,
                        $syntheticNote,
                        $candidate['match_id'],
                        $entry['listing']['id']
                    );
                    if (!$conversion->execute() || $conversion->affected_rows !== 1) {
                        throw new RuntimeException('A synthetic PESO recommendation conversion failed; the transaction will be rolled back.');
                    }
                    continue;
                }

                $values = [$candidate['profile_id'], (int) $entry['listing']['id'], 'Pending'];
                $types = 'iis';
                $values[] = $syntheticNote;
                $types .= 's';
                $bindArguments = [$types];
                foreach ($values as $index => &$value) {
                    $bindArguments[] = &$value;
                }
                unset($value);
                if (!call_user_func_array([$insert, 'bind_param'], $bindArguments) || !$insert->execute()) {
                    throw new RuntimeException('A synthetic application insert failed; the transaction will be rolled back.');
                }
            }
        }

        $notification = $database->prepare(
            "INSERT INTO notifications
             (title, message, type, recipient_type, recipient_id, status, created_by)
             VALUES (?, ?, 'Opportunity', 'Specific', ?, 'Sent', NULL)"
        );
        if (!$notification) {
            throw new RuntimeException('Could not prepare provider notification inserts.');
        }
        foreach ($planned as $entry) {
            if ($entry['needed'] === 0) {
                continue;
            }
            $notificationTitle = 'Synthetic test applications received';
            $notificationMessage = sprintf(
                '%d synthetic test application(s) were added for "%s". These are test records, not real youth submissions.',
                $entry['needed'],
                $entry['listing']['title']
            );
            $providerId = (int) $entry['listing']['provider_id'];
            $notification->bind_param('ssi', $notificationTitle, $notificationMessage, $providerId);
            if (!$notification->execute()) {
                throw new RuntimeException('A provider notification insert failed; the transaction will be rolled back.');
            }
        }
        if (!$database->commit()) {
            throw new RuntimeException('Could not commit the synthetic application inserts.');
        }
    } catch (Throwable $exception) {
        $database->rollback();
        throw $exception;
    }

    $totalConverted = array_sum(array_map(
        static fn(array $entry): int => $entry['converting_recommendations'] ? count($entry['candidates']) : 0,
        $planned
    ));
    $totalInserted = $totalToAdd - $totalConverted;
    printf(
        "Completed: %d pending synthetic applications inserted, %d PESO recommendations converted, and %d in-app provider summary notifications created. No SMS or audit entries were sent.\n",
        $totalInserted,
        $totalConverted,
        count(array_filter($planned, static fn(array $entry): bool => $entry['needed'] > 0))
    );
} catch (Throwable $exception) {
    fwrite(STDERR, "Synthetic application seeder failed: " . $exception->getMessage() . "\n");
    exit(1);
}
