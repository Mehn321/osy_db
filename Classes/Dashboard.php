<?php

/**
 * Dashboard Class
 * 
 * Provides dashboard statistics and analytics
 */

class Dashboard
{
    private $db;

    public function __construct($database)
    {
        $this->db = $database;
    }

    public function getStats()
    {
        $cache = new Cache(60);
        return $cache->remember('dashboard_overall_stats', function () {
            $row = $this->db->fetchOne("
                SELECT
                    p.total_kk,
                    p.total_osy,
                    p.active_osy,
                    p.employed_osy,
                    o.total_job_opportunities,
                    o.total_training_opportunities,
                    m.total_applied,
                    m.accepted_matches,
                    m.hired_matches,
                    m.rejected_matches,
                    m.fired_matches,
                    n.total_notifications_sent
                FROM (
                    SELECT
                        COUNT(*) AS total_kk,
                        SUM(IF(profile_type = 'OSY', 1, 0)) AS total_osy,
                        SUM(IF(status = 'Active' AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'verified', 1, 0)) AS active_osy,
                        SUM(IF(status = 'Employed' AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'verified', 1, 0)) AS employed_osy
                    FROM osy_profiles
                ) p
                CROSS JOIN (
                    SELECT
                        SUM(IF(o.type = 'Job Opening', 1, 0)) AS total_job_opportunities,
                        SUM(IF(o.type = 'Vocational Training', 1, 0)) AS total_training_opportunities
                    FROM opportunities o
                    INNER JOIN users u ON u.id = o.provider_id
                        AND u.status = 'Active' AND u.is_active = 1
                    WHERE o.status = 'Open'
                        AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                ) o
                CROSS JOIN (
                    SELECT
                        COUNT(*) AS total_applied,
                        SUM(IF(status = 'Accepted', 1, 0)) AS accepted_matches,
                        SUM(IF(status = 'Hired', 1, 0)) AS hired_matches,
                        SUM(IF(status = 'Rejected', 1, 0)) AS rejected_matches,
                        SUM(IF(status = 'Fired', 1, 0)) AS fired_matches
                    FROM osy_matches
                    WHERE is_application = 1
                ) m
                CROSS JOIN (
                    SELECT COUNT(*) AS total_notifications_sent FROM notifications
                ) n
            ");

            return [
                'total_kk' => $row['total_kk'] ?? 0,
                'total_osy' => $row['total_osy'] ?? 0,
                'active_osy' => $row['active_osy'] ?? 0,
                'employed_osy' => $row['employed_osy'] ?? 0,
                'total_job_opportunities' => $row['total_job_opportunities'] ?? 0,
                'total_training_opportunities' => $row['total_training_opportunities'] ?? 0,
                'total_applied' => $row['total_applied'] ?? 0,
                'accepted_matches' => $row['accepted_matches'] ?? 0,
                'hired_matches' => $row['hired_matches'] ?? 0,
                'rejected_matches' => $row['rejected_matches'] ?? 0,
                'fired_matches' => $row['fired_matches'] ?? 0,
                'total_notifications_sent' => $row['total_notifications_sent'] ?? 0
            ];
        }, 60);
    }

    /**
     * Get statistics for SK Chairman (Barangay-scoped)
     */
    public function getSKStats($barangay)
    {
        $cache = new Cache(60);
        $cacheKey = 'dashboard_sk_stats_' . md5((string)$barangay);
        return $cache->remember($cacheKey, function () use ($barangay) {
            $pendingStatuses = "'Drafting', 'Pending'";
            $stats = $this->db->fetchOne("
                SELECT 
                    COUNT(*) as total_kk,
                    SUM(IF(verification_status IN ({$pendingStatuses}), 1, 0)) as pending_verification,
                    SUM(IF(verification_status = 'Action Required', 1, 0)) as action_required,
                    SUM(IF(verification_status = 'Verified', 1, 0)) as verified_youth
                FROM osy_profiles 
                WHERE barangay = ?
            ", [$barangay], 's');

            return [
                'total_kk' => $stats['total_kk'] ?? 0,
                'pending_verification' => ((int) ($stats['pending_verification'] ?? 0)) + $this->getPendingTransfersCount($barangay),
                'action_required' => (int) ($stats['action_required'] ?? 0),
                'verified_youth' => $stats['verified_youth'] ?? 0
            ];
        }, 60);
    }

    /**
     * Get statistics for Provider (Employer/Training Provider).
     * Uses a single aggregated query instead of multiple round-trips.
     */
    public function getPendingTransfersCount(string $barangay): int
    {
        try {
            $transferRes = $this->db->fetchOne(
                "SELECT COUNT(*) as total FROM youth_barangay_transfers WHERE to_barangay = ? AND status = 'Pending'",
                [$barangay],
                's'
            );
            return (int) ($transferRes['total'] ?? 0);
        } catch (Exception $e) {
            return 0;
        }
    }

    public function getProviderStats($userId)
    {
        $cache = new Cache(60);
        $cacheKey = 'dashboard_provider_stats_' . (int)$userId;
        return $cache->remember($cacheKey, function () use ($userId) {
            $row = $this->db->fetchOne(
                "SELECT
                    COUNT(DISTINCT o.id)                               AS total_posted,
                    COUNT(DISTINCT CASE
                        WHEN o.status = 'Open'
                            AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                            AND u.status = 'Active' AND u.is_active = 1
                        THEN o.id END) AS available_opportunities,
                    COUNT(DISTINCT CASE WHEN o.status = 'Closed' THEN o.id END) AS closed_opportunities,
                    COUNT(DISTINCT CASE WHEN m.is_application = 1 THEN m.id END) AS total_applications,
                    SUM(IF(m.is_application = 1 AND m.status = 'Accepted', 1, 0)) AS accepted_applications,
                    SUM(IF(m.is_application = 1 AND m.status = 'Hired', 1, 0)) AS hired_applications,
                    SUM(IF(m.is_application = 1 AND m.status = 'Rejected', 1, 0)) AS rejected_applications,
                    SUM(IF(m.is_application = 1 AND m.status = 'Fired', 1, 0)) AS fired_applications,
                    SUM(IF(m.is_application = 1 AND m.status = 'Pending', 1, 0)) AS pending_applications
                 FROM opportunities o
                 LEFT JOIN osy_matches m ON m.opportunity_id = o.id
                 LEFT JOIN users u ON u.id = o.provider_id
                 WHERE o.provider_id = ?",
                [$userId],
                'i'
            );

            return [
                'total_posted'          => (int) ($row['total_posted']          ?? 0),
                'available_opportunities' => (int) ($row['available_opportunities'] ?? 0),
                'closed_opportunities'  => (int) ($row['closed_opportunities']  ?? 0),
                'total_applications'    => (int) ($row['total_applications']    ?? 0),
                'accepted_applications' => (int) ($row['accepted_applications'] ?? 0),
                'hired_applications'    => (int) ($row['hired_applications']    ?? 0),
                'rejected_applications' => (int) ($row['rejected_applications'] ?? 0),
                'fired_applications'    => (int) ($row['fired_applications']    ?? 0),
                'pending_applications'  => (int) ($row['pending_applications']  ?? 0),
            ];
        }, 60);
    }


    /**
     * Get total KK (all registered youth)
     */
    public function getTotalKK()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_profiles");
        return $result['total'] ?? 0;
    }

    /**
     * Get total OSY count
     */
    public function getTotalOSY()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_profiles WHERE profile_type = 'OSY'");
        return $result['total'] ?? 0;
    }

