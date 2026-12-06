<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This synthetic profile seeder is available from the command line only.\n");
}

$options = array_slice($argv, 1);
$apply = in_array('--apply', $options, true);
$confirmedDatabase = null;
$configPath = __DIR__ . '/.env.bak';
foreach ($options as $option) {
    if ($option === '--apply') {
        continue;
    }
    if ($option === '--help') {
        echo "Usage: php seed_youth_profiles_targets.php [--config=PATH] [--apply --confirm-db=defaultdb]\n";
        echo "Preview is the default. Apply is restricted to the confirmed Aiven defaultdb target.\n";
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

function targetSeedLoadConfig(string $path): array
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
    return $values;
}

function targetSeedConnect(array $config): mysqli
{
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
        throw new RuntimeException('Database connection failed (MySQL error ' . $database->connect_errno . ').');
    }
    if (!$database->set_charset('utf8mb4')) {
        throw new RuntimeException('Could not set the database character set.');
    }
    return $database;
}

function targetSeedBind(mysqli_stmt $statement, string $types, array &$values): void
{
    $arguments = [$types];
    foreach ($values as &$value) {
        $arguments[] = &$value;
    }
    unset($value);
    if (!call_user_func_array([$statement, 'bind_param'], $arguments)) {
        throw new RuntimeException('Prepared-statement parameter binding failed.');
    }
}

function targetSeedColumnInfo(mysqli $database): array
{
    $result = $database->query('SHOW COLUMNS FROM osy_profiles');
    if (!$result) {
        throw new RuntimeException('Could not inspect the youth profile schema.');
    }
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[$row['Field']] = $row;
    }
    return $columns;
}

