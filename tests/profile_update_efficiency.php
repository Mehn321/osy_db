<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/OSYProfile.php';

class ProfileUpdateEfficiencyConnection
{
    public bool $transactionStarted = false;
    public bool $transactionCommitted = false;

    public function begin_transaction(): void
    {
        $this->transactionStarted = true;
    }

    public function commit(): bool
    {
        $this->transactionCommitted = true;
        return true;
    }

    public function rollback(): void
    {
        $this->transactionStarted = false;
    }
}

class ProfileUpdateEfficiencyDatabase extends Database
{
    public array $executed = [];
    public ProfileUpdateEfficiencyConnection $connection;

    public function __construct()
    {
        $this->connection = new ProfileUpdateEfficiencyConnection();
    }

    public function getConnection()
    {
        return $this->connection;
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

    public function lastInsertId()
    {
        return 301;
    }
}

class ProfileUpdateEfficiencyProfile extends OSYProfile
{
    public array $currentProfile = [];

    public function getById(int $id): ?array
    {
        return $this->currentProfile;
    }
}

class MatchingSyncQueue
{
    public static array $requestedProfileIds = [];

    public function __construct(Database $database)
    {
    }

    public function requestProfileSync(int $profileId): bool
    {
        self::$requestedProfileIds[] = $profileId;
        return true;
    }
}

function assertProfileUpdateEfficiency(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new ProfileUpdateEfficiencyDatabase();
$profileReflection = new ReflectionClass(ProfileUpdateEfficiencyProfile::class);
$profile = $profileReflection->newInstanceWithoutConstructor();
$databaseProperty = new ReflectionProperty(OSYProfile::class, 'db');
$databaseProperty->setAccessible(true);
$databaseProperty->setValue($profile, $database);
$currentProfileProperty = new ReflectionProperty(ProfileUpdateEfficiencyProfile::class, 'currentProfile');
$currentProfileProperty->setValue($profile, [
    'id' => 24,
    'linked_user_id' => 7,
    'first_name' => 'Alex',
    'last_name' => 'Youth',
    'email' => 'alex@example.test',
    'phone' => '09123456789',
    'primary_skill' => 'Cooking',
]);

$result = $profile->update(24, [
    'first_name' => 'Alexis',
    'last_name' => 'Youth',
    'email' => 'alex@example.test',
    'phone' => '09123456789',
]);

$userUpdates = array_values(array_filter(
    $database->executed,
    static fn(array $call): bool => str_starts_with($call[0], 'UPDATE users SET')
));
assertProfileUpdateEfficiency($result['success'], 'A contact-only profile update should complete.');
assertProfileUpdateEfficiency(
    count($userUpdates) === 1,
    'Linked account fields should be saved with one UPDATE instead of separate name and contact queries.'
);
assertProfileUpdateEfficiency(
    $database->connection->transactionStarted && $database->connection->transactionCommitted,
    'The profile and linked-account updates should remain inside the existing transaction.'
);
assertProfileUpdateEfficiency(
    MatchingSyncQueue::$requestedProfileIds === [],
    'Contact-only changes should not launch an unnecessary matching recalculation.'
);

$database = new ProfileUpdateEfficiencyDatabase();
$profile = $profileReflection->newInstanceWithoutConstructor();
$databaseProperty->setValue($profile, $database);
$currentProfileProperty->setValue($profile, [
    'id' => 24,
    'linked_user_id' => 7,
    'first_name' => 'Alexis',
    'last_name' => 'Youth',
    'email' => 'alex@example.test',
    'phone' => '09123456789',
    'primary_skill' => 'Cooking',
]);
$profile->update(24, ['primary_skill' => 'Welding']);
assertProfileUpdateEfficiency(
    MatchingSyncQueue::$requestedProfileIds === [24],
    'A matching-relevant profile change should still request recalculation.'
);

$database = new ProfileUpdateEfficiencyDatabase();
$profile = $profileReflection->newInstanceWithoutConstructor();
$databaseProperty->setValue($profile, $database);
$currentProfileProperty->setValue($profile, [
    'id' => 25,
    'education_level' => 'College Graduate',
    'profile_type' => 'OSY',
]);
$result = $profile->update(25, ['first_name' => 'Alex']);
$profileUpdate = array_values(array_filter(
    $database->executed,
    static fn(array $call): bool => str_starts_with($call[0], 'UPDATE osy_profiles SET')
))[0] ?? null;
assertProfileUpdateEfficiency($result['success'], 'Updating a College Graduate profile should complete.');
assertProfileUpdateEfficiency(
    $profileUpdate !== null && strpos($profileUpdate[0], 'profile_type = ?') !== false
        && in_array('Regular', $profileUpdate[1], true),
    'College Graduate updates should persist profile_type as Regular.'
);

$database = new ProfileUpdateEfficiencyDatabase();
$profile = $profileReflection->newInstanceWithoutConstructor();
$databaseProperty->setValue($profile, $database);
$result = $profile->create([
    'first_name' => 'Jordan',
    'education_level' => 'cOlLeGe GrAdUaTe',
    'profile_type' => 'OSY',
]);
$createCall = $database->executed[0] ?? null;
assertProfileUpdateEfficiency($result['success'], 'Creating a College Graduate profile should complete.');
assertProfileUpdateEfficiency(
    $createCall !== null && strpos($createCall[0], 'profile_type') !== false
        && in_array('Regular', $createCall[1], true),
    'College Graduate creation should persist profile_type as Regular regardless of submitted profile type.'
);

echo "Profile update efficiency checks passed.\n";
