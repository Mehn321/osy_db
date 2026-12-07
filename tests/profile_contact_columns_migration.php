<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../includes/schema_updates.php';

class ProfileContactColumnsMigrationTestDatabase extends Database
{
    public array $columns;
    public array $queries = [];

    public function __construct(array $columns)
    {
        $this->columns = $columns;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (strpos($query, 'SHOW COLUMNS FROM `osy_profiles`') === 0) {
            return array_map(
                static fn(string $field): array => ['Field' => $field],
                $this->columns
            );
        }

        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->queries[] = $query;
        if (preg_match('/ADD COLUMN `([^`]+)`/', $query, $matches)) {
            $this->columns[] = $matches[1];
        }

        return 1;
    }
}

function assertProfileContactColumnsMigration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$legacyDatabase = new ProfileContactColumnsMigrationTestDatabase(['id', 'last_name']);
ensureProfileContactColumns($legacyDatabase);
assertProfileContactColumnsMigration(
    $legacyDatabase->queries === [
        'ALTER TABLE `osy_profiles` ADD COLUMN `email` VARCHAR(255) DEFAULT NULL AFTER `last_name`',
        'ALTER TABLE `osy_profiles` ADD COLUMN `phone` VARCHAR(50) DEFAULT NULL AFTER `email`',
    ],
    'Legacy profiles should receive the missing email and phone columns.'
);

ensureProfileContactColumns($legacyDatabase);
assertProfileContactColumnsMigration(
    count($legacyDatabase->queries) === 2,
    'The profile contact migration should not add duplicate columns when rerun.'
);

$currentDatabase = new ProfileContactColumnsMigrationTestDatabase(['id', 'last_name', 'email', 'phone']);
ensureProfileContactColumns($currentDatabase);
assertProfileContactColumnsMigration(
    $currentDatabase->queries === [],
    'Existing profile contact columns should not be modified.'
);

echo "Profile contact column migration checks passed.\n";
