<?php

/**
 * Report Class
 * 
 * Handles report generation
 */

class Report
{
    private Database $db;
    private ?bool $hasApplicationMarkerColumn = null;

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    private static ?array $columnNames = null;

    /**
     * Fetch youth profiles for the official Panaon KK profiling spreadsheet.
     */
    public function getYouthProfilingProfiles(array $filters = []): array
    {
        if (self::$columnNames === null) {
            $columnRows = $this->db->fetchAll("SHOW COLUMNS FROM osy_profiles");
            self::$columnNames = array_column($columnRows, 'Field');
        }
        $columnNames = self::$columnNames;
        $addressSelect = in_array('address', $columnNames, true) ? 'address' : "'' AS address";
        $purokSelect = in_array('purok', $columnNames, true) ? 'purok' : "'' AS purok";
        $suffixSelect = in_array('suffix', $columnNames, true) ? 'suffix' : "'' AS suffix";
        $occupationSelect = in_array('occupation', $columnNames, true) ? 'occupation' : "engagement_status AS occupation";
        $provinceSelect = in_array('province', $columnNames, true) ? 'province' : "'Misamis Occidental' AS province";
        $municipalitySelect = in_array('municipality', $columnNames, true) ? 'municipality' : "'Panaon' AS municipality";

        $query = "SELECT last_name, first_name, middle_name, {$suffixSelect}, gender, civil_status,
                         date_of_birth, age, {$addressSelect}, {$purokSelect}, barangay,
                         {$provinceSelect}, {$municipalitySelect}, education_level,
                         engagement_status, {$occupationSelect}, primary_skill, profile_type
                  FROM osy_profiles
                  WHERE 1=1";
        $params = [];
        $types = '';

        if (!empty($filters['start_date'])) {
            $query .= " AND created_at >= ?";
            $params[] = $filters['start_date'] . ' 00:00:00';
            $types .= 's';
        }
        if (!empty($filters['end_date'])) {
            $query .= " AND created_at <= ?";
            $params[] = $filters['end_date'] . ' 23:59:59';
            $types .= 's';
        }
        if (!empty($filters['barangay']) && !in_array($filters['barangay'], ['All Barangays', 'All'], true)) {
            $query .= " AND barangay = ?";
            $params[] = $filters['barangay'];
            $types .= 's';
        }
        if (!empty($filters['gender']) && !in_array($filters['gender'], ['All Genders', 'All'], true)) {
            $query .= " AND gender = ?";
            $params[] = $filters['gender'];
            $types .= 's';
        }
        if (!empty($filters['profile_type']) && !in_array($filters['profile_type'], ['All Types', 'All'], true)) {
            $query .= " AND profile_type = ?";
            $params[] = $filters['profile_type'];
            $types .= 's';
        }
        if (!empty($filters['education']) && !in_array($filters['education'], ['Any Level', 'All'], true)) {
            $query .= " AND education_level = ?";
            $params[] = $filters['education'];
            $types .= 's';
        }
        if (!empty($filters['status']) && !in_array($filters['status'], ['All Status', 'All'], true)) {
            $normalizedFilterStatus = strtolower(trim((string) $filters['status']));
            if ($normalizedFilterStatus === 'pending') {
                $query .= " AND (LOWER(TRIM(COALESCE(verification_status, ''))) = 'pending' OR LOWER(TRIM(COALESCE(verification_status, ''))) = 'drafting') AND status IN ('Active', 'Employed', 'In Training')";
            } elseif ($normalizedFilterStatus === 'active') {
                $query .= " AND status = ? AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'verified'";
                $params[] = $filters['status'];
                $types .= 's';
            } elseif ($normalizedFilterStatus === 'rejected') {
                $query .= " AND LOWER(TRIM(COALESCE(verification_status, ''))) IN ('rejected', 'declined')";
            } elseif ($normalizedFilterStatus === 'action required') {
                $query .= " AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'action required'";
            } elseif ($normalizedFilterStatus === 'deactivated') {
                $query .= " AND status IN ('Deactivated', 'Inactive')";
            } else {
                $query .= " AND status = ?";
                $params[] = $filters['status'];
                $types .= 's';
            }
        }
        if (!empty($filters['verification_status']) && !in_array($filters['verification_status'], ['All Verification', 'All'], true)) {
            $query .= " AND verification_status = ?";
            $params[] = $filters['verification_status'];
            $types .= 's';
        }
        if (!empty($filters['youth_classification']) && !in_array($filters['youth_classification'], ['All Classifications', 'All'], true)) {
            $query .= " AND youth_classification = ?";
            $params[] = $filters['youth_classification'];
            $types .= 's';
        }
        if (!empty($filters['work_status']) && !in_array($filters['work_status'], ['All Work Status', 'All'], true)) {
            $query .= " AND work_status = ?";
            $params[] = $filters['work_status'];
            $types .= 's';
        }
        if (!empty($filters['youth_age_group']) && !in_array($filters['youth_age_group'], ['All Age Groups', 'All'], true)) {
            $query .= " AND youth_age_group = ?";
            $params[] = $filters['youth_age_group'];
            $types .= 's';
        }

        $query .= " ORDER BY barangay ASC, last_name ASC, first_name ASC";

        return $this->db->fetchAll($query, $params, $types);
    }

