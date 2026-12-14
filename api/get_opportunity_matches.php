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
    if (($opportunity['type'] ?? '') !== 'Job Opening') {
        echo json_encode(['success' => false, 'message' => 'Employment matching is available only for Job Openings']);
        exit;
    }

    // Get matches and opportunity details
    $matches = $matching->getMatchesForOpportunity($opportunity_id, 0, null, null, true);
    $requiredSkills = $database->fetchAll(
        "SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?",
        [$opportunity_id],
        'i'
    );
    $opportunity['required_skills'] = !empty($requiredSkills) ? array_values(array_column($requiredSkills, 'skill')) : [];

    if (!empty($opportunity['created_by'])) {
        $creator = $database->fetchOne(
            "SELECT COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS provider_name
             FROM users u
             LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
             WHERE u.id = ?",
            [(int) $opportunity['created_by']],
            'i'
        );
        if ($creator && !empty($creator['provider_name'])) {
            $opportunity['provider_name'] = $creator['provider_name'];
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
                if (in_array('Employment Type', array_column($storedBreakdown, 'label'), true)) {
                    $storedBreakdown = $matching->recalculateStoredBreakdown($storedBreakdown);
                    $match['match_score'] = $storedBreakdown['score'];
                    $storedBreakdown = $storedBreakdown['factors'];
                }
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

    if ($role !== 'lydo') {
        $profileFields = [
            'profile_type',
            'first_name',
            'middle_name',
            'last_name',
            'suffix',
            'email',
            'phone',
            'age',
            'gender',
            'civil_status',
            'education_level',
            'course',
            'experience_years',
            'preferred_employment_type',
            'certificates',
            'barangay',
            'municipality',
            'province',
            'region',
            'barangay_id',
            'purok',
            'address',
            'primary_skill',
            'skills',
            'interests',
            'occupation',
            'work_status',
            'engagement_status',
            'eligibility_status',
            'deactivation_reason',
            'date_of_birth',
            'image_path',
            'registration_status',
            'verification_status',
            'verification_remark',
            'consent_accepted',
            'identity_document_path',
            'certificate_document_path',
            'govt_id_type',
            'govt_id_number',
            'govt_id_image',
            'approved_by',
            'approved_at',
            'created_by',
            'youth_age_group',
            'youth_classification',
            'specific_needs',
            'is_sk_voter',
            'is_national_voter',
            'attended_kk_assembly',
            'kk_assembly_attendance_count',
            'kk_assembly_absence_reason',
            'voted_last_sk_election',
        ];
        $visibleProfileFields = [
            'first_name',
            'middle_name',
            'last_name',
            'suffix',
            'age',
            'gender',
            'education_level',
            'course',
            'experience_years',
            'certificates',
            'barangay',
            'municipality',
            'province',
            'primary_skill',
            'skills',
            'interests',
            'occupation',
            'work_status',
            'engagement_status',
            'image_path',
        ];

        foreach ($matches as &$match) {
            $profileData = array_intersect_key($match, array_flip($profileFields));
            if (in_array($role, ['employer', 'lydo'], true) && !empty($match['is_application']) && $opportunity['type'] === 'Job Opening') {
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

            $match = array_diff_key($match, array_flip($profileFields));
            $match = array_merge($match, array_intersect_key($profileData, array_flip($visibleProfileFields)));
            unset($match['profile_status'], $match['active_linked_user_id']);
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
