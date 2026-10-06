<?php
require_once __DIR__ . '/../Classes/Matching.php';
require_once __DIR__ . '/../Classes/GeminiService.php';

class MatchingScoringTestGemini extends GeminiService
{
    public string $response = '';
    public string $prompt = '';

    public function generateContent($prompt)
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
assertMatching($breakdown['score'] === 90, 'Expected the equally weighted factor average to be 90%.');
assertMatching(count($breakdown['factors']) === 5, 'Expected one combined skills factor and four other applicable factors.');
assertMatching($breakdown['factors'][0]['label'] === 'Skills', 'Expected employer-required skills to be the first single skills factor.');
assertMatching(abs($breakdown['factors'][0]['score'] - 100) < 0.01, 'Expected a required skill in the youth other-skills list to match.');
foreach ($breakdown['factors'] as $factor) {
    assertMatching(abs($factor['weight'] - 20) < 0.01, 'Expected every applicable factor to receive equal weight.');
}

$profile['date_of_birth'] = (new DateTimeImmutable('today'))->modify('-30 years')->format('Y-m-d');
$profile['age'] = 1;
$opportunity['age_min'] = 0;
$opportunity['age_max'] = 20;
$ageBreakdown = $matching->calculateBreakdown($profile, $opportunity, [], []);
$ageFactor = array_values(array_filter($ageBreakdown['factors'], static fn($factor) => $factor['label'] === 'Age'))[0] ?? null;
assertMatching($ageFactor !== null && $ageFactor['score'] === 0, 'Expected age to be derived from birthdate instead of stale stored age.');

$profile['date_of_birth'] = null;
$profile['age'] = null;
$unknownAgeBreakdown = $matching->calculateBreakdown($profile, $opportunity, [], []);
$unknownAgeFactor = array_values(array_filter($unknownAgeBreakdown['factors'], static fn($factor) => $factor['label'] === 'Age'))[0] ?? null;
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
