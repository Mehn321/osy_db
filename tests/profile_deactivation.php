<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/OSYProfile.php';

function assertProfileDeactivation(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$fakeDatabase = new class extends Database {
    public array $queries = [];
    public ?array $profile = ['id' => 1, 'deactivation_reason' => null];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        return $this->profile;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->queries[] = [$query, $params, $types];
        if (strpos($query, 'deactivation_reason = ?') !== false) {
            $this->profile['deactivation_reason'] = $params[1];
        }
        return 1;
    }

    public function escape(string $string): string
    {
        return addslashes($string);
    }
};

$profileReflection = new ReflectionClass(OSYProfile::class);
$profile = $profileReflection->newInstanceWithoutConstructor();
$databaseProperty = $profileReflection->getProperty('db');
$databaseProperty->setValue($profile, $fakeDatabase);
$profileColumns = $profileReflection->getProperty('profileColumns');
$profileColumns->setValue($profile, ['id', 'status', 'deactivation_reason']);
$profileListSelect = $profileReflection->getMethod('profileListSelect');
$listQuery = $profileListSelect->invoke($profile, '1=1');
assertProfileDeactivation(
    strpos($listQuery, 'p.`deactivation_reason`') !== false,
    'Paginated profile data must include the retained deactivation reason.'
);

$applyFilters = $profileReflection->getMethod('applyFilters');
foreach ([
    [['status' => 'Verified Youth'], "LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'verified'"],
    [['status' => 'Deactivated'], "p.status IN ('Deactivated', 'Inactive')"],
] as [$filters, $expectedCondition]) {
    $query = ' WHERE 1=1';
    $applyFilters->invokeArgs($profile, [&$filters, &$query]);
    assertProfileDeactivation(
        strpos($query, $expectedCondition) !== false,
        'Youth status must apply the selected status group.'
    );
}

$missingReason = $profile->setStatus(1, 'Deactivated');
assertProfileDeactivation(!$missingReason['success'], 'Deactivation must require a reason.');

$otherReason = $profile->setStatus(1, 'Deactivated', 'Other', 'Duplicate test record');
assertProfileDeactivation($otherReason['success'], 'A valid Other note must allow deactivation.');
assertProfileDeactivation(
    $otherReason['deactivation_reason'] === 'Other: Duplicate test record',
    'The Other note must be retained with the deactivation reason.'
);

$reactivated = $profile->setStatus(1, 'Active');
assertProfileDeactivation(
    $reactivated['success'] && $reactivated['deactivation_reason'] === 'Other: Duplicate test record',
    'Reactivation must retain the latest deactivation reason.'
);

echo "Profile deactivation checks passed.\n";
