<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Report.php';

class ReportProfileSchemaTestDatabase extends Database
{
    public string $profileQuery = '';
    public array $profileParams = [];
    public string $profileTypes = '';

    public function __construct()
    {
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (strpos($query, 'SHOW COLUMNS FROM osy_profiles') === 0) {
            return array_map(
                static fn(string $field): array => ['Field' => $field],
                [
                    'id',
                    'first_name',
                    'middle_name',
                    'last_name',
                    'gender',
                    'civil_status',
                    'date_of_birth',
                    'age',
                    'barangay',
                    'education_level',
                    'engagement_status',
                    'primary_skill',
                    'profile_type',
                    'created_at',
                    'verification_status',
                    'status',
                ]
            );
        }

        $this->profileQuery = $query;
        $this->profileParams = $params;
        $this->profileTypes = $types;
        return [];
    }
}

$database = new ReportProfileSchemaTestDatabase();
$report = new Report($database);
$report->getYouthProfilingProfiles();

foreach ([
    "'' AS suffix",
    "'' AS address",
    "'' AS purok",
    "'Misamis Occidental' AS province",
    "'Panaon' AS municipality",
    'engagement_status AS occupation',
] as $expectedFallback) {
    if (strpos($database->profileQuery, $expectedFallback) === false) {
        throw new RuntimeException("Expected legacy-schema fallback missing: {$expectedFallback}");
    }
}

echo "Report profile schema compatibility checks passed.\n";
