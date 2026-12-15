<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/Matching.php';

class MatchingApplicationListTestDatabase extends Database
{
    public array $queries = [];
    public array $singleQueries = [];

    public function __construct()
    {
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = [$query, $params, $types];
        return [];
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->singleQueries[] = [$query, $params, $types];
        return null;
    }
}

function assertMatchingApplicationList(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$matchingDataEndpoint = file_get_contents(__DIR__ . '/../api/get_matching_data.php');
assertMatchingApplicationList(
    is_string($matchingDataEndpoint)
        && strpos($matchingDataEndpoint, '->calculateProfileBreakdown(') === false
        && strpos($matchingDataEndpoint, '->calculateBreakdown(') !== false,
    'The applicant-list endpoint must use deterministic fallback scoring instead of making per-applicant Gemini requests.'
);

$database = new MatchingApplicationListTestDatabase();
$matching = new Matching($database);
$matching->getApplicationsForOSY(24);

[$applicationQuery, $applicationParams, $applicationTypes] = $database->queries[0];
assertMatchingApplicationList(
    strpos($applicationQuery, 'm.is_application = 1') !== false,
    'The applications list must include only submitted applications.'
);
assertMatchingApplicationList(
    strpos($applicationQuery, "o.status = 'Open'") === false,
    'Open recommendations must not be presented as submitted applications.'
);
assertMatchingApplicationList(
    $applicationParams === [24] && $applicationTypes === 'i',
    'The applications query must be scoped to the logged-in youth profile.'
);

$matching->getMatchesForOSY(24);
[$matchesQuery] = $database->queries[1];
assertMatchingApplicationList(
    strpos($matchesQuery, "o.status = 'Open'") !== false,
    'The existing opportunity-match query must continue to include open recommendations.'
);
assertMatchingApplicationList(
    strpos($matchesQuery, '(o.deadline IS NULL OR o.deadline >= CURDATE())') !== false
        && strpos($matchesQuery, "active_provider.status = 'Active'") !== false
        && strpos($matchesQuery, 'active_provider.is_active = 1') !== false,
    'Open recommendations should only include listings that can still accept applications.'
);

$matching->getMatchesForOpportunity(91, 0, null, null, true);
[$applicantPipelineQuery, $applicantPipelineParams, $applicantPipelineTypes] = $database->queries[2];
assertMatchingApplicationList(
    strpos($applicantPipelineQuery, 'AND m.is_application = 1') !== false,
    'The employer applicant pipeline must exclude youth who did not apply.'
);
assertMatchingApplicationList(
    strpos($applicantPipelineQuery, "COALESCE(NULLIF(u.email, ''), NULLIF(p.email, '')) AS email") !== false
        && strpos($applicantPipelineQuery, "COALESCE(NULLIF(u.phone, ''), NULLIF(p.phone, '')) AS phone") !== false,
    'The applicant notification workflow should fall back to contact details saved on the youth profile.'
);
assertMatchingApplicationList(
    $applicantPipelineParams === [91, 0] && $applicantPipelineTypes === 'ii',
    'The applicant pipeline query must stay scoped to the selected opportunity.'
);

$matching->updateMatchStatus(91, 'Accepted');
[$statusQuery] = $database->singleQueries[0];
assertMatchingApplicationList(
    strpos($statusQuery, 'AND m.is_application = 1') !== false,
    'A recommendation without an application must not be changed through applicant status actions.'
);

echo "Matching application list checks passed.\n";
