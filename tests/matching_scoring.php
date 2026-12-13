<?php
require_once __DIR__ . '/../Classes/Matching.php';
require_once __DIR__ . '/../Classes/GeminiService.php';
require_once __DIR__ . '/../Classes/Database.php';

class MatchingScoringTestGemini extends GeminiService
{
    public string $response = '';
    public string $prompt = '';
    public array $prompts = [];
    public array $queuedResponses = [];

    public function generateContent(string $prompt): string|false
    {
        $this->prompt = $prompt;
        $this->prompts[] = $prompt;
        if ($this->queuedResponses) {
            return array_shift($this->queuedResponses);
        }
        return $this->response;
    }
}

class MatchingScoringTestDatabase extends Database
{
    private array $settings;

    public function __construct(array $settings = [])
    {
        $this->settings = $settings;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (strpos($query, 'FROM system_settings') !== false) {
            return $this->settings;
        }
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        if (strpos($query, 'INSERT INTO system_settings') !== false && isset($params[0], $params[1])) {
            foreach ($this->settings as &$setting) {
                if ($setting['setting_key'] === $params[0]) {
                    $setting['setting_value'] = $params[1];
                    unset($setting);
                    return 1;
                }
            }
            unset($setting);
            $this->settings[] = ['setting_key' => $params[0], 'setting_value' => $params[1]];
        }
        return 1;
    }
}

class GeminiUsageStatsTestDatabase extends MatchingScoringTestDatabase
{
    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (strpos($query, 'COUNT(*) as calls') !== false) {
            if (strpos($query, 'DATE(created_at) = CURDATE()') !== false) {
                return ['calls' => 23, 'tokens' => 410, 'success_count' => 20];
            }
            if (strpos($query, 'YEAR(created_at) = YEAR(CURDATE())') !== false) {
                return ['calls' => 45, 'tokens' => 920, 'success_count' => 41];
            }
            return ['calls' => 100, 'tokens' => 2400, 'success_count' => 92];
        }
        if (strpos($query, 'SELECT created_at, http_status, success') !== false) {
            return ['created_at' => '2026-12-13 12:00:00', 'http_status' => 200, 'success' => 1];
        }
        if (strpos($query, 'COUNT(*) as cnt') !== false) {
            return ['cnt' => strpos($query, 'DATE_SUB(NOW(), INTERVAL 1 MINUTE)') !== false ? 4 : 3];
        }
        return null;
    }
}

class GeminiUsageUnavailableTestDatabase extends MatchingScoringTestDatabase
{
    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        throw new RuntimeException('Usage log unavailable.');
    }
}

class MatchingScoringTestKeyRotation extends GeminiService
{
    public array $attemptedKeys = [];
    public array $responses = [];

    public function __construct(Database $database, ?array $apiKeys = null)
    {
        parent::__construct($database);
        if ($apiKeys !== null) {
            $apiKeysProperty = new ReflectionProperty(GeminiService::class, 'apiKeys');
            $apiKeysProperty->setAccessible(true);
            $apiKeysProperty->setValue($this, $apiKeys);
            $activeKeyIndexProperty = new ReflectionProperty(GeminiService::class, 'activeKeyIndex');
            $activeKeyIndexProperty->setAccessible(true);
            $activeKeyIndexProperty->setValue($this, 0);
        }
    }

    protected function sendApiRequest(string $url, array $data, string $apiKey): array
    {
        $this->attemptedKeys[] = $apiKey;
        return array_shift($this->responses);
    }
}

class MatchingScoringBatchDatabase extends Database
{
    public array $profiles;
    public array $opportunities;
    public array $requiredSkills;
    public array $scoreUpdates = [];

