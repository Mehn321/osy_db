<?php

/**
 * Opportunity Class
 * 
 * Handles job opportunities and training programs
 */

require_once __DIR__ . '/User.php';
require_once __DIR__ . '/MatchingSyncQueue.php';

class Opportunity
{
    private Database $db;
    private string $table = 'opportunities';

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    /**
     * Create new opportunity
     */
    public function create(array $data): array
    {
        try {
            if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['lydo', 'employer', 'training_provider'], true)) {
                throw new Exception("Only LYDO staff or approved providers can create opportunities");
            }
            if (($_SESSION['status'] ?? null) !== 'Active') {
                throw new Exception("Your account must be approved to create opportunities");
            }
            if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)) {
                (new User($this->db))->assertOfficialProvider((int) $_SESSION['user_id'], (string) $_SESSION['role']);
            }
            if ($_SESSION['role'] === 'employer') {
                $data['type'] = 'Job Opening';
            }
            $this->assertRoleCanManageOpportunityType($data['type'] ?? '');
            if (($data['type'] ?? '') === 'Job Opening' && !$this->hasValidJobDeadline($data['deadline'] ?? null)) {
                throw new Exception('A job opening deadline must be set to today or a future date.');
            }
            $data['tuition_fee'] = $this->normalizeTuitionFee($data['tuition_fee'] ?? '0');
            $query = "INSERT INTO {$this->table} 
                     (title, type, employment_type, work_schedule, experience_req, training_provider, tuition_fee, duration, modality, location, compensation, benefits, certification, education_level, course, experience_years, description, total_slots, deadline, age_min, age_max, status, provider_id, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?, ?, NOW())";
            $this->db->execute($query, [
                $data['title'],
                $data['type'],
                $data['employment_type'] ?? null,
                $data['work_schedule'] ?? null,
                $data['experience_req'] ?? null,
                $data['training_provider'] ?? null,
                $data['tuition_fee'],
                $data['duration'] ?? null,
                $data['modality'] ?? null,
                $data['location'],
                $data['compensation'] ?? null,
                $data['benefits'] ?? null,
                $data['certification'] ?? null,
                $data['education_level'] ?? null,
                $data['course'] ?? null,
                isset($data['experience_years']) && $data['experience_years'] !== '' ? (int)$data['experience_years'] : null,
                $data['description'] ?? null,
                $data['total_slots'],
                $data['deadline'],
                $data['age_min'] ?? null,
                $data['age_max'] ?? null,
                $_SESSION['user_id'],
                $_SESSION['user_id']
            ]);
            $opportunityId = $this->db->lastInsertId();
            require_once __DIR__ . '/Cache.php';
            (new Cache())->forgetPrefix('opportunities_');
            (new Cache())->forget('landing_open_opportunities');
            (new Cache())->forget('landing_open_opportunities');
            $syncQueue = new MatchingSyncQueue($this->db);
            $syncQueue->requestAllSync();
            return ['success' => true, 'message' => 'Opportunity created successfully', 'id' => $opportunityId];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get opportunity by ID
     */
    public function getById(int $id): ?array
    {
        $query = "SELECT * FROM {$this->table} WHERE id = ? LIMIT 1";
        return $this->db->fetchOne($query, [$id], "i");
    }

    /**
     * Return whether each opportunity has no linked youth matches.
     */
    public function getDeleteEligibility(array $opportunityIds): array
    {
        $opportunityIds = array_values(array_unique(array_filter(
            array_map('intval', $opportunityIds),
            static fn(int $id): bool => $id > 0
        )));
        if (!$opportunityIds) {
            return [];
        }

        $eligibility = array_fill_keys($opportunityIds, true);
        $placeholders = implode(',', array_fill(0, count($opportunityIds), '?'));
        $linkedOpportunities = $this->db->fetchAll(
            "SELECT DISTINCT opportunity_id FROM osy_matches WHERE opportunity_id IN ({$placeholders})",
            $opportunityIds,
            str_repeat('i', count($opportunityIds))
        );
        foreach ($linkedOpportunities as $linkedOpportunity) {
            $eligibility[(int) $linkedOpportunity['opportunity_id']] = false;
        }

        return $eligibility;
    }

    /**
     * Get all opportunities
     */
    public function getAll(array $filters = []): array
    {
        $this->autoCloseExpired();
        $query = "SELECT o.*, COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS provider_name, u.provider_type AS provider_type
                  FROM {$this->table} o
                  LEFT JOIN users u ON o.created_by = u.id
                  LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
                  WHERE 1=1";
        $params = [];
        $types = '';
        if (isset($filters['type']) && $filters['type'] !== '' && $filters['type'] !== 'All') {
            $query .= " AND type LIKE ?";
            $params[] = '%' . $filters['type'] . '%';
            $types .= 's';
        }
        if (isset($filters['category'])) {
            if ($filters['category'] === 'jobs') {
                $query .= " AND type = 'Job Opening'";
            } elseif ($filters['category'] === 'training') {
                $query .= " AND type != 'Job Opening'";
            }
        }
        if (isset($filters['status']) && $filters['status'] != 'All') {
            $query .= " AND status = ?";
            $params[] = $filters['status'];
            $types .= 's';
        }
        if (isset($filters['provider_id'])) {
            $query .= " AND provider_id = ?";
            $params[] = (int)$filters['provider_id'];
            $types .= 'i';
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = '%' . $filters['search'] . '%';
            $query .= " AND (title LIKE ? OR location LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $types .= 'ss';
        }
        $query .= " ORDER BY created_at DESC";
        return $this->db->fetchAll($query, $params, $types);
    }

    /**
     * Get only the fields needed to populate opportunity selectors.
     */
    public function getOpportunityOptions(?int $providerId = null, ?string $type = null): array
    {
        $this->autoCloseExpired();
        $query = "SELECT id, title, type, status FROM {$this->table}";
        $params = [];
        $types = '';

        if ($providerId !== null) {
            $query .= " WHERE provider_id = ?";
            $params[] = $providerId;
            $types = 'i';
        }
        if ($type !== null && trim($type) !== '') {
            $query .= ($providerId !== null ? ' AND' : ' WHERE') . " type = ?";
            $params[] = $type;
            $types .= 's';
        }

        $query .= " ORDER BY created_at DESC";
        return $this->db->fetchAll($query, $params, $types);
    }

    /**
     * Update opportunity
     */
    public function update(int $id, array $data): array
    {
        try {
            $opportunity = $this->getById($id);
            if (!$opportunity) {
                throw new Exception("Opportunity not found");
            }
            if (!isset($_SESSION['role'])) {
                throw new Exception("Authentication required");
            }
            if (($_SESSION['status'] ?? null) !== 'Active') {
                throw new Exception("Your account must be approved to update opportunities");
            }
            if ($_SESSION['role'] !== 'lydo' && $opportunity['provider_id'] != $_SESSION['user_id']) {
                throw new Exception("You can only update your own opportunities");
            }
            if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)) {
                (new User($this->db))->assertOfficialProvider((int) $_SESSION['user_id'], (string) $_SESSION['role']);
            }
            $opportunityType = $data['type'] ?? $opportunity['type'];
            $this->assertRoleCanManageOpportunityType($opportunityType);
            if (array_key_exists('tuition_fee', $data)) {
                $data['tuition_fee'] = $this->normalizeTuitionFee($data['tuition_fee']);
            }
            if (isset($data['status'])) {
                $allowedStatuses = $opportunityType === 'Job Opening'
                    ? ['Open', 'Closed', 'Pending']
                    : ['Open', 'Closed', 'Pending', 'Training Started', 'Training Completed'];
                if (!in_array($data['status'], $allowedStatuses, true)) {
                    throw new Exception('Invalid status for this opportunity type.');
                }
                if (
                    $opportunityType !== 'Job Opening'
                    && $data['status'] === 'Closed'
                    && in_array($opportunity['status'] ?? '', ['Training Started', 'Training Completed'], true)
                ) {
                    throw new Exception('A training program cannot be closed after training has started.');
                }
                if (
                    $opportunityType !== 'Job Opening'
                    && $data['status'] === 'Training Completed'
                    && !in_array($opportunity['status'] ?? '', ['Training Started', 'Training Completed'], true)
                ) {
                    throw new Exception('Mark the training program as Training Started before completing it.');
                }
                if ($opportunityType === 'Job Opening' && $data['status'] === 'Open') {
                    $deadline = $data['deadline'] ?? $opportunity['deadline'] ?? null;
                    if (!$this->hasValidJobDeadline($deadline)) {
                        throw new Exception('Update the job deadline to today or a future date before opening this job.');
                    }
                }
            }
            $statusChanged = isset($data['status']) && $data['status'] !== ($opportunity['status'] ?? null);
            $syncTrainingLifecycle = $statusChanged
                && $opportunityType !== 'Job Opening'
                && in_array($data['status'], ['Training Started', 'Training Completed'], true);
            $transactionStarted = false;
            $startedMatchIds = [];
            $completedStudentIds = [];

            if ($syncTrainingLifecycle) {
                if (!$this->db->beginTransaction()) {
                    throw new Exception('Unable to begin the training status update.');
                }
                $transactionStarted = true;
            }

            try {
                if ($syncTrainingLifecycle && $data['status'] === 'Training Completed') {
                    if (!isset($data['completed_student_ids']) || !is_array($data['completed_student_ids'])) {
                        throw new Exception('Select the students who passed before completing the training program.');
                    }

                    $startedRows = $this->db->fetchAll(
                        "SELECT id FROM osy_matches
                         WHERE opportunity_id = ? AND status = 'Training Started'
                         FOR UPDATE",
                        [$id],
                        'i'
                    );
                    $startedMatchIds = array_map(
                        static fn(array $row): int => (int) $row['id'],
                        $startedRows
                    );
                    foreach ($data['completed_student_ids'] as $matchId) {
                        $validatedId = filter_var($matchId, FILTER_VALIDATE_INT);
                        if ($validatedId === false || $validatedId <= 0) {
                            throw new Exception('Invalid training completion selection.');
                        }
                        if (!in_array($validatedId, $startedMatchIds, true)) {
                            throw new Exception('A selected student is no longer in training for this program.');
                        }
                        $completedStudentIds[] = $validatedId;
                    }
                    $completedStudentIds = array_values(array_unique($completedStudentIds));
                }

                $updates = [];
                $params = [];
                $types = '';
                foreach ($data as $key => $value) {
                    if (in_array($key, ['title', 'type', 'employment_type', 'work_schedule', 'experience_req', 'training_provider', 'tuition_fee', 'duration', 'modality', 'location', 'compensation', 'benefits', 'certification', 'education_level', 'course', 'experience_years', 'description', 'total_slots', 'deadline', 'age_min', 'age_max', 'status'])) {
                        $updates[] = "{$key} = ?";
                        $params[] = $value === '' ? null : $value;
                        $types .= ($key == 'total_slots' || $key == 'age_min' || $key == 'age_max' || $key == 'experience_years') ? 'i' : 's';
                    }
                }
                if (empty($updates)) {
                    throw new Exception("No valid fields to update");
                }
                $params[] = $id;
                $types .= 'i';
                $query = "UPDATE {$this->table} SET " . implode(', ', $updates) . ", updated_at = NOW() WHERE id = ?";
                $this->db->execute($query, $params, $types);

                if ($syncTrainingLifecycle && $data['status'] === 'Training Started') {
                    $this->db->execute(
                        "UPDATE osy_matches
                         SET status = 'Training Started', updated_at = NOW()
                         WHERE opportunity_id = ? AND status = 'Accepted'",
                        [$id],
                        'i'
                    );
                } elseif ($syncTrainingLifecycle && $data['status'] === 'Training Completed') {
                    if ($completedStudentIds) {
                        $placeholders = implode(',', array_fill(0, count($completedStudentIds), '?'));
                        $this->db->execute(
                            "UPDATE osy_matches
                             SET status = 'Training Completed', updated_at = NOW()
                             WHERE opportunity_id = ? AND status = 'Training Started' AND id IN ({$placeholders})",
                            array_merge([$id], $completedStudentIds),
                            'i' . str_repeat('i', count($completedStudentIds))
                        );
                    }
                    $this->db->execute(
                        "UPDATE osy_matches
                         SET status = 'Did Not Pass', updated_at = NOW()
                         WHERE opportunity_id = ? AND status = 'Training Started'",
                        [$id],
                        'i'
                    );
                }

                if ($transactionStarted && !$this->db->commit()) {
                    throw new Exception('Unable to save the training status update.');
                }
                $transactionStarted = false;
            } catch (Throwable $e) {
                if ($transactionStarted) {
                    $this->db->rollback();
                }
                throw $e;
            }

            require_once __DIR__ . '/Cache.php';
            (new Cache())->forgetPrefix('opportunities_');
            (new Cache())->forget('landing_open_opportunities');
            if ($syncTrainingLifecycle) {
                (new Cache())->forgetPrefix('matches_opp_');
            }
            $syncQueue = new MatchingSyncQueue($this->db);
            $syncQueue->requestAllSync();
            return ['success' => true, 'message' => 'Opportunity updated successfully'];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function normalizeTuitionFee($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '0.00';
        }
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new Exception('Tuition must be a non-negative amount with up to two decimal places.');
        }
        $parts = explode('.', $value, 2);
        if (strlen(ltrim($parts[0], '0')) > 8) {
            throw new Exception('Tuition amount exceeds the supported limit.');
        }
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * Delete opportunity
     */
    public function delete(int $id): array
    {
        $transactionStarted = false;
        try {
            if (!isset($_SESSION['role'])) {
                throw new Exception("Authentication required");
            }
            if (!$this->db->beginTransaction()) {
                throw new Exception('Unable to begin opportunity deletion.');
            }
            $transactionStarted = true;

            $opportunity = $this->db->fetchOne(
                "SELECT * FROM {$this->table} WHERE id = ? FOR UPDATE",
                [$id],
                'i'
            );
            if (!$opportunity) {
                throw new Exception("Opportunity not found");
            }
            if ($_SESSION['role'] !== 'lydo' && $opportunity['provider_id'] != $_SESSION['user_id']) {
                throw new Exception("You can only delete your own opportunities");
            }
            if (in_array($_SESSION['role'], ['employer', 'training_provider'], true)) {
                (new User($this->db))->assertOfficialProvider((int) $_SESSION['user_id'], (string) $_SESSION['role']);
            }

            $linkedMatch = $this->db->fetchOne(
                "SELECT id FROM osy_matches WHERE opportunity_id = ? LIMIT 1 FOR UPDATE",
                [$id],
                'i'
            );
            if ($linkedMatch) {
                throw new Exception('This opportunity has youth applications or matches linked to it. Close it instead to preserve their history.');
            }

            $query = "DELETE FROM {$this->table} WHERE id = ?";
            $this->db->execute($query, [$id], "i");
            if (!$this->db->commit()) {
                throw new Exception('Unable to complete opportunity deletion.');
            }
            $transactionStarted = false;
            require_once __DIR__ . '/Cache.php';
            $cache = new Cache();
            $cache->forgetPrefix('opportunities_');
            $cache->forgetPrefix('dashboard_');
            $cache->forgetPrefix('reports_');
            $cache->forgetPrefix('provider_reports_');
            $cache->forget('landing_open_opportunities');
            return ['success' => true, 'message' => 'Opportunity deleted successfully'];
        } catch (Throwable $e) {
            if ($transactionStarted) {
                $this->db->rollback();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get total opportunities
     */
    public function getTotalCount(): int
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM {$this->table} WHERE status = 'Open'");
        return (int) ($result['total'] ?? 0);
    }

    /**
     * Get opportunities by type count
     */
    public function getByType(string $type): int
    {
        $query = "SELECT COUNT(*) as count FROM {$this->table} WHERE type = ? AND status = 'Open'";
        $result = $this->db->fetchOne($query, [$type], "s");
        return (int) ($result['count'] ?? 0);
    }

    /**
     * Get opportunities by provider with optional pagination.
     *
     * @param int|null $providerId  Provider user ID (defaults to current session user).
     * @param int      $limit       Max rows to return (0 = no limit).
     * @param int      $offset      Row offset for pagination.
     * @param array    $filters     Optional type, status, and search filters.
     */
    public function getByProvider(?int $providerId = null, int $limit = 0, int $offset = 0, array $filters = []): array
    {
        $this->autoCloseExpired();
        $providerId = $providerId ?? (int) ($_SESSION['user_id'] ?? 0);
        $query  = "SELECT o.*, COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS provider_name
                   FROM {$this->table} o
                   LEFT JOIN users u ON o.provider_id = u.id
                   LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
                   WHERE o.provider_id = ?";
        $params = [$providerId];
        $types  = 'i';

        if (!empty($filters['allowed_type'])) {
            $query .= " AND o.type = ?";
            $params[] = $filters['allowed_type'];
            $types .= 's';
        }
        if (isset($filters['type']) && $filters['type'] !== '' && $filters['type'] !== 'All') {
            $query .= " AND LOCATE(LOWER(?), LOWER(o.type)) > 0";
            $params[] = trim((string) $filters['type']);
            $types .= 's';
        }
        if (isset($filters['status']) && $filters['status'] != 'All') {
            $query .= " AND o.status = ?";
            $params[] = $filters['status'];
            $types .= 's';
        }
        if (!empty($filters['search'])) {
            $query .= " AND (LOCATE(LOWER(?), LOWER(o.title)) > 0 OR LOCATE(LOWER(?), LOWER(o.location)) > 0)";
            $search = (string) $filters['search'];
            $params[] = $search;
            $params[] = $search;
            $types .= 'ss';
        }

        $query .= " ORDER BY o.created_at DESC";

        if ($limit > 0) {
            $query   .= ' LIMIT ? OFFSET ?';
            $params[] = $limit;
            $params[] = max(0, $offset);
            $types   .= 'ii';
        }

        return $this->db->fetchAll($query, $params, $types);
    }

    private function hasValidJobDeadline($deadline): bool
    {
        if (!is_string($deadline)) {
            return false;
        }
        $deadline = trim($deadline);
        $deadlineParts = explode('-', $deadline);
        return count($deadlineParts) === 3
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline) === 1
            && checkdate((int) $deadlineParts[1], (int) $deadlineParts[2], (int) $deadlineParts[0])
            && $deadline >= date('Y-m-d');
    }


    /**
     * Employers may publish jobs only; training providers may publish training
     * programs. LYDO staff may manage municipal listings.
     */
    private function assertRoleCanManageOpportunityType(string $type): void
    {
        $role = $_SESSION['role'] ?? null;
        if ($role === 'lydo') {
            return;
        }
        if ($role === 'employer') {
            if ($type !== 'Job Opening') {
                throw new Exception('Your account type is not permitted to manage this opportunity type.');
            }
            return;
        }
        if ($role === 'training_provider') {
            if ($type !== 'Vocational Training') {
                throw new Exception('TESDA may manage vocational training programs only.');
            }
            return;
        }

        throw new Exception('Your account type is not permitted to manage this opportunity type.');
    }

    /**
     * Auto-close expired opportunities
     */
    public function autoCloseExpired(): void
    {
        $query = "UPDATE {$this->table} SET status = 'Closed' WHERE status = 'Open' AND deadline < CURDATE()";
        $this->db->execute($query);
    }

    /**
     * Get opportunities for youth (only open, active providers)
     */
    public function getForYouth(array $filters = []): array
    {
        $this->autoCloseExpired();

        $query = "SELECT o.*, COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS provider_name, u.provider_type
                 FROM {$this->table} o 
                 LEFT JOIN users u ON o.provider_id = u.id 
                 LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
                 WHERE o.status = ? AND u.status = ? AND u.is_active = 1
                   AND (o.deadline IS NULL OR o.deadline >= CURDATE())";

        $params = ['Open', 'Active'];
        $types = 'ss';

        if (isset($filters['type']) && $filters['type'] !== '' && $filters['type'] !== 'All') {
            $typeValue = $filters['type'];
            if ($typeValue === 'Training Opportunity') {
                $typeValue = 'Vocational Training';
            }
            $query .= " AND o.type = ?";
            $params[] = $typeValue;
            $types .= 's';
        }

        if (isset($filters['location']) && $filters['location'] !== '') {
            $query .= " AND o.location LIKE ?";
            $params[] = '%' . $filters['location'] . '%';
            $types .= 's';
        }

        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            $query .= " AND (o.title LIKE ? OR o.description LIKE ? OR o.location LIKE ?)";
            $params = array_merge($params, ['%' . $search . '%', '%' . $search . '%', '%' . $search . '%']);
            $types .= 'sss';
        }

        $query .= " ORDER BY o.created_at DESC";

        return $this->db->fetchAll($query, $params, $types);
    }

    /**
     * Add required skill to opportunity
     */
    public function addRequiredSkill(int $opportunityId, string $skill, string $importanceLevel = 'Required'): array
    {
        try {
            $query = "INSERT INTO opportunity_required_skills (opportunity_id, skill, importance_level) VALUES (?, ?, ?)";
            $this->db->execute($query, [$opportunityId, $skill, $importanceLevel], "iss");
            $syncQueue = new MatchingSyncQueue($this->db);
            $syncQueue->requestAllSync();
            return ['success' => true, 'message' => 'Skill added successfully'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get required skills for opportunity
     */
    public function getRequiredSkills(int $opportunityId): array
    {
        $query = "SELECT * FROM opportunity_required_skills WHERE opportunity_id = ? ORDER BY importance_level, created_at";
        return $this->db->fetchAll($query, [$opportunityId], "i");
    }

    /**
     * Remove required skill from opportunity
     */
    public function removeRequiredSkill(int $skillId): array
    {
        try {
            $skill = $this->db->fetchOne(
                "SELECT opportunity_id FROM opportunity_required_skills WHERE id = ?",
                [$skillId],
                'i'
            );
            $query = "DELETE FROM opportunity_required_skills WHERE id = ?";
            $this->db->execute($query, [$skillId], "i");
            if ($skill) {
                $syncQueue = new MatchingSyncQueue($this->db);
                $syncQueue->requestAllSync();
            }
            return ['success' => true, 'message' => 'Skill removed successfully'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Update required skills for opportunity (bulk operation)
     */
    public function updateRequiredSkills(int $opportunityId, array $skills): array
    {
        $conn = null;
        try {
            $conn = $this->db->getConnection();
            $conn->begin_transaction();
            $this->db->execute("DELETE FROM opportunity_required_skills WHERE opportunity_id = ?", [$opportunityId], "i");
            if (is_array($skills) && !empty($skills)) {
                foreach ($skills as $skill) {
                    $skillName = $skill['skill'] ?? $skill;
                    $importance = $skill['importance_level'] ?? 'Required';
                    $this->db->execute(
                        "INSERT INTO opportunity_required_skills (opportunity_id, skill, importance_level) VALUES (?, ?, ?)",
                        [$opportunityId, $skillName, $importance],
                        'iss'
                    );
                }
            }
            $conn->commit();
            require_once __DIR__ . '/Cache.php';
            (new Cache())->forgetPrefix('opportunities_');
            (new Cache())->forget('landing_open_opportunities');
            $syncQueue = new MatchingSyncQueue($this->db);
            $syncQueue->requestAllSync();
            return ['success' => true, 'message' => 'Skills updated successfully'];
        } catch (Exception $e) {
            if ($conn instanceof mysqli) {
                $conn->rollback();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get opportunities by required skill
     */
    public function getByRequiredSkill(string $skill, array $filters = []): array
    {
        $query = "SELECT DISTINCT o.* FROM {$this->table} o 
                 INNER JOIN opportunity_required_skills ors ON o.id = ors.opportunity_id 
                 WHERE ors.skill LIKE ? AND o.status = 'Open'";
        $params = ['%' . $skill . '%'];
        $types = 's';
        if (isset($filters['type']) && $filters['type'] != 'All') {
            $query .= " AND o.type = ?";
            $params[] = $filters['type'];
            $types .= 's';
        }
        $query .= " ORDER BY o.created_at DESC";
        return $this->db->fetchAll($query, $params, $types);
    }
}
