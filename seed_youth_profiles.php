<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This synthetic profile seeder is available from the command line only.\n");
}

$options = array_slice($argv, 1);
if (in_array('--help', $options, true)) {
    echo "Usage: php seed_youth_profiles.php [--profile-type=mix|OSY|Regular] [--apply --confirm-db=TEST_DATABASE]\n";
    echo "Preview is the default. Apply is limited to loopback databases and requires the exact database name.\n";
    exit(0);
}

$apply = in_array('--apply', $options, true);
$profileType = 'mix';
$confirmedDatabase = null;
foreach ($options as $option) {
    if ($option === '--apply') {
        continue;
    }
    if (str_starts_with($option, '--profile-type=')) {
        $profileType = substr($option, strlen('--profile-type='));
        continue;
    }
    if (str_starts_with($option, '--confirm-db=')) {
        $confirmedDatabase = substr($option, strlen('--confirm-db='));
        continue;
    }
    fwrite(STDERR, "Unknown option: {$option}\nUse --help for usage.\n");
    exit(2);
}

if (!in_array($profileType, ['mix', 'OSY', 'Regular'], true)) {
    fwrite(STDERR, "Invalid profile type. Choose mix, OSY, or Regular.\n");
    exit(2);
}
if (!$apply && $confirmedDatabase !== null) {
    fwrite(STDERR, "--confirm-db can only be used together with --apply.\n");
    exit(2);
}

require_once __DIR__ . '/config/database.php';

