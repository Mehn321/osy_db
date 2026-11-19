<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Opportunity.php';

class TrainingOpportunityStatusTestDatabase extends Database
{
    public array $opportunity = [];
    public array $updates = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (str_contains($query, 'FROM users')) {
            return [
                'role' => $_SESSION['role'] ?? '',
                'official_provider_key' => ($_SESSION['role'] ?? '') === 'employer' ? 'peso' : 'tesda',
                'status' => 'Active',
                'is_active' => 1,
            ];
        }
        return $this->opportunity ?: null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->updates[] = [$query, $params];
        return 1;
    }
}

function assertTrainingOpportunityStatus(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new TrainingOpportunityStatusTestDatabase();
$opportunity = new Opportunity($database);
$_SESSION['role'] = 'training_provider';
$_SESSION['user_id'] = 8;
$_SESSION['status'] = 'Active';
$database->opportunity = [
    'id' => 30,
    'type' => 'Vocational Training',
    'provider_id' => 8,
];

$started = $opportunity->update(30, ['status' => 'Training Started']);
assertTrainingOpportunityStatus($started['success'], 'Training programs should be set to Training Started.');

$database->opportunity['type'] = 'Job Opening';
$database->updates = [];
$invalidJobStatus = $opportunity->update(30, ['status' => 'Training Completed']);
assertTrainingOpportunityStatus(!$invalidJobStatus['success'], 'Job openings must not use training lifecycle statuses.');
assertTrainingOpportunityStatus(!$database->updates, 'An invalid job status must not be written.');

$_SESSION['role'] = 'employer';
$expiredDeadline = date('Y-m-d', strtotime('-1 day'));
$futureDeadline = date('Y-m-d', strtotime('+7 days'));
$database->opportunity = [
    'id' => 30,
    'type' => 'Job Opening',
    'provider_id' => 8,
    'deadline' => $expiredDeadline,
];
$expiredCreation = $opportunity->create(['type' => 'Job Opening', 'deadline' => $expiredDeadline]);
assertTrainingOpportunityStatus(!$expiredCreation['success'], 'A job with a past deadline must not be created as open.');
assertTrainingOpportunityStatus(!$database->updates, 'A job with a past deadline must not be inserted.');

$expiredOpen = $opportunity->update(30, ['status' => 'Open', 'deadline' => $expiredDeadline]);
assertTrainingOpportunityStatus(!$expiredOpen['success'], 'An expired job deadline must block reopening.');
assertTrainingOpportunityStatus(!$database->updates, 'An expired job must not be reopened in the database.');

$reopened = $opportunity->update(30, ['status' => 'Open', 'deadline' => $futureDeadline]);
assertTrainingOpportunityStatus($reopened['success'], 'A job can be reopened after its deadline is updated.');

echo "Opportunity status checks passed.\n";