function targetSeedTypes(array $columns, array $fields, array $rows): string
{
    $types = '';
    foreach ($rows as $row) {
        foreach ($fields as $field) {
            $type = strtolower($columns[$field]['Type']);
            if (preg_match('/^(tinyint|smallint|mediumint|int|bigint|bit|bool)/', $type)) {
                $types .= 'i';
            } elseif (preg_match('/^(decimal|float|double|real)/', $type)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
        }
    }
    return $types;
}

function targetSeedCountByBarangay(mysqli $database, array $barangays): array
{
    $placeholders = implode(',', array_fill(0, count($barangays), '?'));
    $statement = $database->prepare(
        'SELECT LOWER(TRIM(barangay)) AS barangay, COUNT(*) AS profile_count FROM osy_profiles '
        . 'WHERE LOWER(TRIM(barangay)) IN (' . $placeholders . ') '
        . 'GROUP BY LOWER(TRIM(barangay))'
    );
    if (!$statement) {
        throw new RuntimeException('Could not prepare barangay count query.');
    }
    $values = array_map('strtolower', $barangays);
    targetSeedBind($statement, str_repeat('s', count($values)), $values);
    $statement->execute();
    $counts = [];
    $result = $statement->get_result();
    while ($row = $result->fetch_assoc()) {
        $counts[strtolower(trim($row['barangay']))] = (int)$row['profile_count'];
    }
    return $counts;
}

function targetSeedEducationLevels(mysqli $database): array
{
    $result = $database->query(
        "SELECT value FROM system_references "
        . "WHERE category = 'education_level' AND is_active = 1 ORDER BY value"
    );
    if (!$result) {
        throw new RuntimeException('Could not load active education references.');
    }
    $levels = [];
    while ($row = $result->fetch_assoc()) {
        $value = trim((string)$row['value']);
        if ($value !== '') {
            $levels[] = $value;
        }
    }
    if ($levels === []) {
        throw new RuntimeException('No active education levels are configured.');
    }
    return $levels;
}

function targetSeedActiveBarangays(mysqli $database): array
{
    $result = $database->query(
        "SELECT value FROM system_references WHERE category = 'barangay' AND is_active = 1"
    );
    if (!$result) {
        throw new RuntimeException('Could not load active barangay references.');
    }
    $values = [];
    while ($row = $result->fetch_assoc()) {
        $values[strtolower(trim((string)$row['value']))] = trim((string)$row['value']);
    }
    return $values;
}

function targetSeedExistingKeys(mysqli $database, array $barangays): array
{
    $placeholders = implode(',', array_fill(0, count($barangays), '?'));
    $statement = $database->prepare(
        'SELECT first_name, middle_name, last_name, barangay, date_of_birth '
        . 'FROM osy_profiles WHERE LOWER(TRIM(barangay)) IN (' . $placeholders . ')'
    );
    if (!$statement) {
        throw new RuntimeException('Could not prepare duplicate identity preflight.');
    }
    $values = array_map('strtolower', $barangays);
    targetSeedBind($statement, str_repeat('s', count($values)), $values);
    $statement->execute();
    $keys = [];
    $result = $statement->get_result();
    while ($row = $result->fetch_assoc()) {
        $key = json_encode([
            strtolower(trim((string)$row['barangay'])),
            strtolower(trim((string)$row['first_name'])),
            strtolower(trim((string)$row['middle_name'])),
            strtolower(trim((string)$row['last_name'])),
            (string)$row['date_of_birth'],
        ]);
        $keys[$key] = true;
    }
    return $keys;
}

function targetSeedProfile(
    string $barangay,
    int $globalIndex,
    int $sequence,
    array $educationLevels,
    array &$existingKeys
): array {
    $femaleNames = ['Angela', 'Bea', 'Camille', 'Clarisse', 'Elena', 'Janelle', 'Maria', 'Sofia'];
    $maleNames = ['Alex', 'Daniel', 'Gabriel', 'John', 'Joshua', 'Miguel', 'Paolo', 'Rafael'];
    $middleNames = [
        'Abigail', 'Adela', 'Aileen', 'Andrea', 'Beatriz', 'Cecilia', 'Diana', 'Elise',
        'Francis', 'Gabrielle', 'Isabel', 'Jacqueline', 'Katrina', 'Lourdes', 'Mae',
        'Nadine', 'Patricia', 'Ramon', 'Rosario', 'Teresa', 'Victoria', 'Andres',
        'Benjamin', 'Carlos', 'Emmanuel', 'Jose', 'Luis', 'Miguel', 'Noel', 'Rafael',
    ];
    $lastNames = [
        'Palangan', 'Manlangit', 'Tare', 'Toylo', 'Eltagon', 'Galindo',
        'Virtudez', 'Aclo', 'Paylaga', 'Cos', 'Ebarat', 'Mangao',
        'Balo', 'Lumaray', 'Sabuero', 'Tahud', 'Cagas', 'Cahanap',
        'Anggang', 'Lusing', 'Rada', 'Pescador', 'Dajao',
    ];
    $skills = [
        'Food Preparation', 'Agriculture', 'Carpentry', 'Digital Literacy',
        'Sewing', 'Customer Service', 'Basic Electrical', 'Automotive',
    ];
    $occupations = [
        'Food preparation assistant', 'Farm helper', 'Carpentry assistant',
        'Computer literacy learner', 'Home sewing and garment repair',
        'Customer service assistant', 'Electrical helper', 'Automotive service assistant',
    ];
    $interests = ['Community Service', 'Entrepreneurship', 'Technology', 'Sports', 'Arts'];
    $reasons = [
        'Synthetic profile; education history is for testing only.',
        'Synthetic profile; school attendance details are not real.',
        'Synthetic profile; no real youth or education record is represented.',
    ];
    $gender = ($globalIndex % 2 === 0) ? 'Female' : 'Male';
    $firstNames = $gender === 'Female' ? $femaleNames : $maleNames;
    $age = 15 + ($globalIndex % 16);
    $dateOfBirth = (new DateTimeImmutable('today'))->modify("-{$age} years")->format('Y-m-d');
    $profileType = ($globalIndex % 2 === 0) ? 'OSY' : 'Regular';
    $firstName = $firstNames[intdiv($globalIndex, 2) % count($firstNames)];
    $middleName = $middleNames[intdiv($globalIndex, 3) % count($middleNames)];
    $lastName = $lastNames[$globalIndex % count($lastNames)];

    $key = json_encode([
        strtolower($barangay),
        strtolower($firstName),
        strtolower($middleName),
        strtolower($lastName),
        $dateOfBirth,
    ]);
    while (isset($existingKeys[$key])) {
        $globalIndex++;
        $gender = ($globalIndex % 2 === 0) ? 'Female' : 'Male';
        $firstNames = $gender === 'Female' ? $femaleNames : $maleNames;
        $age = 15 + ($globalIndex % 16);
        $dateOfBirth = (new DateTimeImmutable('today'))->modify("-{$age} years")->format('Y-m-d');
        $profileType = ($globalIndex % 2 === 0) ? 'OSY' : 'Regular';
        $firstName = $firstNames[intdiv($globalIndex, 2) % count($firstNames)];
        $middleName = $middleNames[intdiv($globalIndex, 3) % count($middleNames)];
        $lastName = $lastNames[$globalIndex % count($lastNames)];
        $key = json_encode([
            strtolower($barangay),
            strtolower($firstName),
            strtolower($middleName),
            strtolower($lastName),
            $dateOfBirth,
        ]);
    }
    $existingKeys[$key] = true;
    $skillIndex = $globalIndex % count($skills);
    $purok = 'Synthetic Purok ' . (($sequence % 10) + 1);

    return [
        'profile_type' => $profileType,
        'first_name' => $firstName,
        'middle_name' => $middleName,
        'last_name' => $lastName,
        'age' => $age,
        'gender' => $gender,
        'civil_status' => 'Single',
        'education_level' => $educationLevels[$globalIndex % count($educationLevels)],
        'barangay' => $barangay,
        'province' => 'Misamis Occidental',
        'municipality' => 'Panaon',
        'region' => 'Region X (Northern Mindanao)',
        'purok' => $purok,
        'address' => $purok . ', ' . $barangay . ', Panaon, Misamis Occidental',
        'primary_skill' => $skills[$skillIndex],
        'skills' => $skills[$skillIndex],
        'interests' => $interests[$globalIndex % count($interests)],
        'eligibility_status' => 'Eligible',
        'occupation' => $occupations[$skillIndex],
        'status' => 'Active',
        'date_of_birth' => $dateOfBirth,
        'registration_status' => 'Approved',
        'verification_status' => 'Verified',
        'verification_remark' => 'Synthetic test profile; not a real youth record. No identity or consent is asserted. Batch 2.',
        'consent_accepted' => 0,
        'approved_at' => date('Y-m-d H:i:s'),
        'created_by' => null,
        'reason_for_not_in_school' => $profileType === 'OSY'
            ? $reasons[$globalIndex % count($reasons)]
            : null,
        'engagement_status' => $profileType === 'OSY' ? 'Seeking Employment' : 'Studying',
    ];
}

try {
    $config = targetSeedLoadConfig($configPath);
    if ($config['DB_NAME'] !== 'defaultdb') {
        throw new RuntimeException('This batch is scoped only to the confirmed Aiven defaultdb database.');
    }
    $normalizedHost = strtolower(rtrim($config['DB_HOST'], '.'));
    if ($apply && (
        !str_ends_with($normalizedHost, '.aivencloud.com')
        || in_array($normalizedHost, ['localhost', '127.0.0.1', '::1'], true)
    )) {
        throw new RuntimeException('Refusing to apply: the confirmed target must be an Aiven database host.');
    }

    $target = [
        'Baga' => 83,
        'Salimpuno' => 201,
        'Mohon' => 116,
        'Bangko' => 70,
        'Camanucan' => 62,
        'San Andres' => 105,
        'San Juan' => 110,
        'Lutao' => 216,
        'Dela Paz' => 143,
        'Magsaysay' => 64,
    ];
    $approvedStartingCounts = [
        'baga' => 61,
        'salimpuno' => 54,
        'mohon' => 50,
        'bangko' => 50,
        'camanucan' => 50,
        'san andres' => 50,
        'san juan' => 53,
        'lutao' => 52,
        'dela paz' => 52,
        'magsaysay' => 57,
    ];
    $database = targetSeedConnect($config);
    $columns = targetSeedColumnInfo($database);
    $requiredColumns = [
        'profile_type', 'first_name', 'middle_name', 'last_name', 'age', 'gender',
        'civil_status', 'education_level', 'barangay', 'province', 'municipality',
        'purok', 'address', 'primary_skill', 'skills', 'interests',
        'eligibility_status', 'occupation', 'status', 'date_of_birth',
        'registration_status', 'verification_status', 'verification_remark',
        'consent_accepted', 'approved_by', 'approved_at', 'created_by',
        'region', 'reason_for_not_in_school', 'engagement_status',
    ];
    $missingColumns = array_values(array_diff($requiredColumns, array_keys($columns)));
    if ($missingColumns !== []) {
        throw new RuntimeException('The Aiven profile schema is missing required columns: ' . implode(', ', $missingColumns));
    }

    $referenceNames = targetSeedActiveBarangays($database);
    $canonicalBarangays = [];
    foreach ($target as $requestedName => $goal) {
        $key = strtolower($requestedName);
        if (!isset($referenceNames[$key])) {
            throw new RuntimeException("The active barangay reference '{$requestedName}' is missing.");
        }
        $canonicalBarangays[$requestedName] = $referenceNames[$key];
    }
    $educationLevels = targetSeedEducationLevels($database);
    $counts = targetSeedCountByBarangay($database, array_values($canonicalBarangays));
    $plans = [];
    $plannedTotal = 0;
    foreach ($target as $barangay => $goal) {
        $count = $counts[strtolower($canonicalBarangays[$barangay])] ?? 0;
        if ($count > $goal) {
            throw new RuntimeException("{$barangay} already has {$count} profiles, above the requested target {$goal}.");
        }
        $toAdd = $goal - $count;
        $plans[$barangay] = ['current' => $count, 'target' => $goal, 'add' => $toAdd];
        $plannedTotal += $toAdd;
    }

    echo "Target database: Aiven defaultdb\n";
    foreach ($plans as $barangay => $plan) {
        printf(
            "- %s: current %d, target %d, add %d\n",
            $barangay,
            $plan['current'],
            $plan['target'],
            $plan['add']
        );
    }
    echo "Total profiles to add: {$plannedTotal}\n";
    if (!$apply) {
        echo "Preview only; no profile rows were written.\n";
        exit(0);
    }
    if ($plannedTotal === 0) {
        echo "All requested barangay targets are already met; no changes made.\n";
        exit(0);
    }
    foreach ($approvedStartingCounts as $barangay => $approvedCount) {
        $actualCount = $counts[$barangay] ?? 0;
        if ($actualCount !== $approvedCount) {
            throw new RuntimeException(
                'Aiven counts changed since plan approval; run preview and request approval for the revised totals.'
            );
        }
    }

    $batchMarker = 'Synthetic test profile; not a real youth record. No identity or consent is asserted. Batch 2.';
    $markerCheck = $database->prepare(
        'SELECT COUNT(*) AS n FROM osy_profiles WHERE verification_remark=?'
    );
    if (!$markerCheck) {
        throw new RuntimeException('Could not preflight the second-batch marker.');
    }
    $markerCheck->bind_param('s', $batchMarker);
    $markerCheck->execute();
    if ((int)$markerCheck->get_result()->fetch_assoc()['n'] !== 0) {
        throw new RuntimeException('Second-batch synthetic marker already exists; refusing a repeat insert.');
    }

    $approver = $database->query(
        "SELECT id FROM users WHERE role IN ('lydo','admin') "
        . "AND status='Active' AND is_active=1 "
        . "ORDER BY CASE WHEN role='lydo' THEN 0 ELSE 1 END,id LIMIT 1"
    );
    if (!$approver || !($approverRow = $approver->fetch_assoc())) {
        throw new RuntimeException('No active LYDO/admin approver is configured in Aiven.');
    }
    $approverId = (int)$approverRow['id'];
    $targetNames = array_values($canonicalBarangays);
    $existingKeys = targetSeedExistingKeys($database, $targetNames);

    $insertFields = [
        'profile_type', 'first_name', 'middle_name', 'last_name', 'age', 'gender',
        'civil_status', 'education_level', 'barangay', 'province', 'municipality',
        'region', 'purok', 'address', 'primary_skill', 'skills', 'interests',
        'eligibility_status', 'occupation', 'status', 'date_of_birth',
        'registration_status', 'verification_status', 'verification_remark',
        'consent_accepted', 'approved_by', 'approved_at', 'created_by',
        'reason_for_not_in_school', 'engagement_status',
    ];
    $insertFields = array_values(array_filter(
        $insertFields,
        static function ($field) use ($columns) {
            return isset($columns[$field]);
        }
    ));
    $quotedFields = implode(',', array_map(static function ($field) {
        return '`' . $field . '`';
    }, $insertFields));

    $generatedRows = [];
    foreach (array_keys($target) as $index => $barangay) {
        $currentCount = $plans[$barangay]['current'];
        for ($sequence = 1; $sequence <= $plans[$barangay]['add']; $sequence++) {
            $globalIndex = ($index * 257) + $currentCount + $sequence - 1;
            $profile = targetSeedProfile(
                $canonicalBarangays[$barangay],
                $globalIndex,
                $currentCount + $sequence,
                $educationLevels,
                $existingKeys
            );
            $profile['verification_remark'] = $batchMarker;
            $profile['approved_by'] = $approverId;
            $values = [];
            foreach ($insertFields as $field) {
                $values[] = $profile[$field] ?? null;
            }
            $generatedRows[$barangay][] = $values;
        }
    }
    if (array_sum(array_map('count', $generatedRows)) !== $plannedTotal) {
        throw new RuntimeException('Generated profile count differs from the preview plan.');
    }

    if (!$database->begin_transaction()) {
        throw new RuntimeException('Could not start the Aiven transaction.');
    }
    try {
        $freshCounts = targetSeedCountByBarangay($database, array_values($canonicalBarangays));
        foreach ($plans as $barangay => $plan) {
            $freshCount = $freshCounts[strtolower($canonicalBarangays[$barangay])] ?? 0;
            if ($freshCount !== $plan['current']) {
                throw new RuntimeException('Aiven profile counts changed during seeding; transaction aborted.');
            }
        }

        foreach ($generatedRows as $barangay => $rows) {
            foreach (array_chunk($rows, 50) as $chunk) {
                $oneRowPlaceholders = '(' . implode(',', array_fill(0, count($insertFields), '?')) . ')';
                $allValues = [];
                foreach ($chunk as $rowValues) {
                    array_push($allValues, ...$rowValues);
                }
                $rowTypes = targetSeedTypes($columns, $insertFields, $chunk);
                $statement = $database->prepare(
                    'INSERT INTO osy_profiles (' . $quotedFields . ') VALUES '
                    . implode(',', array_fill(0, count($chunk), $oneRowPlaceholders))
                );
                if (!$statement) {
                    throw new RuntimeException("Could not prepare insert for {$barangay}.");
                }
                targetSeedBind($statement, $rowTypes, $allValues);
                if (!$statement->execute() || $statement->affected_rows !== count($chunk)) {
                    throw new RuntimeException("Insert failed for {$barangay} (MySQL error {$statement->errno}).");
                }
            }
        }

        $markerVerify = $database->prepare(
            'SELECT COUNT(*) AS n, SUM(consent_accepted=0) AS no_consent '
            . 'FROM osy_profiles WHERE verification_remark=?'
        );
        if (!$markerVerify) {
            throw new RuntimeException('Could not prepare inserted marker verification.');
        }
        $markerVerify->bind_param('s', $batchMarker);
        $markerVerify->execute();
        $markerRow = $markerVerify->get_result()->fetch_assoc();
        if ((int)$markerRow['n'] !== $plannedTotal || (int)$markerRow['no_consent'] !== $plannedTotal) {
            throw new RuntimeException('Inserted batch marker or consent verification failed.');
        }

        $finalCounts = targetSeedCountByBarangay($database, array_values($canonicalBarangays));
        foreach ($target as $barangay => $goal) {
            $finalCount = $finalCounts[strtolower($canonicalBarangays[$barangay])] ?? 0;
            if ($finalCount !== $goal) {
                throw new RuntimeException("Final count verification failed for {$barangay}.");
            }
        }

        if (!$database->commit()) {
            throw new RuntimeException('Could not commit the Aiven profile insert transaction.');
        }
    } catch (Throwable $error) {
        $database->rollback();
        throw $error;
    }

    echo "Inserted {$plannedTotal} synthetic youth profiles transactionally.\n";
    echo "Verified every requested barangay is at its target; all {$plannedTotal} inserted rows have consent_accepted=0.\n";
    echo "No matches, applications, accounts, contact details, identity documents, or images were created.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Seeder failed: ' . $error->getMessage() . "\n");
    exit(1);
}