    public function __construct(array $profiles, array $opportunities, array $requiredSkills)
    {
        $this->profiles = $profiles;
        $this->opportunities = $opportunities;
        $this->requiredSkills = $requiredSkills;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        if (strpos($query, 'FROM osy_profiles') !== false) {
            return array_values(array_filter(
                $this->profiles,
                static fn(array $profile): bool => in_array((int) $profile['id'], array_map('intval', $params), true)
            ));
        }
        if (strpos($query, 'FROM opportunities') !== false) {
            return $this->opportunities;
        }
        if (strpos($query, 'FROM opportunity_required_skills') !== false) {
            return $this->requiredSkills[(int) ($params[0] ?? 0)] ?? [];
        }
        return [];
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (strpos($query, 'FROM osy_matches') !== false) {
            return ['id' => (int) $params[0] * 100 + (int) $params[1]];
        }
        return null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        if (strpos($query, 'UPDATE osy_matches') !== false) {
            $this->scoreUpdates[] = $params;
        }
        return 1;
    }
}

class MatchingScoringBatchMatcher extends Matching
{
    public int $bulkCallCount = 0;
    public int $profileCount = 0;
    public int $opportunityCount = 0;

    protected function getBulkSemanticMatches(array $profiles, array $opportunities, array $requiredSkillsByOpportunity): array
    {
        $this->bulkCallCount++;
        $this->profileCount += count($profiles);
        $this->opportunityCount += count($opportunities);
        return [];
    }
}

