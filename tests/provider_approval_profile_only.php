<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class ProviderApprovalProfileOnlyTestDatabase extends Database
{
    public array $user = ['role' => 'employer', 'status' => 'Pending'];
    public array $updates = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        return $this->user;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->updates[] = [$query, $params, $types];
        return 1;
    }
}

function assertProviderApprovalProfileOnly(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new ProviderApprovalProfileOnlyTestDatabase();
$user = new User($database);
$result = $user->approveProvider(12);

assertProviderApprovalProfileOnly(
    $result['success'] && count($database->updates) === 1,
    'A pending provider account should be approvable without a legitimacy document.'
);
assertProviderApprovalProfileOnly(
    $database->updates[0][1] === ['Active', 1, null, 12],
    'Approval should activate the provider account and clear any approval remark.'
);

echo "Provider account approval without legitimacy document checks passed.\n";