$target = DB_HOST . '/' . DB_NAME;
if (!in_array(strtolower(DB_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "Configured database target: {$target}\n");
    fwrite(STDERR, "Refusing to connect: this seeder only supports a local database host.\n");
    exit(3);
}

if ($apply) {
    if ($confirmedDatabase !== DB_NAME) {
        fwrite(STDERR, "Refusing to apply: pass --confirm-db=" . DB_NAME . " to confirm this local test database.\n");
        exit(3);
    }
}

require_once __DIR__ . '/init.php';
echo "Configured database target: {$target}\n";

function youthSeedSlug(string $value): string
{
    $slug = strtolower(trim($value));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim((string) $slug, '-');
}

function youthSeedEmail(string $barangaySlug, int $sequence): string
{
    return sprintf('dummyseeker22+seed-%s-%03d@gmail.com', $barangaySlug, $sequence);
}

function youthSeedProfileData(
    string $barangay,
    string $barangaySlug,
    int $barangayIndex,
    int $sequence,
    string $profileType,
    array $educationLevels
): array {
    $globalIndex = ($barangayIndex * 50) + $sequence - 1;
    $lastNames = [
        'Palangan', 'Manlangit', 'Tare', 'Toylo', 'Eltagon', 'Galindo',
        'Virtudez', 'Aclo', 'Paylaga', 'Cos', 'Ebarat', 'Mangao',
        'Balo', 'Lumaray', 'Sabuero', 'Tahud', 'Cagas', 'Cahanap',
        'Anggang', 'Lusing', 'Rada', 'Pescador', 'Dajao',
    ];
    $maleNames = ['Alex', 'Daniel', 'Gabriel', 'John', 'Joshua', 'Miguel', 'Paolo', 'Rafael'];
    $femaleNames = ['Angela', 'Bea', 'Camille', 'Clarisse', 'Elena', 'Janelle', 'Maria', 'Sofia'];
    $skills = [
        'Food Preparation', 'Agriculture', 'Carpentry', 'Digital Literacy',
        'Sewing', 'Customer Service', 'Basic Electrical', 'Automotive',
    ];
    $interests = ['Community Service', 'Entrepreneurship', 'Technology', 'Sports', 'Arts'];

    $gender = ($globalIndex % 2 === 0) ? 'Female' : 'Male';
    $firstNames = $gender === 'Female' ? $femaleNames : $maleNames;
    $skill = $skills[$globalIndex % count($skills)];
    $age = 15 + ($globalIndex % 16);
    $dateOfBirth = (new DateTimeImmutable('today'))->modify("-{$age} years")->format('Y-m-d');
    $purok = 'Demo Purok ' . (($globalIndex % 10) + 1);
    $type = $profileType === 'mix'
        ? (($globalIndex % 2 === 0) ? 'OSY' : 'Regular')
        : $profileType;

    return [
        'profile_type' => $type,
        'first_name' => $firstNames[$globalIndex % count($firstNames)],
        'middle_name' => null,
        'last_name' => $lastNames[$globalIndex % count($lastNames)],
        'email' => youthSeedEmail($barangaySlug, $sequence),
        'phone' => null,
        'age' => $age,
        'gender' => $gender,
        'civil_status' => 'Single',
        'education_level' => $educationLevels[$globalIndex % count($educationLevels)],
        'barangay' => $barangay,
        'province' => 'Misamis Occidental',
        'municipality' => 'Panaon',
        'purok' => $purok,
        'address' => $purok,
        'primary_skill' => $skill,
        'skills' => $skill,
        'interests' => $interests[$globalIndex % count($interests)],
        'eligibility_status' => 'Eligible',
        'status' => 'Active',
        'date_of_birth' => $dateOfBirth,
        'registration_status' => 'Approved',
        'verification_status' => 'Verified',
        'verification_remark' => 'Synthetic test profile; not a real youth record. No identity or consent is asserted.',
        'consent_accepted' => 0,
    ];
}

function youthSeedExists(Database $database, array $profile): bool
{
    $existing = $database->fetchOne(
        'SELECT id, first_name, last_name, barangay FROM osy_profiles WHERE email = ? LIMIT 1',
        [$profile['email']],
        's'
    );
    if (!$existing) {
        return false;
    }
    if (
        $existing['first_name'] !== $profile['first_name']
        || $existing['last_name'] !== $profile['last_name']
        || $existing['barangay'] !== $profile['barangay']
    ) {
        throw new RuntimeException("Seed alias {$profile['email']} belongs to a different profile; refusing to overwrite it.");
    }
    return true;
}

function youthSeedInsert(Database $database, array $profile, int $reviewerId, array $availableColumns): int
{
    $valuesByColumn = [
        'profile_type' => $profile['profile_type'],
        'first_name' => $profile['first_name'],
        'middle_name' => $profile['middle_name'],
        'last_name' => $profile['last_name'],
        'email' => $profile['email'],
        'phone' => $profile['phone'],
        'age' => $profile['age'],
        'gender' => $profile['gender'],
        'civil_status' => $profile['civil_status'],
        'education_level' => $profile['education_level'],
        'barangay' => $profile['barangay'],
        'province' => $profile['province'],
        'municipality' => $profile['municipality'],
        'purok' => $profile['purok'],
        'address' => $profile['address'],
        'primary_skill' => $profile['primary_skill'],
        'skills' => $profile['skills'],
        'interests' => $profile['interests'],
        'eligibility_status' => $profile['eligibility_status'],
        'status' => $profile['status'],
        'date_of_birth' => $profile['date_of_birth'],
        'registration_status' => $profile['registration_status'],
        'verification_status' => $profile['verification_status'],
        'verification_remark' => $profile['verification_remark'],
        'consent_accepted' => $profile['consent_accepted'],
        'approved_by' => $reviewerId,
        'approved_at' => date('Y-m-d H:i:s'),
        'created_by' => null,
    ];
    if (in_array('created_at', $availableColumns, true)) {
        $valuesByColumn['created_at'] = date('Y-m-d H:i:s');
    }
    if (in_array('updated_at', $availableColumns, true)) {
        $valuesByColumn['updated_at'] = date('Y-m-d H:i:s');
    }

    $columns = array_values(array_filter(
        array_keys($valuesByColumn),
        static fn(string $column): bool => in_array($column, $availableColumns, true)
    ));
    $values = array_map(static fn(string $column) => $valuesByColumn[$column], $columns);
    $types = '';
    foreach ($values as $value) {
        $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
    }

    $database->execute(
        'INSERT INTO osy_profiles (' . implode(', ', $columns) . ')
         VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
        $values,
        $types
    );
    return (int) $database->lastInsertId();
}

try {
    $transactionStarted = false;
    $barangayRows = $database->fetchAll(
        "SELECT value FROM system_references WHERE category = 'barangay' AND is_active = 1 ORDER BY value"
    );
    $educationRows = $database->fetchAll(
        "SELECT value FROM system_references WHERE category = 'education_level' AND is_active = 1 ORDER BY value"
    );
    $barangays = array_values(array_filter(array_map(
        static fn(array $row): string => trim((string) $row['value']),
        $barangayRows
    )));
    $educationLevels = array_values(array_filter(array_map(
        static fn(array $row): string => trim((string) $row['value']),
        $educationRows
    )));

    if ($barangays === []) {
        throw new RuntimeException('No active barangays were found in system_references.');
    }
    if ($educationLevels === []) {
        throw new RuntimeException('No active education levels were found in system_references.');
    }

    $availableColumns = array_column($database->fetchAll('SHOW COLUMNS FROM osy_profiles'), 'Field');
    $requiredColumns = [
        'profile_type', 'first_name', 'last_name', 'email', 'age', 'gender',
        'civil_status', 'education_level', 'barangay', 'primary_skill',
        'registration_status', 'verification_status', 'verification_remark',
        'consent_accepted', 'approved_by', 'approved_at',
    ];
    $missingColumns = array_values(array_diff($requiredColumns, $availableColumns));
    if ($missingColumns !== []) {
        throw new RuntimeException('The local osy_profiles schema is missing required columns: ' . implode(', ', $missingColumns));
    }

    $plans = [];
    foreach ($barangays as $barangayIndex => $barangay) {
        $slug = youthSeedSlug($barangay);
        $missing = [];
        for ($sequence = 1; $sequence <= 50; $sequence++) {
            $profile = youthSeedProfileData(
                $barangay,
                $slug,
                $barangayIndex,
                $sequence,
                $profileType,
                $educationLevels
            );
            if (!youthSeedExists($database, $profile)) {
                $missing[] = $profile;
            }
        }
        $plans[] = ['barangay' => $barangay, 'profiles' => $missing];
    }

    $plannedCount = array_sum(array_map(
        static fn(array $plan): int => count($plan['profiles']),
        $plans
    ));
    echo "Synthetic profile plan ({$profileType}; 50 profiles per active barangay):\n";
    foreach ($plans as $plan) {
        printf("- %s: %d to add\n", $plan['barangay'], count($plan['profiles']));
    }
    echo "Total to add: {$plannedCount}\n";

    if (!$apply) {
        echo "Preview only; no profile rows were written.\n";
        exit(0);
    }
    if ($plannedCount === 0) {
        echo "All planned seed profiles already exist; no changes made.\n";
        exit(0);
    }

    $reviewer = $database->fetchOne(
        "SELECT id FROM users
         WHERE role IN ('lydo', 'admin') AND status = 'Active' AND is_active = 1
         ORDER BY CASE WHEN role = 'lydo' THEN 0 ELSE 1 END, id
         LIMIT 1"
    );
    if (!$reviewer) {
        throw new RuntimeException('No active LYDO/admin reviewer exists in this test database.');
    }

    $database->beginTransaction();
    $transactionStarted = true;
    try {
        $insertedByBarangay = [];
        foreach ($plans as $plan) {
            $inserted = 0;
            foreach ($plan['profiles'] as $profile) {
                youthSeedInsert($database, $profile, (int) $reviewer['id'], $availableColumns);
                $inserted++;
            }
            $insertedByBarangay[$plan['barangay']] = $inserted;
        }
        if (!$database->commit()) {
            throw new RuntimeException('Could not commit the profile inserts.');
        }
        $transactionStarted = false;
    } catch (Throwable $e) {
        $database->rollback();
        $transactionStarted = false;
        throw $e;
    }

    (new Cache(60))->forgetPrefix('profiles_');
    echo "Inserted {$plannedCount} synthetic profiles:\n";
    foreach ($insertedByBarangay as $barangay => $inserted) {
        printf("- %s: %d added\n", $barangay, $inserted);
    }
} catch (Throwable $e) {
    if (!empty($transactionStarted)) {
        $database->rollback();
    }
    fwrite(STDERR, "Seeder failed: " . $e->getMessage() . "\n");
    exit(1);
}
