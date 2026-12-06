<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This TESDA program seeder is available from the command line only.\n");
}

$options = array_slice($argv, 1);
$apply = in_array('--apply', $options, true);
$confirmedDatabase = null;
$confirmedDeadlines = null;
$configPath = __DIR__ . '/.env.bak';
$deadlines = [];
$deadlineOptions = [
    '--deadline-smaw-nc-i=' => 'smaw_nc_i',
    '--deadline-smaw-nc-ii=' => 'smaw_nc_ii',
    '--deadline-driving-nc-ii=' => 'driving_nc_ii',
    '--deadline-computer-systems-servicing-nc-ii=' => 'computer_systems_servicing_nc_ii',
];

foreach ($options as $option) {
    if ($option === '--apply') {
        continue;
    }
    if ($option === '--help') {
        echo "Usage: php seed_tesda_programs.php [--config=PATH] [--apply --confirm-db=defaultdb]\n";
        echo "Open listings require four exact future dates and --confirm-deadlines=confirmed-by-tesda.\n";
        echo "Preview is the default; no database rows are written unless --apply is provided.\n";
        exit(0);
    }
    if (str_starts_with($option, '--config=')) {
        $configPath = substr($option, strlen('--config='));
        continue;
    }
    if (str_starts_with($option, '--confirm-db=')) {
        $confirmedDatabase = substr($option, strlen('--confirm-db='));
        continue;
    }
    if (str_starts_with($option, '--confirm-deadlines=')) {
        $confirmedDeadlines = substr($option, strlen('--confirm-deadlines='));
        continue;
    }
    $matchedDeadline = false;
    foreach ($deadlineOptions as $prefix => $key) {
        if (str_starts_with($option, $prefix)) {
            $deadlines[$key] = substr($option, strlen($prefix));
            $matchedDeadline = true;
            break;
        }
    }
    if (!$matchedDeadline) {
        fwrite(STDERR, "Unknown option: {$option}\nUse --help for usage.\n");
        exit(2);
    }
}

if (!$apply && ($confirmedDatabase !== null || $confirmedDeadlines !== null)) {
    fwrite(STDERR, "Confirmation options can only be used together with --apply.\n");
    exit(2);
}
if ($apply && $confirmedDatabase !== 'defaultdb') {
    fwrite(STDERR, "Refusing to apply: pass --confirm-db=defaultdb to confirm the Aiven target.\n");
    exit(3);
}

$requiredDeadlineKeys = array_values($deadlineOptions);
if ($apply) {
    $missingDeadlines = array_values(array_diff($requiredDeadlineKeys, array_keys($deadlines)));
    if ($missingDeadlines !== []) {
        fwrite(STDERR, "Refusing to publish Open listings without exact TESDA-confirmed deadlines for all four programs.\n");
        exit(3);
    }
    if ($confirmedDeadlines !== 'confirmed-by-tesda') {
        fwrite(STDERR, "Refusing to apply: pass --confirm-deadlines=confirmed-by-tesda only after verifying the dates with TESDA.\n");
        exit(3);
    }
}

function tesdaLoadConfig(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('The selected database configuration file is unavailable.');
    }

    $config = [];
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
        $config[$name] = $value;
    }

    foreach (['DB_HOST', 'DB_USER', 'DB_NAME', 'DB_PORT'] as $required) {
        if (!isset($config[$required]) || $config[$required] === '') {
            throw new RuntimeException("Database configuration is missing {$required}.");
        }
    }
    return $config;
}

function tesdaConnect(array $config): mysqli
{
    $host = strtolower(rtrim($config['DB_HOST'], '.'));
    if (!str_ends_with($host, '.aivencloud.com')) {
        throw new RuntimeException('Refusing to connect: this seeder is restricted to an Aiven MySQL host.');
    }
    if ($config['DB_NAME'] !== 'defaultdb') {
        throw new RuntimeException('Refusing to connect: this seeder is restricted to Aiven defaultdb.');
    }

    $database = mysqli_init();
    $database->ssl_set(null, null, null, null, null);
    if (!$database->real_connect(
        $config['DB_HOST'],
        $config['DB_USER'],
        $config['DB_PASS'] ?? '',
        $config['DB_NAME'],
        (int)$config['DB_PORT'],
        null,
        MYSQLI_CLIENT_SSL
    )) {
        throw new RuntimeException('Aiven MySQL connection failed (error ' . $database->connect_errno . ').');
    }
    if (!$database->set_charset('utf8mb4')) {
        throw new RuntimeException('Could not set the Aiven database character set.');
    }
    return $database;
}

