<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Matching.php';

class TrainingProviderStatusTestDatabase extends Database
{
    public array $match = [];
    public array $updates = [];

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        return $this->match ?: null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->updates[] = [$query, $params];
        return 1;
    }
}

function assertTrainingStatus(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = new TrainingProviderStatusTestDatabase();
$matching = new Matching($database);
$_SESSION['role'] = 'training_provider';
$_SESSION['user_id'] = 8;
$database->match = [
    'id' => 42,
    'status' => 'Accepted',
    'provider_id' => 8,
    'opportunity_type' => 'Vocational Training',
];

$cancelled = $matching->updateMatchStatus(42, 'Cancelled');
assertTrainingStatus($cancelled['success'] && $database->updates, 'An accepted training application should be cancellable.');

$database->updates = [];
$trainingStarted = $matching->updateMatchStatus(42, 'Training Started');
assertTrainingStatus($trainingStarted['success'] && $database->updates, 'An accepted training application should be markable as Training Started.');

$database->match['status'] = 'Training Started';
$database->updates = [];
$trainingCompleted = $matching->updateMatchStatus(42, 'Training Completed');
assertTrainingStatus($trainingCompleted['success'] && $database->updates, 'A started training should be markable as Training Completed.');

$database->updates = [];
$cancelledAfterStart = $matching->updateMatchStatus(42, 'Cancelled');
assertTrainingStatus(!$cancelledAfterStart['success'], 'A training application cannot be cancelled after training has started.');
assertTrainingStatus(!$database->updates, 'Cancellation after training starts must not be written.');

$database->match['status'] = 'In Progress';
$database->updates = [];
$acceptedLegacyApplication = $matching->updateMatchStatus(42, 'Accepted');
assertTrainingStatus(
    $acceptedLegacyApplication['success'] && $database->updates,
    'A legacy training application marked In Progress should be treated as Pending.'
);

$database->updates = [];
$database->match['status'] = 'Accepted';
$rejectedAfterAcceptance = $matching->updateMatchStatus(42, 'Rejected');
assertTrainingStatus(!$rejectedAfterAcceptance['success'], 'An accepted training application must not be rejectable.');
assertTrainingStatus(!$database->updates, 'Rejected status must not be written after acceptance.');

$database->match['status'] = 'Pending';
$hiredBeforeAcceptance = $matching->updateMatchStatus(42, 'Hired');
assertTrainingStatus(!$hiredBeforeAcceptance['success'], 'Training providers must not use employer hiring statuses.');
assertTrainingStatus(!$database->updates, 'Employer hiring statuses must not be written for training providers.');

$database->match['opportunity_type'] = 'Job Opening';
$employerPosting = $matching->updateMatchStatus(42, 'Accepted');
assertTrainingStatus(!$employerPosting['success'], 'Training providers must not update job applications.');
assertTrainingStatus(!$database->updates, 'Job application status must remain unchanged.');

$database->match['opportunity_type'] = 'Vocational Training';
$database->match['status'] = 'Cancelled';
$reapplied = $matching->createMatchFromArray([
    'profile_id' => 17,
    'opportunity_id' => 30,
    'status' => 'Pending',
]);
assertTrainingStatus($reapplied['success'], 'A cancelled training application should be re-applicable.');
assertTrainingStatus(
    strpos($database->updates[0][0], 'SET is_application = 1, status = ?') !== false,
    'Reapplication should reset the existing application to Pending.'
);

$database->updates = [];
$database->match['opportunity_type'] = 'Job Opening';
$database->match['status'] = 'Cancelled';
$reappliedJob = $matching->createMatchFromArray([
    'profile_id' => 17,
    'opportunity_id' => 30,
    'status' => 'Pending',
    'match_score' => 73,
]);
assertTrainingStatus($reappliedJob['success'], 'A cancelled job application should be re-applicable.');
assertTrainingStatus(
    strpos($database->updates[0][0], 'SET match_score = ?, is_application = 1') !== false
        && $database->updates[0][1] === [73, 'Pending', 42],
    'A job application should save its score when submitted.'
);

echo "Training provider application status checks passed.\n";
