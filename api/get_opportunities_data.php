<?php
/**
 * API: Opportunities Data
 * Serves opportunity lists for:
 *   - opportunities.php (LYDO — all)
 *   - job-openings.php (Youth — jobs only)
 *   - training-programs.php (Youth — training only)
 *   - job-openings.php (Employer — their own)
 *   - training-programs.php (Training Provider — their own)
 */
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Cache.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role   = $_SESSION['role'] ?? '';
$userId = $_SESSION['user_id'] ?? 0;

session_write_close(); // Release session lock for parallel AJAX requests

$cache  = new Cache(60);
$opportunity = new Opportunity($database);

try {
    $filters = [
        'type'     => $_GET['type']     ?? '',
        'status'   => $_GET['status']   ?? 'Open',
        'search'   => $_GET['search']   ?? '',
        'location' => $_GET['location'] ?? '',
    ];

    // Single opportunity detail
    if (isset($_GET['opportunity_id'])) {
        $id   = (int)$_GET['opportunity_id'];
        $item = $opportunity->getById($id);
        echo json_encode(['success' => true, 'opportunity' => $item]);
        exit;
    }

    $cacheKey = 'opportunities_' . md5($role . $userId . serialize($filters));

    $loadData = function () use ($opportunity, $role, $userId, $filters, $database) {
        if (in_array($role, ['employer', 'training_provider'])) {
            // Provider sees only their own postings
            $postings = $opportunity->getByProvider($userId);
            if ($role === 'training_provider') {
                $postings = array_values(array_filter($postings, fn($o) => $o['type'] !== 'Job Opening'));
            } elseif ($role === 'employer') {
                $postings = array_values(array_filter($postings, fn($o) => $o['type'] === 'Job Opening'));
            }
            if (!empty($filters['type']) && $filters['type'] !== 'All') {
                $searchType = strtolower(trim($filters['type']));
                $postings = array_values(array_filter($postings, fn($o) =>
                    strpos(strtolower($o['type'] ?? ''), $searchType) !== false
                ));
            }
            if (!empty($filters['status']) && $filters['status'] !== 'All') {
                $postings = array_values(array_filter($postings, fn($o) => $o['status'] === $filters['status']));
            }
            if (!empty($filters['search'])) {
                $search = strtolower($filters['search']);
                $postings = array_values(array_filter($postings, fn($o) =>
                    strpos(strtolower($o['title'] ?? ''), $search) !== false ||
                    strpos(strtolower($o['location'] ?? ''), $search) !== false
                ));
            }
            return $postings;
        } elseif ($role === 'youth') {
            // Youth sees public opportunities (filtered by type if set)
            $opportunities = $opportunity->getForYouth($filters);
            
            $profile = $database->fetchOne(
                "SELECT * FROM osy_profiles WHERE created_by = ? LIMIT 1",
                [$userId],
                'i'
            );
            if ($profile) {
                $birthDate = trim((string) ($profile['date_of_birth'] ?? ''));
                if ($birthDate !== '' && $birthDate !== '0000-00-00') {
                    $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($birthDate, 0, 10));
                    $dateErrors = DateTimeImmutable::getLastErrors();
                    if ($date && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))) {
                        $profile['age'] = $date->diff(new DateTimeImmutable('today'))->y;
                    }
                }

                // Fetch matches
                $youthMatches = [];
                $matches = $database->fetchAll(
                    "SELECT m.opportunity_id, m.status, m.match_score, o.type AS opportunity_type
                     FROM osy_matches m
                     JOIN opportunities o ON o.id = m.opportunity_id
                     WHERE m.osy_id = ?",
                    [$profile['id']],
                    'i'
                );
                foreach ($matches as $m) {
                    if ($m['opportunity_type'] !== 'Job Opening') {
                        if ($m['status'] === 'In Progress') {
                            $m['status'] = 'Pending';
                        } elseif ($m['status'] === 'Completed') {
                            $m['status'] = 'Training Completed';
                        }
                    }
                    $youthMatches[(int)$m['opportunity_id']] = $m;
                }
                
                require_once __DIR__ . '/../Classes/Matching.php';
                $matching = new Matching($database);
                $jobIds = array_values(array_map(
                    static fn(array $opp): int => (int) $opp['id'],
                    array_filter($opportunities, static fn(array $opp): bool => $opp['type'] === 'Job Opening')
                ));
                $requiredSkillsByOpportunity = [];
                if ($jobIds) {
                    $placeholders = implode(',', array_fill(0, count($jobIds), '?'));
                    $requiredSkills = $database->fetchAll(
                        "SELECT opportunity_id, skill FROM opportunity_required_skills
                         WHERE opportunity_id IN ({$placeholders})",
                        $jobIds,
                        str_repeat('i', count($jobIds))
                    );
                    foreach ($requiredSkills as $requiredSkill) {
                        $requiredSkillsByOpportunity[(int) $requiredSkill['opportunity_id']][] = $requiredSkill;
                    }
                }

                // Process Match Scores & Application Statuses
                foreach ($opportunities as &$opp) {
                    $oppId = (int)$opp['id'];
                    $isJob = ($opp['type'] === 'Job Opening');
                    if (isset($youthMatches[$oppId])) {
                        $opp['application_status'] = $youthMatches[$oppId]['status'];
                    } else {
                        $opp['application_status'] = null;
                    }
                    if ($isJob) {
                        $breakdown = $matching->calculateProfileBreakdown(
                            $profile,
                            $opp,
                            $requiredSkillsByOpportunity[$oppId] ?? [],
                            false
                        );
                        $opp['match_score'] = $breakdown['score'];
                        $opp['match_factors'] = $breakdown['factors'];
                        $opp['semantic_matching'] = $breakdown['semantic_available'];
                    } else {
                        $opp['match_score'] = null;
                    }
                }
                unset($opp);

                // Filter by Age
                $opportunities = array_filter($opportunities, function ($opp) use ($profile) {
                    if (!empty($opp['age_min']) || !empty($opp['age_max'])) {
                        $age = intval($profile['age'] ?? 0);
                        $min = intval($opp['age_min'] ?? 0);
                        $max = intval($opp['age_max'] ?? 0);
                        if ($age > 0) {
                            if ($min > 0 && $age < $min) return false;
                            if ($max > 0 && $age > $max) return false;
                        }
                    }
                    return true;
                });
                
                // Sort by match score (highest first)
                usort($opportunities, function($a, $b) {
                    $scoreA = isset($a['match_score']) ? $a['match_score'] : -1;
                    $scoreB = isset($b['match_score']) ? $b['match_score'] : -1;
                    if ($scoreA !== $scoreB) {
                        return $scoreB <=> $scoreA;
                    }
                    return $b['id'] <=> $a['id'];
                });
                
                return array_values($opportunities);
            }
            return $opportunities;
        } else {
            // LYDO sees everything
            return $opportunity->getAll($filters);
        }
    };
    // Youth results include personal application states, so they must reflect
    // cancellations and reapplications immediately rather than using stale cache entries.
    $data = in_array($role, ['youth', 'training_provider', 'employer'], true)
        ? $loadData()
        : $cache->remember($cacheKey, $loadData, 60);

    echo json_encode(['success' => true, 'opportunities' => $data, 'total' => count($data)]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error fetching opportunities']);
}