function tesdaFetchPrograms(mysqli $database): array
{
    return [
        [
            'key' => 'smaw_nc_i',
            'title' => 'Shielded Metal Arc Welding (SMAW) NC I',
            'duration' => '268 hours',
            'deadline' => null,
        ],
        [
            'key' => 'smaw_nc_ii',
            'title' => 'Shielded Metal Arc Welding (SMAW) NC II',
            'duration' => '268 hours',
            'deadline' => null,
        ],
        [
            'key' => 'driving_nc_ii',
            'title' => 'Driving NC II',
            'duration' => '118 hours',
            'deadline' => null,
        ],
        [
            'key' => 'computer_systems_servicing_nc_ii',
            'title' => 'Computer Systems Servicing NC II',
            'duration' => '280 hours',
            'deadline' => null,
        ],
    ];
}

function tesdaValidateDeadlines(array $programs, array $deadlines, string $databaseToday): array
{
    foreach ($programs as &$program) {
        $date = $deadlines[$program['key']] ?? null;
        if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new RuntimeException('Every deadline must use the exact YYYY-MM-DD format.');
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            throw new RuntimeException("Invalid deadline date for {$program['title']}.");
        }
        if ($date < $databaseToday) {
            throw new RuntimeException("The deadline for {$program['title']} is in the past.");
        }
        $program['deadline'] = $date;
    }
    unset($program);
    return $programs;
}

function tesdaProvider(mysqli $database): array
{
    $result = $database->query(
        "SELECT id FROM users "
        . "WHERE role='training_provider' AND official_provider_key='tesda' "
        . "AND status='Active' AND is_active=1"
    );
    if (!$result) {
        throw new RuntimeException('Could not verify the active TESDA provider account.');
    }
    if ($result->num_rows !== 1) {
        throw new RuntimeException('Expected exactly one active TESDA training-provider account.');
    }
    return $result->fetch_assoc();
}

function tesdaExistingTitles(mysqli $database, array $programs, int $providerId): array
{
    $statement = $database->prepare(
        "SELECT id,title FROM opportunities "
        . "WHERE type='Vocational Training' AND provider_id=? "
        . 'AND LOWER(TRIM(title))=LOWER(TRIM(?)) LIMIT 1'
    );
    if (!$statement) {
        throw new RuntimeException('Could not prepare exact-title duplicate check.');
    }

    $existing = [];
    foreach ($programs as $program) {
        $statement->bind_param('is', $providerId, $program['title']);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        if ($row) {
            $existing[] = $program['title'];
        }
    }
    return $existing;
}

function tesdaVerifyRows(mysqli $database, array $programs, int $providerId): void
{
    $statement = $database->prepare(
        "SELECT title,duration,location,tuition_fee,total_slots,deadline,status,provider_id,created_by "
        . "FROM opportunities WHERE type='Vocational Training' AND provider_id=? "
        . 'AND LOWER(TRIM(title))=LOWER(TRIM(?))'
    );
    if (!$statement) {
        throw new RuntimeException('Could not prepare inserted-program verification.');
    }

    foreach ($programs as $program) {
        $statement->bind_param('is', $providerId, $program['title']);
        $statement->execute();
        $rows = $statement->get_result();
        if ($rows->num_rows !== 1) {
            throw new RuntimeException("Expected exactly one saved listing for {$program['title']}.");
        }
        $row = $rows->fetch_assoc();
        if (
            $row['duration'] !== $program['duration']
            || $row['location'] !== 'P-3 Calderon Street, Barangay Nacional, Jimenez, 7204 Misamis Occidental'
            || (float)$row['tuition_fee'] !== 0.0
            || (int)$row['total_slots'] !== 30
            || $row['deadline'] !== $program['deadline']
            || $row['status'] !== 'Open'
            || (int)$row['provider_id'] !== $providerId
            || (int)$row['created_by'] !== $providerId
        ) {
            throw new RuntimeException("Saved listing verification failed for {$program['title']}.");
        }
    }
}