    /**
     * Get active OSY count
     */
    public function getActiveOSY()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_profiles WHERE status = 'Active' AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'verified'");
        return $result['total'] ?? 0;
    }

    /**
     * Get employed OSY count
     */
    public function getEmployedOSY()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_profiles WHERE status = 'Employed' AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'verified'");
        return $result['total'] ?? 0;
    }

    /**
     * Get total opportunities
     */
    public function getTotalOpportunities()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM opportunities WHERE status = 'Open'");
        return $result['total'] ?? 0;
    }

    /**
     * Get total matches
     */
    public function getTotalMatches()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_matches");
        return $result['total'] ?? 0;
    }

    /**
     * Get accepted matches
     */
    public function getAcceptedMatches()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_matches WHERE status = 'Accepted'");
        return $result['total'] ?? 0;
    }

    /**
     * Get pending matches
     */
    public function getPendingMatches()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_matches WHERE status = 'Pending'");
        return $result['total'] ?? 0;
    }

    /**
     * Get total notifications sent
     */
    public function getTotalNotificationsSent()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM notifications");
        return $result['total'] ?? 0;
    }

    /**
     * Get skill distribution
     */
    public function getSkillDistribution()
    {
        $query = "SELECT primary_skill, COUNT(*) as count FROM osy_profiles 
                 WHERE primary_skill IS NOT NULL 
                 AND primary_skill != '' 
                 AND primary_skill != 'Not Specified'
                 GROUP BY primary_skill 
                 ORDER BY count DESC 
                 LIMIT 10";
        return $this->db->fetchAll($query);
    }

    /**
     * Get status distribution
     */
    public function getStatusDistribution()
    {
        $statusSource = "COALESCE(NULLIF(TRIM(engagement_status), ''), NULLIF(TRIM(work_status), ''))";
        $collegeGraduateStatus = "CASE
                    WHEN LOWER({$statusSource}) IN ('working', 'employed', 'full-time work', 'part-time work', 'self-employed')
                        OR LOWER({$statusSource}) LIKE '%working student%'
                        OR LOWER({$statusSource}) LIKE '%working and studying%' THEN 'Employed'
                    WHEN {$statusSource} IS NULL AND LOWER(TRIM(COALESCE(status, ''))) = 'employed' THEN 'Employed'
                    ELSE 'Unemployed'
                  END";
        $statusExpression = "CASE
                    WHEN LOWER(TRIM(COALESCE(education_level, ''))) = 'college graduate' THEN {$collegeGraduateStatus}
                    WHEN LOWER({$statusSource}) LIKE '%working student%' OR LOWER({$statusSource}) LIKE '%working and studying%' THEN 'Working Student'
                    WHEN LOWER({$statusSource}) IN ('studying', 'student', 'in school') OR LOWER({$statusSource}) LIKE '%studying%' THEN 'Student'
                    WHEN LOWER({$statusSource}) IN ('working', 'employed', 'full-time work', 'part-time work', 'self-employed') THEN 'Employed'
                    WHEN LOWER({$statusSource}) IN ('unemployed', 'seeking employment', 'currently looking for a job', 'not interested looking for a job') OR LOWER({$statusSource}) LIKE '%looking for a job%' THEN 'Unemployed'
                    WHEN LOWER({$statusSource}) = 'in training' THEN 'In Training'
                    WHEN LOWER({$statusSource}) = 'homemaker' THEN 'Homemaker'
                    WHEN {$statusSource} IS NOT NULL THEN {$statusSource}
                    WHEN status = 'Employed' THEN 'Employed'
                    WHEN status = 'In Training' THEN 'In Training'
                    ELSE 'Unspecified'
                  END";
        $query = "SELECT {$statusExpression} AS status, COUNT(*) AS count
                  FROM osy_profiles
                  GROUP BY {$statusExpression}";
        return $this->db->fetchAll($query);
    }

    /**
     * Get recent registrations
     */
    public function getRecentRegistrations($limit = 5)
    {
        $query = "SELECT p.id, p.first_name, p.middle_name, p.last_name, p.suffix,
                         COALESCE(NULLIF(p.email, ''), u.email) AS email,
                         p.age, p.primary_skill, p.status, p.verification_status,
                         CASE
                              WHEN p.status IN ('Deactivated', 'Inactive') THEN 'Deactivated'
                              WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined') THEN 'Rejected'
                              WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required' THEN 'Action Required'
                              WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting')
                                   AND p.status IN ('Active', 'Employed', 'In Training') THEN 'Pending'
                              ELSE p.status
                         END AS display_status,
                         p.created_at
             FROM osy_profiles p LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'
             ORDER BY p.created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$limit], "i");
    }

    /**
     * Get recent registrations by barangay
     */
    public function getRecentRegistrationsByBarangay($barangay, $limit = 5)
    {
        $query = "SELECT p.id, p.first_name, p.middle_name, p.last_name, p.suffix,
                         COALESCE(NULLIF(p.email, ''), u.email) AS email,
                         p.age, p.primary_skill, p.status, p.verification_status,
                         CASE
                              WHEN p.status IN ('Deactivated', 'Inactive') THEN 'Deactivated'
                              WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined') THEN 'Rejected'
                              WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required' THEN 'Action Required'
                              WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting')
                                   AND p.status IN ('Active', 'Employed', 'In Training') THEN 'Pending'
                              ELSE p.status
                         END AS display_status,
                         p.created_at
             FROM osy_profiles p LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'
             WHERE p.barangay = ? ORDER BY p.created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$barangay, $limit], "si");
    }

    /**
     * Get recent opportunities
     */
    public function getRecentOpportunities($limit = 5)
    {
        $query = "SELECT id, title, type, location, deadline, status, created_at 
                 FROM opportunities ORDER BY created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$limit], "i");
    }

    /**
     * Get currently available opportunities for the LYDO dashboard.
     */
    public function getAvailableOpportunities(int $limit = 8): array
    {
        $query = "SELECT o.id, o.title, o.type, o.location, o.deadline,
                         COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS provider_name
                  FROM opportunities o
                  INNER JOIN users u ON u.id = o.provider_id
                      AND u.status = 'Active' AND u.is_active = 1
                  LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
                  WHERE o.status = 'Open'
                    AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                  ORDER BY o.created_at DESC
                  LIMIT ?";
        return $this->db->fetchAll($query, [$limit], 'i');
    }

    /**
     * Get recent opportunities by provider
     */
    public function getRecentOpportunitiesByProvider($userId, $limit = 5)
    {
        $query = "SELECT o.id, o.title, o.type, o.location, o.deadline,
                         CASE WHEN o.status = 'Open' AND o.deadline < CURDATE()
                              THEN 'Expired' ELSE o.status END AS status,
                         o.created_at,
                         COUNT(CASE WHEN m.is_application = 1 THEN m.id END) AS applicant_count
                 FROM opportunities o
                 LEFT JOIN osy_matches m ON m.opportunity_id = o.id
                 WHERE o.provider_id = ?
                 GROUP BY o.id
                 ORDER BY o.created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$userId, $limit], "ii");
    }

    /**
     * Get top matched OSY (employment ready)
     */
    public function getTopMatchedOSY($limit = 5)
    {
        $query = "SELECT p.id, p.first_name, p.last_name, p.primary_skill,
                         COUNT(CASE WHEN o.type = 'Job Opening' THEN m.id END) as match_count,
                         AVG(CASE WHEN o.type = 'Job Opening' THEN m.match_score END) as avg_score
                 FROM osy_profiles p
                 LEFT JOIN osy_matches m ON p.id = m.osy_id
                 LEFT JOIN opportunities o ON o.id = m.opportunity_id
                 GROUP BY p.id
                 ORDER BY match_count DESC, avg_score DESC
                 LIMIT ?";
        return $this->db->fetchAll($query, [$limit], "i");
    }

    /**
     * Get opportunities needing matches
     */
    public function getOpportunitiesNeedingMatches($limit = 5)
    {
        $query = "SELECT o.id, o.title, o.type, o.total_slots, 
                 COUNT(m.id) as matched_count, (o.total_slots - COUNT(m.id)) as slots_needed
                 FROM opportunities o
                 LEFT JOIN osy_matches m ON o.id = m.opportunity_id
                 WHERE o.status = 'Open'
                 GROUP BY o.id
                 HAVING slots_needed > 0
                 ORDER BY slots_needed DESC
                 LIMIT ?";
        return $this->db->fetchAll($query, [$limit], "i");
    }

    /**
     * Clear all cached dashboard statistics
     */
    public static function clearCache(): void
    {
        try {
            if (class_exists('Cache')) {
                (new Cache())->forgetPrefix('dashboard_');
            }
        } catch (Throwable $e) {
            // Non-critical cache clear failure
        }
    }
}
