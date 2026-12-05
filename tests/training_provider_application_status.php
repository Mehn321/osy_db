<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Matching.php';

class TrainingProviderStatusTestDatabase extends Database
{
    public array $match = [];
    public array $updates = [];
    public array $applicationRows = [];
    public string $opportunityType = 'Vocational Training';

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (strpos($query, 'FROM opportunities') !== false) {
            return ['type' => $this->opportunityType];
        }
        return $this->match ?: null;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        return $this->applicationRows;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->updates[] = [$query, $params];
        return 1;
    }

    public function lastInsertId()
    {
        return 99;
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
assertTrainingStatus($trainingCompleted['success'] && $database->updates, 'A started student should be markable as Training Completed.');

$database->match['status'] = 'Did Not Pass';
$database->updates = [];
$passedRetake = $matching->updateMatchStatus(42, 'Training Completed');
assertTrainingStatus($passedRetake['success'] && $database->updates, 'A student who passes a retake should move from Did Not Pass to Training Completed.');

$database->match['status'] = 'Training Started';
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
$database->match['status'] = 'Accepted';
$database->updates = [];
$database->opportunityType = 'Job Opening';
$_SESSION['role'] = 'employer';
$jobTrainingCompletion = $matching->updateMatchStatus(42, 'Training Completed');
assertTrainingStatus(!$jobTrainingCompletion['success'], 'Job applications must not use Training Completed.');
assertTrainingStatus(!$database->updates, 'Training completion must not be written for a job application.');

$_SESSION['role'] = 'training_provider';
$employerPosting = $matching->updateMatchStatus(42, 'Accepted');
assertTrainingStatus(!$employerPosting['success'], 'Training providers must not update job applications.');
assertTrainingStatus(!$database->updates, 'Job application status must remain unchanged.');

$database->match['opportunity_type'] = 'Vocational Training';
$database->match['status'] = 'Cancelled';
$database->opportunityType = 'Vocational Training';
$reapplied = $matching->createMatchFromArray([
    'profile_id' => 17,
    'opportunity_id' => 30,
    'status' => 'Pending',
]);
assertTrainingStatus($reapplied['success'], 'A cancelled training application should be re-applicable.');
assertTrainingStatus(
    strpos($database->updates[0][0], "SET match_score = NULL, semantic_status = 'not_applicable', score_breakdown = NULL") !== false,
    'Training reapplication should clear any stored score before resetting application status.'
);

$database->applicationRows = [
    ['type' => 'Vocational Training', 'status' => 'Completed', 'match_score' => 0, 'score_breakdown' => 'old score'],
    ['type' => 'Job Opening', 'status' => 'Pending', 'match_score' => 86, 'score_breakdown' => 'job score'],
];
$applications = $matching->getApplicationsForOSY(17);
assertTrainingStatus(
    $applications[0]['match_score'] === null
        && $applications[0]['score_breakdown'] === null
        && $applications[0]['status'] === 'Training Completed'
        && $applications[1]['match_score'] === 86,
    'Training application reads should suppress scores while preserving status and job scores.'
);

$database->match = [];
$database->updates = [];
$database->opportunityType = 'Vocational Training';
$newTrainingApplication = $matching->createMatchFromArray([
    'profile_id' => 17,
    'opportunity_id' => 31,
    'status' => 'Pending',
]);
assertTrainingStatus($newTrainingApplication['success'], 'A new training application should be created.');
assertTrainingStatus(
    strpos($database->updates[0][0], "VALUES (?, ?, NULL, 'not_applicable', NULL, ?, 1, NOW())") !== false,
    'New training applications should explicitly store no match score or scoring status.'
);

$database->updates = [];
$database->opportunityType = 'Job Opening';
$newJobApplication = $matching->createMatchFromArray([
    'profile_id' => 17,
    'opportunity_id' => 32,
    'status' => 'Pending',
]);
assertTrainingStatus($newJobApplication['success'], 'A new job application should still be created.');
assertTrainingStatus(
    strpos($database->updates[0][0], 'match_score') === false,
    'Job application creation should retain existing score behavior.'
);

echo "Training provider application status checks passed.\n";