try {
    $config = tesdaLoadConfig($configPath);
    $database = tesdaConnect($config);
    $programs = tesdaFetchPrograms($database);
    $serverDate = $database->query('SELECT CURDATE() AS today')->fetch_assoc()['today'];

    if ($apply) {
        $programs = tesdaValidateDeadlines($programs, $deadlines, $serverDate);
    } else {
        foreach ($programs as &$program) {
            $program['deadline'] = $deadlines[$program['key']] ?? null;
        }
        unset($program);
    }

    $provider = tesdaProvider($database);
    $providerId = (int)$provider['id'];
    $duplicates = tesdaExistingTitles($database, $programs, $providerId);
    if ($duplicates !== []) {
        throw new RuntimeException(
            'Exact titles already exist under the TESDA provider; refusing duplicates: '
            . implode('; ', $duplicates)
        );
    }

    echo "Target: Aiven defaultdb; existing active TESDA provider account verified.\n";
    foreach ($programs as $program) {
        printf(
            "- %s | %s | 30 slots | free | %s | deadline: %s\n",
            $program['title'],
            $program['duration'],
            'P-3 Calderon Street, Barangay Nacional, Jimenez, 7204 Misamis Occidental',
            $program['deadline'] ?? 'not supplied'
        );
    }
    if (!$apply) {
        echo "Preview only; no program rows were written.\n";
        if (count($deadlines) !== count($requiredDeadlineKeys)) {
            echo "Apply is blocked until exact future deadlines are confirmed with TESDA for all four programs.\n";
        }
        exit(0);
    }

    $columnsResult = $database->query('SHOW COLUMNS FROM opportunities');
    if (!$columnsResult) {
        throw new RuntimeException('Could not inspect the Aiven opportunities schema.');
    }
    $availableColumns = [];
    while ($column = $columnsResult->fetch_assoc()) {
        $availableColumns[] = $column['Field'];
    }
    $requiredColumns = [
        'title', 'type', 'training_provider', 'tuition_fee', 'duration',
        'location', 'description', 'total_slots', 'deadline', 'status',
        'provider_id', 'created_by',
    ];
    $missing = array_values(array_diff($requiredColumns, $availableColumns));
    if ($missing !== []) {
        throw new RuntimeException('Aiven opportunities schema is missing: ' . implode(', ', $missing));
    }

    if (!$database->begin_transaction()) {
        throw new RuntimeException('Could not start the Aiven transaction.');
    }
    try {
        $provider = tesdaProvider($database);
        if ((int)$provider['id'] !== $providerId) {
            throw new RuntimeException('The active TESDA provider account changed after preflight.');
        }
        $duplicates = tesdaExistingTitles($database, $programs, $providerId);
        if ($duplicates !== []) {
            throw new RuntimeException('An exact-title listing appeared after preflight; refusing duplicates.');
        }

        $insert = $database->prepare(
            "INSERT INTO opportunities "
            . '(title,type,training_provider,tuition_fee,duration,location,description,total_slots,deadline,status,provider_id,created_by,created_at) '
            . "VALUES (?,'Vocational Training','TESDA',0,?,?,?,30,?,'Open',?,?,NOW())"
        );
        if (!$insert) {
            throw new RuntimeException('Could not prepare TESDA program insert.');
        }
        $location = 'P-3 Calderon Street, Barangay Nacional, Jimenez, 7204 Misamis Occidental';

        foreach ($programs as $program) {
            $description = 'Training program listing. Contact the TESDA provider for schedule and enrollment requirements.';
            $insert->bind_param(
                'sssssii',
                $program['title'],
                $program['duration'],
                $location,
                $description,
                $program['deadline'],
                $providerId,
                $providerId
            );
            if (!$insert->execute() || $insert->affected_rows !== 1) {
                throw new RuntimeException('Insert failed for ' . $program['title'] . ' (MySQL error ' . $insert->errno . ').');
            }
        }

        tesdaVerifyRows($database, $programs, $providerId);
        if (!$database->commit()) {
            throw new RuntimeException('Could not commit the TESDA program listings.');
        }
    } catch (Throwable $error) {
        $database->rollback();
        throw $error;
    }

    require_once __DIR__ . '/Classes/Cache.php';
    $cache = new Cache();
    $cache->forgetPrefix('opportunities_');
    $cache->forget('landing_open_opportunities');

    echo "Created and verified four Open TESDA vocational-training listings transactionally.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'TESDA program seeder failed: ' . $error->getMessage() . "\n");
    exit(1);
}