    /**
     * Export filtered youth profiles using the official Panaon Excel template.
     */
    public function exportPanaonYouthProfiling(array $filters = []): array
    {
        require_once __DIR__ . '/PanaonYouthProfilingExport.php';
        $profiles = $this->getYouthProfilingProfiles($filters);
        $exporter = new PanaonYouthProfilingExport();
        $result = $exporter->export($profiles);
        $result['count'] = count($profiles);
        return $result;
    }

    /**
     * Generate OSY profile report
     */
    public function generateOSYReport(array $filters = []): array
    {
        $query = "SELECT p.*,
                 COALESCE(NULLIF(p.email, ''), u.email) AS email,
                 COALESCE(NULLIF(p.phone, ''), u.phone) AS phone,
                 CASE
                      WHEN p.status IN ('Deactivated', 'Inactive') THEN 'Deactivated'
                      WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined') THEN 'Rejected'
                      WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required' THEN 'Action Required'
                      WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting')
                           AND p.status IN ('Active', 'Employed', 'In Training') THEN 'Pending'
                      ELSE p.status
                 END AS display_status,
                 COALESCE(ms.match_count, 0) AS match_count,
                 ms.avg_match_score
                 FROM osy_profiles p
                 LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'
                 LEFT JOIN (
                     SELECT m.osy_id,
                            COUNT(DISTINCT m.id) AS match_count,
                            AVG(CASE WHEN o.type = 'Job Opening' THEN m.match_score END) AS avg_match_score
                     FROM osy_matches m
                     LEFT JOIN opportunities o ON o.id = m.opportunity_id
                     GROUP BY m.osy_id
                 ) ms ON ms.osy_id = p.id
                 " . $this->buildProfileFilterSql($filters, 'p');

        $query .= " ORDER BY p.created_at DESC";

        $rows = $this->db->fetchAll($query);
        foreach ($rows as &$row) {
            unset($row['govt_id_image'], $row['identity_document_path'], $row['certificate_document_path'], $row['image_path']);
        }
        unset($row);
        return $rows;
    }

    /**
     * Generate opportunity report
     */
    public function generateOpportunityReport(array $filters = []): array
    {
        $matchedProfileConditions = [];
        $profileColumns = [
            'barangay' => 'p.barangay',
            'gender' => 'p.gender',
            'profile_type' => 'p.profile_type',
            'education' => 'p.education_level',
            'status' => 'p.status',
            'verification_status' => 'p.verification_status',
        ];
        $ignoredValues = [
            'barangay' => ['', 'All', 'All Barangays'],
            'gender' => ['', 'All', 'All Genders'],
            'profile_type' => ['', 'All', 'All Types'],
            'education' => ['', 'Any Level', 'All'],
            'status' => ['', 'All Status', 'All'],
            'verification_status' => ['', 'All Verification', 'All'],
        ];
        foreach ($profileColumns as $filter => $column) {
            $value = $filters[$filter] ?? '';
            if (!in_array($value, $ignoredValues[$filter], true)) {
                if ($filter === 'status') {
                    $normalizedStatus = strtolower(trim((string) $value));
                    if ($normalizedStatus === 'pending') {
                        $matchedProfileConditions[] = "LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting')"
                            . " AND p.status IN ('Active', 'Employed', 'In Training')";
                    } elseif ($normalizedStatus === 'active') {
                        $matchedProfileConditions[] = "p.status = 'Active'"
                            . " AND LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'verified'";
                    } elseif ($normalizedStatus === 'rejected') {
                        $matchedProfileConditions[] = "LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined')";
                    } elseif ($normalizedStatus === 'action required') {
                        $matchedProfileConditions[] = "LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required'";
                    } elseif ($normalizedStatus === 'deactivated') {
                        $matchedProfileConditions[] = "p.status IN ('Deactivated', 'Inactive')";
                    } else {
                        $matchedProfileConditions[] = $column . " = '" . $this->db->escape($value) . "'";
                    }
                } else {
                    $matchedProfileConditions[] = $column . " = '" . $this->db->escape($value) . "'";
                }
            }
        }
        $matchedProfileFilter = $matchedProfileConditions
            ? implode(' AND ', $matchedProfileConditions)
            : '1=1';

        $query = "SELECT o.*,
                 COALESCE(ms.matched_count, 0) AS matched_count,
                 (o.total_slots - COALESCE(ms.matched_count, 0)) AS slots_available
                 FROM opportunities o
                 LEFT JOIN (
                     SELECT m.opportunity_id,
                            COUNT(DISTINCT CASE WHEN {$matchedProfileFilter} THEN m.id END) AS matched_count
                     FROM osy_matches m
                     LEFT JOIN osy_profiles p ON p.id = m.osy_id
                     GROUP BY m.opportunity_id
                 ) ms ON ms.opportunity_id = o.id
                 WHERE 1=1";

        if (!empty($filters['start_date'])) {
            $query .= " AND o.created_at >= '" . $this->db->escape($filters['start_date']) . " 00:00:00'";
        }
        if (!empty($filters['end_date'])) {
            $query .= " AND o.created_at <= '" . $this->db->escape($filters['end_date']) . " 23:59:59'";
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['Open', 'Closed'], true)) {
            $query .= " AND o.status = '" . $this->db->escape($filters['status']) . "'";
        }

