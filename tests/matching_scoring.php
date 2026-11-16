<?php
require_once __DIR__ . '/../Classes/Matching.php';
require_once __DIR__ . '/../Classes/GeminiService.php';

class MatchingScoringTestGemini extends GeminiService
{
    public string $response = '';
    public string $prompt = '';

    public function generateContent(string $prompt): string|false
    {
        $this->prompt = $prompt;
        return $this->response;
    }
}

function assertMatching(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$matching = (new ReflectionClass(Matching::class))->newInstanceWithoutConstructor();
$profile = [
    'primary_skill' => 'Cooking',
    'skills' => 'Food preparation; Sewing',
    'interests' => 'Customer service; Gardening',
    'education_level' => 'College Graduate',
    'age' => 20,
    'barangay' => 'San Isidro',
    'municipality' => 'Town',
    'province' => 'Province',
];
$opportunity = [
    'title' => 'Kitchen Assistant',
    'description' => 'College graduate required',
    'certification' => 'Food safety certification',
    'age_min' => 18,
    'age_max' => 25,
    'location' => 'Remote',
];
$breakdown = $matching->calculateBreakdown(
    $profile,
    $opportunity,
    [['skill' => 'Food preparation']],
    ['required_skill_indices' => [], 'profile_skill_indices' => [], 'interest_indices' => [0], 'available' => true]
);
// Required Skills (100%), Profile Relevance (20%), Education (100%), Course (100%),
// Certificates (0%), Experience (100%), Employment Type (100%), Age (100%) = 620 / 8 = 77.5%
assertMatching($breakdown['score'] === 78, 'Expected the equally weighted eight-factor average to be 78%.');
assertMatching(count($breakdown['factors']) === 8, 'Expected all eight job matching factors to be present.');
assertMatching($breakdown['factors'][0]['label'] === 'Required Skills', 'Expected employer-required skills factor to be present.');
assertMatching(abs($breakdown['factors'][0]['score'] - 100) < 0.01, 'Expected a required skill in the youth other-skills list to match.');
foreach ($breakdown['factors'] as $factor) {
    assertMatching(abs($factor['weight'] - (100 / 8)) < 0.2, 'Expected every factor to receive equal weight.');
}

// Optional factors remain visible and receive 100% when omitted by the provider.
$noAgeOpportunity = $opportunity;
$noAgeOpportunity['age_min'] = 0;
$noAgeOpportunity['age_max'] = 0;
$noAgeBreakdown = $matching->calculateBreakdown($profile, $noAgeOpportunity, [['skill' => 'Food preparation']], []);
assertMatching(count($noAgeBreakdown['factors']) === 8, 'Expected optional factors to remain visible.');
foreach ($noAgeBreakdown['factors'] as $factor) {
    assertMatching(abs($factor['weight'] - (100 / 8)) < 0.2, 'Expected fixed factors to retain equal weights.');
}
assertMatching(
    (array_values(array_filter($noAgeBreakdown['factors'], static fn($factor) => $factor['label'] === 'Age Range'))[0]['score'] ?? null) === 100,
    'Expected an omitted age requirement to score 100%.'
);

$noneOpportunity = $opportunity;
$noneOpportunity['education_level'] = 'None';
$noneOpportunity['course'] = 'None';
$noneOpportunity['certification'] = 'None';
$noneOpportunity['experience_req'] = 'None';
$noneOpportunity['employment_type'] = 'None';
$noneOpportunity['age_min'] = 0;
$noneOpportunity['age_max'] = 0;
$noneBreakdown = $matching->calculateBreakdown($profile, $noneOpportunity, [['skill' => 'None']], []);
foreach ($noneBreakdown['factors'] as $factor) {
    if (!in_array($factor['label'], ['Required Skills', 'Profile Relevance'], true)) {
        assertMatching($factor['score'] === 100, 'Expected explicit None requirements to score 100%.');
    }
}

$matchingWithoutDatabase = (new ReflectionClass(Matching::class))->newInstanceWithoutConstructor();
$localBreakdown = $matchingWithoutDatabase->calculateProfileBreakdown(
    $profile,
    $opportunity,
    [['skill' => 'Food preparation']],
    false
);
assertMatching(
    $localBreakdown['semantic_available'] === false,
    'Expected local-only profile scoring to skip semantic matching.'
);

$profile['date_of_birth'] = (new DateTimeImmutable('today'))->modify('-30 years')->format('Y-m-d');
$profile['age'] = 1;
$opportunity['age_min'] = 18;
$opportunity['age_max'] = 25;
$ageBreakdown = $matching->calculateBreakdown($profile, $opportunity, [], []);
$ageFactor = array_values(array_filter($ageBreakdown['factors'], static fn($factor) => $factor['label'] === 'Age Range'))[0] ?? null;
assertMatching($ageFactor !== null && $ageFactor['score'] === 0, 'Expected age to be derived from birthdate instead of stale stored age.');

$profile['date_of_birth'] = null;
$profile['age'] = null;
$unknownAgeBreakdown = $matching->calculateBreakdown($profile, $opportunity, [], []);
$unknownAgeFactor = array_values(array_filter($unknownAgeBreakdown['factors'], static fn($factor) => $factor['label'] === 'Age Range'))[0] ?? null;
assertMatching(
    $unknownAgeFactor !== null && $unknownAgeFactor['score'] === 0 && $unknownAgeFactor['status'] === 'not_specified',
    'Expected a missing age to appear as an unprovided zero-score applicable factor.'
);

$gemini = (new ReflectionClass(MatchingScoringTestGemini::class))->newInstanceWithoutConstructor();
$gemini->response = '{"required_skill_indices":[0],"profile_skill_indices":[1],"interest_indices":[]}';
$semanticMatches = $gemini->matchProfileItemsSemantically(['Cooking', 'Food preparation'], ['Culinary'], [], 'Kitchen assistant');
assertMatching($semanticMatches !== false && $semanticMatches['required_skill_indices'] === [0], 'Expected valid semantic match indexes to be accepted.');
assertMatching(str_contains($gemini->prompt, 'Food preparation'), 'Expected semantic matching to receive the full youth skills list.');

$gemini->response = '{"required_skill_indices":["0"],"profile_skill_indices":[],"interest_indices":[]}';
assertMatching(
    $gemini->matchProfileItemsSemantically(['Cooking'], ['Culinary'], [], 'Kitchen assistant') === false,
    'Expected malformed semantic indexes to trigger exact-match fallback.'
);

echo "Matching score checks passed.\n";
