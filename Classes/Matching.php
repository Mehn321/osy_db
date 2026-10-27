<?php

/**
 * Matching Class
 * 
 * Handles skills matching algorithm and matching operations
 */

class Matching
{
    private $db;
    private $table = 'osy_matches';

    public function __construct($database)
    {
        $this->db = $database;
    }

    /**
     * Create a match between OSY and opportunity
     */
    public function createMatch($osy_id, $opportunity_id, $match_score)
    {
        try {
            $query = "INSERT INTO {$this->table} 
                     (osy_id, opportunity_id, match_score, is_application, status, created_at)
                     VALUES (?, ?, ?, 0, 'Pending', NOW())";

            $this->db->execute($query, [$osy_id, $opportunity_id, $match_score], "iii");

            return [
                'success' => true,
                'message' => 'Match created successfully',
                'id' => $this->db->lastInsertId()
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Create a match using array parameters (for applications)
     */
    public function createMatchFromArray($data)
    {
        try {
            $osy_id = $data['osy_id'] ?? $data['profile_id'] ?? null;
            if (!$osy_id) {
                throw new Exception('OSY profile ID is required to create a match');
            }

            $existing = $this->getMatchByYouthAndOpportunity($osy_id, (int) $data['opportunity_id']);
            if ($existing) {
                $this->db->execute(
                    "UPDATE {$this->table} SET is_application = 1, status = ?, updated_at = NOW() WHERE id = ?",
                    [$data['status'] ?? 'Pending', (int) $existing['id']],
                    'si'
                );
                $matchId = (int) $existing['id'];
            } else {
                $query = "INSERT INTO {$this->table}
                         (osy_id, opportunity_id, status, is_application, created_at)
                         VALUES (?, ?, ?, 1, NOW())";
                $this->db->execute($query, [
                    $osy_id,
                    $data['opportunity_id'],
                    $data['status'] ?? 'Pending'
                ], "iis");
                $matchId = (int) $this->db->lastInsertId();
            }

            return [
                'success' => true,
                'message' => 'Application submitted successfully',
                'id' => $matchId
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Check if youth already applied to opportunity
     */
    public function getMatchByYouthAndOpportunity($profile_id, $opportunity_id)
    {
        $query = "SELECT * FROM {$this->table} WHERE osy_id = ? AND opportunity_id = ? LIMIT 1";
        return $this->db->fetchOne($query, [$profile_id, $opportunity_id], "ii");
    }

    public function buildMatchFactors(array $profile, array $opportunity, array $requiredSkills): array
    {
        $factors = [];
        $profileSkills = array_values(array_filter(array_map(
            static fn($skill) => trim(strtolower((string) $skill)),
            preg_split('/[,;]/', strtolower((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? '')))
        )));
        $listingText = strtolower((string) ($opportunity['title'] ?? '') . ' ' . (string) ($opportunity['description'] ?? ''));

        if ($requiredSkills) {
            $matchedSkills = [];
            $missingSkills = [];
            foreach ($requiredSkills as $requiredSkill) {
                $required = trim(strtolower((string) ($requiredSkill['skill'] ?? '')));
                if ($required === '') {
                    continue;
                }

                $matched = in_array($required, $profileSkills, true);
                if (!$matched && in_array($required, ['computer', 'it', 'technology', 'tech'], true)) {
                    $matched = (bool) array_intersect(
                        $profileSkills,
                        ['computer', 'it', 'technology', 'tech', 'programming', 'coding', 'software', 'hardware']
                    );
                }

                if ($matched) {
                    $matchedSkills[] = trim((string) $requiredSkill['skill']);
                } else {
                    $missingSkills[] = trim((string) $requiredSkill['skill']);
                }
            }

            $skillCount = count($matchedSkills) + count($missingSkills);
            if ($skillCount > 0) {
                $factors[] = [
                    'label' => 'Required skills',
                    'status' => count($matchedSkills) === $skillCount ? 'matched' : ($matchedSkills ? 'partial' : 'not_matched'),
                    'detail' => count($matchedSkills) . ' of ' . $skillCount . ' listed skills found in the profile'
                        . ($matchedSkills ? ': ' . implode(', ', $matchedSkills) : '')
                        . ($missingSkills ? '; not listed: ' . implode(', ', $missingSkills) : ''),
                ];
            }
        }

        $primarySkill = trim(strtolower((string) ($profile['primary_skill'] ?? '')));
        if ($primarySkill !== '') {
            $primaryMatched = strpos($listingText, $primarySkill) !== false;
            if (!$primaryMatched) {
                $synonyms = [
                    'cooking' => ['culinary', 'kitchen', 'food', 'chef', 'baking', 'cook'],
                    'driving' => ['driver', 'truck', 'delivery', 'transport', 'logistics', 'vehicle'],
                    'welding' => ['welder', 'metal', 'fabrication', 'construction'],
                    'it' => ['computer', 'tech', 'software', 'hardware', 'programming', 'developer', 'coding'],
                    'sales' => ['retail', 'cashier', 'marketing', 'customer service', 'store'],
                    'housekeeping' => ['cleaning', 'maid', 'maintenance', 'janitor'],
                ];
                foreach ($synonyms as $key => $related) {
                    if (strpos($primarySkill, $key) !== false || in_array($primarySkill, $related, true)) {
                        foreach ($related as $synonym) {
                            if (strpos($listingText, $synonym) !== false) {
                                $primaryMatched = true;
                                break 2;
                            }
                        }
                    }
                }
            }
            $factors[] = [
                'label' => 'Primary skill',
                'status' => $primaryMatched ? 'matched' : 'not_matched',
                'detail' => $primaryMatched
                    ? '“' . trim((string) $profile['primary_skill']) . '” appears directly or by a supported related term in the listing'
                    : 'No direct or supported related term for “' . trim((string) $profile['primary_skill']) . '” was found in the listing',
            ];
        }

        $secondarySkills = array_values(array_filter(
            $profileSkills,
            static fn($skill) => $skill !== '' && $skill !== $primarySkill
        ));
        if ($secondarySkills) {
            $matchedSecondarySkills = array_values(array_filter(
                $secondarySkills,
                static fn($skill) => strpos($listingText, $skill) !== false
            ));
            $factors[] = [
                'label' => 'Other skills',
                'status' => count($matchedSecondarySkills) === count($secondarySkills)
                    ? 'matched'
                    : ($matchedSecondarySkills ? 'partial' : 'not_matched'),
                'detail' => count($matchedSecondarySkills) . ' of ' . count($secondarySkills) . ' additional profile skills appear in the listing'
                    . ($matchedSecondarySkills ? ': ' . implode(', ', $matchedSecondarySkills) : ''),
            ];
        }

        $requirementsText = strtolower(
            (string) ($opportunity['title'] ?? '') . ' '
            . (string) ($opportunity['certification'] ?? '') . ' '
            . (string) ($opportunity['description'] ?? '')
        );
        $education = (string) ($profile['education_level'] ?? '');
        $needsCollege = strpos($requirementsText, 'college') !== false || strpos($requirementsText, 'degree') !== false;
        $needsHighSchool = strpos($requirementsText, 'high school') !== false || strpos($requirementsText, 'shs') !== false;
        if ($needsCollege || $needsHighSchool) {
            $eligibleEducation = $needsCollege
                ? in_array($education, ['College Graduate', 'College Undergraduate'], true)
                : in_array($education, ['High School Graduate', 'Senior High School Graduate', 'College Undergraduate', 'College Graduate'], true);
            $factors[] = [
                'label' => 'Education',
                'status' => $education === '' ? 'not_specified' : ($eligibleEducation ? 'matched' : 'not_matched'),
                'detail' => $education === ''
                    ? 'Education level is not provided in the profile'
                    : $education . ($eligibleEducation ? ' meets the education wording found in the listing' : ' does not meet the education wording found in the listing'),
            ];
        }

        $minimumAge = (int) ($opportunity['age_min'] ?? 0);
        $maximumAge = (int) ($opportunity['age_max'] ?? 0);
        if ($minimumAge > 0 || $maximumAge > 0) {
            $age = $this->profileAge($profile);
            $withinRange = $age > 0
                && ($minimumAge === 0 || $age >= $minimumAge)
                && ($maximumAge === 0 || $age <= $maximumAge);
            $range = $minimumAge > 0 && $maximumAge > 0
                ? $minimumAge . '–' . $maximumAge
                : ($minimumAge > 0 ? $minimumAge . '+' : 'up to ' . $maximumAge);
            $factors[] = [
                'label' => 'Age range',
                'status' => $age === 0 ? 'not_specified' : ($withinRange ? 'matched' : 'not_matched'),
                'detail' => $age === 0
                    ? 'Age is not provided in the profile; listing range: ' . $range
                    : 'Profile age ' . $age . '; listing range: ' . $range,
            ];
        }

        $listingLocation = trim((string) ($opportunity['location'] ?? ''));
        $barangay = trim((string) ($profile['barangay'] ?? ''));
        if ($listingLocation !== '') {
            $locationMatches = $barangay !== '' && strpos(strtolower($listingLocation), strtolower($barangay)) !== false;
            $locationFlexible = strpos(strtolower($listingLocation), 'any') !== false
                || strpos(strtolower($listingLocation), 'remote') !== false;
            $factors[] = [
                'label' => 'Location',
                'status' => $locationMatches || $locationFlexible ? 'matched' : ($barangay === '' ? 'not_specified' : 'not_matched'),
                'detail' => $barangay === ''
                    ? 'Barangay is not provided in the profile; listing location: ' . $listingLocation
                    : ($locationMatches
                        ? $barangay . ' appears in the listing location'
                        : ($locationFlexible
                            ? 'Listing location allows remote or any location'
                            : 'Profile barangay: ' . $barangay . '; listing location: ' . $listingLocation)),
            ];
        }

        $interests = array_values(array_filter(array_map(
            'trim',
            preg_split('/[,;]/', strtolower((string) ($profile['interests'] ?? '')))
        )));
        if ($interests) {
            $matchedInterests = array_values(array_filter(
                $interests,
                static fn($interest) => $interest !== '' && strpos($listingText, $interest) !== false
            ));
            $factors[] = [
                'label' => 'Interests',
                'status' => $matchedInterests ? 'matched' : 'not_matched',
                'detail' => $matchedInterests
                    ? 'Listing mentions: ' . implode(', ', $matchedInterests)
                    : 'No profile interests were found in the listing title or description',
            ];
        }

        return $factors;
    }

    public function calculateBreakdown(array $profile, array $opportunity, array $requiredSkills, array $semanticMatches = []): array
    {
        $profileSkills = $this->splitTerms((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? ''));
        $listingText = strtolower(
            (string) ($opportunity['title'] ?? '') . ' '
            . (string) ($opportunity['description'] ?? '') . ' '
            . (string) ($opportunity['certification'] ?? '')
        );
        $requirements = array_values(array_filter(array_map(
            static fn($item) => trim((string) ($item['skill'] ?? '')),
            $requiredSkills
        )));
        $factors = [];

        if ($requirements) {
            $matched = [];
            $unmatched = [];
            $usedSemantic = false;
            foreach ($requirements as $index => $requirement) {
                $found = false;
                foreach ($profileSkills as $profileSkill) {
                    if (strtolower($profileSkill) === strtolower($requirement)) {
                        $found = true;
                        break;
                    }
                }
                if (in_array($index, $semanticMatches['required_skill_indices'] ?? [], true)) {
                    $found = true;
                    $usedSemantic = true;
                }
                if ($found) {
                    $matched[] = $requirement;
                } else {
                    $unmatched[] = $requirement;
                }
            }
            $this->appendScoreFactor(
                $factors,
                'Skills',
                count($matched) / count($requirements) * 100,
                count($matched) . ' of ' . count($requirements) . ' employer-listed skills match the combined primary and other youth skills'
                    . ($matched ? ': ' . implode(', ', $matched) : '')
                    . ($unmatched ? '; not matched: ' . implode(', ', $unmatched) : ''),
                $usedSemantic
            );
        } elseif ($profileSkills) {
            $matched = [];
            $usedSemantic = false;
            foreach ($profileSkills as $index => $skill) {
                $semanticMatch = in_array($index, $semanticMatches['profile_skill_indices'] ?? [], true);
                if (strpos($listingText, strtolower($skill)) !== false || $semanticMatch) {
                    $matched[] = $skill;
                    $usedSemantic = $usedSemantic || $semanticMatch;
                }
            }
            $this->appendScoreFactor(
                $factors,
                'Skills',
                count($matched) / count($profileSkills) * 100,
                count($matched) . ' of ' . count($profileSkills) . ' profile skills relate to the job title, description, or certification'
                    . ($matched ? ': ' . implode(', ', $matched) : ''),
                $usedSemantic
            );
        }

        $interests = $this->splitTerms((string) ($profile['interests'] ?? ''));
        if ($interests) {
            $matched = [];
            $usedSemantic = false;
            foreach ($interests as $index => $interest) {
                $semanticMatch = in_array($index, $semanticMatches['interest_indices'] ?? [], true);
                if (strpos($listingText, strtolower($interest)) !== false || $semanticMatch) {
                    $matched[] = $interest;
                    $usedSemantic = $usedSemantic || $semanticMatch;
                }
            }
            $this->appendScoreFactor(
                $factors,
                'Interests',
                count($matched) / count($interests) * 100,
                count($matched) . ' of ' . count($interests) . ' profile interests relate to the job listing'
                    . ($matched ? ': ' . implode(', ', $matched) : ''),
                $usedSemantic
            );
        }

        $profileCertification = trim((string) ($profile['identity_document_path'] ?? ''));
        $certificationRequirement = trim((string) ($opportunity['certification'] ?? ''));
        if ($certificationRequirement !== '' && array_key_exists('identity_document_path', $profile)) {
            $hasQualificationDocument = $profileCertification !== '';
            $this->appendScoreFactor(
                $factors,
                'Certificates and qualifications',
                $hasQualificationDocument ? 100 : 0,
                $profileCertification === ''
                    ? 'This opportunity requires: ' . $certificationRequirement . '; no certificate or qualification is listed in the profile'
                    : 'A qualification document is attached to the profile for the requirement: ' . $certificationRequirement,
                false,
                $profileCertification === '' ? 'not_specified' : null
            );
        }

        $education = trim((string) ($profile['education_level'] ?? ''));
        $requirementsText = strtolower(
            (string) ($opportunity['title'] ?? '') . ' '
            . (string) ($opportunity['certification'] ?? '') . ' '
            . (string) ($opportunity['description'] ?? '')
        );
        $educationRequirement = $this->educationRequirement($requirementsText);
        if ($educationRequirement !== null) {
            $matched = $education !== '' && in_array($education, $educationRequirement['levels'], true);
            $this->appendScoreFactor(
                $factors,
                'Education',
                $matched ? 100 : 0,
                $education === ''
                    ? 'Education level is not provided; listing requires ' . $educationRequirement['label']
                    : $education . ($matched ? ' meets ' : ' does not meet ') . $educationRequirement['label'] . ' wording in the listing',
                false,
                $education === '' ? 'not_specified' : null
            );
        }

        $age = $this->profileAge($profile);
        $minimumAge = (int) ($opportunity['age_min'] ?? 0);
        $maximumAge = (int) ($opportunity['age_max'] ?? 0);
        if ($minimumAge > 0 || $maximumAge > 0) {
            $matched = $age > 0
                && ($minimumAge === 0 || $age >= $minimumAge)
                && ($maximumAge === 0 || $age <= $maximumAge);
            $range = $minimumAge > 0 && $maximumAge > 0
                ? $minimumAge . '–' . $maximumAge
                : ($minimumAge > 0 ? $minimumAge . '+' : 'up to ' . $maximumAge);
            $this->appendScoreFactor(
                $factors,
                'Age',
                $matched ? 100 : 0,
                $age > 0 ? 'Profile age ' . $age . '; listing range: ' . $range : 'Age is not provided; listing range: ' . $range,
                false,
                $age > 0 ? null : 'not_specified'
            );
        }

        $listingLocation = trim((string) ($opportunity['location'] ?? ''));
        $profileAreas = array_values(array_filter([
            trim((string) ($profile['barangay'] ?? '')),
            trim((string) ($profile['municipality'] ?? '')),
            trim((string) ($profile['province'] ?? '')),
        ]));
        if ($listingLocation !== '') {
            $locationMatches = false;
            foreach ($profileAreas as $area) {
                if (strpos(strtolower($listingLocation), strtolower($area)) !== false) {
                    $locationMatches = true;
                    break;
                }
            }
            $locationFlexible = strpos(strtolower($listingLocation), 'any') !== false
                || strpos(strtolower($listingLocation), 'remote') !== false;
            $matched = $locationMatches || $locationFlexible;
            $this->appendScoreFactor(
                $factors,
                'Location',
                $matched ? 100 : 0,
                !$profileAreas && !$locationFlexible
                    ? 'Profile location is not provided; listing location: ' . $listingLocation
                    : ($matched
                    ? ($locationFlexible && !$locationMatches ? 'Listing accepts any location or remote work' : 'Profile location matches: ' . implode(', ', $profileAreas))
                    : 'Profile location (' . implode(', ', $profileAreas) . ') does not appear in listing location: ' . $listingLocation),
                false,
                !$profileAreas && !$locationFlexible ? 'not_specified' : null
            );
        }

        $factorCount = count($factors);
        $weight = $factorCount > 0 ? 100 / $factorCount : 0;
        $total = 0;
        foreach ($factors as &$factor) {
            $factor['weight'] = $weight;
            $factor['contribution'] = $factor['score'] * $weight / 100;
            $total += $factor['contribution'];
        }
        unset($factor);

        return [
            'score' => $factorCount > 0 ? (int) round($total) : 0,
            'factors' => $factors,
            'semantic_available' => !empty($semanticMatches['available']),
        ];
    }

    private function splitTerms(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn($term) => trim($term),
            preg_split('/[,;]/', $value)
        ), static fn($term) => $term !== '')));
    }

    private function profileAge(array $profile): int
    {
        $birthDate = trim((string) ($profile['date_of_birth'] ?? ''));
        if ($birthDate !== '' && $birthDate !== '0000-00-00') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($birthDate, 0, 10));
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->diff(new DateTimeImmutable('today'))->y;
            }
        }
        return max(0, (int) ($profile['age'] ?? 0));
    }

    private function appendScoreFactor(
        array &$factors,
        string $label,
        float $score,
        string $detail,
        bool $semanticUsed = false,
        ?string $statusOverride = null
    ): void
    {
        $score = max(0, min(100, $score));
        $factors[] = [
            'label' => $label,
            'score' => $score,
            'status' => $statusOverride ?? ($score >= 100 ? 'matched' : ($score > 0 ? 'partial' : 'not_matched')),
            'detail' => $detail,
            'semantic_used' => $semanticUsed,
        ];
    }

    private function educationRequirement(string $text): ?array
    {
        if (preg_match('/\\b(bachelor|college graduate|university degree|degree required)\\b/i', $text)) {
            return ['label' => 'college graduate or degree', 'levels' => ['College Graduate']];
        }
        if (preg_match('/\\b(college undergraduate|college level|undergraduate)\\b/i', $text)) {
            return ['label' => 'college level', 'levels' => ['College Undergraduate', 'College Graduate']];
        }
        if (preg_match('/\\b(senior high school|senior high|shs)\\b/i', $text)) {
            return ['label' => 'senior high school', 'levels' => ['Senior High School Graduate', 'College Undergraduate', 'College Graduate']];
        }
        if (preg_match('/\\b(high school graduate|high school diploma|secondary school)\\b/i', $text)) {
            return ['label' => 'high school graduate', 'levels' => ['High School Graduate', 'Senior High School Graduate', 'College Undergraduate', 'College Graduate']];
        }
        return null;
    }

    public function calculateProfileBreakdown(array $profile, array $opportunity, array $requiredSkills): array
    {
        $semanticMatches = [
            'required_skill_indices' => [],
            'profile_skill_indices' => [],
            'interest_indices' => [],
            'available' => false,
        ];
        try {
            require_once __DIR__ . '/GeminiService.php';
            $gemini = new GeminiService($this->db);
            $profileSkills = $this->splitTerms((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? ''));
            $interests = $this->splitTerms((string) ($profile['interests'] ?? ''));
            $requiredSkillNames = array_values(array_filter(array_map(
                static fn($item) => trim((string) ($item['skill'] ?? '')),
                $requiredSkills
            )));
            $listingText = trim(
                (string) ($opportunity['title'] ?? '') . "\n"
                . (string) ($opportunity['description'] ?? '') . "\n"
                . (string) ($opportunity['certification'] ?? '')
            );
            if ($profileSkills || $requiredSkillNames || $interests) {
                $matches = $gemini->matchProfileItemsSemantically(
                    $profileSkills,
                    $requiredSkillNames,
                    $interests,
                    $listingText
                );
                if ($matches !== false) {
                    $semanticMatches = $matches;
                } else {
                    error_log('Semantic match lookup failed; exact text matches are being used.');
                }
            }
        } catch (Throwable $e) {
            error_log('Semantic match lookup failed; exact text matches are being used: ' . $e->getMessage());
        }

        return $this->calculateBreakdown($profile, $opportunity, $requiredSkills, $semanticMatches);
    }

    /**
     * Calculate match score between OSY and opportunity
     */
    public function calculateMatchScore($osy_id, $opportunity_id)
    {
        try {
            $profile = $this->db->fetchOne(
                "SELECT primary_skill, skills, interests, identity_document_path, education_level, age, date_of_birth, barangay, municipality, province
                 FROM osy_profiles WHERE id = ? LIMIT 1",
                [$osy_id],
                "i"
            );
            $opportunity = $this->db->fetchOne(
                "SELECT title, description, location, certification, age_min, age_max, type
                 FROM opportunities WHERE id = ? LIMIT 1",
                [$opportunity_id],
                "i"
            );
            if (!$profile || !$opportunity) {
                throw new Exception('Profile or opportunity not found.');
            }
            if ($opportunity['type'] !== 'Job Opening') {
                return null;
            }
            $requiredSkills = $this->db->fetchAll(
                "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
                [$opportunity_id],
                'i'
            );
            return $this->calculateProfileBreakdown($profile, $opportunity, $requiredSkills)['score'];
        } catch (Exception $e) {
            error_log('Unable to calculate match score: ' . $e->getMessage());
            return 0;
        }
    }

    private function calculateMatchScoreLegacy($osy_id, $opportunity_id)
    {
        try {
            // Get OSY profile with all relevant fields
            $osy = $this->db->fetchOne(
                "SELECT primary_skill, skills, interests, education_level, age, barangay FROM osy_profiles WHERE id = ? LIMIT 1",
                [$osy_id],
                "i"
            );
            if (!$osy) {
                throw new Exception("OSY profile not found");
            }

            // Get opportunity with all relevant fields, including type
            $opportunity = $this->db->fetchOne(
                "SELECT title, description, location, certification, age_min, age_max, type FROM opportunities WHERE id = ? LIMIT 1",
                [$opportunity_id],
                "i"
            );

            if (!$opportunity) {
                throw new Exception("Opportunity not found");
            }

            // Only calculate match score for Job Openings; skip for Training/Vocational etc.
            if ($opportunity['type'] !== 'Job Opening') {
                // Return null to indicate no score applicable
                return null;
            }

            $score = 0;
            $maxScore = 100;

            // Text to match against
            $oppText = strtolower($opportunity['title'] . ' ' . $opportunity['description']);
            $oppLoc = strtolower($opportunity['location']);

            // Age range matching (up to 15 points)
            $userAge = intval($osy['age'] ?? 0);
            $minAge = intval($opportunity['age_min'] ?? 0);
            $maxAge = intval($opportunity['age_max'] ?? 0);
            if ($userAge > 0) {
                if ($minAge > 0 && $userAge < $minAge) {
                    $score += 0;
                } elseif ($maxAge > 0 && $userAge > $maxAge) {
                    $score += 0;
                } else {
                    $score += 15;
                }
            }

            // Skill table overlap (up to 35 points)
            $requiredSkills = $this->db->fetchAll(
                "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
                [$opportunity_id],
                "i"
            );
            $skillMatches = 0;
            $normalizedUserSkills = [];
            foreach (array_filter(array_map('trim', preg_split('/[,;]/', strtolower($osy['primary_skill'] . ',' . ($osy['skills'] ?? ''))))) as $skill) {
                if ($skill !== '') {
                    $normalizedUserSkills[] = strtolower(trim($skill));
                }
            }

            foreach ($requiredSkills as $requiredSkill) {
                $required = strtolower(trim($requiredSkill['skill']));
                if ($required === '') {
                    continue;
                }
                if (in_array($required, $normalizedUserSkills, true)) {
                    $skillMatches++;
                } elseif (in_array($required, ['computer', 'it', 'technology', 'tech'], true) && !empty(array_intersect($normalizedUserSkills, ['computer', 'it', 'technology', 'tech', 'programming', 'coding', 'software', 'hardware']))) {
                    $skillMatches++;
                }
            }

            if (!empty($requiredSkills)) {
                $score += min(35, intval(round(($skillMatches / count($requiredSkills)) * 35)));
            }

            // 1. Primary Skill Match (up to 20 points)
            $pSkill = strtolower($osy['primary_skill']);
            if (strpos($oppText, $pSkill) !== false) {
                $score += 20;
            } else {
                // Synonyms Check
                $synonyms = [
                    'cooking' => ['culinary', 'kitchen', 'food', 'chef', 'baking', 'cook'],
                    'driving' => ['driver', 'truck', 'delivery', 'transport', 'logistics', 'vehicle'],
                    'welding' => ['welder', 'metal', 'fabrication', 'construction'],
                    'it' => ['computer', 'tech', 'software', 'hardware', 'programming', 'developer', 'coding'],
                    'sales' => ['retail', 'cashier', 'marketing', 'customer service', 'store'],
                    'housekeeping' => ['cleaning', 'maid', 'maintenance', 'janitor']
                ];

                foreach ($synonyms as $key => $related) {
                    if (strpos($pSkill, $key) !== false || in_array($pSkill, $related)) {
                        foreach ($related as $syn) {
                            if (strpos($oppText, $syn) !== false) {
                                $score += 10; // Partial points for synonym match
                                break 2;
                            }
                        }
                    }
                }
            }

            // 2. Secondary Skills Match (up to 15 points)
            if (!empty($osy['skills'])) {
                $secondarySkills = array_map('trim', preg_split('/[,;]/', strtolower($osy['skills'])));
                $skillPoints = 0;
                foreach ($secondarySkills as $ss) {
                    if (!empty($ss) && $ss !== $pSkill && strpos($oppText, $ss) !== false) {
                        $skillPoints += 5;
                    }
                }
                $score += min(15, $skillPoints);
            }

            // 3. Interests Alignment (up to 10 points)
            if (!empty($osy['interests'])) {
                $interests = array_map('trim', preg_split('/[,;]/', strtolower($osy['interests'])));
                foreach ($interests as $interest) {
                    if (!empty($interest) && strpos($oppText, $interest) !== false) {
                        $score += 10;
                        break;
                    }
                }
            }

            // 4. Educational attainment fit (up to 15 points)
            $eduLevel = $osy['education_level'];
            $reqText = strtolower($opportunity['certification'] . ' ' . $opportunity['description']);

            if (strpos($reqText, 'college') !== false || strpos($reqText, 'degree') !== false) {
                if ($eduLevel == 'College Graduate') $score += 15;
                elseif ($eduLevel == 'College Undergraduate') $score += 8;
            } elseif (strpos($reqText, 'high school') !== false || strpos($reqText, 'shs') !== false) {
                if (in_array($eduLevel, ['High School Graduate', 'Senior High School Graduate', 'College Undergraduate', 'College Graduate'])) {
                    $score += 15;
                }
            } else {
                $score += 10; // Generic point if no specific high-level education required
            }

            // 5. Location Proximity (up to 10 points)
            $barangay = strtolower($osy['barangay']);
            if (strpos($oppLoc, $barangay) !== false) {
                $score += 10;
            } elseif (strpos($oppLoc, 'any') !== false || strpos($oppLoc, 'remote') !== false || empty($opportunity['location'])) {
                $score += 5;
            }

            // Ensure minimum base score if they have any match
            if ($score > 0 && $score < 40) {
                $score += 15; // Boost baseline for partial fits
            }

            return min(100, max(0, $score));
        } catch (Exception $e) {
            return 0;
        }
    }

    /**
     * Get matches for OSY
     */
    public function getMatchesForOSY($osy_id, $min_score = 0)
    {
        $query = "SELECT m.*, 
                 o.title, o.type, o.location, o.compensation,
                 p.first_name, p.last_name, p.primary_skill
                 FROM {$this->table} m
                 JOIN opportunities o ON m.opportunity_id = o.id
                 JOIN osy_profiles p ON m.osy_id = p.id
                 WHERE m.osy_id = ? AND m.match_score >= ?
                 ORDER BY m.match_score DESC";

        return $this->db->fetchAll($query, [$osy_id, $min_score], "ii");
    }

    /**
     * Get matches for opportunity with optional pagination
     */
    public function getMatchesForOpportunity($opportunity_id, $min_score = 0, $limit = null, $offset = null)
    {
        $query = "SELECT m.*, 
                 p.first_name, p.last_name, p.age, u.email, u.phone, p.primary_skill,
                 p.gender, p.education_level, p.skills, p.interests, p.date_of_birth, p.barangay, p.municipality, p.province, p.created_by,
                 o.title, o.type
                 FROM {$this->table} m
                 JOIN osy_profiles p ON m.osy_id = p.id
                 LEFT JOIN users u ON u.id = p.created_by
                 JOIN opportunities o ON m.opportunity_id = o.id
                 WHERE m.opportunity_id = ? AND m.match_score >= ?
                 ORDER BY m.match_score DESC";
        $params = [$opportunity_id, $min_score];
        $types = "ii";
        if ($limit !== null) {
            $query .= " LIMIT ?";
            $params[] = $limit;
            $types .= "i";
        }
        if ($offset !== null) {
            $query .= " OFFSET ?";
            $params[] = $offset;
            $types .= "i";
        }
        return $this->db->fetchAll($query, $params, $types);
    }

    /**
     * Count total matches for an opportunity (used for pagination)
     */
    public function countMatchesForOpportunity($opportunity_id, $min_score = 0)
    {
        $query = "SELECT COUNT(*) as cnt FROM {$this->table} WHERE opportunity_id = ? AND match_score >= ?";
        $result = $this->db->fetchOne($query, [$opportunity_id, $min_score], "ii");
        return $result['cnt'] ?? 0;
    }

    /**
     * Update match status
     */
    public function updateMatchStatus($match_id, $status)
    {
        try {
            if (!in_array($status, ['Pending', 'Accepted', 'Rejected'], true)) {
                throw new Exception('Invalid application status.');
            }

            $match = $this->db->fetchOne(
                "SELECT m.id, o.provider_id FROM {$this->table} m JOIN opportunities o ON o.id = m.opportunity_id WHERE m.id = ? LIMIT 1",
                [$match_id],
                'i'
            );
            if (!$match) {
                throw new Exception('Application not found.');
            }

            $role = $_SESSION['role'] ?? null;
            $userId = (int) ($_SESSION['user_id'] ?? 0);
            if (
                $role !== 'lydo' && !($role === 'employer' || $role === 'training_provider') ||
                ($role !== 'lydo' && (int) $match['provider_id'] !== $userId)
            ) {
                throw new Exception('You do not have permission to update this application.');
            }

            $query = "UPDATE {$this->table} SET status = ?, updated_at = NOW() WHERE id = ?";
            $this->db->execute($query, [$status, $match_id], "si");

            return [
                'success' => true,
                'message' => 'Match status updated successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }


    /**
     * Bulk update match statuses
     */
    public function bulkUpdateStatus(array $matchIds, string $status)
    {
        if (empty($matchIds)) {
            return ['success' => false, 'message' => 'No matches selected'];
        }
        $status = ucfirst(strtolower($status));
        if (!in_array($status, ['Accepted', 'Rejected'])) {
            return ['success' => false, 'message' => 'Invalid status'];
        }
        $placeholders = implode(',', array_fill(0, count($matchIds), '?'));
        $query  = "UPDATE {$this->table} SET status = ?, updated_at = NOW() WHERE id IN ($placeholders)";
        $params = array_merge([$status], array_map('intval', $matchIds));
        $types  = 's' . str_repeat('i', count($matchIds));
        try {
            $this->db->execute($query, $params, $types);
            return ['success' => true, 'message' => count($matchIds) . ' record(s) updated to ' . $status];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    /**
     * Get total matches
     */
    public function getTotalCount()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM {$this->table} WHERE status = 'Accepted'");
        return $result['total'];
    }

    /**
     * Find best matches for an opportunity
     */
    public function findBestMatches($opportunity_id, $limit = 10)
    {
        $query = "SELECT m.*, 
                 p.first_name, p.last_name, p.age, p.primary_skill, p.education_level,
                 o.title
                 FROM {$this->table} m
                 JOIN osy_profiles p ON m.osy_id = p.id
                 JOIN opportunities o ON m.opportunity_id = o.id
                 WHERE m.opportunity_id = ?
                 ORDER BY m.match_score DESC
                 LIMIT ?";

        return $this->db->fetchAll($query, [$opportunity_id, $limit], "ii");
    }

    /**
     * Generate matches for all OSY against an opportunity (Job Openings only).
     */
    public function generateMatches($opportunity_id)
    {
        try {
            $opp = $this->db->fetchOne(
                "SELECT id, type, title, description, certification, location, age_min, age_max
                 FROM opportunities WHERE id = ? LIMIT 1",
                [$opportunity_id],
                "i"
            );
            if (!$opp || $opp['type'] !== 'Job Opening') {
                return ['success' => false, 'message' => 'Match generation only applies to Job Openings.'];
            }

            $requiredSkills = $this->db->fetchAll(
                "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
                [$opportunity_id],
                'i'
            );
            $osy_list = $this->db->fetchAll(
                "SELECT id, primary_skill, skills, interests, education_level, age, date_of_birth, barangay, municipality, province
                 FROM osy_profiles WHERE verification_status = 'Verified'"
            );
            $created = 0;
            $updated = 0;

            foreach ($osy_list as $osy) {
                $existing = $this->db->fetchOne(
                    "SELECT id FROM {$this->table} WHERE osy_id = ? AND opportunity_id = ? LIMIT 1",
                    [$osy['id'], $opportunity_id],
                    "ii"
                );
                $breakdown = $this->calculateProfileBreakdown($osy, $opp, $requiredSkills);
                if (!$existing) {
                    $result = $this->createMatch($osy['id'], $opportunity_id, $breakdown['score']);
                    if (!$result['success']) {
                        throw new Exception($result['message']);
                    }
                    $created++;
                }
                if ($existing) {
                    $this->db->execute(
                        "UPDATE {$this->table} SET match_score = ?, updated_at = NOW() WHERE id = ?",
                        [$breakdown['score'], $existing['id']],
                        'ii'
                    );
                    $updated++;
                }
            }

            return [
                'success' => true,
                'message' => "Matches generated successfully ($created created, $updated updated)",
                'created' => $created,
                'updated' => $updated,
            ];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Recalculate deterministic match scores for all active Job Opening opportunities for one youth.
     */
    public function updateAllScoresForOSY($osy_id)
    {
        try {
            $osy = $this->db->fetchOne(
                "SELECT id, primary_skill, skills, interests, education_level, age, date_of_birth, barangay, municipality, province
                 FROM osy_profiles WHERE id = ?",
                [$osy_id],
                "i"
            );
            if (!$osy) return false;

            $opportunities = $this->db->fetchAll(
                "SELECT id, type, title, description, certification, location, age_min, age_max
                 FROM opportunities WHERE status = 'Open' AND type = 'Job Opening'"
            );

            foreach ($opportunities as $opp) {
                $requiredSkills = $this->db->fetchAll(
                    "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
                    [$opp['id']],
                    'i'
                );
                $existing = $this->db->fetchOne(
                    "SELECT id FROM {$this->table} WHERE osy_id = ? AND opportunity_id = ? LIMIT 1",
                    [$osy_id, $opp['id']],
                    "ii"
                );

                $breakdown = $this->calculateProfileBreakdown($osy, $opp, $requiredSkills);

                if ($existing) {
                    $this->db->execute(
                        "UPDATE {$this->table} SET match_score = ?, updated_at = NOW() WHERE id = ?",
                        [$breakdown['score'], $existing['id']],
                        "ii"
                    );
                } else {
                    $result = $this->createMatch($osy_id, $opp['id'], $breakdown['score']);
                    if (!$result['success']) {
                        throw new Exception($result['message']);
                    }
                }
            }

            return true;
        } catch (Exception $e) {
            error_log("Error in updateAllScoresForOSY: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get statistics on how many profiles are missing AI scores for active jobs
     */
    public function getGlobalSyncStats()
    {
        // Total possible matches (Profiles * Open Opportunities)
        $profilesCount = $this->db->fetchOne("SELECT COUNT(*) as count FROM osy_profiles")['count'];
        $oppsCount = $this->db->fetchOne("SELECT COUNT(*) as count FROM opportunities WHERE status = 'Open'")['count'];
        $totalPossible = $profilesCount * $oppsCount;

        // Existing matches
        $existingCount = $this->db->fetchOne("SELECT COUNT(*) as count FROM {$this->table}")['count'];

        return [
            'total_possible' => $totalPossible,
            'existing_matches' => $existingCount,
            'missing_matches' => max(0, $totalPossible - $existingCount),
            'profiles_count' => $profilesCount,
            'opportunities_count' => $oppsCount
        ];
    }
}
