<?php
/**
 * API: Matching Data
 * Serves match lists and application data for:
 *   - matching.php (LYDO — all matches)
 *   - opportunity-applications.php (Employer/Provider — matches for their opportunities)
 *   - my-profile.php (Youth — their own matches)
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

$cache  = new Cache(30);

require_once __DIR__ . '/../Classes/Matching.php';
$matching    = new Matching($database);
$opportunity = new Opportunity($database);

try {
    // Matches for a specific opportunity (Employer/Provider view)
    if (isset($_GET['opportunity_id'])) {
        $oppId  = (int)$_GET['opportunity_id'];
        $limit  = (int)($_GET['limit'] ?? 50);
        $offset = (int)($_GET['offset'] ?? 0);

        if ($role === 'lydo') {
            $authorized = $database->fetchOne("SELECT id FROM opportunities WHERE id = ? LIMIT 1", [$oppId], 'i');
        } elseif (in_array($role, ['employer', 'training_provider'], true)) {
            $authorized = $database->fetchOne(
                "SELECT id FROM opportunities
                 WHERE id = ? AND provider_id = ? LIMIT 1",
                [$oppId, (int) $userId],
                'ii'
            );
        } else {
            $authorized = null;
        }
        if (!$authorized) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Opportunity not found or access denied.']);
            exit;
        }

        $isPesoEmployer = false;
        if ($role === 'employer') {
            $provider = $database->fetchOne(
                "SELECT official_provider_key, status, is_active
                 FROM users
                 WHERE id = ? AND role = 'employer'
                 LIMIT 1",
                [(int) $userId],
                'i'
            );
            $isPesoEmployer = $provider
                && strtolower(trim((string) ($provider['official_provider_key'] ?? ''))) === 'peso'
                && ($provider['status'] ?? '') === 'Active'
                && (int) ($provider['is_active'] ?? 0) === 1;
        }

        $cacheKey = 'matches_opp_' . $userId . '_' . $oppId . '_' . $limit . '_' . $offset;
        $data = $cache->remember($cacheKey, function () use ($matching, $oppId, $limit, $offset, $role, $isPesoEmployer) {
            $matches = $matching->getMatchesForOpportunity($oppId, 0, $limit, $offset);
            if ($role !== 'lydo') {
                foreach ($matches as &$match) {
                    if ($isPesoEmployer && !empty($match['is_application'])) {
                        $storedDocuments = trim((string) ($match['identity_document_path'] ?? ''));
                        $decodedDocuments = json_decode($storedDocuments, true);
                        $documentPaths = is_array($decodedDocuments)
                            ? array_values(array_filter(
                                $decodedDocuments,
                                static fn($path): bool => is_string($path) && trim($path) !== ''
                            ))
                            : ($storedDocuments !== '' ? [$storedDocuments] : []);
                        $match['supporting_document_count'] = count($documentPaths);
                        $match['certificate_document_available'] = trim((string) ($match['certificate_document_path'] ?? '')) !== '';
                    } elseif ($role === 'lydo') {
                        $storedDocuments = trim((string) ($match['identity_document_path'] ?? ''));
                        $decodedDocuments = json_decode($storedDocuments, true);
                        $documentPaths = is_array($decodedDocuments)
                            ? array_values(array_filter(
                                $decodedDocuments,
                                static fn($path): bool => is_string($path) && trim($path) !== ''
                            ))
                            : ($storedDocuments !== '' ? [$storedDocuments] : []);
                        $match['supporting_document_count'] = count($documentPaths);
                        $match['certificate_document_available'] = trim((string) ($match['certificate_document_path'] ?? '')) !== '';
                    }
                    unset(
                        $match['identity_document_path'],
                        $match['certificate_document_path'],
                        $match['govt_id_image'],
                        $match['govt_id_number']
                    );
                }
                unset($match);
            }

            return [
                'matches' => $matches,
                'total'   => $matching->countMatchesForOpportunity($oppId, 0),
            ];
        }, 30);

        foreach ($data['matches'] as &$match) {
            if (($match['type'] ?? '') !== 'Job Opening') {
                $match['match_score'] = null;
                $match['score_breakdown'] = null;
                $match['semantic_status'] = 'not_applicable';
            }
        }
        unset($match);

        if ($data['matches']) {
            $opportunityDetails = $opportunity->getById($oppId);
            if ($opportunityDetails && $opportunityDetails['type'] === 'Job Opening') {
                $requiredSkills = $database->fetchAll(
                    "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
                    [$oppId],
                    'i'
                );
                foreach ($data['matches'] as &$match) {
                    $storedBreakdown = null;
                    if (!empty($match['score_breakdown'])) {
                        $decoded = json_decode((string) $match['score_breakdown'], true);
                        if (is_array($decoded)) {
                            $storedBreakdown = $decoded;
                        }
                    }

                    if ($storedBreakdown !== null) {
                        if (in_array('Employment Type', array_column($storedBreakdown, 'label'), true)) {
                            $storedBreakdown = $matching->recalculateStoredBreakdown($storedBreakdown);
                            $match['match_score'] = $storedBreakdown['score'];
                            $storedBreakdown = $storedBreakdown['factors'];
                        }
                        $match['match_factors'] = $storedBreakdown;
                        $match['semantic_matching'] = (($match['semantic_status'] ?? '') === 'ai_scored');
                        continue;
                    }

                    $breakdownCacheKey = 'match_display_breakdown_' . hash(
                        'sha256',
                        serialize([$match, $opportunityDetails, $requiredSkills])
                    );
                    $breakdown = $cache->remember(
                        $breakdownCacheKey,
                        // Gemini analysis belongs in the queued scoring workflow, not a list request.
                        fn() => $matching->calculateBreakdown($match, $opportunityDetails, $requiredSkills),
                        60
                    );
                    if (!isset($match['match_score']) || $match['match_score'] === null) {
                        $match['match_score'] = $breakdown['score'];
                    }
                    $match['match_factors'] = $breakdown['factors'];
                    $match['semantic_matching'] = (($match['semantic_status'] ?? '') === 'ai_scored') || !empty($breakdown['semantic_available']);
                }
                unset($match);
            }
        }

        echo json_encode(['success' => true] + $data);
        exit;
    }

    // Matches for a specific OSY profile (Youth view)
    if (isset($_GET['osy_id'])) {
        $osyId    = (int)$_GET['osy_id'];
        $cacheKey = 'matches_osy_' . $osyId;
        $matches  = $cache->remember($cacheKey, fn() => $matching->getMatchesForOSY($osyId), 30);
        echo json_encode(['success' => true, 'matches' => $matches]);
        exit;
    }

    // LYDO global match overview
    if ($role === 'lydo') {
        $filters = [
            'status'         => $_GET['status']         ?? '',
            'opportunity_id' => $_GET['opportunity_id'] ?? '',
            'search'         => $_GET['search']         ?? '',
        ];
        $cacheKey = 'matches_global_' . md5(serialize($filters));

        $data = $cache->remember($cacheKey, function () use ($database, $filters) {
            $where = !empty($filters['opportunity_id'])
                ? " WHERE 1=1"
                : " WHERE (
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
                )";
            $params = [];
            $types  = '';

            if (!empty($filters['status'])) {
                $where   .= ' AND m.status = ?';
                $params[] = $filters['status'];
                $types   .= 's';
            }
            if (!empty($filters['opportunity_id'])) {
                $where   .= ' AND m.opportunity_id = ?';
                $params[] = (int)$filters['opportunity_id'];
                $types   .= 'i';
            }

            $sql = "SELECT m.*, 
                        CONCAT(p.first_name,' ',p.last_name) as youth_name,
                        p.primary_skill, p.barangay,
                        o.title as opportunity_title, o.type as opportunity_type
                    FROM osy_matches m
                    LEFT JOIN osy_profiles p ON p.id = m.osy_id
                    LEFT JOIN opportunities o ON o.id = m.opportunity_id
                    {$where}
                    ORDER BY m.match_score DESC
                    LIMIT 200";

            return !empty($params)
                ? $database->fetchAll($sql, $params, $types)
                : $database->fetchAll($sql);
        }, 30);

        foreach ($data as &$match) {
            if (($match['opportunity_type'] ?? '') !== 'Job Opening') {
                $match['match_score'] = null;
                $match['score_breakdown'] = null;
                $match['semantic_status'] = 'not_applicable';
            }
        }
        unset($match);

        echo json_encode(['success' => true, 'matches' => $data, 'total' => count($data)]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unauthorized role']);

} catch (Exception $e) {
    error_log('Matching data request failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error fetching matching data. Please try again.']);
}
