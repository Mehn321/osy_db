<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Opportunity.php';

class TrainingOpportunityStatusTestDatabase extends Database
{
    public array $opportunity = [];
    public array $updates = [];
    public array $startedRows = [];
    public array $transactions = [];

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

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        return $this->startedRows;
    }

    public function beginTransaction()
    {
        $this->transactions[] = 'begin';
        return true;
    }

    public function commit()
    {
        $this->transactions[] = 'commit';
        return true;
    }

    public function rollback()
    {
        $this->transactions[] = 'rollback';
        return true;
    }

    public function lastInsertId()
    {
        return 31;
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
$createdTraining = $opportunity->create([
    'title' => 'Free training program',
    'type' => 'Vocational Training',
    'location' => 'Panaon',
    'total_slots' => 10,
    'deadline' => date('Y-m-d', strtotime('+30 days')),
    'tuition_fee' => '0',
]);
assertTrainingOpportunityStatus($createdTraining['success'], 'A free training program should be created.');
assertTrainingOpportunityStatus(
    strpos($database->updates[0][0], 'training_provider, tuition_fee, duration') !== false
        && in_array('0.00', $database->updates[0][1], true),
    'Free training should persist a zero tuition fee.'
);
$database->updates = [];
$_SESSION['role'] = 'employer';
$createdPesoJob = $opportunity->create([
    'title' => 'PESO job listing',
    'type' => 'Vocational Training',
    'location' => 'Panaon',
    'total_slots' => 2,
    'deadline' => date('Y-m-d'),
]);
assertTrainingOpportunityStatus($createdPesoJob['success'], 'PESO submissions should be created as job opportunities.');
assertTrainingOpportunityStatus(
    in_array('Job Opening', $database->updates[0][1], true),
    'PESO submissions must persist the Job Opening type regardless of submitted type.'
);
$database->updates = [];
$_SESSION['role'] = 'training_provider';
$database->opportunity = [
    'id' => 30,
    'type' => 'Vocational Training',
    'provider_id' => 8,
    'status' => 'Open',
];

$closedBeforeStart = $opportunity->update(30, ['status' => 'Closed']);
assertTrainingOpportunityStatus($closedBeforeStart['success'], 'A training program should be closable before training starts.');
assertTrainingOpportunityStatus(
    count(array_filter($database->updates, static fn(array $update): bool => strpos($update[0], 'status = ?') !== false && in_array('Closed', $update[1], true))) === 1,
    'Closing a training program should persist the Closed status.'
);

$database->updates = [];
$prematureCompletion = $opportunity->update(30, [
    'status' => 'Training Completed',
    'completed_student_ids' => [],
]);
assertTrainingOpportunityStatus(!$prematureCompletion['success'], 'A program must start before it can be completed.');
assertTrainingOpportunityStatus(!$database->updates, 'A program cannot complete before its started-student cohort is recorded.');

$started = $opportunity->update(30, ['status' => 'Training Started']);
assertTrainingOpportunityStatus($started['success'], 'Training programs should be set to Training Started.');
assertTrainingOpportunityStatus(
    count(array_filter($database->updates, static fn(array $update): bool => strpos($update[0], "SET status = 'Training Started'") !== false)) === 1,
    'Starting a training program should move accepted students to Training Started.'
);
assertTrainingOpportunityStatus(end($database->transactions) === 'commit', 'Program and student start statuses should commit together.');

$database->opportunity['status'] = 'Training Started';
$database->updates = [];
$cannotCloseStartedTraining = $opportunity->update(30, ['status' => 'Closed']);
assertTrainingOpportunityStatus(!$cannotCloseStartedTraining['success'], 'A training program cannot be closed after training starts.');
assertTrainingOpportunityStatus(!$database->updates, 'Closing a started training program must not change its lifecycle status.');

$database->opportunity['status'] = 'Training Completed';
$cannotCloseCompletedTraining = $opportunity->update(30, ['status' => 'Closed']);
assertTrainingOpportunityStatus(!$cannotCloseCompletedTraining['success'], 'A completed training program cannot be closed.');
assertTrainingOpportunityStatus(!$database->updates, 'Closing a completed training program must not change its lifecycle status.');

$database->updates = [];
$database->transactions = [];
$database->opportunity['status'] = 'Training Started';
$database->startedRows = [['id' => 201], ['id' => 202], ['id' => 203]];
$completed = $opportunity->update(30, [
    'status' => 'Training Completed',
    'completed_student_ids' => [201, 203],
]);
assertTrainingOpportunityStatus($completed['success'], 'A training program should complete after outcome selections are supplied.');
assertTrainingOpportunityStatus(
    count(array_filter($database->updates, static fn(array $update): bool => strpos($update[0], "SET status = 'Training Completed'") !== false)) === 1,
    'Selected graduates should receive Training Completed.'
);
assertTrainingOpportunityStatus(
    count(array_filter($database->updates, static fn(array $update): bool => strpos($update[0], "SET status = 'Did Not Pass'") !== false)) === 1,
    'Started students not selected as graduates should receive Did Not Pass.'
);
assertTrainingOpportunityStatus(end($database->transactions) === 'commit', 'Completion outcomes should commit with the program status.');

$database->updates = [];
$database->transactions = [];
$database->opportunity['status'] = 'Training Started';
$invalidOutcome = $opportunity->update(30, [
    'status' => 'Training Completed',
    'completed_student_ids' => [999],
]);
assertTrainingOpportunityStatus(!$invalidOutcome['success'], 'A student outside the started program cohort must not be selectable.');
assertTrainingOpportunityStatus(!$database->updates, 'Invalid completion selections must not change program or student statuses.');
assertTrainingOpportunityStatus(end($database->transactions) === 'rollback', 'Invalid completion selections should roll back the transaction.');

$database->updates = [];
$tuitionUpdated = $opportunity->update(30, ['tuition_fee' => '1250.50']);
assertTrainingOpportunityStatus($tuitionUpdated['success'], 'A valid tuition amount should be saved.');
assertTrainingOpportunityStatus(
    count(array_filter($database->updates, static fn(array $update): bool => strpos($update[0], 'tuition_fee = ?') !== false && in_array('1250.50', $update[1], true))) === 1,
    'The tuition amount should be persisted on the opportunity.'
);
$database->updates = [];
$invalidTuition = $opportunity->update(30, ['tuition_fee' => '-1']);
assertTrainingOpportunityStatus(!$invalidTuition['success'], 'Negative tuition must be rejected.');
assertTrainingOpportunityStatus(!$database->updates, 'Invalid tuition must not be persisted.');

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
