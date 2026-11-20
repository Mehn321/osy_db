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

    $enrichOpportunities = function (array $opps) use ($database): array {
        if (empty($opps)) {
            return [];
        }
        $opportunityIds = array_values(array_map(
            static fn(array $opp): int => (int) $opp['id'],
            $opps
        ));
        $requiredSkillsByOpportunity = [];
        $applicationCountsByOpportunity = [];
        if ($opportunityIds) {
            $placeholders = implode(',', array_fill(0, count($opportunityIds), '?'));
            $requiredSkills = $database->fetchAll(
                "SELECT opportunity_id, skill, importance_level
                 FROM opportunity_required_skills
                 WHERE opportunity_id IN ({$placeholders})
                 ORDER BY importance_level, created_at",
                $opportunityIds,
                str_repeat('i', count($opportunityIds))
            );
            foreach ($requiredSkills as $requiredSkill) {
                $requiredSkillsByOpportunity[(int) $requiredSkill['opportunity_id']][] = [
                    'skill' => $requiredSkill['skill'],
                    'importance_level' => $requiredSkill['importance_level']
                ];
            }

            $applicationCounts = $database->fetchAll(
                "SELECT opportunity_id, COUNT(*) AS accepted_count
                 FROM osy_matches
                 WHERE opportunity_id IN ({$placeholders})
                   AND is_application = 1
                   AND status IN ('Accepted', 'Hired', 'Training Started', 'Training Completed', 'In Progress', 'Completed')
                 GROUP BY opportunity_id",
                $opportunityIds,
                str_repeat('i', count($opportunityIds))
            );
            foreach ($applicationCounts as $applicationCount) {
                $applicationCountsByOpportunity[(int) $applicationCount['opportunity_id']] =
                    (int) $applicationCount['accepted_count'];
            }
        }

        foreach ($opps as &$opp) {
            $oppId = (int) $opp['id'];
            $opp['required_skills'] = $requiredSkillsByOpportunity[$oppId] ?? [];
            $opp['accepted_count'] = $applicationCountsByOpportunity[$oppId] ?? 0;
            $opp['slots_remaining'] = max(
                0,
                (int) ($opp['total_slots'] ?? 0) - (int) $opp['accepted_count']
            );
        }
        unset($opp);

        return $opps;
    };

    $loadData = function () use ($opportunity, $role, $userId, $filters, $database, $enrichOpportunities) {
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
            return $enrichOpportunities($postings);
        } elseif ($role === 'youth') {
            // Youth sees public opportunities (filtered by type if set)
            $opportunities = $enrichOpportunities($opportunity->getForYouth($filters));
            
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
                    "SELECT m.opportunity_id, m.status, m.match_score, m.is_application, o.type AS opportunity_type
                     FROM osy_matches m
                     JOIN opportunities o ON o.id = m.opportunity_id
                     WHERE m.osy_id = ? AND m.is_application = 1",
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
                
                // Show saved application scores only; do not score jobs while browsing.
                foreach ($opportunities as &$opp) {
                    $oppId = (int)$opp['id'];
                    if (isset($youthMatches[$oppId])) {
                        $opp['application_status'] = $youthMatches[$oppId]['status'];
                        $opp['match_score'] = $youthMatches[$oppId]['match_score'];
                    } else {
                        $opp['application_status'] = null;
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
                
                return array_values($opportunities);
            }
            return $opportunities;
        } else {
            // LYDO sees everything
            return $enrichOpportunities($opportunity->getAll($filters));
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
