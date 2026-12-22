<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Location.php';
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../Classes/OSYProfile.php';
require_once __DIR__ . '/../Classes/Matching.php';
require_once __DIR__ . '/../Classes/Dashboard.php';
require_once __DIR__ . '/../Classes/Report.php';
require_once __DIR__ . '/../Classes/Cache.php';
require_once __DIR__ . '/../includes/staff-profile-helpers.php';

function assertTrueCond(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertSameVal(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\n  Expected: " . var_export($expected, true) . "\n  Actual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

class ConsistencyMockConnection
{
    public function begin_transaction(): void {}
    public function commit(): bool { return true; }
    public function rollback(): void {}
}

class ConsistencyMockDatabase extends Database
{
    public array $queries = [];
    public array $fetchAllMap = [];
    public array $fetchOneMap = [];
    public ConsistencyMockConnection $connection;

    public function __construct()
    {
        $this->connection = new ConsistencyMockConnection();
    }

    public function getConnection()
    {
        return $this->connection;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = ['fetchAll', $query, $params, $types];
        foreach ($this->fetchAllMap as $needle => $result) {
            if (strpos($query, $needle) !== false) {
                return is_callable($result) ? $result($query, $params, $types) : $result;
            }
        }
        return [];
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = ['fetchOne', $query, $params, $types];
        foreach ($this->fetchOneMap as $needle => $result) {
            if (strpos($query, $needle) !== false) {
                return is_callable($result) ? $result($query, $params, $types) : $result;
            }
        }
        return null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->queries[] = ['execute', $query, $params, $types];
        return 1;
    }

    public function lastInsertId()
    {
        return 512;
    }

    public function escape($str): string
    {
        return addslashes((string) $str);
    }
}

if (!class_exists('MatchingSyncQueue')) {
    class MatchingSyncQueue
    {
        public static array $syncedIds = [];
        public function __construct(Database $database) {}
        public function requestProfileSync(int $profileId): bool
        {
            self::$syncedIds[] = $profileId;
            return true;
        }
    }
}

// 1. Location helper checks
assertSameVal(null, Location::ageGroupFromAge(14), 'Age 14 should not map to KK youth age group');
assertSameVal('Child Youth (15-17 yrs old)', Location::ageGroupFromAge(15), 'Age 15 should map to Child Youth');
assertSameVal('Core Youth (18-24 yrs old)', Location::ageGroupFromAge(20), 'Age 20 should map to Core Youth');
assertSameVal('Young Adult (25-30 yrs old)', Location::ageGroupFromAge(30), 'Age 30 should map to Young Adult');
assertSameVal(null, Location::ageGroupFromAge(31), 'Age 31 should not map to KK youth age group');
assertTrueCond(Location::isEligibleYouthAge(15) === true, 'Age 15 is eligible youth age');
assertTrueCond(Location::isEligibleYouthAge(30) === true, 'Age 30 is eligible youth age');
assertTrueCond(Location::isEligibleYouthAge(14) === false, 'Age 14 is not eligible youth age');
assertTrueCond(Location::isEligibleYouthAge(31) === false, 'Age 31 is not eligible youth age');
$dob14 = (new DateTimeImmutable('today'))->modify('-14 years')->format('Y-m-d');
$dob31 = (new DateTimeImmutable('today'))->modify('-31 years')->format('Y-m-d');
assertSameVal(14, Location::calculateAgeFromDob($dob14), 'calculateAgeFromDob computes age 14');
assertSameVal(31, Location::calculateAgeFromDob($dob31), 'calculateAgeFromDob computes age 31');

assertSameVal(
    'Juan D. Dela Cruz Jr.',
    Location::formatFullName([
        'first_name' => 'Juan',
        'middle_name' => 'D.',
        'last_name' => 'Dela Cruz',
        'suffix' => 'Jr.',
    ]),
    'formatFullName joins middle name and suffix'
);
assertSameVal(
    'Ana Santos',
    Location::formatFullName([
        'first_name' => 'Ana',
        'middle_name' => '',
        'last_name' => 'Santos',
        'suffix' => '',
    ]),
    'formatFullName omits blank optional parts'
);
assertTrueCond(in_array('Other', Location::genders(), true), 'Location::genders includes Other');
assertTrueCond(in_array('Solo Parent', Location::civilStatuses(), true) || in_array('Single', Location::civilStatuses(), true), 'Location::civilStatuses provides standard values');
assertTrueCond(count(Location::civilStatuses()) === 8, 'Location::civilStatuses returns the 8 KK values');
assertTrueCond(in_array('Part-Time Work', Location::engagementStatuses(), true), 'Location::engagementStatuses supports Part-Time Work');
assertTrueCond(in_array('Self-Employed', Location::workStatuses(), true), 'Location::workStatuses supports Self-Employed');

// 2. Reference fallback and legacy preservation
$cache = new Cache(3600);
$cache->forget('ref_cat_education_level');
$cache->forget('ref_cat_govt_id_type');
$refMemProp = new ReflectionProperty(Reference::class, 'memoryCache');
$refMemProp->setAccessible(true);
$refMemProp->setValue(null, []);

$db = new ConsistencyMockDatabase();
$ref = new Reference($db);
$eduDefault = $ref->getEducationLevels('Solo Vocational');
assertSameVal('Solo Vocational', $eduDefault[0], 'getEducationLevels prepends legacy current value');
assertTrueCond(in_array('Elementary Level', $eduDefault, true), 'getEducationLevels falls back to defaults when table empty');

$govtDefault = $ref->getGovtIdTypes();
assertTrueCond(in_array('National ID', $govtDefault, true), 'getGovtIdTypes falls back to defaults when table empty');

$cache->forget('ref_cat_education_level');
$refMemProp->setValue(null, []);
$db->fetchAllMap['FROM system_references'] = [
    ['value' => 'Custom Degree'],
    ['value' => 'High School Grad'],
];
$eduCustom = $ref->getEducationLevels('High School Grad');
assertSameVal(['Custom Degree', 'High School Grad'], $eduCustom, 'getEducationLevels reads DB options without duplicating existing current value');

$cache->forget('ref_cat_education_level');
$cache->forget('ref_cat_govt_id_type');
$refMemProp->setValue(null, []);

// 3. Staff profile collection helper: create vs partial update
$dob19 = (new DateTimeImmutable('today'))->modify('-19 years -10 days')->format('Y-m-d');
$createData = osy_collect_profile_post_data([
    'first_name' => 'Maria',
    'middle_name' => 'Clara',
    'last_name' => 'Reyes',
    'suffix' => 'III',
    'date_of_birth' => $dob19,
    'age' => '99', // must be overridden by DOB
    'work_status' => 'Unemployed',
    'engagement_status' => 'In Training',
    'skills' => 'Welding, Plumbing',
    'certificates' => 'NC II Welding',
    'experience_years' => '2',
    'youth_classification' => 'OSY',
    'specific_needs' => ['PWD'],
    'attended_kk_assembly' => 'Yes',
    'kk_assembly_attendance_count' => '1-2 Times',
    'kk_assembly_absence_reason' => 'Not Interested',
    'consent_accepted' => '1',
    'data_privacy_accepted' => '1',
], [], false);

assertSameVal(19, $createData['age'], 'DOB takes precedence over stale submitted age');
assertSameVal('Core Youth (18-24 yrs old)', $createData['youth_age_group'], 'Age group computed from DOB age');
assertSameVal('Unemployed', $createData['work_status'], 'work_status preserved');
assertSameVal('In Training', $createData['engagement_status'], 'engagement_status remains independent of work_status');
assertSameVal('Welding, Plumbing', $createData['skills'], 'skills saved separately');
assertSameVal('NC II Welding', $createData['certificates'], 'certificates saved separately');
assertSameVal(2, $createData['experience_years'], 'experience_years cast to int');
assertSameVal(null, $createData['specific_needs'], 'specific_needs cleared unless Youth w/ Specific needs');
assertSameVal(null, $createData['kk_assembly_absence_reason'], 'kk_assembly_absence_reason cleared when attended=Yes');
assertSameVal(Location::DEFAULT_REGION, $createData['region'], 'create defaults region');
assertSameVal(1, $createData['consent_accepted'], 'consent_accepted recorded');
assertSameVal(1, $createData['data_privacy_accepted'], 'data_privacy_accepted recorded');

// Partial modal update: omitted keys must NOT exist in returned array
$partialData = osy_collect_profile_post_data([
    'first_name' => 'Maria Updated',
    'last_name' => 'Reyes',
    'work_status' => 'Employed',
    'engagement_status' => 'Part-Time Work',
    'certificates' => 'NC II + First Aid',
], ['date_of_birth' => $dob19, 'region' => 'Region X'], true);

assertSameVal('Maria Updated', $partialData['first_name'], 'Partial update keeps submitted first_name');
assertTrueCond(!array_key_exists('skills', $partialData), 'Partial update must not overwrite omitted skills with NULL');
assertTrueCond(!array_key_exists('govt_id_number', $partialData), 'Partial update must not overwrite omitted govt_id_number');
assertSameVal('Part-Time Work', $partialData['engagement_status'], 'Partial update keeps independent engagement_status');
assertSameVal('NC II + First Aid', $partialData['certificates'], 'Partial update saves certificates');

// 4. OSYProfile create, update & filter queries
$osyProfileColsProp = new ReflectionProperty(OSYProfile::class, 'cachedProfileColumns');
$osyProfileColsProp->setAccessible(true);
$osyProfileColsProp->setValue(null, null);

$osyDb = new ConsistencyMockDatabase();
$osyProfileColumns = [
    ['Field' => 'id'], ['Field' => 'first_name'], ['Field' => 'middle_name'],
    ['Field' => 'last_name'], ['Field' => 'suffix'], ['Field' => 'email'],
    ['Field' => 'phone'], ['Field' => 'age'], ['Field' => 'youth_age_group'],
    ['Field' => 'education_level'], ['Field' => 'skills'], ['Field' => 'certificates'],
    ['Field' => 'work_status'], ['Field' => 'engagement_status'],
    ['Field' => 'consent_accepted'], ['Field' => 'data_privacy_accepted'],
    ['Field' => 'govt_id_image'], ['Field' => 'image_path'],
    ['Field' => 'identity_document_path'], ['Field' => 'certificate_document_path'],
];
$osyDb->fetchAllMap['SHOW COLUMNS FROM `osy_profiles`'] = $osyProfileColumns;
$osyDb->fetchAllMap['SHOW COLUMNS FROM osy_profiles'] = $osyProfileColumns;
$osyDb->fetchOneMap['p.id = ?'] = [
    'id' => 512,
    'first_name' => 'Juan',
    'last_name' => 'Dela Cruz',
    'age' => 26,
    'status' => 'Active',
    'barangay' => 'Poblacion',
    'education_level' => 'High School Grad',
    'skills' => 'Carpentry',
    'certificates' => 'NC II',
    'govt_id_image' => null,
    'image_path' => null,
    'identity_document_path' => null,
    'certificate_document_path' => null,
];

$profileModel = new OSYProfile($osyDb);
$createRes = $profileModel->create([
    'first_name' => 'Juan',
    'last_name' => 'Dela Cruz',
    'email' => 'juan@example.com',
    'phone' => '09171234567',
    'age' => 26,
    'education_level' => 'High School Grad',
    'skills' => 'Carpentry',
    'certificates' => 'NC II Carpentry',
    'consent_accepted' => 1,
    'data_privacy_accepted' => 1,
]);
assertTrueCond($createRes['success'] === true, 'OSYProfile::create succeeds with mocked DB');
$insertEntry = null;
foreach ($osyDb->queries as $q) {
    if ($q[0] === 'execute' && strpos($q[1], 'INSERT INTO osy_profiles') !== false) {
        $insertEntry = $q;
        break;
    }
}
assertTrueCond($insertEntry !== null, 'OSYProfile::create executed INSERT');
assertTrueCond(strpos($insertEntry[1], 'email') !== false && strpos($insertEntry[1], 'phone') !== false, 'OSYProfile::create keeps email & phone when schema has them');
assertTrueCond(strpos($insertEntry[1], 'youth_age_group') !== false, 'OSYProfile::create derives youth_age_group when age is set');
assertTrueCond(in_array('Young Adult (25-30 yrs old)', $insertEntry[2], true), 'OSYProfile::create computes Young Adult for age 26');

$updateRes = $profileModel->update(512, [
    'certificates' => 'NC III Carpentry',
    'data_privacy_accepted' => 1,
    'consent_accepted' => 1,
    'email' => 'juan.new@example.com',
]);
assertTrueCond($updateRes['success'] === true, 'OSYProfile::update succeeds');
$updateEntry = null;
foreach ($osyDb->queries as $q) {
    if ($q[0] === 'execute' && strpos($q[1], 'UPDATE osy_profiles SET') !== false) {
        $updateEntry = $q;
        break;
    }
}
assertTrueCond($updateEntry !== null, 'OSYProfile::update executed UPDATE');
assertTrueCond(
    strpos($updateEntry[1], 'certificates = ?') !== false
    && strpos($updateEntry[1], 'data_privacy_accepted = ?') !== false
    && strpos($updateEntry[1], 'email = ?') !== false,
    'OSYProfile::update persists certificates, data_privacy_accepted, and email'
);

$osyDb->queries = [];
$profileModel->getAll([
    'youth_classification' => 'OSY',
    'work_status' => 'Unemployed',
    'youth_age_group' => 'Core Youth (18-24 yrs old)',
    'search' => 'welding',
]);
$selectQuery = '';
foreach ($osyDb->queries as $q) {
    if ($q[0] === 'fetchAll' && strpos($q[1], 'FROM osy_profiles p') !== false) {
        $selectQuery = $q[1];
        break;
    }
}
assertTrueCond(
    strpos($selectQuery, "TRIM(p.youth_classification) = 'OSY'") !== false
    && strpos($selectQuery, "TRIM(p.work_status) = 'Unemployed'") !== false
    && strpos($selectQuery, "TRIM(p.youth_age_group) = 'Core Youth (18-24 yrs old)'") !== false
    && strpos($selectQuery, "p.primary_skill LIKE '%welding%'") !== false,
    'OSYProfile::getAll applies KK filters and primary_skill search'
);

// 5. Matching Annex 3 education level ranking
$matching = new Matching($osyDb);
$eduMethod = new ReflectionMethod(Matching::class, 'educationLevelValue');
$eduMethod->setAccessible(true);
assertSameVal(1, $eduMethod->invoke($matching, 'Elementary Level'), 'Annex 3 Elementary Level rank');
assertSameVal(2, $eduMethod->invoke($matching, 'Elementary Grad'), 'Annex 3 Elementary Grad rank');
assertSameVal(3, $eduMethod->invoke($matching, 'High School Level'), 'Annex 3 High School Level rank');
assertSameVal(4, $eduMethod->invoke($matching, 'High School Grad'), 'Annex 3 High School Grad rank');
assertSameVal(6, $eduMethod->invoke($matching, 'Vocational Grad'), 'Annex 3 Vocational Grad rank');
assertSameVal(7, $eduMethod->invoke($matching, 'College Level'), 'Annex 3 College Level rank');
assertSameVal(8, $eduMethod->invoke($matching, 'College Grad'), 'Annex 3 College Grad rank');

// 6. Dashboard & Report query consistency checks
$dashDb = new ConsistencyMockDatabase();
$dash = new Dashboard($dashDb);
$dash->getRecentRegistrations(5);
$dash->getRecentRegistrationsByBarangay('Poblacion', 5);
$dash->getRecentOpportunitiesByProvider(7, 5);
$dashSqls = array_map(static fn($q) => $q[1], $dashDb->queries);
$recentSql = implode("\n", $dashSqls);
assertTrueCond(
    strpos($recentSql, 'p.middle_name') !== false
    && strpos($recentSql, 'p.suffix') !== false
    && strpos($recentSql, 'AS display_status') !== false
    && strpos($recentSql, 'AS applicant_count') !== false,
    'Dashboard queries expose middle_name, suffix, display_status, and applicant_count'
);

$repDb = new ConsistencyMockDatabase();
$repDb->fetchAllMap['SHOW COLUMNS FROM osy_profiles'] = $osyDb->fetchAllMap['SHOW COLUMNS FROM osy_profiles'];
$rep = new Report($repDb);
$rep->getYouthProfilingProfiles([
    'youth_classification' => 'OSY',
    'work_status' => 'Looking for Work',
    'youth_age_group' => 'Core Youth (18-24 yrs old)',
]);
$repSql = '';
foreach ($repDb->queries as $q) {
    if ($q[0] === 'fetchAll' && strpos($q[1], 'WHERE 1=1') !== false) {
        $repSql = $q[1];
        break;
    }
}
assertTrueCond(
    strpos($repSql, 'youth_classification = ?') !== false
    && strpos($repSql, 'work_status = ?') !== false
    && strpos($repSql, 'youth_age_group = ?') !== false,
    'Report::getYouthProfilingProfiles applies youth_classification, work_status, and youth_age_group filters'
);

// 7. Age 15-30 enforcement & rejection deactivation consistency
$underageCreate = $profileModel->create([
    'first_name' => 'Young',
    'last_name' => 'User',
    'date_of_birth' => $dob14,
]);
assertTrueCond($underageCreate['success'] === false, 'OSYProfile::create rejects age 14');

$overageUpdate = $profileModel->update(512, [
    'date_of_birth' => $dob31,
]);
assertTrueCond($overageUpdate['success'] === false, 'OSYProfile::update rejects age 31');

$osyDb->queries = [];
$rejectRes = $profileModel->setVerificationStatus(512, 'Rejected', 'Invalid document', 1);
assertTrueCond($rejectRes['success'] === true, 'setVerificationStatus accepts Rejected');
$rejectSql = '';
foreach ($osyDb->queries as $q) {
    if ($q[0] === 'execute' && strpos($q[1], 'UPDATE osy_profiles SET') !== false) {
        $rejectSql = $q[1];
        break;
    }
}
assertTrueCond(
    strpos($rejectSql, 'status = ?') !== false && strpos($rejectSql, 'deactivation_reason = ?') !== false,
    'Rejected youth profile is also deactivated in osy_profiles'
);

$osyDb->queries = [];
$profileModel->getAll(['status' => 'Active']);
$activeFilterSql = '';
foreach ($osyDb->queries as $q) {
    if ($q[0] === 'fetchAll' && strpos($q[1], 'FROM osy_profiles p') !== false) {
        $activeFilterSql = $q[1];
        break;
    }
}
assertTrueCond(
    strpos($activeFilterSql, "LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'verified'") !== false,
    'Active profile filter requires Verified verification_status'
);

$dashDb->queries = [];
$dash->getActiveOSY();
$dashActiveSql = $dashDb->queries[0][1] ?? '';
assertTrueCond(
    strpos($dashActiveSql, "LOWER(TRIM(COALESCE(verification_status, ''))) = 'verified'") !== false,
    'Dashboard::getActiveOSY counts only Verified profiles'
);

// 8. Staff create & edit required-field validation parity
assertTrueCond(
    osy_validate_staff_profile_data(['first_name' => 'Juan'], false) !== null,
    'Staff create validation rejects missing required fields'
);
assertSameVal(
    null,
    osy_validate_staff_profile_data([
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'age' => 20,
        'gender' => 'Male',
        'civil_status' => 'Single',
        'profile_type' => 'OSY',
        'barangay' => 'Poblacion',
        'purok' => 'Purok 1',
        'education_level' => 'High School Grad',
        'primary_skill' => 'Carpentry',
        'phone' => '09171234567',
        'email' => 'juan@example.com',
    ], false),
    'Staff create validation accepts complete valid payload'
);
assertTrueCond(
    osy_validate_staff_profile_data(['primary_skill' => ''], true) !== null,
    'Staff edit validation rejects clearing a required field'
);
assertTrueCond(
    osy_validate_staff_profile_data(['phone' => '123'], true) !== null,
    'Staff edit validation rejects invalid phone format'
);

echo "PASS: System data consistency assertions passed.\n";