class TrainingMatchGenerationTestDatabase extends Database
{
    public int $writeCount = 0;

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        return ['id' => (int) ($params[0] ?? 0), 'type' => 'Vocational Training'];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->writeCount++;
        return 1;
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
    'employment_type' => 'Part-time',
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
// Required Skills (100%), Profile Relevance (75%), Education (100%), Course (100%),
// Certificates (0%), Experience (100%), Age (100%) = 575 / 7 = 82.1%
assertMatching($breakdown['score'] === 82, 'Expected word-level relevance matches to contribute to the seven-factor average.');
assertMatching(count($breakdown['factors']) === 7, 'Expected all seven job matching factors to be present.');
assertMatching(
    !in_array('Employment Type', array_column($breakdown['factors'], 'label'), true),
    'Expected employment type to remain outside the match score even when the listing specifies one.'
);

$semanticQualificationProfile = $profile;
$semanticQualificationProfile['course'] = 'Information Technology';
$semanticQualificationProfile['certificates'] = 'BLS Provider';
$semanticQualificationProfile['certificate_document_path'] = '';
$semanticQualificationOpportunity = $opportunity;
$semanticQualificationOpportunity['course'] = 'Computer Science';
$semanticQualificationOpportunity['certification'] = 'CPR and AED Certification';
$semanticQualificationBreakdown = $matching->calculateBreakdown(
    $semanticQualificationProfile,
    $semanticQualificationOpportunity,
    [],
    ['course_match' => true, 'certification_match' => true, 'available' => true]
);
foreach (['Course / Field of Study', 'Certificates / Licenses'] as $label) {
    $factor = array_values(array_filter(
        $semanticQualificationBreakdown['factors'],
        static fn($item) => $item['label'] === $label
    ))[0] ?? null;
    assertMatching(
        $factor !== null && $factor['score'] === 100 && !empty($factor['semantic_used']),
        'Expected Gemini semantic results to count for ' . $label . '.'
    );
}

$wordFamilyQualificationProfile = $profile;
$wordFamilyQualificationProfile['course'] = 'Communicative Arts';
$wordFamilyQualificationProfile['certificates'] = 'Food Service Certification';
$wordFamilyQualificationProfile['certificate_document_path'] = '';
$wordFamilyQualificationOpportunity = $opportunity;
$wordFamilyQualificationOpportunity['course'] = 'Communication Arts';
$wordFamilyQualificationOpportunity['certification'] = 'Food Services Certificate';
$wordFamilyQualificationBreakdown = $matching->calculateBreakdown(
    $wordFamilyQualificationProfile,
    $wordFamilyQualificationOpportunity,
    [],
    ['course_match' => false, 'certification_match' => false, 'available' => true]
);
foreach (['Course / Field of Study', 'Certificates / Licenses'] as $label) {
    $factor = array_values(array_filter(
        $wordFamilyQualificationBreakdown['factors'],
        static fn($item) => $item['label'] === $label
    ))[0] ?? null;
    assertMatching(
        $factor !== null && $factor['score'] === 100 && !empty($factor['semantic_used']),
        'Expected clear word-family equivalents to match for ' . $label . ' without a Gemini hit.'
    );
}

$legacyBreakdown = $breakdown['factors'];
$legacyBreakdown[] = [
    'label' => 'Employment Type',
    'score' => 0,
    'status' => 'not_specified',
    'detail' => 'Employment type preference not specified; required: Part-time',
    'weight' => 12.5,
    'contribution' => 0.0,
];
$updatedLegacyBreakdown = $matching->recalculateStoredBreakdown($legacyBreakdown);
assertMatching(
    $updatedLegacyBreakdown['score'] === $breakdown['score']
        && count($updatedLegacyBreakdown['factors']) === 7
        && !in_array('Employment Type', array_column($updatedLegacyBreakdown['factors'], 'label'), true),
    'Expected stored breakdowns to drop employment type and recalculate the score.'
);
foreach ($updatedLegacyBreakdown['factors'] as $factor) {
    assertMatching(abs($factor['weight'] - (100 / 7)) < 0.2, 'Expected stored factors to receive the new equal weight.');
}
assertMatching($breakdown['factors'][0]['label'] === 'Required Skills', 'Expected employer-required skills factor to be present.');
assertMatching(abs($breakdown['factors'][0]['score'] - 100) < 0.01, 'Expected a required skill in the youth other-skills list to match.');
foreach ($breakdown['factors'] as $factor) {
    assertMatching(abs($factor['weight'] - (100 / 7)) < 0.2, 'Expected every factor to receive equal weight.');
}

// Optional factors remain visible and receive 100% when omitted by the provider.
$noAgeOpportunity = $opportunity;
$noAgeOpportunity['age_min'] = 0;
$noAgeOpportunity['age_max'] = 0;
$noAgeBreakdown = $matching->calculateBreakdown($profile, $noAgeOpportunity, [['skill' => 'Food preparation']], []);
assertMatching(count($noAgeBreakdown['factors']) === 7, 'Expected optional factors to remain visible.');
foreach ($noAgeBreakdown['factors'] as $factor) {
    assertMatching(abs($factor['weight'] - (100 / 7)) < 0.2, 'Expected fixed factors to retain equal weights.');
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

$trainingOpportunity = $opportunity;
$trainingOpportunity['type'] = 'Vocational Training';
$trainingBreakdown = $matchingWithoutDatabase->calculateBreakdown($profile, $trainingOpportunity, []);
$trainingProfileBreakdown = $matchingWithoutDatabase->calculateProfileBreakdown(
    $profile,
    $trainingOpportunity,
    [['skill' => 'Cooking']],
    true
);
assertMatching(
    $trainingBreakdown['score'] === null
        && $trainingBreakdown['factors'] === []
        && $trainingProfileBreakdown['score'] === null
        && $trainingProfileBreakdown['factors'] === [],
    'Training opportunities must not produce a score or score factors.'
);

$trainingGenerationDatabase = new TrainingMatchGenerationTestDatabase();
$trainingGeneration = (new Matching($trainingGenerationDatabase))->generateMatches(25);
assertMatching(
    !$trainingGeneration['success'] && $trainingGenerationDatabase->writeCount === 0,
    'Training opportunities must be rejected before creating scored matches.'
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
$gemini->response = '{"comparisons":[{"id":"single","required_skill_indices":[0],"profile_skill_indices":[1],"interest_indices":[],"course_match":true,"certification_match":true}]}';
$semanticMatches = $gemini->matchProfileItemsSemantically(
    ['Cooking', 'Food preparation'],
    ['Culinary'],
    [],
    'Kitchen assistant',
    'Hospitality Management',
    'Tourism Management',
    ['NC II Food and Beverage Services'],
    'Food Service NC II'
);
assertMatching(
    $semanticMatches !== false
        && $semanticMatches['required_skill_indices'] === [0]
        && $semanticMatches['course_match'] === true
        && $semanticMatches['certification_match'] === true,
    'Expected valid semantic skill, course, and certification matches to be accepted.'
);
assertMatching(str_contains($gemini->prompt, 'Food preparation'), 'Expected semantic matching to receive the full youth skills list.');
assertMatching(
    str_contains($gemini->prompt, 'Hospitality Management')
        && str_contains($gemini->prompt, 'NC II Food and Beverage Services'),
    'Expected semantic matching to receive the profile course and certificates.'
);

$gemini->response = '{"comparisons":[{"id":"single","required_skill_indices":["0"],"profile_skill_indices":[],"interest_indices":[],"course_match":false,"certification_match":false}]}';
assertMatching(
    $gemini->matchProfileItemsSemantically(['Cooking'], ['Culinary'], [], 'Kitchen assistant') === false,
    'Expected malformed semantic indexes to trigger exact-match fallback.'
);

$gemini->response = '{"comparisons":[{"id":"single","required_skill_indices":[],"profile_skill_indices":[],"interest_indices":[],"course_match":"true","certification_match":false}]}';
assertMatching(
    $gemini->matchProfileItemsSemantically(['Cooking'], ['Culinary'], [], 'Kitchen assistant') === false,
    'Expected non-boolean course and certification semantic results to be rejected.'
);

$gemini->response = '{"comparisons":[{"id":"2:5","required_skill_indices":[0],"profile_skill_indices":[],"interest_indices":[],"course_match":false,"certification_match":false},{"id":"1:5","required_skill_indices":[],"profile_skill_indices":[1],"interest_indices":[],"course_match":true,"certification_match":false}]}';
$bulkMatches = $gemini->matchProfileItemsSemanticallyBulk([
    ['id' => '1:5', 'profile_skills' => ['Cooking', 'Food preparation'], 'required_skills' => ['Culinary'], 'interests' => [], 'listing_text' => 'Kitchen assistant', 'profile_course' => 'Hospitality', 'required_course' => 'Tourism', 'profile_certifications' => [], 'required_certification' => ''],
    ['id' => '2:5', 'profile_skills' => ['Baking'], 'required_skills' => ['Pastry'], 'interests' => ['Cooking'], 'listing_text' => 'Pastry chef', 'profile_course' => '', 'required_course' => '', 'profile_certifications' => [], 'required_certification' => ''],
]);
assertMatching(
    $bulkMatches !== false
        && $bulkMatches['1:5']['profile_skill_indices'] === [1]
        && $bulkMatches['2:5']['required_skill_indices'] === [0]
        && $bulkMatches['1:5']['course_match'] === true,
    'Expected grouped semantic results to be validated and associated by comparison ID.'
);
$lastBulkPrompt = $gemini->prompts[count($gemini->prompts) - 1];
assertMatching(
    strpos($lastBulkPrompt, '"id":"1:5"') !== false
        && strpos($lastBulkPrompt, '"id":"2:5"') !== false,
    'Expected one Gemini prompt to include every comparison in the batch.'
);

$largeComparisonBatch = [];
foreach (range(0, 10) as $index) {
    $largeComparisonBatch[] = [
        'id' => 'batch:' . $index,
        'profile_skills' => ['Skill'],
        'required_skills' => ['Requirement'],
        'interests' => [],
        'listing_text' => 'Job',
        'profile_course' => '',
        'required_course' => '',
        'profile_certifications' => [],
        'required_certification' => '',
    ];
}
$chunkResponses = [];
foreach (array_chunk($largeComparisonBatch, 10) as $chunk) {
    $chunkResults = [];
    foreach ($chunk as $comparison) {
        $chunkResults[] = [
            'id' => $comparison['id'],
            'required_skill_indices' => [],
            'profile_skill_indices' => [],
            'interest_indices' => [],
            'course_match' => false,
            'certification_match' => false,
        ];
    }
    $chunkResponses[] = json_encode(['comparisons' => $chunkResults]);
}
$gemini->queuedResponses = $chunkResponses;
$promptCountBeforeBatch = count($gemini->prompts);
$largeBatchResults = $gemini->matchProfileItemsSemanticallyBulk($largeComparisonBatch);
assertMatching(
    $largeBatchResults !== false
        && count($largeBatchResults) === 11
        && count($gemini->prompts) - $promptCountBeforeBatch === 2,
    'Expected large semantic batches to be split into requests of at most 10 comparisons.'
);

$keyDatabase = new MatchingScoringTestDatabase([
    ['setting_key' => 'gemini_api_keys', 'setting_value' => '["first-key","second-key"]'],
]);
$keyService = new MatchingScoringTestKeyRotation($keyDatabase);
$keyService->responses = [
    ['response' => '{"error":{"message":"quota exceeded"}}', 'http_code' => 429, 'error' => '', 'error_code' => 0],
    ['response' => '{"candidates":[{"content":{"parts":[{"text":"ok"}]}}]}', 'http_code' => 200, 'error' => '', 'error_code' => 0],
];
assertMatching($keyService->generateContent('test prompt') === 'ok', 'Expected a quota-limited key to fall back to another Gemini key.');
assertMatching(
    $keyService->attemptedKeys === ['first-key', 'second-key'],
    'Expected quota fallback to try the next saved key without exposing keys in the response.'
);

$invalidKeyDatabase = new MatchingScoringTestDatabase([
    ['setting_key' => 'gemini_api_keys', 'setting_value' => '["first-key","second-key"]'],
]);
$invalidKeyService = new MatchingScoringTestKeyRotation($invalidKeyDatabase, ['first-key', 'second-key']);
$invalidKeyService->responses = [
    ['response' => '{"error":{"message":"API key not valid. Please pass a valid API key."}}', 'http_code' => 400, 'error' => '', 'error_code' => 0],
    ['response' => '{"candidates":[{"content":{"parts":[{"text":"ok"}]}}]}', 'http_code' => 200, 'error' => '', 'error_code' => 0],
];
assertMatching(
    $invalidKeyService->generateContent('test prompt') === 'ok'
        && $invalidKeyService->attemptedKeys === ['first-key', 'second-key'],
    'Expected an invalid Gemini key to fall back to another configured key.'
);

$allInvalidKeyDatabase = new MatchingScoringTestDatabase([
    ['setting_key' => 'gemini_api_keys', 'setting_value' => '["first-key","second-key"]'],
]);
$allInvalidKeyService = new MatchingScoringTestKeyRotation($allInvalidKeyDatabase, ['first-key', 'second-key']);
$allInvalidKeyService->responses = [
    ['response' => '{"error":{"message":"API key not valid. Please pass a valid API key."}}', 'http_code' => 400, 'error' => '', 'error_code' => 0],
    ['response' => '{"error":{"message":"API key not valid. Please pass a valid API key."}}', 'http_code' => 400, 'error' => '', 'error_code' => 0],
];
assertMatching(
    $allInvalidKeyService->generateContent('test prompt') === false
        && str_contains((string) $allInvalidKeyService->getLastError(), 'Replace or remove them in AI settings'),
    'Expected all invalid Gemini keys to produce an actionable settings error.'
);

$continuedService = new MatchingScoringTestKeyRotation($keyDatabase);
$continuedService->responses = [
    ['response' => '{"candidates":[{"content":{"parts":[{"text":"next call"}]}}]}', 'http_code' => 200, 'error' => '', 'error_code' => 0],
];
assertMatching($continuedService->generateContent('test prompt') === 'next call', 'Expected later service instances to use the previously selected key.');
assertMatching(
    $continuedService->attemptedKeys === ['second-key'],
    'Expected the active key selection to persist across service instances without repeating a known rate-limited key.'
);

$legacyDatabase = new MatchingScoringTestDatabase([
    ['setting_key' => 'gemini_api_key', 'setting_value' => 'legacy-key'],
]);
$legacyKeyService = new MatchingScoringTestKeyRotation($legacyDatabase);
$legacyKeyService->responses = [
    ['response' => '{"candidates":[{"content":{"parts":[{"text":"legacy"}]}}]}', 'http_code' => 200, 'error' => '', 'error_code' => 0],
];
assertMatching(
    $legacyKeyService->generateContent('test prompt') === 'legacy'
        && $legacyKeyService->attemptedKeys === ['legacy-key'],
    'Expected the existing single-key setting to remain usable.'
);

$nonQuotaDatabase = new MatchingScoringTestDatabase([
    ['setting_key' => 'gemini_api_keys', 'setting_value' => '["first-key","second-key"]'],
]);
$nonQuotaService = new MatchingScoringTestKeyRotation($nonQuotaDatabase);
$nonQuotaService->responses = [
    ['response' => '{"error":{"message":"invalid key"}}', 'http_code' => 403, 'error' => '', 'error_code' => 0],
];
assertMatching($nonQuotaService->generateContent('test prompt') === false, 'Expected non-quota provider failures to be returned.');
assertMatching(
    $nonQuotaService->attemptedKeys === ['first-key'],
    'Expected non-quota failures not to rotate through additional keys.'
);

$usageDatabase = new GeminiUsageStatsTestDatabase([
    ['setting_key' => 'gemini_api_keys', 'setting_value' => '["first-key","second-key"]'],
]);
$usageStats = (new GeminiService($usageDatabase))->getUsageStats();
assertMatching(
    $usageStats['available'] === true
        && $usageStats['today']['calls'] === 23
        && $usageStats['recent_activity']['calls_last_minute'] === 4,
    'Expected Gemini usage statistics to report observed request counts.'
);
assertMatching(
    !array_key_exists('rate_limits', $usageStats),
    'Expected reference estimates not to be presented as provider-reported rate limits.'
);
assertMatching(
    $usageStats['reference_estimates']['requests_per_day'] === 1500
        && $usageStats['reference_estimates']['requests_per_minute'] === 15,
    'Expected free-tier reference estimates to remain independent of the number of configured keys.'
);
$unavailableUsageStats = (new GeminiService(new GeminiUsageUnavailableTestDatabase()))->getUsageStats();
assertMatching(
    $unavailableUsageStats['available'] === false
        && $unavailableUsageStats['reference_estimates']['requests_per_day'] === 1500,
    'Expected missing usage data to be marked unavailable rather than shown as zero usage.'
);

$batchProfileOne = $profile;
$batchProfileOne['id'] = 1;
$batchProfileOne['verification_status'] = 'Verified';
$batchProfileOne['eligibility_status'] = 'Eligible';
$batchProfileTwo = $batchProfileOne;
$batchProfileTwo['id'] = 2;
$batchOpportunityOne = $opportunity;
$batchOpportunityOne['id'] = 5;
$batchOpportunityOne['type'] = 'Job Opening';
$batchOpportunityTwo = $batchOpportunityOne;
$batchOpportunityTwo['id'] = 6;
$batchDatabase = new MatchingScoringBatchDatabase(
    [$batchProfileOne, $batchProfileTwo],
    [$batchOpportunityOne, $batchOpportunityTwo],
    [5 => [['skill' => 'Cooking']], 6 => [['skill' => 'Food preparation']]]
);
$batchMatcher = new MatchingScoringBatchMatcher($batchDatabase);
assertMatching($batchMatcher->updateScoresForProfiles([1, 2]), 'Expected grouped profile scoring to complete.');
assertMatching(
    $batchMatcher->bulkCallCount === 1
        && $batchMatcher->profileCount === 2
        && $batchMatcher->opportunityCount === 2
        && count($batchDatabase->scoreUpdates) === 4,
    'Expected one grouped semantic lookup for all queued profiles and opportunities.'
);

// ── New Test: Smart Fallback using learned vocational semantic dictionary ─────
$smartFallbackMatcher = (new ReflectionClass(Matching::class))->newInstanceWithoutConstructor();
$fallbackProfile = [
    'primary_skill' => 'Cooking',
    'skills' => 'Food preparation',
    'interests' => '',
    'education_level' => 'High School Graduate',
    'age' => 20,
    'barangay' => 'San Isidro',
    'certificates' => '',
    'certificate_document_path' => '',
    'identity_document_path' => '/uploads/birth_certificate.jpg',
];
$fallbackOpportunity = [
    'title' => 'Culinary Assistant',
    'description' => 'Looking for kitchen staff',
    'certification' => 'NCII Cookery',
    'age_min' => 18,
    'age_max' => 25,
    'location' => 'Town',
];

// Required skill is 'Culinary Arts' (synonym of 'Cooking') with AI unavailable
$fallbackBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $fallbackProfile,
    $fallbackOpportunity,
    [['skill' => 'Culinary Arts']],
    ['available' => false]
);
$reqSkillFactor = array_values(array_filter($fallbackBreakdown['factors'], static fn($f) => $f['label'] === 'Required Skills'))[0] ?? null;
assertMatching(
    $reqSkillFactor !== null && (int) $reqSkillFactor['score'] === 100,
    'Expected smart fallback to recognize Culinary Arts as a semantic synonym of Cooking without AI.'
);
assertMatching(
    $fallbackBreakdown['semantic_status'] === 'fallback',
    'Expected semantic_status to be marked as fallback when AI is unavailable.'
);

$communicatorProfile = $fallbackProfile;
$communicatorProfile['primary_skill'] = 'I am a good communicator';
$communicatorProfile['skills'] = '';
$communicationBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $communicatorProfile,
    $fallbackOpportunity,
    [['skill' => 'Communication']],
    ['available' => true, 'required_skill_indices' => []]
);
$communicationFactor = array_values(array_filter(
    $communicationBreakdown['factors'],
    static fn($factor) => $factor['label'] === 'Required Skills'
))[0] ?? null;
assertMatching(
    $communicationFactor !== null
        && (int) $communicationFactor['score'] === 100
        && !empty($communicationFactor['semantic_used']),
    'Expected “I am a good communicator” to match the Communication requirement even when Gemini returns no semantic hit.'
);

$relevanceOpportunity = $fallbackOpportunity;
$relevanceOpportunity['title'] = 'Office Assistant';
$relevanceOpportunity['description'] = 'Clear communication is needed';
$relevanceOpportunity['certification'] = '';
$relevanceBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $communicatorProfile,
    $relevanceOpportunity,
    [],
    ['available' => true, 'profile_skill_indices' => [], 'interest_indices' => []]
);
$relevanceFactor = array_values(array_filter(
    $relevanceBreakdown['factors'],
    static fn($factor) => $factor['label'] === 'Profile Relevance'
))[0] ?? null;
assertMatching(
    $relevanceFactor !== null
        && (int) $relevanceFactor['score'] === 100
        && !empty($relevanceFactor['semantic_used']),
    'Expected communicator to match communication in the listing even when Gemini returns no semantic hit.'
);

