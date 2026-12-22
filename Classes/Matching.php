<?php

/**
 * Matching Class
 * 
 * Handles skills matching algorithm and matching operations
 */

class Matching
{
    private Database $db;
    private string $table = 'osy_matches';
    private array $learnedSynonyms = [];
    private bool $learnedSynonymsLoaded = false;

    private static array $seedSynonyms = [
        'culinary' => ['cooking', 'kitchen', 'food', 'chef', 'baking', 'cook', 'food preparation', 'culinary arts', 'pastry'],
        'cooking' => ['culinary', 'kitchen', 'food', 'chef', 'baking', 'cook', 'food preparation', 'culinary arts', 'pastry'],
        'automotive' => ['mechanic', 'auto repair', 'car maintenance', 'engine repair', 'technician', 'vehicle maintenance'],
        'mechanic' => ['automotive', 'auto repair', 'car maintenance', 'engine repair', 'technician', 'vehicle maintenance'],
        'welding' => ['welder', 'metal', 'fabrication', 'construction', 'smaw', 'steel fabrication'],
        'welder' => ['welding', 'metal', 'fabrication', 'construction', 'smaw', 'steel fabrication'],
        'it' => ['computer', 'tech', 'software', 'hardware', 'programming', 'developer', 'coding', 'web developer', 'information technology'],
        'computer' => ['it', 'tech', 'software', 'hardware', 'programming', 'developer', 'coding', 'web developer', 'information technology'],
        'sales' => ['retail', 'cashier', 'marketing', 'customer service', 'store', 'store clerk', 'sales clerk'],
        'cashier' => ['sales', 'retail', 'customer service', 'store clerk', 'store'],
        'housekeeping' => ['cleaning', 'maid', 'maintenance', 'janitor', 'janitorial', 'hotel maintenance'],
        'cleaning' => ['housekeeping', 'maid', 'maintenance', 'janitor', 'janitorial'],
        'driving' => ['driver', 'truck', 'delivery', 'transport', 'logistics', 'vehicle', 'courier'],
        'driver' => ['driving', 'truck', 'delivery', 'transport', 'logistics', 'vehicle', 'courier'],
        'construction' => ['carpentry', 'carpenter', 'masonry', 'mason', 'building', 'scaffolding'],
        'carpentry' => ['construction', 'carpenter', 'woodworking', 'building'],
        'electrical' => ['electrician', 'wiring', 'electronics', 'power maintenance', 'electrical installation'],
        'agriculture' => ['farming', 'crop production', 'gardening', 'horticulture', 'livestock', 'farmer'],
        'plumbing' => ['plumber', 'pipe fitting', 'water installation', 'pipe installer'],
        'tailoring' => ['sewing', 'dressmaking', 'garments', 'tailor', 'apparel', 'needlework'],
        'sewing' => ['tailoring', 'dressmaking', 'garments', 'tailor', 'apparel', 'needlework']
    ];

    public function areTermsSemanticallyRelated(string $termA, string $termB): bool
    {
        $a = strtolower(trim($termA));
        $b = strtolower(trim($termB));
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b || strpos($a, $b) !== false || strpos($b, $a) !== false) {
            return true;
        }

        // Check hardcoded seed
        if (isset(self::$seedSynonyms[$a]) && in_array($b, self::$seedSynonyms[$a], true)) {
            return true;
        }
        if (isset(self::$seedSynonyms[$b]) && in_array($a, self::$seedSynonyms[$b], true)) {
            return true;
        }
        foreach (self::$seedSynonyms as $key => $syns) {
            if ((strpos($a, $key) !== false || in_array($a, $syns, true)) &&
                (strpos($b, $key) !== false || in_array($b, $syns, true))) {
                return true;
            }
        }

        // Check database-learned synonyms if available
        $this->ensureLearnedSynonymsLoaded();
        if (isset($this->learnedSynonyms[$a]) && in_array($b, $this->learnedSynonyms[$a], true)) {
            return true;
        }
        if (isset($this->learnedSynonyms[$b]) && in_array($a, $this->learnedSynonyms[$b], true)) {
            return true;
        }

