<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../includes/schema_updates.php';

class UserNameSchemaMigrationTestDatabase extends Database
{
    public array $executed = [];

    public function __construct()
    {
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        return [
            ['Field' => 'id'],
            ['Field' => 'password'],
            ['Field' => 'fullname'],
        ];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = $query;
        return 1;
    }
}

function assertUserNameSchemaMigration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new UserNameSchemaMigrationTestDatabase();
ensureUserNameColumns($database);

assertUserNameSchemaMigration(
    count($database->executed) === 3,
    'The migration should add both name columns and then backfill human account names.'
);
assertUserNameSchemaMigration(
    str_contains($database->executed[0], 'ADD COLUMN `first_name`')
        && str_contains($database->executed[1], 'ADD COLUMN `last_name`'),
    'The migration should add first and last name columns in order.'
);
assertUserNameSchemaMigration(
    str_contains($database->executed[2], 'p.first_name')
        && str_contains($database->executed[2], 'p.last_name')
        && str_contains($database->executed[2], "u.role IN ('admin', 'lydo', 'sk_chairman', 'youth')"),
    'The migration should prefer linked youth profile names and only backfill human roles.'
);

echo "User name schema migration checks passed.\n";