$unrelatedRelevanceOpportunity = $relevanceOpportunity;
$unrelatedRelevanceOpportunity['title'] = 'Good Warehouse Worker';
$unrelatedRelevanceOpportunity['description'] = 'Warehouse duties';
$unrelatedRelevanceBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $communicatorProfile,
    $unrelatedRelevanceOpportunity,
    [],
    ['available' => true, 'profile_skill_indices' => [], 'interest_indices' => []]
);
$unrelatedRelevanceFactor = array_values(array_filter(
    $unrelatedRelevanceBreakdown['factors'],
    static fn($factor) => $factor['label'] === 'Profile Relevance'
))[0] ?? null;
assertMatching(
    $unrelatedRelevanceFactor !== null && (int) $unrelatedRelevanceFactor['score'] === 0,
    'Expected Profile Relevance not to match only on filler words.'
);

$unrelatedSkillBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $communicatorProfile,
    $fallbackOpportunity,
    [['skill' => 'Carpentry']],
    ['available' => true, 'required_skill_indices' => []]
);
$unrelatedSkillFactor = array_values(array_filter(
    $unrelatedSkillBreakdown['factors'],
    static fn($factor) => $factor['label'] === 'Required Skills'
))[0] ?? null;
assertMatching(
    $unrelatedSkillFactor !== null && (int) $unrelatedSkillFactor['score'] === 0,
    'Expected unrelated skills not to match through phrase or word-family normalization.'
);

