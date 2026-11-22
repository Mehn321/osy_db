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
        $profileStats = $this->db->fetchOne("
            SELECT 
                COUNT(*) as total_kk,
                SUM(IF(profile_type = 'OSY', 1, 0)) as total_osy,
                SUM(IF(status = 'Active', 1, 0)) as active_osy,
                SUM(IF(status = 'Employed', 1, 0)) as employed_osy
            FROM osy_profiles
        ");

        $matchStats = $this->db->fetchOne("
            SELECT 
                COUNT(*) as total_matches,
                SUM(IF(status = 'Accepted', 1, 0)) as accepted_matches,
                SUM(IF(status = 'Pending', 1, 0)) as pending_matches
            FROM osy_matches
        ");

        $totalOpportunities = $this->db->fetchOne("SELECT COUNT(*) as total FROM opportunities WHERE status = 'Open'")['total'] ?? 0;
        $totalNotifications = $this->db->fetchOne("SELECT COUNT(*) as total FROM notifications")['total'] ?? 0;

        return [
            'total_kk' => $profileStats['total_kk'] ?? 0,
            'total_osy' => $profileStats['total_osy'] ?? 0,
            'active_osy' => $profileStats['active_osy'] ?? 0,
            'employed_osy' => $profileStats['employed_osy'] ?? 0,
            'total_opportunities' => $totalOpportunities,
            'total_matches' => $matchStats['total_matches'] ?? 0,
            'accepted_matches' => $matchStats['accepted_matches'] ?? 0,
            'pending_matches' => $matchStats['pending_matches'] ?? 0,
            'total_notifications_sent' => $totalNotifications
        ];
    }

    /**
     * Get statistics for SK Chairman (Barangay-scoped)
     */
    public function getSKStats($barangay)
    {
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
        $row = $this->db->fetchOne(
            "SELECT
                COUNT(DISTINCT o.id)                               AS total_posted,
                COUNT(DISTINCT CASE WHEN o.status = 'Open' THEN o.id END) AS open_opportunities,
                COUNT(DISTINCT CASE WHEN o.status = 'Closed' THEN o.id END) AS closed_opportunities,
                COUNT(m.id)                                        AS total_applications,
                SUM(IF(m.status = 'Accepted', 1, 0))              AS accepted_applications,
                SUM(IF(m.status = 'Pending', 1, 0))               AS pending_applications
             FROM opportunities o
             LEFT JOIN osy_matches m ON m.opportunity_id = o.id
             WHERE o.provider_id = ?",
            [$userId],
            'i'
        );

        return [
            'total_posted'          => (int) ($row['total_posted']          ?? 0),
            'open_opportunities'    => (int) ($row['open_opportunities']    ?? 0),
            'closed_opportunities'  => (int) ($row['closed_opportunities']  ?? 0),
            'total_applications'    => (int) ($row['total_applications']    ?? 0),
            'accepted_applications' => (int) ($row['accepted_applications'] ?? 0),
            'pending_applications'  => (int) ($row['pending_applications']  ?? 0),
        ];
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
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_profiles WHERE status = 'Active'");
        return $result['total'] ?? 0;
    }

    /**
     * Get employed OSY count
     */
    public function getEmployedOSY()
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM osy_profiles WHERE status = 'Employed'");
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
        $query = "SELECT status, COUNT(*) as count FROM osy_profiles GROUP BY status";
        return $this->db->fetchAll($query);
    }

    /**
     * Get recent registrations
     */
    public function getRecentRegistrations($limit = 5)
    {
        $query = "SELECT p.id, p.first_name, p.last_name, u.email, p.age, p.primary_skill, p.status, p.created_at
             FROM osy_profiles p LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'
             ORDER BY p.created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$limit], "i");
    }

    /**
     * Get recent registrations by barangay
     */
    public function getRecentRegistrationsByBarangay($barangay, $limit = 5)
    {
        $query = "SELECT p.id, p.first_name, p.last_name, u.email, p.age, p.primary_skill, p.status, p.created_at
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
     * Get recent opportunities by provider
     */
    public function getRecentOpportunitiesByProvider($userId, $limit = 5)
    {
        $query = "SELECT id, title, type, location, deadline, status, created_at 
                 FROM opportunities WHERE provider_id = ? ORDER BY created_at DESC LIMIT ?";
        return $this->db->fetchAll($query, [$userId, $limit], "ii");
    }

    /**
     * Get top matched OSY (employment ready)
     */
    public function getTopMatchedOSY($limit = 5)
    {
        $query = "SELECT p.id, p.first_name, p.last_name, p.primary_skill, COUNT(m.id) as match_count, AVG(m.match_score) as avg_score
                 FROM osy_profiles p
                 LEFT JOIN osy_matches m ON p.id = m.osy_id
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
}
