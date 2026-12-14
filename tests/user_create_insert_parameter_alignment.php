<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class UserCreateInsertAlignmentTestDatabase extends Database
{
    public array $executed = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        return null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = [$query, $params, $types];
        return 1;
    }

    public function beginTransaction()
    {
        return true;
    }

    public function commit()
    {
        return true;
    }

    public function rollback()
    {
        return true;
    }

    public function lastInsertId()
    {
        return 42;
    }
}

function assertUserCreateInsertAlignment(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new UserCreateInsertAlignmentTestDatabase();
$user = new User($database);
$result = $user->createUser([
    'username' => 'skchairman_test',
    'email' => 'chairman@example.test',
    'fullname' => 'Test Chairman',
    'role' => 'sk_chairman',
    'barangay' => 'Baga',
    'temp_password_required' => 1,
]);

assertUserCreateInsertAlignment($result['success'], 'A valid SK Chairman account should be created.');
assertUserCreateInsertAlignment(!empty($database->executed), 'The user INSERT should be executed.');

[$query, $params, $types] = $database->executed[0];
assertUserCreateInsertAlignment(
    preg_match('/INSERT INTO users\s*\(([^)]+)\)\s*VALUES\s*\((.+)\)\s*$/is', $query, $matches) === 1,
    'The user INSERT columns and values should be available for validation.'
);

$columns = array_map('trim', explode(',', $matches[1]));
$values = array_map('trim', explode(',', $matches[2]));
assertUserCreateInsertAlignment(
    count($columns) === count($values),
    'The users INSERT must provide one value for every column.'
);
assertUserCreateInsertAlignment(
    substr_count($matches[2], '?') === count($params) && strlen($types) === count($params),
    'The users INSERT placeholders, bound parameters, and type declarations must align.'
);
assertUserCreateInsertAlignment(
    end($values) === 'NOW()',
    'The users INSERT should continue assigning created_at with NOW().'
);
assertUserCreateInsertAlignment(
    in_array('first_name', $columns, true) && in_array('last_name', $columns, true),
    'User creation should persist first and last names in separate columns.'
);
assertUserCreateInsertAlignment(
    $params[array_search('first_name', $columns, true)] === 'Test'
        && $params[array_search('last_name', $columns, true)] === 'Chairman',
    'Legacy full-name input should be split into first and last names.'
);
assertUserCreateInsertAlignment(
    User::formatName(['first_name' => 'Nia', 'last_name' => 'Rivera']) === 'Nia Rivera',
    'Display names should be composed from first and last name fields.'
);
assertUserCreateInsertAlignment(
    User::formatName(['fullname' => 'Demo Organization']) === 'Demo Organization',
    'Organization names should continue to display when no personal name is set.'
);

$eightCharacterPasswordResult = (new User(new UserCreateInsertAlignmentTestDatabase()))->createUser([
    'username' => 'eight_char_test',
    'email' => 'eight_char@example.test',
    'fullname' => 'Test User',
    'role' => 'youth',
    'password' => 'Abcdef1!',
]);
assertUserCreateInsertAlignment(
    $eightCharacterPasswordResult['success'],
    'A strong password of exactly 8 characters should be accepted.'
);

$sevenCharacterPasswordResult = (new User(new UserCreateInsertAlignmentTestDatabase()))->createUser([
    'username' => 'seven_char_test',
    'email' => 'seven_char@example.test',
    'fullname' => 'Test User',
    'role' => 'youth',
    'password' => 'Abcde1!',
]);
assertUserCreateInsertAlignment(
    !$sevenCharacterPasswordResult['success']
        && $sevenCharacterPasswordResult['message'] === 'Password must be at least 8 characters long.',
    'A password shorter than 8 characters should be rejected with the 8-character minimum.'
);

echo "User creation INSERT parameter alignment checks passed.\n";