$customerProfile = $communicatorProfile;
$customerProfile['primary_skill'] = 'Customer';
$customerBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $customerProfile,
    $fallbackOpportunity,
    [['skill' => 'Custom']],
    ['available' => true, 'required_skill_indices' => []]
);
$customerSkillFactor = array_values(array_filter(
    $customerBreakdown['factors'],
    static fn($factor) => $factor['label'] === 'Required Skills'
))[0] ?? null;
assertMatching(
    $customerSkillFactor !== null && (int) $customerSkillFactor['score'] === 0,
    'Expected suffix normalization not to confuse Customer with Custom.'
);

// ── New Test: Identity document does NOT grant 100% on Certificates ──────────
$certFactor = array_values(array_filter($fallbackBreakdown['factors'], static fn($f) => $f['label'] === 'Certificates / Licenses'))[0] ?? null;
assertMatching(
    $certFactor !== null && (int) $certFactor['score'] === 0,
    'Expected identity document (birth cert) NOT to grant certification match for NCII Cookery.'
);

// ── New Test: Underage Candidate Penalty and Explicit Warning Banner ───────────
$underageProfile = $fallbackProfile;
$underageProfile['age'] = 16;
$underageBreakdown = $smartFallbackMatcher->calculateBreakdown(
    $underageProfile,
    $fallbackOpportunity,
    [['skill' => 'Culinary Arts']],
    ['available' => false]
);
assertMatching(
    !empty($underageBreakdown['has_age_warning']),
    'Expected underage candidate to trigger has_age_warning flag.'
);
$underageAgeFactor = array_values(array_filter($underageBreakdown['factors'], static fn($f) => $f['label'] === 'Age Range'))[0] ?? null;
assertMatching(
    $underageAgeFactor !== null && strpos($underageAgeFactor['detail'], 'Warning: Candidate is below minimum age') !== false,
    'Expected explicit warning banner in Age Range factor detail for underage candidate.'
);
assertMatching(
    $underageAgeFactor['status'] === 'warning',
    'Expected Age Range status to be set to warning.'
);
assertMatching(
    $underageBreakdown['score'] <= 50,
    'Expected underage candidate overall match score to be penalized and capped at 50%.'
);