        $query .= " ORDER BY o.created_at DESC";

        return $this->db->fetchAll($query);
    }

    /**
     * Generate matching statistics report
     */
    public function generateMatchingStats(array $filters = []): array
    {
        $profileWhere = $this->buildProfileFilterSql($filters, 'p');
        $applicationFilter = $this->getApplicationFilterSql();
        $opportunityDateWhere = '';
        if (!empty($filters['start_date'])) {
            $opportunityDateWhere .= " AND o.created_at >= '" . $this->db->escape($filters['start_date']) . " 00:00:00'";
        }
        if (!empty($filters['end_date'])) {
            $opportunityDateWhere .= " AND o.created_at <= '" . $this->db->escape($filters['end_date']) . " 23:59:59'";
        }
        $matchDateWhere = '';
        if (!empty($filters['start_date'])) {
            $matchDateWhere .= " AND m.created_at >= '" . $this->db->escape($filters['start_date']) . " 00:00:00'";
        }
        if (!empty($filters['end_date'])) {
            $matchDateWhere .= " AND m.created_at <= '" . $this->db->escape($filters['end_date']) . " 23:59:59'";
        }

        return [
            'total_youth' => $this->getQueryResult(
                "SELECT COUNT(*) AS count FROM osy_profiles p " . $profileWhere
            ),
            'total_job_opportunities' => $this->getQueryResult(
                "SELECT COUNT(*) AS count
                 FROM opportunities o
                 INNER JOIN users u ON u.id = o.provider_id
                    AND u.status = 'Active' AND u.is_active = 1
                 WHERE o.type = 'Job Opening'
                    AND o.status = 'Open'
                    AND (o.deadline IS NULL OR o.deadline >= CURDATE())" . $opportunityDateWhere
            ),
            'total_training_opportunities' => $this->getQueryResult(
                "SELECT COUNT(*) AS count
                 FROM opportunities o
                 INNER JOIN users u ON u.id = o.provider_id
                    AND u.status = 'Active' AND u.is_active = 1
                 WHERE o.type = 'Vocational Training'
                    AND o.status = 'Open'
                    AND (o.deadline IS NULL OR o.deadline >= CURDATE())" . $opportunityDateWhere
            ),
            'total_applied' => $this->getQueryResult(
                "SELECT COUNT(*) AS count FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id " . $profileWhere . $matchDateWhere . " AND {$applicationFilter}"
            ),
            'accepted_matches' => $this->getQueryResult(
                "SELECT COUNT(*) AS count FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id " . $profileWhere . $matchDateWhere . " AND {$applicationFilter} AND m.status = 'Accepted'"
            ),
            'rejected_matches' => $this->getQueryResult(
                "SELECT COUNT(*) AS count FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id " . $profileWhere . $matchDateWhere . " AND {$applicationFilter} AND m.status = 'Rejected'"
            ),
            'hired_matches' => $this->getQueryResult(
                "SELECT COUNT(*) AS count FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id " . $profileWhere . $matchDateWhere . " AND {$applicationFilter} AND m.status = 'Hired'"
            ),
            'fired_matches' => $this->getQueryResult(
                "SELECT COUNT(*) AS count FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id " . $profileWhere . $matchDateWhere . " AND {$applicationFilter} AND m.status = 'Fired'"
            ),
            'average_match_score' => $this->getQueryResult(
                "SELECT AVG(m.match_score) as avg
                 FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id
                 JOIN opportunities o ON o.id = m.opportunity_id
                 " . $profileWhere . " AND o.type = 'Job Opening'" . $matchDateWhere
            ),
            'highest_match_score' => $this->getQueryResult(
                "SELECT MAX(m.match_score) as max
                 FROM osy_matches m
                 JOIN osy_profiles p ON p.id = m.osy_id
                 JOIN opportunities o ON o.id = m.opportunity_id
                 " . $profileWhere . " AND o.type = 'Job Opening'" . $matchDateWhere
            ),
            'employment_success_rate' => $this->calculateSuccessRate($filters)
        ];
    }

    private function getApplicationFilterSql(): string
    {
        if ($this->hasApplicationMarkerColumn === null) {
            $matchColumns = array_column(
                $this->db->fetchAll("SHOW COLUMNS FROM `osy_matches`"),
                'Field'
            );
            $this->hasApplicationMarkerColumn = in_array('is_application', $matchColumns, true);
        }

        return $this->hasApplicationMarkerColumn
            ? 'm.is_application = 1'
            : "m.status IN ('Accepted', 'Rejected', 'In Progress', 'Completed')";
    }

    public function generateMatchingReport(array $filters = []): array
    {
        $profileWhere = $this->buildProfileFilterSql($filters, 'p');
        $matchDateWhere = '';
        if (!empty($filters['start_date'])) {
            $matchDateWhere .= " AND m.created_at >= '" . $this->db->escape($filters['start_date']) . " 00:00:00'";
        }
        if (!empty($filters['end_date'])) {
            $matchDateWhere .= " AND m.created_at <= '" . $this->db->escape($filters['end_date']) . " 23:59:59'";
        }

        return $this->db->fetchAll(
            "SELECT m.id, p.first_name, p.last_name, p.primary_skill,
                    o.title AS opportunity, m.match_score, m.status, m.created_at
             FROM osy_matches m
             JOIN osy_profiles p ON m.osy_id = p.id
             JOIN opportunities o ON m.opportunity_id = o.id
             {$profileWhere} AND o.type = 'Job Opening'{$matchDateWhere}
             ORDER BY m.match_score DESC"
        );
    }

    public function generateMonthlyRegistrationsReport(array $filters = []): array
    {
        $profileWhere = $this->buildProfileFilterSql($filters);

        return $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS registrations
             FROM osy_profiles
             {$profileWhere}
             GROUP BY DATE_FORMAT(created_at, '%Y-%m')
             ORDER BY month DESC
             LIMIT 12"
        );
    }

    /**
     * Calculate employment success rate
     */
    private function calculateSuccessRate(array $filters = []): float
    {
        $where = $this->buildProfileFilterSql($filters, 'p');

        $employed = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM osy_profiles p" . $where . " AND p.status = 'Employed'"
        );
        $total = $this->db->fetchOne(
            "SELECT COUNT(*) as count FROM osy_profiles p" . $where
        );

        $employedCount = (int) ($employed['count'] ?? 0);
        $totalCount = (int) ($total['count'] ?? 0);
        $total_count = $totalCount > 0 ? $totalCount : 1;
        return round(($employedCount / $total_count) * 100, 2);
    }

    private function buildProfileFilterSql(array $filters, string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        $where = ' WHERE 1=1';
        $conditions = [
            'barangay' => 'barangay',
            'gender' => 'gender',
            'profile_type' => 'profile_type',
            'education' => 'education_level',
            'status' => 'status',
            'verification_status' => 'verification_status',
            'youth_classification' => 'youth_classification',
            'work_status' => 'work_status',
            'youth_age_group' => 'youth_age_group',
        ];

        if (!empty($filters['start_date'])) {
            $where .= " AND {$prefix}created_at >= '" . $this->db->escape($filters['start_date']) . " 00:00:00'";
        }
        if (!empty($filters['end_date'])) {
            $where .= " AND {$prefix}created_at <= '" . $this->db->escape($filters['end_date']) . " 23:59:59'";
        }

        foreach ($conditions as $filter => $column) {
            $value = $filters[$filter] ?? '';
            $ignored = [
                'barangay' => ['', 'All', 'All Barangays'],
                'gender' => ['', 'All', 'All Genders'],
                'profile_type' => ['', 'All', 'All Types'],
                'education' => ['', 'All', 'Any Level'],
                'status' => ['', 'All', 'All Status'],
                'verification_status' => ['', 'All', 'All Verification'],
                'youth_classification' => ['', 'All', 'All Classifications'],
                'work_status' => ['', 'All', 'All Work Status'],
                'youth_age_group' => ['', 'All', 'All Age Groups'],
            ][$filter];
            if (!in_array($value, $ignored, true)) {
                if ($filter === 'status') {
                    $normalizedStatus = strtolower(trim((string) $value));
                    if ($normalizedStatus === 'pending') {
                        $where .= " AND LOWER(TRIM(COALESCE({$prefix}verification_status, ''))) IN ('pending', 'drafting')"
                            . " AND {$prefix}status IN ('Active', 'Employed', 'In Training')";
                    } elseif ($normalizedStatus === 'active') {
                        $where .= " AND {$prefix}status = 'Active'"
                            . " AND LOWER(TRIM(COALESCE({$prefix}verification_status, ''))) = 'verified'";
                    } elseif ($normalizedStatus === 'rejected') {
                        $where .= " AND LOWER(TRIM(COALESCE({$prefix}verification_status, ''))) IN ('rejected', 'declined')";
                    } elseif ($normalizedStatus === 'action required') {
                        $where .= " AND LOWER(TRIM(COALESCE({$prefix}verification_status, ''))) = 'action required'";
                    } elseif ($normalizedStatus === 'deactivated') {
                        $where .= " AND {$prefix}status IN ('Deactivated', 'Inactive')";
                    } else {
                        $where .= " AND {$prefix}{$column} = '" . $this->db->escape($value) . "'";
                    }
                } else {
                    $where .= " AND {$prefix}{$column} = '" . $this->db->escape($value) . "'";
                }
            }
        }

        return $where;
    }

    /**
     * Helper method to get query result
     */
    private function getQueryResult(string $query): mixed
    {
        $result = $this->db->fetchOne($query);
        return $result ? (array_values($result)[0] ?? 0) : 0;
    }

    /**
     * Generate monthly activity report
     */
    public function generateMonthlyActivityReport()
    {
        $query = "SELECT 
                 DATE_TRUNC(created_at, MONTH) as month,
                 COUNT(DISTINCT CASE WHEN TABLE_NAME = 'osy_profiles' THEN id END) as new_profiles,
                 COUNT(DISTINCT CASE WHEN TABLE_NAME = 'opportunities' THEN id END) as new_opportunities,
                 COUNT(DISTINCT CASE WHEN TABLE_NAME = 'osy_matches' THEN id END) as new_matches
                 FROM activity_log
                 GROUP BY month
                 ORDER BY month DESC
                 LIMIT 12";

        // Since we don't have activity_log yet, return sample structure
        return [
            "success" => true,
            "message" => "Monthly activity report generated",
            "data" => []
        ];
    }

    /**
     * Export report to CSV
     */
    public function exportToCSV(string $reportType, array $data): array
    {
        $reportType = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $reportType);
        $filename = $reportType . '_' . date('Y-m-d_H-i-s') . '.csv';
        $filepath = __DIR__ . '/../exports/' . $filename;
        $exportDirectory = dirname($filepath);

        if (!is_dir($exportDirectory) && !mkdir($exportDirectory, 0755, true) && !is_dir($exportDirectory)) {
            return ['success' => false, 'message' => 'Unable to create the reports export directory.'];
        }

        $fp = fopen($filepath, 'w');
        if ($fp === false) {
            return ['success' => false, 'message' => 'Unable to create the CSV report file.'];
        }

        if (is_array($data) && count($data) > 0) {
            if (fputcsv($fp, array_keys($data[0])) === false) {
                fclose($fp);
                unlink($filepath);
                return ['success' => false, 'message' => 'Unable to write the CSV report headers.'];
            }

            foreach ($data as $row) {
                if (fputcsv($fp, $row) === false) {
                    fclose($fp);
                    unlink($filepath);
                    return ['success' => false, 'message' => 'Unable to write the CSV report data.'];
                }
            }
        }

        fclose($fp);
        if (!is_file($filepath) || !is_readable($filepath)) {
            return ['success' => false, 'message' => 'The CSV report could not be read for download.'];
        }

        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath
        ];
    }
}
