<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Matching.php';
require_once __DIR__ . '/../Classes/Cache.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['lydo', 'employer', 'training_provider'], true)) {
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}
if ($role !== 'lydo') {
    try {
        (new User($database))->assertOfficialProvider((int) $_SESSION['user_id'], $role);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}
// Release session lock — this is a read-only endpoint; unlocking early
// allows concurrent requests from the same user without blocking.
session_write_close();

$opportunity_id = isset($_GET['opportunity_id']) ? intval($_GET['opportunity_id']) : 0;

if (!$opportunity_id) {
    echo json_encode(['success' => false, 'message' => 'Opportunity ID is required']);
    exit;
}

try {
    $matching = new Matching($database);
    $opportunityObj = new Opportunity($database);
    $cache = new Cache(60);

    $opportunity = $opportunityObj->getById($opportunity_id);
    if (!$opportunity || ($role !== 'lydo' && (int)$opportunity['provider_id'] !== (int)$_SESSION['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'Opportunity not found or not owned by this provider']);
        exit;
    }

    // Get matches and opportunity details
    $matches = $matching->getMatchesForOpportunity($opportunity_id, 0);
    $requiredSkills = $database->fetchAll(
        "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
        [$opportunity_id],
        'i'
    );
    $opportunity['required_skills'] = !empty($requiredSkills) ? array_values(array_column($requiredSkills, 'skill')) : [];

    if (!empty($opportunity['created_by'])) {
        $creator = $database->fetchOne("SELECT fullname FROM users WHERE id = ?", [(int) $opportunity['created_by']], 'i');
        if ($creator && !empty($creator['fullname'])) {
            $opportunity['provider_name'] = $creator['fullname'];
        }
    }

    if ($opportunity['type'] === 'Job Opening') {
        foreach ($matches as &$match) {
            $storedBreakdown = null;
            if (!empty($match['score_breakdown'])) {
                $decoded = json_decode((string) $match['score_breakdown'], true);
                if (is_array($decoded)) {
                    $storedBreakdown = $decoded;
                }
            }

            if ($storedBreakdown !== null) {
                $match['match_factors'] = $storedBreakdown;
                $match['semantic_matching'] = (($match['semantic_status'] ?? '') === 'ai_scored');
            } else {
                $breakdownCacheKey = 'match_breakdown_' . hash(
                    'sha256',
                    serialize([$match, $opportunity, $requiredSkills])
                );
                $breakdown = $cache->remember(
                    $breakdownCacheKey,
                    // Listing a page of applicants must not make one Gemini API call
                    // per youth. Use the smart breakdown; semantic matching is handled
                    // by the score-generation workflow, not this list endpoint.
                    fn() => $matching->calculateBreakdown($match, $opportunity, $requiredSkills),
                    60
                );
                if (!isset($match['match_score']) || $match['match_score'] === null) {
                    $match['match_score'] = $breakdown['score'];
                }
                $match['match_factors'] = $breakdown['factors'];
                $match['semantic_matching'] = (($match['semantic_status'] ?? '') === 'ai_scored') || !empty($breakdown['semantic_available']);
            }
        }
        unset($match);
    }

    echo json_encode([
        'success' => true,
        'data' => $matches,
        'opportunity' => $opportunity
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