// ── New Test: AI Automatically Teaches & Persists Discovered Synonyms ────────
class MatchingSynonymLearningDatabase extends Database
{
    public array $insertedSynonyms = [];
    public function __construct()
    {
    }
    public function execute(string $query, array $params = [], string $types = ''): int
    {
        if (strpos($query, 'ai_semantic_synonyms') !== false) {
            $this->insertedSynonyms[] = [$params[0], $params[1]];
        }
        return 1;
    }
    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        return [];
    }
}

class MatchingLearningTestGemini extends GeminiService
{
    public Database $db;
    public function __construct(Database $db)
    {
        $this->db = $db;
    }
    public function generateContent(string $prompt): string|false
    {
        return json_encode([
            'comparisons' => [
                [
                    'id' => 'learn:1',
                    'required_skill_indices' => [0],
                    'profile_skill_indices' => [0],
                    'interest_indices' => [],
                    'course_match' => false,
                    'certification_match' => false,
                ]
            ]
        ]);
    }
}

$learningDb = new MatchingSynonymLearningDatabase();
$learningGemini = new MatchingLearningTestGemini($learningDb);
$learningBulkInput = [
    [
        'id' => 'learn:1',
        'profile_skills' => ['Espresso preparation'],
        'required_skills' => ['Barista'],
        'interests' => [],
        'listing_text' => 'Coffee shop barista',
        'profile_course' => '',
        'required_course' => '',
        'profile_certifications' => [],
        'required_certification' => '',
    ]
];
$learningGemini->matchProfileItemsSemanticallyBulk($learningBulkInput);
assertMatching(
    !empty($learningDb->insertedSynonyms),
    'Expected Gemini semantic match to automatically persist discovered synonyms to database.'
);
assertMatching(
    $learningDb->insertedSynonyms[0] === ['barista', 'espresso preparation']
        || $learningDb->insertedSynonyms[0] === ['espresso preparation', 'barista'],
    'Expected learned synonym pair (Barista <-> Espresso preparation) to be recorded.'
);

echo "Matching score checks passed.\n";