        return false;
    }

    private function ensureLearnedSynonymsLoaded(): void
    {
        if ($this->learnedSynonymsLoaded || !isset($this->db)) {
            return;
        }
        try {
            $rows = $this->db->fetchAll("SELECT term_a, term_b FROM ai_semantic_synonyms");
            foreach ($rows as $row) {
                $tA = strtolower(trim((string) ($row['term_a'] ?? '')));
                $tB = strtolower(trim((string) ($row['term_b'] ?? '')));
                if ($tA !== '' && $tB !== '') {
                    $this->learnedSynonyms[$tA][] = $tB;
                    $this->learnedSynonyms[$tB][] = $tA;
                }
            }
        } catch (Throwable $e) {
            // Table might not exist in early tests or disconnected mode
        }
        $this->learnedSynonymsLoaded = true;
    }

    public function isSmartSynonymMatch(array $profileSkills, string $requirement): bool
    {
        foreach ($profileSkills as $profileSkill) {
            if ($this->areTermsSemanticallyRelated($profileSkill, $requirement)) {
                return true;
            }
        }
        return false;
    }

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    /**
     * Create a match between OSY and opportunity
     */
    public function createMatch(int $osy_id, int $opportunity_id, int $match_score, string $semantic_status = 'fallback', ?string $score_breakdown = null): array
    {
        try {
            try {
                $query = "INSERT INTO {$this->table} 
                         (osy_id, opportunity_id, match_score, semantic_status, score_breakdown, is_application, status, created_at)
                         VALUES (?, ?, ?, ?, ?, 0, 'Pending', NOW())";
                $this->db->execute($query, [$osy_id, $opportunity_id, $match_score, $semantic_status, $score_breakdown], "iiiss");
            } catch (Throwable $e1) {
                $query = "INSERT INTO {$this->table} 
                         (osy_id, opportunity_id, match_score, is_application, status, created_at)
                         VALUES (?, ?, ?, 0, 'Pending', NOW())";
                $this->db->execute($query, [$osy_id, $opportunity_id, $match_score], "iii");
            }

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
    public function createMatchFromArray(array $data): array
    {
        try {
            $osy_id = $data['osy_id'] ?? $data['profile_id'] ?? null;
            if (!$osy_id) {
                throw new Exception('OSY profile ID is required to create a match');
            }

            $opportunityId = (int) ($data['opportunity_id'] ?? 0);
            $opportunity = $this->db->fetchOne(
                'SELECT type FROM opportunities WHERE id = ? LIMIT 1',
                [$opportunityId],
                'i'
            );
            if (!$opportunity) {
                throw new Exception('Opportunity not found');
            }
            $isJobOpening = ($opportunity['type'] ?? '') === 'Job Opening';
            $existing = $this->getMatchByYouthAndOpportunity((int) $osy_id, $opportunityId);
            if ($existing) {
                $query = $isJobOpening
                    ? "UPDATE {$this->table} SET is_application = 1, status = ?, updated_at = NOW() WHERE id = ?"
                    : "UPDATE {$this->table} SET match_score = NULL, semantic_status = 'not_applicable', score_breakdown = NULL, is_application = 1, status = ?, updated_at = NOW() WHERE id = ?";
                $this->db->execute($query, [$data['status'] ?? 'Pending', (int) $existing['id']], 'si');
                $matchId = (int) $existing['id'];
            } elseif ($isJobOpening) {
                $query = "INSERT INTO {$this->table}
                         (osy_id, opportunity_id, status, is_application, created_at)
                         VALUES (?, ?, ?, 1, NOW())";
                $this->db->execute($query, [
                    $osy_id,
                    $opportunityId,
                    $data['status'] ?? 'Pending'
                ], 'iis');
                $matchId = (int) $this->db->lastInsertId();
            } else {
                $query = "INSERT INTO {$this->table}
                         (osy_id, opportunity_id, match_score, semantic_status, score_breakdown, status, is_application, created_at)
                         VALUES (?, ?, NULL, 'not_applicable', NULL, ?, 1, NOW())";
                $this->db->execute($query, [
                    $osy_id,
                    $opportunityId,
                    $data['status'] ?? 'Pending'
                ], 'iis');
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
    public function getMatchByYouthAndOpportunity(int $profile_id, int $opportunity_id): ?array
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
        if (isset($opportunity['type']) && $opportunity['type'] !== 'Job Opening') {
            return [
                'score' => null,
                'factors' => [],
                'semantic_available' => false,
                'semantic_status' => 'not_applicable',
                'has_age_warning' => false,
            ];
        }

        $factors = [];

        // 1. SKILLS
        $requirements = array_values(array_filter(array_map(
            static fn($item) => trim((string) ($item['skill'] ?? (is_string($item) ? $item : ''))),
            $requiredSkills
        )));
        $requirements = array_values(array_filter(
            $requirements,
            fn($requirement) => !$this->isNoRequirement($requirement)
        ));
        $profileSkills = $this->splitTerms((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? ''));

        if (!empty($requirements)) {
            $matched = [];
            $unmatched = [];
            $usedSemantic = false;
            foreach ($requirements as $index => $requirement) {
                $found = false;
                foreach ($profileSkills as $profileSkill) {
                    if (strcasecmp($profileSkill, $requirement) === 0) {
                        $found = true;
                        break;
                    }
                    if ($this->areSkillPhrasesRelated($profileSkill, $requirement)) {
                        $found = true;
                        $usedSemantic = true;
                        break;
                    }
                }
                if (!$found && in_array($index, $semanticMatches['required_skill_indices'] ?? [], true)) {
                    $found = true;
                    $usedSemantic = true;
                }
                // Smart Fallback using learned vocational semantic dictionary if AI was unavailable
                if (!$found && empty($semanticMatches['available']) && $this->isSmartSynonymMatch($profileSkills, $requirement)) {
                    $found = true;
                    $usedSemantic = true;
                }

                if ($found) {
                    $matched[] = $requirement;
                } else {
                    $unmatched[] = $requirement;
                }
            }
            $score = (count($matched) / count($requirements)) * 100;
            $this->appendScoreFactor(
                $factors,
                'Required Skills',
                $score,
                count($matched) . ' of ' . count($requirements) . ' required skills match profile'
                    . ($matched ? ': ' . implode(', ', $matched) : '')
                    . ($unmatched ? '; missing: ' . implode(', ', $unmatched) : ''),
                $usedSemantic
            );
        } else {
            $this->appendScoreFactor(
                $factors,
                'Required Skills',
                100,
                'No skill requirement specified by provider; considered matched.'
            );
        }

        // 2. PROFILE RELEVANCE
        $listingText = strtolower(
            (string) ($opportunity['title'] ?? '') . ' '
                . (string) ($opportunity['description'] ?? '') . ' '
                . (string) ($opportunity['certification'] ?? '')
        );
        $relevanceTerms = array_merge(
            $this->splitTerms((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? '')),
            $this->splitTerms((string) ($profile['interests'] ?? ''))
        );
        $profileSkillCount = count($this->splitTerms((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? '')));
        $semanticRelevant = array_unique(array_merge(
            $semanticMatches['profile_skill_indices'] ?? [],
            array_map(
                static fn($index) => $index + $profileSkillCount,
                $semanticMatches['interest_indices'] ?? []
            )
        ));
        $matchedRelevance = [];
        $usedRelevanceSmart = false;
        foreach ($relevanceTerms as $index => $term) {
            $termLower = strtolower($term);
            $wordFamilyMatch = stripos($listingText, $termLower) === false
                && $this->areSkillPhrasesRelated($termLower, $listingText);
            $foundTerm = stripos($listingText, $termLower) !== false
                || $wordFamilyMatch
                || in_array($index, $semanticRelevant, true);
            if ($wordFamilyMatch) {
                $usedRelevanceSmart = true;
            }
            if (!$foundTerm && empty($semanticMatches['available'])) {
                if ($this->areTermsSemanticallyRelated($termLower, $listingText)) {
                    $foundTerm = true;
                    $usedRelevanceSmart = true;
                }
            }
            if ($foundTerm) {
                $matchedRelevance[] = $term;
            }
        }
        $rawScore = $relevanceTerms === [] ? 100 : (count($matchedRelevance) / count($relevanceTerms)) * 100;
        // Reward multi-skilled profiles so having extra diverse skills does not unfairly penalize relevance
        $countBonus = count($matchedRelevance) >= 3 ? 100 : (count($matchedRelevance) === 2 ? max($rawScore, 75) : $rawScore);
        $relevanceScore = min(100, $countBonus);

        $this->appendScoreFactor(
            $factors,
            'Profile Relevance',
            $relevanceScore,
            $relevanceTerms === []
                ? 'No profile skills or interests specified; considered matched.'
                : count($matchedRelevance) . ' of ' . count($relevanceTerms) . ' profile skills or interests relate to the listing'
                    . ($matchedRelevance ? ': ' . implode(', ', $matchedRelevance) : ''),
            !empty($semanticRelevant) || $usedRelevanceSmart
        );

        // 3. EDUCATION LEVEL
        $reqEdu = trim((string) ($opportunity['education_level'] ?? ''));
        if ($reqEdu === '') {
            $requirementsText = strtolower(
                (string) ($opportunity['title'] ?? '') . ' '
                    . (string) ($opportunity['certification'] ?? '') . ' '
                    . (string) ($opportunity['description'] ?? '')
            );
            $detected = $this->educationRequirement($requirementsText);
            if ($detected !== null) {
                $reqEdu = $detected['label'];
            }
        }
        if ($this->isNoRequirement($reqEdu)) {
            $this->appendScoreFactor(
                $factors,
                'Education Level',
                100,
                'No education requirement specified by provider; considered matched.'
            );
        } else {
            $profileEdu = trim((string) ($profile['education_level'] ?? ''));
            $matched = false;
            if ($profileEdu !== '') {
                $reqVal = $this->educationLevelValue($reqEdu);
                $profileVal = $this->educationLevelValue($profileEdu);
                $matched = ($reqVal > 0 && $profileVal >= $reqVal);
            }
            $this->appendScoreFactor(
                $factors,
                'Education Level',
                $matched ? 100 : 0,
                $profileEdu === ''
                    ? 'Education level is not provided; required: ' . $reqEdu
                    : $profileEdu . ($matched ? ' meets or exceeds required: ' : ' does not meet required: ') . $reqEdu,
                false,
                $profileEdu === '' ? 'not_specified' : null
            );
        }

        // 4. COURSE / FIELD OF STUDY
        $reqCourse = trim((string) ($opportunity['course'] ?? ''));
        if ($this->isNoRequirement($reqCourse)) {
            $this->appendScoreFactor(
                $factors,
                'Course / Field of Study',
                100,
                'No course or field-of-study requirement specified by provider; considered matched.'
            );
        } else {
            $profileCourse = trim((string) ($profile['course'] ?? ''));
            $allSkillsText = (string) ($profile['primary_skill'] ?? '') . ' ' . (string) ($profile['skills'] ?? '') . ' ' . (string) ($profile['interests'] ?? '');
            $matched = false;
            $usedSemantic = false;
            if ($profileCourse !== '' && (stripos($profileCourse, $reqCourse) !== false || stripos($reqCourse, $profileCourse) !== false)) {
                $matched = true;
            } elseif ($profileCourse !== '' && $this->areSkillPhrasesRelated($profileCourse, $reqCourse)) {
                $matched = true;
                $usedSemantic = true;
            } elseif (stripos($allSkillsText, $reqCourse) !== false) {
                $matched = true;
            } elseif ($profileCourse !== '' && !empty($semanticMatches['course_match'])) {
                $matched = true;
                $usedSemantic = true;
            }
            $this->appendScoreFactor(
                $factors,
                'Course / Field of Study',
                $matched ? 100 : 0,
                $profileCourse === ''
                    ? 'Field of study not specified in profile; required: ' . $reqCourse
                    : ($matched ? 'Course matches required: ' . $reqCourse : 'Profile course (' . $profileCourse . ') does not match required: ' . $reqCourse),
                $usedSemantic,
                $profileCourse === '' ? 'not_specified' : null
            );
        }

        // 5. CERTIFICATES / LICENSES
        $reqCert = trim((string) ($opportunity['certification'] ?? ''));
        if ($this->isNoRequirement($reqCert)) {
            $this->appendScoreFactor(
                $factors,
                'Certificates / Licenses',
                100,
                'No certificate or license requirement specified by provider; considered matched.'
            );
        } else {
            $profileCerts = trim((string) ($profile['certificates'] ?? ''));
            $profileCertificateTerms = $this->splitTerms($profileCerts);
            $profileCertificatePhraseMatch = false;
            foreach ($profileCertificateTerms as $profileCertificate) {
                if ($this->areSkillPhrasesRelated($profileCertificate, $reqCert)) {
                    $profileCertificatePhraseMatch = true;
                    break;
                }
            }
            $certDoc = trim((string) ($profile['certificate_document_path'] ?? ''));
            $profileSkillsText = (string) ($profile['primary_skill'] ?? '') . ' ' . (string) ($profile['skills'] ?? '');
            $matched = false;
            $usedSemantic = false;
            if ($profileCerts !== '' && (stripos($profileCerts, $reqCert) !== false || stripos($reqCert, $profileCerts) !== false)) {
                $matched = true;
            } elseif ($profileCertificatePhraseMatch) {
                $matched = true;
                $usedSemantic = true;
            } elseif ($profileCerts !== '' && !empty($semanticMatches['certification_match'])) {
                $matched = true;
                $usedSemantic = true;
            } elseif (stripos($profileSkillsText, $reqCert) !== false || !empty($certDoc)) {
                $matched = true;
            }
            $this->appendScoreFactor(
                $factors,
                'Certificates / Licenses',
                $matched ? 100 : 0,
                $matched
                    ? 'Profile qualifications or documents meet certification requirement: ' . $reqCert
                    : 'Required certificate: ' . $reqCert . '; none listed or attached to profile',
                $usedSemantic,
                (!$matched && $profileCerts === '' && $certDoc === '') ? 'not_specified' : null
            );
        }

        // 6. YEARS OF EXPERIENCE
        $reqExpYears = isset($opportunity['experience_years']) && $opportunity['experience_years'] !== null && $opportunity['experience_years'] !== ''
            ? (int) $opportunity['experience_years']
            : 0;
        if ($reqExpYears <= 0 && !empty($opportunity['experience_req'])) {
            if (preg_match('/(\d+)\s*(?:year|yr)/i', (string) $opportunity['experience_req'], $m)) {
                $reqExpYears = (int) $m[1];
            }
        }
        if ($reqExpYears <= 0) {
            $this->appendScoreFactor(
                $factors,
                'Years of Experience',
                100,
                'No experience requirement specified by provider; considered matched.'
            );
        } else {
            $profileExpYears = isset($profile['experience_years']) && $profile['experience_years'] !== null && $profile['experience_years'] !== ''
                ? (int) $profile['experience_years']
                : 0;
            $score = $profileExpYears >= $reqExpYears ? 100 : ($profileExpYears > 0 ? round(($profileExpYears / $reqExpYears) * 100) : 0);
            $this->appendScoreFactor(
                $factors,
                'Years of Experience',
                $score,
                'Required: ' . $reqExpYears . ' year(s); profile has: ' . $profileExpYears . ' year(s)',
                false,
                $profileExpYears === 0 ? 'not_specified' : null
            );
        }

        // 7. AGE RANGE
        $minimumAge = (int) ($opportunity['age_min'] ?? 0);
        $maximumAge = (int) ($opportunity['age_max'] ?? 0);
        $ageWarning = false;
        if ($minimumAge <= 0 && $maximumAge <= 0) {
            $this->appendScoreFactor(
                $factors,
                'Age Range',
                100,
                'No age requirement specified by provider; considered matched.'
            );
        } else {
            $age = $this->profileAge($profile);
            $isUnderage = $age > 0 && $minimumAge > 0 && $age < $minimumAge;
            $isOverage = $age > 0 && $maximumAge > 0 && $age > $maximumAge;
            $matched = $age > 0
                && ($minimumAge === 0 || $age >= $minimumAge)
                && ($maximumAge === 0 || $age <= $maximumAge);
            $range = $minimumAge > 0 && $maximumAge > 0
                ? $minimumAge . '–' . $maximumAge
                : ($minimumAge > 0 ? $minimumAge . '+' : 'up to ' . $maximumAge);

            $detail = $age > 0 ? 'Profile age: ' . $age . '; required range: ' . $range : 'Age not provided in profile; required range: ' . $range;
            if ($isUnderage) {
                $ageWarning = true;
                $detail = '⚠️ Warning: Candidate is below minimum age (' . $age . ' < ' . $minimumAge . ' years old). Penalized score applied.';
            } elseif ($isOverage) {
                $detail = 'Candidate exceeds maximum age range (' . $age . ' > ' . $maximumAge . ' years old).';
            }

            $this->appendScoreFactor(
                $factors,
                'Age Range',
                $matched ? 100 : 0,
                $detail,
                false,
                $age > 0 ? ($isUnderage ? 'warning' : null) : 'not_specified'
            );
        }

        $weightedBreakdown = $this->finalizeFactors($factors, $ageWarning);

        return [
            'score' => $weightedBreakdown['score'],
            'factors' => $weightedBreakdown['factors'],
            'semantic_available' => !empty($semanticMatches['available']),
            'semantic_status' => !empty($semanticMatches['available']) ? 'ai_scored' : 'fallback',
            'has_age_warning' => $ageWarning,
        ];
    }

    public function recalculateStoredBreakdown(array $factors): array
    {
        $factors = array_values(array_filter(
            $factors,
            static fn($factor): bool => is_array($factor) && ($factor['label'] ?? null) !== 'Employment Type'
        ));
        $ageWarning = false;
        foreach ($factors as $factor) {
            if (($factor['label'] ?? null) === 'Age Range' && ($factor['status'] ?? null) === 'warning') {
                $ageWarning = true;
                break;
            }
        }

        return $this->finalizeFactors($factors, $ageWarning);
    }

    private function finalizeFactors(array $factors, bool $ageWarning): array
    {
        if ($factors === []) {
            return ['score' => 0, 'factors' => []];
        }

        $weight = 100 / count($factors);
        $total = 0;
        foreach ($factors as &$factor) {
            $factor['weight'] = round($weight, 1);
            $factor['contribution'] = round($factor['score'] * $weight / 100, 1);
            $total += $factor['contribution'];
        }
        unset($factor);

        $score = (int) round($total);
        if ($ageWarning) {
            $score = max(0, min(50, (int) round($score * 0.75)));
        }

        return ['score' => $score, 'factors' => $factors];
    }

    private function educationLevelValue(?string $level): int
    {
        $map = [
            'no formal education' => 0,
            'elementary level' => 1,
            'elementary undergraduate' => 1,
            'elementary grad' => 2,
            'elementary graduate' => 2,
            'high school level' => 3,
            'high school undergraduate' => 3,
            'high school grad' => 4,
            'high school graduate' => 4,
            'junior high school graduate' => 4,
            'senior high school undergraduate' => 5,
            'senior high school graduate' => 6,
            'vocational grad' => 6,
            'vocational' => 6,
            'college level' => 7,
            'college undergraduate' => 7,
            'college grad' => 8,
            'college graduate' => 8,
            'bachelor' => 8,
            'masters level' => 9,
            'masters grad' => 9,
            'master' => 9,
            'doctorate level' => 10,
            'doctorate graduate' => 10,
            'doctorate' => 10,
        ];
        $norm = strtolower(trim((string)$level));
        foreach ($map as $key => $val) {
            if (strpos($norm, $key) !== false) {
                return $val;
            }
        }
        return 0;
    }

    private function splitTerms(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn($term) => trim($term),
            preg_split('/[,;]/', $value)
        ), static fn($term) => $term !== '')));
    }

    private function areSkillPhrasesRelated(string $profileSkill, string $requirement): bool
    {
        $profileRoots = $this->skillWordRoots($profileSkill);
        $requirementRoots = $this->skillWordRoots($requirement);
        return (bool) array_intersect($profileRoots, $requirementRoots);
    }

    private function skillWordRoots(string $phrase): array
    {
        $words = preg_split('/[^a-z0-9]+/i', strtolower($phrase), -1, PREG_SPLIT_NO_EMPTY);
        $roots = [];
        $suffixes = ['ion', 'or', 'er', 'ing', 'ed', 'ive', 'e', 's'];
        $stopWords = [
            'a', 'am', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'for', 'from',
            'good', 'have', 'i', 'in', 'is', 'it', 'of', 'on', 'the', 'to', 'with',
        ];

        foreach ($words ?: [] as $word) {
            if (in_array($word, $stopWords, true)) {
                continue;
            }
            $root = $word;
            $roots[$root] = true;
            do {
                $changed = false;
                foreach ($suffixes as $suffix) {
                    if (strlen($root) > strlen($suffix) + 6 && substr($root, -strlen($suffix)) === $suffix) {
                        $root = substr($root, 0, -strlen($suffix));
                        $roots[$root] = true;
                        $changed = true;
                        break;
                    }
                }
            } while ($changed);
        }

        return array_keys($roots);
    }

    private function isNoRequirement(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['', 'any', 'none'], true);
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
    ): void {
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
            return ['label' => 'College Graduate', 'levels' => ['College Graduate']];
        }
        if (preg_match('/\\b(college undergraduate|college level|undergraduate)\\b/i', $text)) {
            return ['label' => 'College Undergraduate', 'levels' => ['College Undergraduate', 'College Graduate']];
        }
        if (preg_match('/\\b(senior high school|senior high|shs)\\b/i', $text)) {
            return ['label' => 'Senior High School Graduate', 'levels' => ['Senior High School Graduate', 'College Undergraduate', 'College Graduate']];
        }
        if (preg_match('/\\b(high school graduate|high school diploma|secondary school)\\b/i', $text)) {
            return ['label' => 'High School Graduate', 'levels' => ['High School Graduate', 'Senior High School Graduate', 'College Undergraduate', 'College Graduate']];
        }
        return null;
    }

    public function calculateProfileBreakdown(
        array $profile,
        array $opportunity,
        array $requiredSkills,
        bool $useSemanticMatching = true,
        ?array $semanticMatchesOverride = null
    ): array
    {
        if (isset($opportunity['type']) && $opportunity['type'] !== 'Job Opening') {
            return [
                'score' => null,
                'factors' => [],
                'semantic_available' => false,
                'semantic_status' => 'not_applicable',
                'has_age_warning' => false,
            ];
        }

        $semanticMatches = [
            'required_skill_indices' => [],
            'profile_skill_indices' => [],
            'interest_indices' => [],
            'course_match' => false,
            'certification_match' => false,
            'available' => false,
        ];
        if ($semanticMatchesOverride !== null) {
            $semanticMatches = $semanticMatchesOverride;
        } elseif ($useSemanticMatching) {
            try {
                require_once __DIR__ . '/GeminiService.php';
                $gemini = new GeminiService($this->db);
                $profileSkills = $this->splitTerms((string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? ''));
                $interests = $this->splitTerms((string) ($profile['interests'] ?? ''));
                $requiredSkillNames = array_values(array_filter(array_map(
                    static fn($item) => trim((string) ($item['skill'] ?? '')),
                    $requiredSkills
                )));
                $profileCourse = trim((string) ($profile['course'] ?? ''));
                $requiredCourse = trim((string) ($opportunity['course'] ?? ''));
                $profileCertifications = $this->splitTerms((string) ($profile['certificates'] ?? ''));
                $requiredCertification = trim((string) ($opportunity['certification'] ?? ''));
                $listingText = trim(
                    (string) ($opportunity['title'] ?? '') . "\n"
                        . (string) ($opportunity['description'] ?? '') . "\n"
                        . (string) ($opportunity['certification'] ?? '')
                );
                if (
                    $profileSkills
                    || $requiredSkillNames
                    || $interests
                    || ($profileCourse !== '' && $requiredCourse !== '')
                    || ($profileCertifications && $requiredCertification !== '')
                ) {
                    $matches = $gemini->matchProfileItemsSemantically(
                        $profileSkills,
                        $requiredSkillNames,
                        $interests,
                        $listingText,
                        $profileCourse,
                        $requiredCourse,
                        $profileCertifications,
                        $requiredCertification
                    );
                    if ($matches !== false) {
                        $semanticMatches = $matches;
                    } else {
                        error_log('Semantic match lookup failed; deterministic matching is being used.');
                    }
                }
            } catch (Throwable $e) {
                error_log('Semantic match lookup failed; deterministic matching is being used: ' . $e->getMessage());
            }
        }

        return $this->calculateBreakdown($profile, $opportunity, $requiredSkills, $semanticMatches);
    }

    /**
     * Calculate match score between OSY and opportunity
     */
    public function calculateMatchScore(int $osy_id, int $opportunity_id)
    {
        try {
            $profile = $this->db->fetchOne(
                "SELECT * FROM osy_profiles WHERE id = ? LIMIT 1",
                [$osy_id],
                "i"
            );
            $opportunity = $this->db->fetchOne(
                "SELECT * FROM opportunities WHERE id = ? LIMIT 1",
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

    private function calculateMatchScoreLegacy(int $osy_id, int $opportunity_id)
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
    public function getMatchesForOSY(int $osy_id, int $min_score = 0): array
    {
        $query = "SELECT m.*, 
                 o.title, o.type, o.location, o.compensation,
                 p.first_name, p.last_name, p.primary_skill
                 FROM {$this->table} m
                 JOIN opportunities o ON m.opportunity_id = o.id
                 JOIN osy_profiles p ON m.osy_id = p.id
                 WHERE m.osy_id = ?
                   AND (
                       (o.type = 'Job Opening'
                        AND (m.match_score >= ? OR (m.is_application = 1 AND m.match_score IS NULL))
                        AND (
                           m.is_application = 1
                           OR (
                               o.status = 'Open'
                               AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                               AND EXISTS (
                                   SELECT 1 FROM users active_provider
                                   WHERE active_provider.id = o.provider_id
                                       AND active_provider.status = 'Active'
                                       AND active_provider.is_active = 1
                               )
                           )
                        ))
                       OR (o.type <> 'Job Opening' AND m.is_application = 1)
                   )
                 ORDER BY m.match_score DESC";

        return $this->normalizeTrainingApplicationStatuses(
            $this->db->fetchAll($query, [$osy_id, $min_score], "ii")
        );
    }

    /**
     * Get submitted applications for OSY
     */
    public function getApplicationsForOSY(int $osy_id): array
    {
        $query = "SELECT m.*,
                 o.title, o.type, o.location, o.compensation,
                 p.first_name, p.last_name, p.primary_skill
                 FROM {$this->table} m
                 JOIN opportunities o ON m.opportunity_id = o.id
                 JOIN osy_profiles p ON m.osy_id = p.id
                 WHERE m.osy_id = ? AND m.is_application = 1
                 ORDER BY m.match_score DESC";

        return $this->normalizeTrainingApplicationStatuses(
            $this->db->fetchAll($query, [$osy_id], "i")
        );
    }

    private function normalizeTrainingApplicationStatuses(array $matches): array
    {
        foreach ($matches as &$match) {
            if (($match['type'] ?? '') !== 'Job Opening') {
                $match['match_score'] = null;
                $match['score_breakdown'] = null;
                $match['semantic_status'] = 'not_applicable';
                unset($match['match_factors'], $match['semantic_matching']);

                if (($match['status'] ?? '') === 'In Progress') {
                    $match['status'] = 'Pending';
                } elseif (($match['status'] ?? '') === 'Completed') {
                    $match['status'] = 'Training Completed';
                }
            }
        }
        unset($match);

        return $matches;
    }

    /**
     * Get matches for opportunity with optional pagination
     */
    public function getMatchesForOpportunity(
        int $opportunity_id,
        int $min_score = 0,
        ?int $limit = null,
        ?int $offset = null,
        bool $applicationsOnly = false
    ): array
    {
        $query = "SELECT p.*, m.*,
                 m.id AS id, m.id AS match_id, m.status AS status, m.created_at AS applied_at,
                 p.id AS osy_id, p.status AS profile_status,
                 COALESCE(NULLIF(u.email, ''), NULLIF(p.email, '')) AS email,
                 COALESCE(NULLIF(u.phone, ''), NULLIF(p.phone, '')) AS phone,
                 CASE WHEN u.status = 'Active' AND COALESCE(u.is_active, 1) = 1 THEN u.id ELSE NULL END AS active_linked_user_id,
                 o.title, o.type
                 FROM {$this->table} m
                 JOIN osy_profiles p ON m.osy_id = p.id
                 LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'
                 JOIN opportunities o ON m.opportunity_id = o.id
                 WHERE m.opportunity_id = ? AND (m.match_score >= ? OR (m.is_application = 1 AND m.match_score IS NULL))";
        if ($applicationsOnly) {
            $query .= " AND m.is_application = 1";
        }
        $query .= " ORDER BY m.match_score DESC";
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
        return $this->normalizeTrainingApplicationStatuses(
            $this->db->fetchAll($query, $params, $types)
        );
    }

    /**
     * Count total matches for an opportunity (used for pagination)
     */
    public function countMatchesForOpportunity(
        int $opportunity_id,
        int $min_score = 0,
        bool $applicationsOnly = false
    ): int
    {
        $query = "SELECT COUNT(*) as cnt
                  FROM {$this->table} m
                  JOIN opportunities o ON o.id = m.opportunity_id
                  WHERE m.opportunity_id = ? AND (m.match_score >= ? OR (m.is_application = 1 AND m.match_score IS NULL))";
        if ($applicationsOnly) {
            $query .= " AND m.is_application = 1";
        }
        $result = $this->db->fetchOne($query, [$opportunity_id, $min_score], "ii");
        return (int) ($result['cnt'] ?? 0);
    }

    /**
     * Update match status
     */
    public function updateMatchStatus(int $match_id, string $status): array
    {
        try {
            if (!in_array($status, [
                'Pending',
                'Accepted',
                'Rejected',
                'Cancelled',
                'Training Started',
                'Training Completed',
                'Hired',
                'Fired',
            ], true)) {
                throw new Exception('Invalid application status.');
            }

            $match = $this->db->fetchOne(
                "SELECT m.id, m.status, m.is_application, o.provider_id, o.type AS opportunity_type
                 FROM {$this->table} m
                 JOIN opportunities o ON o.id = m.opportunity_id
                 WHERE m.id = ? AND m.is_application = 1 LIMIT 1",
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

            if ($match['opportunity_type'] !== 'Job Opening') {
                if (!in_array($role, ['training_provider', 'lydo'], true)) {
                    throw new Exception('Only training providers can update training application statuses.');
                }
                $allowedTransitions = [
                    'Pending' => ['Accepted', 'Rejected'],
                    'Accepted' => ['Cancelled', 'Training Started'],
                    'Training Started' => ['Training Completed'],
                    'Did Not Pass' => ['Training Completed'],
                ];
                $currentStatus = (string) $match['status'];
                if ($currentStatus === 'In Progress') {
                    $currentStatus = 'Pending';
                } elseif ($currentStatus === 'Completed') {
                    $currentStatus = 'Training Completed';
                }
                if (
                    $currentStatus === $status
                    || !in_array($status, $allowedTransitions[$currentStatus] ?? [], true)
                ) {
                    throw new Exception('That status change is not available for this application.');
                }
            } elseif ($role === 'training_provider') {
                throw new Exception('Training providers can only update training applications.');
            } elseif (
                $status === 'Cancelled'
                || $status === 'Training Started'
                || $status === 'Training Completed'
            ) {
                throw new Exception('Training lifecycle statuses are only valid for training applications.');
            }

            $query = "UPDATE {$this->table} SET status = ?, updated_at = NOW() WHERE id = ? AND is_application = 1";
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
    public function findBestMatches(int $opportunity_id, int $limit = 10): array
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
    public function generateMatches(int $opportunity_id): array
    {
        try {
            $opp = $this->db->fetchOne(
                "SELECT * FROM opportunities WHERE id = ? LIMIT 1",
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
                "SELECT * FROM osy_profiles WHERE verification_status = 'Verified'
                 AND COALESCE(status, 'Active') NOT IN ('Deactivated', 'Inactive')
                 AND COALESCE(eligibility_status, 'Eligible') = 'Eligible'"
            );
            $semanticMatches = $this->getBulkSemanticMatches(
                $osy_list,
                [$opp],
                [(int) $opportunity_id => $requiredSkills]
            );
            $created = 0;
            $updated = 0;

            foreach ($osy_list as $osy) {
                $existing = $this->db->fetchOne(
                    "SELECT id FROM {$this->table} WHERE osy_id = ? AND opportunity_id = ? LIMIT 1",
                    [$osy['id'], $opportunity_id],
                    "ii"
                );
                $pairKey = $this->semanticPairKey((int) $osy['id'], $opportunity_id);
                $breakdown = $this->calculateProfileBreakdown(
                    $osy,
                    $opp,
                    $requiredSkills,
                    false,
                    $semanticMatches[$pairKey] ?? null
                );
                $semanticStatus = $breakdown['semantic_status'] ?? 'fallback';
                $scoreBreakdownJson = json_encode($breakdown['factors'], JSON_UNESCAPED_UNICODE);
                if (!$existing) {
                    $result = $this->createMatch($osy['id'], $opportunity_id, $breakdown['score'], $semanticStatus, $scoreBreakdownJson);
                    if (!$result['success']) {
                        throw new Exception($result['message']);
                    }
                    $created++;
                }
                if ($existing) {
                    try {
                        $this->db->execute(
                            "UPDATE {$this->table} SET match_score = ?, semantic_status = ?, score_breakdown = ?, updated_at = NOW() WHERE id = ?",
                            [$breakdown['score'], $semanticStatus, $scoreBreakdownJson, $existing['id']],
                            'issi'
                        );
                    } catch (Throwable $e) {
                        $this->db->execute(
                            "UPDATE {$this->table} SET match_score = ?, updated_at = NOW() WHERE id = ?",
                            [$breakdown['score'], $existing['id']],
                            'ii'
                        );
                    }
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
    public function updateAllScoresForOSY(int $osy_id): bool
    {
        if ($osy_id < 1) {
            return false;
        }
        try {
            $profile = $this->db->fetchOne(
                'SELECT id FROM osy_profiles WHERE id = ? LIMIT 1',
                [$osy_id],
                'i'
            );
            if (!$profile) {
                return false;
            }
            return $this->updateScoresForProfiles([$osy_id]);
        } catch (Throwable $e) {
            error_log('Error in updateAllScoresForOSY: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Recalculate scores for a group of youth profiles using grouped semantic requests.
     */
    public function updateScoresForProfiles(array $profileIds): bool
    {
        $profileIds = array_values(array_unique(array_filter(
            array_map('intval', $profileIds),
            static fn(int $profileId): bool => $profileId > 0
        )));
        foreach (array_chunk($profileIds, 25) as $profileIdChunk) {
            if (!$this->updateScoresForProfileBatch($profileIdChunk)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Re-score matches that were computed via fallback once AI becomes available
     */
    public function upgradeFallbackMatches(int $limit = 25): int
    {
        try {
            if (!$this->isAiAvailable()) {
                return 0;
            }
            $rows = $this->db->fetchAll(
                "SELECT DISTINCT m.osy_id
                 FROM {$this->table} m
                 JOIN opportunities o ON o.id = m.opportunity_id
                 JOIN osy_profiles p ON p.id = m.osy_id
                 WHERE m.semantic_status = 'fallback'
                   AND o.status = 'Open'
                   AND o.type = 'Job Opening'
                   AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                   AND EXISTS (
                       SELECT 1 FROM users active_provider
                       WHERE active_provider.id = o.provider_id
                           AND active_provider.status = 'Active'
                           AND active_provider.is_active = 1
                   )
                   AND p.verification_status = 'Verified'
                   AND COALESCE(p.eligibility_status, 'Eligible') = 'Eligible'
                 LIMIT ?",
                [$limit],
                'i'
            );
            if (!$rows) {
                return 0;
            }
            $profileIds = array_map('intval', array_column($rows, 'osy_id'));
            $success = $this->updateScoresForProfiles($profileIds);
            return $success ? count($profileIds) : 0;
        } catch (Throwable $e) {
            error_log('upgradeFallbackMatches error: ' . $e->getMessage());
            return 0;
        }
    }

    public function isAiAvailable(): bool
    {
        try {
            require_once __DIR__ . '/GeminiService.php';
            $gemini = new GeminiService($this->db);
            return $gemini->isConfigured();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function updateScoresForProfileBatch(array $profileIds): bool
    {
        try {
            $placeholders = implode(',', array_fill(0, count($profileIds), '?'));
            $profiles = $this->db->fetchAll(
                "SELECT * FROM osy_profiles WHERE id IN ({$placeholders})",
                $profileIds,
                str_repeat('i', count($profileIds))
            );
            if (!$profiles) {
                return true;
            }
            $profiles = array_values(array_filter(
                $profiles,
                static fn(array $profile): bool =>
                    ($profile['verification_status'] ?? '') === 'Verified'
                    && !in_array($profile['status'] ?? 'Active', ['Deactivated', 'Inactive'], true)
                    && ($profile['eligibility_status'] ?? 'Eligible') === 'Eligible'
            ));
            if (!$profiles) {
                return true;
            }

            $opportunities = $this->db->fetchAll(
                "SELECT o.* FROM opportunities o
                 WHERE o.status = 'Open' AND o.type = 'Job Opening'
                   AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                   AND EXISTS (
                       SELECT 1 FROM users active_provider
                       WHERE active_provider.id = o.provider_id
                           AND active_provider.status = 'Active'
                           AND active_provider.is_active = 1
                   )"
            );
            $requiredSkillsByOpportunity = [];
            foreach ($opportunities as $opportunity) {
                $opportunityId = (int) $opportunity['id'];
                $requiredSkillsByOpportunity[$opportunityId] = $this->db->fetchAll(
                    "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
                    [$opportunityId],
                    'i'
                );
            }

            $semanticMatches = $this->getBulkSemanticMatches(
                $profiles,
                $opportunities,
                $requiredSkillsByOpportunity
            );
            foreach ($profiles as $profile) {
                $profileId = (int) $profile['id'];
                foreach ($opportunities as $opportunity) {
                    $opportunityId = (int) $opportunity['id'];
                    $existing = $this->db->fetchOne(
                        "SELECT id FROM {$this->table} WHERE osy_id = ? AND opportunity_id = ? LIMIT 1",
                        [$profileId, $opportunityId],
                        'ii'
                    );
                    $pairKey = $this->semanticPairKey($profileId, $opportunityId);
                    $breakdown = $this->calculateProfileBreakdown(
                        $profile,
                        $opportunity,
                        $requiredSkillsByOpportunity[$opportunityId] ?? [],
                        false,
                        $semanticMatches[$pairKey] ?? null
                    );

                    $semanticStatus = $breakdown['semantic_status'] ?? 'fallback';
                    $scoreBreakdownJson = json_encode($breakdown['factors'], JSON_UNESCAPED_UNICODE);

                    if ($existing) {
                        try {
                            $this->db->execute(
                                "UPDATE {$this->table} SET match_score = ?, semantic_status = ?, score_breakdown = ?, updated_at = NOW() WHERE id = ?",
                                [$breakdown['score'], $semanticStatus, $scoreBreakdownJson, $existing['id']],
                                'issi'
                            );
                        } catch (Throwable $e) {
                            $this->db->execute(
                                "UPDATE {$this->table} SET match_score = ?, updated_at = NOW() WHERE id = ?",
                                [$breakdown['score'], $existing['id']],
                                'ii'
                            );
                        }
                    } else {
                        $result = $this->createMatch($profileId, $opportunityId, $breakdown['score'], $semanticStatus, $scoreBreakdownJson);
                        if (!$result['success']) {
                            throw new Exception($result['message']);
                        }
                    }
                }
            }

            return true;
        } catch (Exception $e) {
            error_log('Error in updateScoresForProfiles: ' . $e->getMessage());
            return false;
        }
    }

    protected function getBulkSemanticMatches(
        array $profiles,
        array $opportunities,
        array $requiredSkillsByOpportunity
    ): array {
        $comparisons = [];
        foreach ($profiles as $profile) {
            $profileId = (int) ($profile['id'] ?? 0);
            foreach ($opportunities as $opportunity) {
                $opportunityId = (int) ($opportunity['id'] ?? 0);
                $profileSkills = $this->splitTerms(
                    (string) ($profile['primary_skill'] ?? '') . ',' . (string) ($profile['skills'] ?? '')
                );
                $interests = $this->splitTerms((string) ($profile['interests'] ?? ''));
                $requiredSkills = array_values(array_filter(array_map(
                    static fn(array $item): string => trim((string) ($item['skill'] ?? '')),
                    $requiredSkillsByOpportunity[$opportunityId] ?? []
                )));
                $profileCourse = trim((string) ($profile['course'] ?? ''));
                $requiredCourse = trim((string) ($opportunity['course'] ?? ''));
                $profileCertifications = $this->splitTerms((string) ($profile['certificates'] ?? ''));
                $requiredCertification = trim((string) ($opportunity['certification'] ?? ''));
                if (
                    !$profileSkills
                    && !$requiredSkills
                    && !$interests
                    && !($profileCourse !== '' && $requiredCourse !== '')
                    && !($profileCertifications && $requiredCertification !== '')
                ) {
                    continue;
                }

                $comparisons[] = [
                    'id' => $this->semanticPairKey($profileId, $opportunityId),
                    'profile_skills' => $profileSkills,
                    'required_skills' => $requiredSkills,
                    'interests' => $interests,
                    'profile_course' => $profileCourse,
                    'required_course' => $requiredCourse,
                    'profile_certifications' => $profileCertifications,
                    'required_certification' => $requiredCertification,
                    'listing_text' => trim(
                        (string) ($opportunity['title'] ?? '') . "\n"
                            . (string) ($opportunity['description'] ?? '') . "\n"
                            . (string) ($opportunity['certification'] ?? '')
                    ),
                ];
            }
        }
        if (!$comparisons) {
            return [];
        }

        try {
            require_once __DIR__ . '/GeminiService.php';
            $gemini = new GeminiService($this->db);
            $matches = $gemini->matchProfileItemsSemanticallyBulk($comparisons);
            if ($matches !== false) {
                return $matches;
            }
            error_log('Semantic batch lookup failed; deterministic matching is being used.');
        } catch (Throwable $e) {
            error_log('Semantic batch lookup failed; deterministic matching is being used: ' . $e->getMessage());
        }

        return [];
    }

    private function semanticPairKey(int $profileId, int $opportunityId): string
    {
        return $profileId . ':' . $opportunityId;
    }

    /**
     * Get statistics on how many profiles are missing AI scores for active jobs
     */
    public function getGlobalSyncStats()
    {
        // Total possible matches (Verified Eligible Profiles * Open Job Opportunities)
        $profilesCount = (int) ($this->db->fetchOne(
            "SELECT COUNT(*) as count FROM osy_profiles
             WHERE verification_status = 'Verified'
               AND COALESCE(status, 'Active') NOT IN ('Deactivated', 'Inactive')
               AND COALESCE(eligibility_status, 'Eligible') = 'Eligible'"
        )['count'] ?? 0);
        $oppsCount = (int) ($this->db->fetchOne(
            "SELECT COUNT(*) as count FROM opportunities o
             WHERE o.status = 'Open' AND o.type = 'Job Opening'
               AND (o.deadline IS NULL OR o.deadline >= CURDATE())
               AND EXISTS (
                   SELECT 1 FROM users active_provider
                   WHERE active_provider.id = o.provider_id
                       AND active_provider.status = 'Active'
                       AND active_provider.is_active = 1
               )"
        )['count'] ?? 0);
        $totalPossible = $profilesCount * $oppsCount;

        // Count only scored pairs that are part of the current eligible profile/job set.
        $existingCount = (int) ($this->db->fetchOne(
            "SELECT COUNT(DISTINCT m.osy_id, m.opportunity_id) as count
             FROM {$this->table} m
             JOIN osy_profiles p ON p.id = m.osy_id
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE p.verification_status = 'Verified'
               AND COALESCE(p.status, 'Active') NOT IN ('Deactivated', 'Inactive')
               AND COALESCE(p.eligibility_status, 'Eligible') = 'Eligible'
               AND o.status = 'Open'
               AND o.type = 'Job Opening'
               AND (o.deadline IS NULL OR o.deadline >= CURDATE())
               AND EXISTS (
                   SELECT 1 FROM users active_provider
                   WHERE active_provider.id = o.provider_id
                       AND active_provider.status = 'Active'
                       AND active_provider.is_active = 1
               )"
        )['count'] ?? 0);

        return [
            'total_possible' => $totalPossible,
            'existing_matches' => $existingCount,
            'missing_matches' => max(0, $totalPossible - $existingCount),
            'profiles_count' => $profilesCount,
            'opportunities_count' => $oppsCount
        ];
    }
}
