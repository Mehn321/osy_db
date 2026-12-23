<?php
require_once __DIR__ . '/UploadStorage.php';

/**
 * OSY Profile Class
 * 
 * Handles OSY (Out-of-School Youth) profile management
 */

class OSYProfile
{
    public const PENDING_VERIFICATION_STATUSES = ['Pending', 'Drafting', 'Action Required'];
    public const DEACTIVATION_REASONS = [
        'Over age',
        'Moved/transferred outside the area',
        'Requested deactivation',
        'Duplicate/inaccurate record',
        'Other',
    ];

    private Database $db;
    private string $table = 'osy_profiles';
    private string $uploadDir = __DIR__ . '/../uploads/profiles';
    private array $profileColumns = [];
    private bool $usersHaveEmailColumn = false;
    private bool $usersHavePhoneColumn = false;
    private bool $usersHaveImagePathColumn = false;
    private array $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
    private array $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
    private int $maxFileSize = 5242880; // 5MB

    private static ?array $cachedUserColumns = null;
    private static ?array $cachedProfileColumns = null;

    private function isCollegeGraduate($educationLevel): bool
    {
        return is_string($educationLevel)
            && strcasecmp(trim($educationLevel), 'College Graduate') === 0;
    }

    public function __construct(Database $database)
    {
        $this->db = $database;
        $schemaUpgraded = file_exists(dirname(__DIR__) . '/.schema_upgraded');

        if (self::$cachedUserColumns !== null) {
            $userColumns = self::$cachedUserColumns;
        } elseif (isset($_SESSION['_db_user_cols']) && is_array($_SESSION['_db_user_cols'])) {
            $userColumns = self::$cachedUserColumns = $_SESSION['_db_user_cols'];
        } else {
            $userColsRaw = $this->db->fetchAll("SHOW COLUMNS FROM `users`");
            $userColumns = self::$cachedUserColumns = array_column($userColsRaw, 'Field');
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_db_user_cols'] = $userColumns;
            }
        }

        if (self::$cachedProfileColumns !== null) {
            $this->profileColumns = self::$cachedProfileColumns;
        } elseif (isset($_SESSION['_db_osy_profile_cols']) && is_array($_SESSION['_db_osy_profile_cols'])) {
            $this->profileColumns = self::$cachedProfileColumns = $_SESSION['_db_osy_profile_cols'];
        } else {
            $profileColsRaw = $this->db->fetchAll("SHOW COLUMNS FROM `{$this->table}`");
            $this->profileColumns = self::$cachedProfileColumns = array_column($profileColsRaw, 'Field');
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_db_osy_profile_cols'] = $this->profileColumns;
            }
        }

        $this->usersHaveEmailColumn = in_array('email', $userColumns, true);
        $this->usersHavePhoneColumn = in_array('phone', $userColumns, true);
        $this->usersHaveImagePathColumn = in_array('image_path', $userColumns, true);

        if (!$schemaUpgraded) {
            $documentColumn = $this->db->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'identity_document_path'");
            if (!$documentColumn) {
                $this->db->execute("ALTER TABLE `osy_profiles` ADD COLUMN `identity_document_path` TEXT DEFAULT NULL");
            } elseif (stripos((string) ($documentColumn['Type'] ?? ''), 'text') === false) {
                $this->db->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `identity_document_path` TEXT DEFAULT NULL");
            }
            $certificateColumn = $this->db->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'certificate_document_path'");
            if (!$certificateColumn) {
                $this->db->execute("ALTER TABLE `osy_profiles` ADD COLUMN `certificate_document_path` TEXT DEFAULT NULL");
            } elseif (stripos((string) ($certificateColumn['Type'] ?? ''), 'text') === false) {
                $this->db->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `certificate_document_path` TEXT DEFAULT NULL");
            }

            $this->ensureDeactivationSchema();
            $this->ensureTransferSchema();
            $this->ensureKkSurveySchema();
            $this->profileColumns = self::$cachedProfileColumns = array_column(
                $this->db->fetchAll("SHOW COLUMNS FROM `{$this->table}`"),
                'Field'
            );
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_db_osy_profile_cols'] = $this->profileColumns;
            }
        }

        // Create upload directory if it doesn't exist
        if (!is_dir($this->uploadDir)) {
            mkdir($this->uploadDir, 0755, true);
        }
    }

    private function ensureDeactivationSchema(): void
    {
        if (file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
            return;
        }

        $statusColumn = $this->db->fetchOne("SHOW COLUMNS FROM `{$this->table}` LIKE 'status'");
        if ($statusColumn && stripos((string) ($statusColumn['Type'] ?? ''), 'enum(') === 0
            && stripos((string) $statusColumn['Type'], "'Deactivated'") === false) {
            $this->db->execute(
                "ALTER TABLE `{$this->table}` MODIFY COLUMN `status` VARCHAR(50) DEFAULT 'Active'"
            );
        }

        $reasonColumn = $this->db->fetchOne("SHOW COLUMNS FROM `{$this->table}` LIKE 'deactivation_reason'");
        if (!$reasonColumn) {
            $this->db->execute(
                "ALTER TABLE `{$this->table}` ADD COLUMN `deactivation_reason` TEXT DEFAULT NULL"
            );
        }
    }

    private function profileSelect(string $where = ''): string
    {
        return "SELECT p.*,
                       CASE
                           WHEN p.status IN ('Deactivated', 'Inactive') THEN 'Deactivated'
                           WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined') THEN 'Rejected'
                           WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required' THEN 'Action Required'
                           WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting')
                                AND p.status IN ('Active', 'Employed', 'In Training') THEN 'Pending'
                           ELSE p.status
                       END AS display_status,
                       u.id AS linked_user_id,
                       CASE WHEN u.status = 'Active' AND COALESCE(u.is_active, 1) = 1 THEN u.id ELSE NULL END AS active_linked_user_id,
                       " . $this->profileEmailExpression() . " AS email,
                       " . $this->profilePhoneExpression() . " AS phone,
                       " . $this->profileImageExpression() . " AS image_path
                FROM {$this->table} p
                LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'" . ($where !== '' ? " WHERE {$where}" : '');
    }

    private function profileListSelect(string $where = ''): string
    {
        $listFields = [
            'id',
            'profile_type',
            'first_name',
            'middle_name',
            'last_name',
            'suffix',
            'age',
            'gender',
            'civil_status',
            'education_level',
            'course',
            'experience_years',
            'preferred_employment_type',
            'certificates',
            'barangay',
            'province',
            'municipality',
            'region',
            'purok',
            'address',
            'govt_id_type',
            'govt_id_number',
            'occupation',
            'primary_skill',
            'skills',
            'interests',
            'reason_for_not_in_school',
            'eligibility_status',
            'status',
            'date_of_birth',
            'youth_age_group',
            'youth_classification',
            'specific_needs',
            'work_status',
            'is_sk_voter',
            'is_national_voter',
            'attended_kk_assembly',
            'kk_assembly_attendance_count',
            'kk_assembly_absence_reason',
            'voted_last_sk_election',
            'registration_status',
            'verification_status',
            'engagement_status',
            'deactivation_reason',
            'consent_accepted',
            'data_privacy_accepted',
            'document_consent_accepted',
            'matching_consent_accepted',
            'notification_consent_accepted',
            'minor_consent_accepted',
            'consent_recorded_at',
            'document_consent_accepted',
            'matching_consent_accepted',
            'notification_consent_accepted',
            'minor_consent_accepted',
            'consent_recorded_at',
            'created_at',
            'updated_at',
        ];
        $selectedFields = array_map(
            static fn(string $field): string => 'p.`' . $field . '`',
            array_values(array_intersect($listFields, $this->profileColumns))
        );
        $selectedFields[] = "CASE
                                   WHEN p.status IN ('Deactivated', 'Inactive') THEN 'Deactivated'
                                   WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined') THEN 'Rejected'
                                   WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required' THEN 'Action Required'
                                   WHEN LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting')
                                        AND p.status IN ('Active', 'Employed', 'In Training') THEN 'Pending'
                                   ELSE p.status
                               END AS display_status";
        $selectedFields[] = $this->profileEmailExpression() . ' AS email';
        $selectedFields[] = $this->profilePhoneExpression() . ' AS phone';
        $selectedFields[] = $this->profileImageExpression() . ' AS image_path';
        $selectedFields[] = "CASE WHEN u.status = 'Active' AND COALESCE(u.is_active, 1) = 1 THEN u.id ELSE NULL END AS active_linked_user_id";

        return "SELECT " . implode(', ', $selectedFields) . "
                FROM {$this->table} p
                LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'" . ($where !== '' ? " WHERE {$where}" : '');
    }

    private function profileEmailExpression(): string
    {
        $profileHasEmail = in_array('email', $this->profileColumns, true);
        if ($profileHasEmail && $this->usersHaveEmailColumn) {
            return "COALESCE(NULLIF(p.email, ''), u.email)";
        }
        if ($profileHasEmail) {
            return "NULLIF(p.email, '')";
        }
        return $this->usersHaveEmailColumn ? 'u.email' : 'NULL';
    }

    private function profilePhoneExpression(): string
    {
        $profileHasPhone = in_array('phone', $this->profileColumns, true);
        if ($profileHasPhone && $this->usersHavePhoneColumn) {
            return "COALESCE(NULLIF(p.phone, ''), u.phone)";
        }
        if ($profileHasPhone) {
            return "NULLIF(p.phone, '')";
        }
        return $this->usersHavePhoneColumn ? 'u.phone' : 'NULL';
    }

    private function profileImageExpression(): string
    {
        $profileHasImagePath = in_array('image_path', $this->profileColumns, true);
        if ($profileHasImagePath && $this->usersHaveImagePathColumn) {
            return "COALESCE(NULLIF(u.image_path, ''), NULLIF(p.image_path, ''))";
        }
        if ($profileHasImagePath) {
            return "NULLIF(p.image_path, '')";
        }
        return $this->usersHaveImagePathColumn ? "NULLIF(u.image_path, '')" : 'NULL';
    }

    /**
     * Handle document upload
     */
    private function uploadImage(array $file, string $type = 'profile'): ?string
    {
        if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
                throw new Exception("The uploaded file exceeds the server upload limit. Please choose a smaller file.");
            }
            throw new Exception("The file could not be uploaded (error " . $file['error'] . "). Please try again.");
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            throw new Exception("Uploaded file is invalid.");
        }

        // Validate file size
        if ($file['size'] > $this->maxFileSize) {
            throw new Exception("File size exceeds maximum limit of 5MB.");
        }

        $originalName = basename($file['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = $type === 'certification'
            ? $this->allowedExtensions
            : ['jpg', 'jpeg', 'png', 'gif'];
        $allowedTypes = $type === 'certification'
            ? $this->allowedTypes
            : ['image/jpeg', 'image/png', 'image/gif'];
        if (!in_array($ext, $allowedExtensions, true)) {
            $allowedFormats = $type === 'certification' ? 'JPG, PNG, GIF, WebP, and PDF' : 'JPG, PNG, and GIF';
            throw new Exception("Invalid file extension. Only {$allowedFormats} are allowed.");
        }

        $detectedMime = null;
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = finfo_file($finfo, $file['tmp_name']);
            }
        }

        if ($detectedMime === null) {
            $detectedMime = $file['type'] ?? '';
        }

        // Validate file type based on server-detected content when possible
        if (!in_array($detectedMime, $allowedTypes, true)) {
            $allowedFormats = $type === 'certification' ? 'JPEG, PNG, GIF, WebP, and PDF' : 'JPEG, PNG, and GIF';
            throw new Exception("Invalid file type. Only {$allowedFormats} are allowed.");
        }

        // Keep the existing logical upload paths so database records remain portable.
        if ($type === 'govt_id') {
            $path = '/uploads/govt_ids/';
        } elseif ($type === 'certification') {
            $path = '/uploads/certifications/';
        } else {
            $path = '/uploads/profiles/';
        }

        // Generate unique filename
        $filename = $type . '_' . time() . '_' . uniqid() . '.' . $ext;

        if ($detectedMime !== 'application/pdf') {
            require_once __DIR__ . '/ImageOptimizer.php';
            ImageOptimizer::compressUploadedImage($file['tmp_name'], $type === 'profile' ? 900 : 1400, 82);
        }

        $uploadKey = ltrim($path . $filename, '/');
        try {
            UploadStorage::storeFile($file['tmp_name'], $uploadKey, $detectedMime);
        } catch (Throwable $exception) {
            try {
                if (!UploadStorage::delete($uploadKey)) {
                    error_log('Unable to clean up a failed youth profile upload.');
                }
            } catch (Throwable $cleanupException) {
                error_log('Unable to clean up a failed youth profile upload: ' . $cleanupException->getMessage());
            }
            throw $exception;
        }

        return $path . $filename;
    }
    private function uploadFiles(?array $files, string $type): array
    {
        if (!$files || !isset($files['name'])) {
            return [];
        }

        if (!is_array($files['name'])) {
            $path = $this->uploadImage($files, $type);
            return $path ? [$path] : [];
        }

        $paths = [];
        try {
            foreach ($files['name'] as $index => $name) {
                if ($name === '' || ($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $path = $this->uploadImage([
                    'name' => $name,
                    'type' => $files['type'][$index] ?? '',
                    'tmp_name' => $files['tmp_name'][$index] ?? '',
                    'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$index] ?? 0,
                ], $type);
                if ($path !== null) {
                    $paths[] = $path;
                }
            }
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                if (!$this->deleteStoredUpload($path)) {
                    error_log('Unable to clean up a partial supporting-document upload: ' . basename($path));
                }
            }
            throw $exception;
        }

        return $paths;
    }

    private function getDocumentPaths(?string $storedValue): array
    {
        if ($storedValue === null || $storedValue === '') {
            return [];
        }

        $decodedPaths = json_decode($storedValue, true);
        if (is_array($decodedPaths)) {
            return array_values(array_filter($decodedPaths, 'is_string'));
        }

        return [$storedValue];
    }

    private function mergeDocumentPaths(array $existingPaths, array $newPaths, array $removeIndices): array
    {
        $removeIndices = array_fill_keys($removeIndices, true);
        $retainedPaths = [];
        foreach ($existingPaths as $index => $path) {
            if (!isset($removeIndices[$index])) {
                $retainedPaths[] = $path;
            }
        }

        return array_values(array_merge($retainedPaths, $newPaths));
    }

    private function deleteStoredUpload(string $storedPath): bool
    {
        try {
            return UploadStorage::delete($storedPath);
        } catch (Throwable $exception) {
            error_log('Unable to delete stored profile document: ' . $exception->getMessage());
            return false;
        }
    }

    private function validateYouthAgeRange(array $data): void
    {
        if (!class_exists('Location')) {
            return;
        }
        $dob = trim((string) ($data['date_of_birth'] ?? ''));
        if ($dob !== '') {
            $computedAge = Location::calculateAgeFromDob($dob);
            if ($computedAge === null) {
                throw new Exception('Enter a valid date of birth that is not in the future.');
            }
            if (!Location::isEligibleYouthAge($computedAge)) {
                throw new Exception('Youth age must be between ' . Location::MIN_YOUTH_AGE . ' and ' . Location::MAX_YOUTH_AGE . ' years old.');
            }
            return;
        }
        if (array_key_exists('age', $data) && $data['age'] !== null && $data['age'] !== '') {
            $age = (int) $data['age'];
            if (!Location::isEligibleYouthAge($age)) {
                throw new Exception('Youth age must be between ' . Location::MIN_YOUTH_AGE . ' and ' . Location::MAX_YOUTH_AGE . ' years old.');
            }
        }
    }

    private function invalidateProfileCaches(): void
    {
        try {
            if (class_exists('Cache')) {
                $cache = new Cache();
                $cache->forgetPrefix('profiles_');
                $cache->forgetPrefix('dashboard_');
                $cache->forgetPrefix('reports_');
                $cache->forgetPrefix('verify_youth_');
            }
        } catch (Throwable $e) {
        }
    }

    /**
     * Create new youth profile
     */
    public function create(array $data, ?array $profileImageFile = null, ?array $govtIdImageFile = null, ?array $certificationFile = null, ?array $certificateFile = null): array
    {
        $newUploadPaths = [];
        $profileInsertCompleted = false;
        try {
            $this->validateYouthAgeRange($data);
            $phone = trim((string) ($data['phone'] ?? ''));
            if ($phone !== '') {
                $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
                if (strlen($phoneDigits) !== 11) {
                    throw new Exception('Enter a valid 11-digit phone number.');
                }
            }
            if ($this->profileColumns !== []) {
                foreach ([
                    'email',
                    'phone',
                    'data_privacy_accepted',
                    'consent_accepted',
                    'document_consent_accepted',
                    'matching_consent_accepted',
                    'notification_consent_accepted',
                    'minor_consent_accepted',
                    'consent_recorded_at',
                ] as $optionalCol) {
                    if (!in_array($optionalCol, $this->profileColumns, true)) {
                        unset($data[$optionalCol]);
                    }
                }
            } else {
                unset($data['email'], $data['phone']);
            }
            if ($this->isCollegeGraduate($data['education_level'] ?? null)) {
                $data['profile_type'] = 'Regular';
            }
            if (empty($data['youth_age_group']) && !empty($data['age']) && class_exists('Location') && method_exists('Location', 'ageGroupFromAge')) {
                $computedAgeGroup = Location::ageGroupFromAge((int) $data['age']);
                if ($computedAgeGroup !== null) {
                    $data['youth_age_group'] = $computedAgeGroup;
                }
            }
            if (isset($data['purok'])) {
                $data['purok'] = $this->normalizePurok($data['purok'], $data['barangay'] ?? '');
                $data['address'] = $data['purok'];
            }
            // Handle image uploads if provided
            $profileImagePath = null;
            if ($profileImageFile) {
                $profileImagePath = $this->uploadImage($profileImageFile, 'profile');
                if ($profileImagePath !== null) {
                    $newUploadPaths[] = $profileImagePath;
                }
            }

            $govtIdImagePath = null;
            if ($govtIdImageFile) {
                $govtIdImagePath = $this->uploadImage($govtIdImageFile, 'govt_id');
                if ($govtIdImagePath !== null) {
                    $newUploadPaths[] = $govtIdImagePath;
                }
            }

            $certificationPath = null;
            $certificationPaths = $this->uploadFiles($certificationFile, 'certification');
            array_push($newUploadPaths, ...$certificationPaths);
            $certificatePath = $certificateFile ? $this->uploadImage($certificateFile, 'certification') : null;
            if ($certificatePath !== null) {
                $newUploadPaths[] = $certificatePath;
            }

            // Add the paths to data
            $data['govt_id_image'] = $govtIdImagePath;
            $data['image_path'] = $profileImagePath;
            $data['identity_document_path'] = $certificationPaths ? json_encode($certificationPaths) : null;
            $data['certificate_document_path'] = $certificatePath;

            // Dynamic insert
            $columns = array_keys($data);
            $values = array_values($data);
            $placeholders = str_repeat('?,', count($values) - 1) . '?';
            $types = str_repeat('s', count($values));
            $query = "INSERT INTO {$this->table} (" . implode(',', $columns) . ") VALUES ($placeholders)";

            $this->db->execute($query, $values, $types);
            $profileInsertCompleted = true;

            $id = $this->db->lastInsertId();

            if ($profileImagePath !== null) {
                require_once __DIR__ . '/Cache.php';
                $createdBy = isset($data['created_by']) ? (int) $data['created_by'] : null;
                (new Cache())->forgetProfileImageData($createdBy);
            }

            $syncQueue = new MatchingSyncQueue($this->db);
            $syncQueue->requestProfileSync((int) $id);
            $this->invalidateProfileCaches();

            return [
                'success' => true,
                'message' => 'Youth profile registered successfully',
                'id' => $id
            ];
        } catch (Throwable $e) {
            if (!$profileInsertCompleted) {
                foreach (array_unique($newUploadPaths) as $path) {
                    if (!$this->deleteStoredUpload($path)) {
                        error_log('Unable to clean up an upload after youth profile creation failed: ' . basename($path));
                    }
                }
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get profile by ID
     */
    public function getById(int $id): ?array
    {
        $query = $this->profileSelect('p.id = ?') . " LIMIT 1";
        return $this->db->fetchOne($query, [$id], "i");
    }

    /**
     * Get profile by user ID
     */
    public function getByUserId(int $userId): ?array
    {
        $query = $this->profileSelect("p.created_by = ? AND u.role = 'youth'") . " LIMIT 1";
        return $this->db->fetchOne($query, [$userId], "i");
    }

    private function normalizePurok(mixed $purok, string $barangay = ''): string
    {
        if (class_exists('Location') && method_exists('Location', 'normalizePurok')) {
            return Location::normalizePurok($purok, $barangay);
        }

        $value = trim((string) $purok);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/\b(?:Panaon|Misamis Occidental)\b/i', '', $value);
        $value = preg_replace('/\b(?:Baga|Bangko|Camanucan|Dela Paz|Lutao|Magsaysay|Map-an|Mohon|Poblacion|Punta|Salimpuno|Salimpono|San Andres|San Juan|San Roque|Sumasap|Villalin)\b/i', '', $value);
        if ($barangay !== '') {
            $value = preg_replace('/\b' . preg_quote(trim((string) $barangay), '/') . '\b/i', '', $value);
        }
        $value = preg_replace('/^[\s,;|-]+|[\s,;|-]+$/', '', $value);
        $value = preg_replace('/\s{2,}/', ' ', $value);
        return trim($value);
    }

    private function applyFilters(array $filters, string &$query): void
    {
        if (isset($filters['profile_type']) && $filters['profile_type'] != 'All Types') {
            $query .= " AND TRIM(p.profile_type) = '" . $this->db->escape(trim($filters['profile_type'])) . "'";
        }

        if (isset($filters['barangay']) && $filters['barangay'] != 'All Barangays') {
            $query .= " AND TRIM(p.barangay) = '" . $this->db->escape(trim($filters['barangay'])) . "'";
        }

        if (isset($filters['gender']) && $filters['gender'] != 'All Genders') {
            $query .= " AND TRIM(p.gender) = '" . $this->db->escape(trim($filters['gender'])) . "'";
        }

        if (isset($filters['education']) && $filters['education'] != 'Any Level') {
            $query .= " AND TRIM(p.education_level) = '" . $this->db->escape(trim($filters['education'])) . "'";
        }

        if (isset($filters['status']) && $filters['status'] != 'All Status') {
            $requestedStatus = $this->db->escape(trim($filters['status']));
            $normalizedRequestedStatus = strtolower(trim($filters['status']));
            if ($normalizedRequestedStatus === 'pending') {
                $query .= " AND LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('pending', 'drafting') AND p.status IN ('Active', 'Employed', 'In Training')";
            } elseif ($normalizedRequestedStatus === 'verified youth') {
                $query .= " AND LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'verified' AND p.status NOT IN ('Deactivated', 'Inactive')";
            } elseif ($normalizedRequestedStatus === 'active') {
                $query .= " AND TRIM(p.status) = 'Active' AND LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'verified'";
            } elseif ($normalizedRequestedStatus === 'rejected') {
                $query .= " AND LOWER(TRIM(COALESCE(p.verification_status, ''))) IN ('rejected', 'declined')";
            } elseif ($normalizedRequestedStatus === 'action required') {
                $query .= " AND LOWER(TRIM(COALESCE(p.verification_status, ''))) = 'action required'";
            } elseif ($normalizedRequestedStatus === 'deactivated') {
                $query .= " AND p.status IN ('Deactivated', 'Inactive')";
            } else {
                $query .= " AND TRIM(p.status) = '{$requestedStatus}'";
            }
        }

        if (!empty($filters['verification_status'])) {
            $verificationStatus = strtolower(trim((string) $filters['verification_status']));
            if ($verificationStatus !== 'all verification') {
                $query .= " AND LOWER(TRIM(p.verification_status)) = '" . $this->db->escape($verificationStatus) . "'";
            }
        }

        if (!empty($filters['youth_classification']) && !in_array($filters['youth_classification'], ['All Classifications', 'All'], true)) {
            $query .= " AND TRIM(p.youth_classification) = '" . $this->db->escape(trim((string) $filters['youth_classification'])) . "'";
        }

        if (!empty($filters['work_status']) && !in_array($filters['work_status'], ['All Work Status', 'All'], true)) {
            $query .= " AND TRIM(p.work_status) = '" . $this->db->escape(trim((string) $filters['work_status'])) . "'";
        }

        if (!empty($filters['youth_age_group']) && !in_array($filters['youth_age_group'], ['All Age Groups', 'All'], true)) {
            $query .= " AND TRIM(p.youth_age_group) = '" . $this->db->escape(trim((string) $filters['youth_age_group'])) . "'";
        }

        if (isset($filters['search']) && !empty($filters['search'])) {
            $search = $this->db->escape($filters['search']);
            $query .= " AND (p.first_name LIKE '%{$search}%' OR p.last_name LIKE '%{$search}%'
                            OR p.primary_skill LIKE '%{$search}%'
                            OR " . $this->profileEmailExpression() . " LIKE '%{$search}%')";
        }
    }

    /**
     * Get all profiles with filters
     */
    public function getAll(array $filters = [], ?int $limit = null, int $offset = 0): array
    {
        $query = $limit === null
            ? $this->profileSelect('1=1')
            : $this->profileListSelect('1=1');
        $this->applyFilters($filters, $query);
        $query .= " ORDER BY p.created_at DESC";

        if ($limit !== null) {
            $query .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
        }

        return $this->db->fetchAll($query);
    }

    /**
     * Get count of filtered profiles
     */
    public function getFilteredCount(array $filters = []): int
    {
        $query = "SELECT COUNT(*) as total FROM {$this->table} p";
        if (!empty($filters['search'])) {
            $query .= " LEFT JOIN users u ON u.id = p.created_by AND u.role = 'youth'";
        }
        $query .= " WHERE 1=1";
        $this->applyFilters($filters, $query);
        $result = $this->db->fetchOne($query);
        return (int) ($result['total'] ?? 0);
    }

    /**
     * Update profile
     */
    public function update(
        int $id,
        array $data,
        ?array $profileImageFile = null,
        ?array $govtIdImageFile = null,
        ?array $certificationFile = null,
        ?array $certificateFile = null,
        array $removeCertificationIndices = [],
        bool $removeCertificate = false
    ): array
    {
        $newUploadPaths = [];
        $updatedProfileImagePath = null;
        $databaseCommitted = false;
        try {
            $currentProfile = $this->getById($id);
            if (!$currentProfile) {
                throw new Exception("Profile not found");
            }

            $this->validateYouthAgeRange($data);
            $phone = trim((string) ($data['phone'] ?? $currentProfile['phone'] ?? ''));
            if ($phone !== '') {
                $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
                if (strlen($phoneDigits) !== 11) {
                    throw new Exception('Enter a valid 11-digit phone number.');
                }
            }

            $educationLevel = $data['education_level'] ?? $currentProfile['education_level'] ?? null;
            if ($this->isCollegeGraduate($educationLevel)) {
                $data['profile_type'] = 'Regular';
            }

            $updates = [];
            $params = [];
            $types = '';
            $removedDocumentPaths = [];
            $matchingRelevantFields = [
                'profile_type',
                'age',
                'education_level',
                'course',
                'experience_years',
                'preferred_employment_type',
                'certificates',
                'primary_skill',
                'skills',
                'interests',
                'registration_status',
                'date_of_birth',
                'youth_age_group',
                'work_status',
                'barangay',
                'engagement_status',
            ];
            $matchingProfileChanged = false;

            $allowedFields = [
                'profile_type',
                'first_name',
                'middle_name',
                'last_name',
                'suffix',
                'age',
                'gender',
                'civil_status',
                'education_level',
                'course',
                'experience_years',
                'preferred_employment_type',
                'certificates',
                'address',
                'purok',
                'province',
                'municipality',
                'reason_for_not_in_school',
                'engagement_status',
                'occupation',
                'barangay',
                'govt_id_type',
                'govt_id_number',
                'primary_skill',
                'skills',
                'interests',
                'registration_status',
                'date_of_birth',
                'identity_document_path',
                'region',
                'youth_age_group',
                'youth_classification',
                'specific_needs',
                'work_status',
                'is_sk_voter',
                'is_national_voter',
                'attended_kk_assembly',
                'kk_assembly_attendance_count',
                'kk_assembly_absence_reason',
                'voted_last_sk_election',
                'consent_accepted',
                'data_privacy_accepted',
                'minor_consent_accepted',
            ];
            if (in_array('email', $this->profileColumns, true)) {
                $allowedFields[] = 'email';
            }
            if (in_array('phone', $this->profileColumns, true)) {
                $allowedFields[] = 'phone';
            }
            if ($this->profileColumns !== []) {
                $allowedFields = array_values(array_intersect($allowedFields, $this->profileColumns));
            }

            if (array_key_exists('purok', $data)) {
                $data['purok'] = $this->normalizePurok($data['purok'], $data['barangay'] ?? $currentProfile['barangay'] ?? '');
                $data['address'] = $data['purok'];
            }

            foreach ($data as $key => $value) {
                if (in_array($key, $allowedFields)) {
                    if (in_array($key, $matchingRelevantFields, true)) {
                        $currentValue = $currentProfile[$key] ?? null;
                        $normalizedCurrent = ($currentValue === '' || $currentValue === null)
                            ? null
                            : (string) $currentValue;
                        $normalizedNew = ($value === '' || $value === null)
                            ? null
                            : (string) $value;
                        if ($normalizedCurrent !== $normalizedNew) {
                            $matchingProfileChanged = true;
                        }
                    }
                    $updates[] = "{$key} = ?";
                    $params[] = $value === '' ? null : $value;
                    $types .= (is_int($value) || $key == 'age' || $key == 'experience_years') ? 'i' : 's';
                }
            }

            // Handle profile image upload if provided
            if ($profileImageFile) {
                $profileImagePath = $this->uploadImage($profileImageFile, 'profile');
                if ($profileImagePath !== null) {
                    $newUploadPaths[] = $profileImagePath;
                    $existingProfileImagePath = trim((string) ($currentProfile['image_path'] ?? ''));
                    if ($existingProfileImagePath !== '') {
                        $removedDocumentPaths[] = $existingProfileImagePath;
                    }
                    $updates[] = "image_path = ?";
                    $params[] = $profileImagePath;
                    $types .= 's';
                    $updatedProfileImagePath = $profileImagePath;
                }
            }

            // Handle government ID image upload if provided
            if ($govtIdImageFile) {
                $govtIdImagePath = $this->uploadImage($govtIdImageFile, 'govt_id');
                if ($govtIdImagePath !== null) {
                    $newUploadPaths[] = $govtIdImagePath;
                    $existingGovtIdPath = trim((string) ($currentProfile['govt_id_image'] ?? ''));
                    if ($existingGovtIdPath !== '') {
                        $removedDocumentPaths[] = $existingGovtIdPath;
                    }
                    $updates[] = "govt_id_image = ?";
                    $params[] = $govtIdImagePath;
                    $types .= 's';
                }
            }

            $existingCertificationPaths = $this->getDocumentPaths($currentProfile['identity_document_path'] ?? null);
            $normalizedRemoveIndices = [];
            foreach ($removeCertificationIndices as $index) {
                if (is_int($index) && $index >= 0) {
                    $normalizedIndex = $index;
                } elseif (is_string($index) && ctype_digit($index)) {
                    $normalizedIndex = (int) $index;
                } else {
                    throw new Exception("Invalid supporting document selection.");
                }

                if (!array_key_exists($normalizedIndex, $existingCertificationPaths)) {
                    throw new Exception("A selected supporting document could not be found. Refresh the page and try again.");
                }
                if (!in_array($normalizedIndex, $normalizedRemoveIndices, true)) {
                    $normalizedRemoveIndices[] = $normalizedIndex;
                }
            }

            $newCertificationPaths = $certificationFile
                ? $this->uploadFiles($certificationFile, 'certification')
                : [];
            array_push($newUploadPaths, ...$newCertificationPaths);
            if ($newCertificationPaths || $normalizedRemoveIndices) {
                foreach ($normalizedRemoveIndices as $index) {
                    $removedDocumentPaths[] = $existingCertificationPaths[$index];
                }
                $certificationPaths = $this->mergeDocumentPaths(
                    $existingCertificationPaths,
                    $newCertificationPaths,
                    $normalizedRemoveIndices
                );
                $updates[] = "identity_document_path = ?";
                $params[] = $certificationPaths ? json_encode($certificationPaths) : null;
                $types .= 's';
            }

            $existingCertificatePath = trim((string) ($currentProfile['certificate_document_path'] ?? ''));
            if ($certificateFile) {
                $certificatePath = $this->uploadImage($certificateFile, 'certification');
                if ($certificatePath !== null) {
                    $newUploadPaths[] = $certificatePath;
                    $updates[] = "certificate_document_path = ?";
                    $params[] = $certificatePath;
                    $types .= 's';
                    $matchingProfileChanged = true;
                    if ($existingCertificatePath !== '') {
                        $removedDocumentPaths[] = $existingCertificatePath;
                    }
                }
            } elseif ($removeCertificate && $existingCertificatePath !== '') {
                $updates[] = "certificate_document_path = ?";
                $params[] = null;
                $types .= 's';
                $matchingProfileChanged = true;
                $removedDocumentPaths[] = $existingCertificatePath;
            }

            if (empty($updates)) {
                throw new Exception("No valid fields to update");
            }

            $linkedUserId = !empty($currentProfile['linked_user_id']) ? (int) $currentProfile['linked_user_id'] : 0;
            $newFirstName = trim((string) ($data['first_name'] ?? $currentProfile['first_name'] ?? ''));
            $newLastName = trim((string) ($data['last_name'] ?? $currentProfile['last_name'] ?? ''));
            $newFullname = trim($newFirstName . ' ' . $newLastName);
            $newEmail = trim((string) ($data['email'] ?? $currentProfile['email'] ?? ''));
            $newPhone = trim((string) ($data['phone'] ?? $currentProfile['phone'] ?? ''));
            $newUsername = trim((string) ($data['username'] ?? ''));

            $conn = $this->db->getConnection();
            $conn->begin_transaction();

            if ($linkedUserId > 0) {
                $userUpdates = [];
                $userParams = [];
                $userTypes = '';

                if (array_key_exists('username', $data)) {
                    if (strlen($newUsername) < 4) {
                        throw new Exception('Username must be at least 4 characters.');
                    }
                    $existingUsername = $this->db->fetchOne(
                        'SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1',
                        [$newUsername, $linkedUserId],
                        'si'
                    );
                    if ($existingUsername) {
                        throw new Exception('Username already exists.');
                    }
                    $userUpdates[] = 'username = ?';
                    $userParams[] = $newUsername;
                    $userTypes .= 's';
                }

                if ($newFullname !== '') {
                    $userUpdates[] = 'first_name = ?';
                    $userParams[] = $newFirstName;
                    $userTypes .= 's';
                    $userUpdates[] = 'last_name = ?';
                    $userParams[] = $newLastName;
                    $userTypes .= 's';
                    $userUpdates[] = 'fullname = ?';
                    $userParams[] = $newFullname;
                    $userTypes .= 's';
                }

                if ($newEmail !== '') {
                    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                        throw new Exception("The email address is invalid.");
                    }

                    $existingUserEmail = $this->db->fetchOne(
                        "SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1",
                        [$newEmail, $linkedUserId],
                        "si"
                    );

                    if ($existingUserEmail) {
                        throw new Exception("This email address is already in use by another account.");
                    }

                    $userUpdates[] = 'email = ?';
                    $userParams[] = $newEmail;
                    $userTypes .= 's';
                    $userUpdates[] = 'phone = ?';
                    $userParams[] = $newPhone;
                    $userTypes .= 's';
                    if ($newFullname === '') {
                        $userUpdates[] = 'fullname = ?';
                        $userParams[] = $newFullname;
                        $userTypes .= 's';
                    }
                } elseif ($newPhone !== '') {
                    $userUpdates[] = 'phone = ?';
                    $userParams[] = $newPhone;
                    $userTypes .= 's';
                }

                if (array_key_exists('barangay', $data)) {
                    $userUpdates[] = 'barangay = ?';
                    $userParams[] = trim((string) $data['barangay']);
                    $userTypes .= 's';
                }

                if ($updatedProfileImagePath !== null) {
                    $userUpdates[] = 'image_path = ?';
                    $userParams[] = $updatedProfileImagePath;
                    $userTypes .= 's';
                }

                if ($userUpdates) {
                    $userParams[] = $linkedUserId;
                    $userTypes .= 'i';
                    $this->db->execute(
                        'UPDATE users SET ' . implode(', ', $userUpdates) . ' WHERE id = ?',
                        $userParams,
                        $userTypes
                    );
                }
            }

            $params[] = $id;
            $types .= 'i';

            $query = "UPDATE {$this->table} SET " . implode(', ', $updates) . ", updated_at = NOW() WHERE id = ?";
            $this->db->execute($query, $params, $types);
            if (!$conn->commit()) {
                throw new RuntimeException('Unable to commit youth profile update.');
            }
            $databaseCommitted = true;

            $cleanupFailures = [];
            foreach (array_unique($removedDocumentPaths) as $removedPath) {
                if (!$this->deleteStoredUpload($removedPath)) {
                    $cleanupFailures[] = basename($removedPath);
                }
            }

            if (
                $updatedProfileImagePath !== null
                && $linkedUserId > 0
                && $linkedUserId === (int) ($_SESSION['user_id'] ?? 0)
            ) {
                $_SESSION['image_path'] = $updatedProfileImagePath;
                $_SESSION['_image_cached'] = 1;
            }

            if ($profileImageFile) {
                require_once __DIR__ . '/Cache.php';
                (new Cache())->forgetProfileImageData($linkedUserId > 0 ? $linkedUserId : null);
            }

            if ($matchingProfileChanged) {
                $syncQueue = new MatchingSyncQueue($this->db);
                $syncQueue->requestProfileSync($id);
            }

            $this->invalidateProfileCaches();

            return [
                'success' => true,
                'message' => 'Profile updated successfully',
                'warning' => $cleanupFailures
                    ? 'Some removed document files could not be deleted from storage: ' . implode(', ', $cleanupFailures)
                    : null
            ];
        } catch (Throwable $e) {
            if (isset($conn) && !$databaseCommitted) {
                try {
                    $conn->rollback();
                } catch (Throwable $rollbackException) {
                    error_log('Unable to roll back profile update: ' . $rollbackException->getMessage());
                }
            }
            if (!$databaseCommitted) {
                foreach (array_unique($newUploadPaths) as $path) {
                    if (!$this->deleteStoredUpload($path)) {
                        error_log('Unable to clean up an upload after youth profile update failed: ' . basename($path));
                    }
                }
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Set verification status for a youth profile
     */
    public function setStatus(int $id, string $status, ?string $reason = null, ?string $reasonNote = null): array
    {
        try {
            $reasonValue = null;
            if (!in_array($status, ['Active', 'Deactivated'], true)) {
                throw new Exception('Invalid profile status.');
            }

            $profile = $this->db->fetchOne(
                "SELECT id, deactivation_reason FROM {$this->table} WHERE id = ? LIMIT 1",
                [$id],
                'i'
            );
            if (!$profile) {
                throw new Exception('Profile not found.');
            }

            if ($status === 'Deactivated') {
                $reason = trim((string) $reason);
                $reasonNote = trim((string) $reasonNote);
                if (!in_array($reason, self::DEACTIVATION_REASONS, true)) {
                    throw new Exception('Choose a valid reason for deactivation.');
                }
                if ($reason === 'Other' && $reasonNote === '') {
                    throw new Exception('Add a short note when selecting Other.');
                }
                $reasonValue = $reason === 'Other' ? 'Other: ' . $reasonNote : $reason;
                $this->db->execute(
                    "UPDATE {$this->table} SET status = ?, deactivation_reason = ?, updated_at = NOW() WHERE id = ?",
                    [$status, $reasonValue, $id],
                    'ssi'
                );
            } else {
                $this->db->execute(
                    "UPDATE {$this->table} SET status = ?, updated_at = NOW() WHERE id = ?",
                    [$status, $id],
                    'si'
                );
            }

            $this->invalidateProfileCaches();

            return [
                'success' => true,
                'status' => $status,
                'deactivation_reason' => $status === 'Deactivated'
                    ? $reasonValue
                    : $profile['deactivation_reason'],
            ];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function setVerificationStatus(int $profile_id, string $status, ?string $remark = null, ?int $approved_by = null): array
    {
        try {
            $validStatuses = ['Drafting', 'Pending', 'Verified', 'Rejected', 'Action Required', 'Declined'];
            if (!in_array($status, $validStatuses, true)) {
                throw new Exception("Invalid verification status");
            }

            $updates = [
                'verification_status = ?',
                'verification_remark = ?',
                'approved_by = ?',
                'approved_at = NOW()'
            ];
            $params = [$status, $remark, $approved_by];
            $types = 'ssi';

            if ($status === 'Verified') {
                $updates[] = 'registration_status = ?';
                $params[] = 'Approved';
                $types .= 's';
                $updates[] = "status = CASE WHEN status = 'Deactivated' AND deactivation_reason = 'Rejected during SK verification' THEN 'Active' ELSE status END";
                $updates[] = "deactivation_reason = CASE WHEN deactivation_reason = 'Rejected during SK verification' THEN NULL ELSE deactivation_reason END";
            }

            if (in_array($status, ['Rejected', 'Declined'], true)) {
                $updates[] = 'registration_status = ?';
                $params[] = 'Submitted';
                $types .= 's';
                $updates[] = 'status = ?';
                $params[] = 'Deactivated';
                $types .= 's';
                $updates[] = 'deactivation_reason = ?';
                $params[] = 'Rejected during SK verification';
                $types .= 's';
            } elseif ($status === 'Action Required') {
                $updates[] = 'registration_status = ?';
                $params[] = 'Submitted';
                $types .= 's';
            }

            $params[] = $profile_id;
            $types .= 'i';

            $query = "UPDATE {$this->table} SET " . implode(', ', $updates) . " WHERE id = ?";
            $this->db->execute($query, $params, $types);

            if ($status === 'Verified') {
                $syncQueue = new MatchingSyncQueue($this->db);
                $syncQueue->requestProfileSync($profile_id);
            }

            $this->invalidateProfileCaches();

            return [
                'success' => true,
                'message' => 'Profile verification status updated successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Permanently delete a rejected youth registration and its account data.
     */
    public function deleteRejectedYouthRegistration(int $profileId, ?int $userId = null): array
    {
        try {
            $profile = $this->db->fetchOne(
                "SELECT id, created_by, image_path, govt_id_image,
                        identity_document_path, certificate_document_path
                 FROM {$this->table}
                 WHERE id = ? LIMIT 1",
                [$profileId],
                'i'
            );

            if (!$profile) {
                throw new Exception('Youth profile not found.');
            }

            $linkedUserId = !empty($profile['created_by']) ? (int) $profile['created_by'] : 0;
            if ($userId !== null && $userId > 0 && $linkedUserId > 0 && $linkedUserId !== $userId) {
                throw new Exception('The youth account is not linked to this profile.');
            }
            $targetUserId = $linkedUserId > 0 ? $linkedUserId : (int) ($userId ?? 0);

            $deleteUserAccount = false;
            if ($targetUserId > 0) {
                $user = $this->db->fetchOne(
                    "SELECT id, role FROM users WHERE id = ? LIMIT 1",
                    [$targetUserId],
                    'i'
                );
                if ($user) {
                    if (($user['role'] ?? '') !== 'youth') {
                        throw new Exception('Only youth accounts can be deleted via verification rejection.');
                    }
                    $deleteUserAccount = true;
                }
            }

            $uploadPaths = [];
            foreach ([
                'image_path',
                'govt_id_image',
                'identity_document_path',
                'certificate_document_path'
            ] as $column) {
                foreach ($this->getDocumentPaths($profile[$column] ?? null) as $path) {
                    $uploadPaths[] = $path;
                }
            }

            $this->db->beginTransaction();

            $this->db->execute("DELETE FROM osy_matches WHERE osy_id = ?", [$profileId], 'i');

            $this->deleteRowsForExistingColumns(
                'youth_barangay_transfers',
                ['profile_id', 'youth_id'],
                $profileId
            );
            $this->deleteRowsForExistingColumns(
                'group_members',
                ['osy_id', 'profile_id', 'youth_id'],
                $profileId
            );
            $this->deleteRowsForExistingColumns(
                'osy_profile_contact_archive',
                ['osy_id', 'profile_id', 'osy_profile_id'],
                $profileId
            );

            if ($deleteUserAccount) {
                $this->deleteRowsForExistingColumns(
                    'notification_group_users',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'notification_reads',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'push_notification_deliveries',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'push_subscriptions',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_role_profiles',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_remember_tokens',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_2fa_codes',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_password_history',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_security_settings',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_trusted_devices',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'user_login_events',
                    ['user_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'notifications',
                    ['recipient_id'],
                    $targetUserId
                );
                $this->deleteRowsForExistingColumns(
                    'messages',
                    ['sender_id', 'recipient_id'],
                    $targetUserId
                );
            }

            $this->db->execute(
                "DELETE FROM {$this->table} WHERE id = ?",
                [$profileId],
                'i'
            );
            if ($deleteUserAccount) {
                $this->db->execute(
                    "DELETE FROM users WHERE id = ? AND role = 'youth'",
                    [$targetUserId],
                    'i'
                );
            }

            $this->db->commit();

            foreach (array_unique($uploadPaths) as $path) {
                if ($path !== '' && !$this->deleteStoredUpload($path)) {
                    error_log('Unable to delete rejected youth upload: ' . basename($path));
                }
            }

            $this->invalidateProfileCaches();

            return [
                'success' => true,
                'message' => 'Youth profile and account permanently deleted.'
            ];
        } catch (Throwable $e) {
            try {
                $this->db->rollback();
            } catch (Throwable $rollbackError) {}

            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    private function deleteRowsForExistingColumns(string $table, array $columns, int $value): void
    {
        $tableRow = $this->db->fetchOne("SHOW TABLES LIKE '" . str_replace("'", "''", $table) . "'");
        if (!$tableRow) {
            return;
        }

        $columnRows = $this->db->fetchAll("SHOW COLUMNS FROM `{$table}`");
        $existingColumns = [];
        foreach ($columnRows as $columnRow) {
            $existingColumns[strtolower((string) ($columnRow['Field'] ?? ''))] = true;
        }

        foreach ($columns as $column) {
            if (isset($existingColumns[strtolower($column)])) {
                $this->db->execute(
                    "DELETE FROM `{$table}` WHERE `{$column}` = ?",
                    [$value],
                    'i'
                );
            }
        }
    }

    /**
     * Get pending profiles for a barangay
     */
    public function getPendingByBarangay(string $barangay): array
    {
        $pendingStatuses = "'" . implode("', '", self::PENDING_VERIFICATION_STATUSES) . "'";
        $query = $this->profileSelect("p.barangay = ? AND p.verification_status IN ({$pendingStatuses})") . " ORDER BY p.created_at DESC";
        return $this->db->fetchAll($query, [$barangay], 's');
    }

    /** Request a move without changing the profile's current barangay yet. */
    public function requestBarangayTransfer(int $profileId, string $toBarangay, int $requestedBy, ?string $remark = null): array
    {
        try {
            $profile = $this->getById($profileId);
            $toBarangay = trim((string) $toBarangay);
            if (!$profile || (int) ($profile['linked_user_id'] ?? 0) !== (int) $requestedBy) {
                throw new Exception('You can only request a transfer for your own profile.');
            }
            if ($toBarangay === '' || $toBarangay === $profile['barangay']) {
                throw new Exception('Please choose a different barangay.');
            }

            $existing = $this->db->fetchOne(
                "SELECT id FROM youth_barangay_transfers WHERE profile_id = ? AND status = 'Pending' LIMIT 1",
                [$profileId],
                'i'
            );
            if ($existing) {
                throw new Exception('A barangay transfer request is already awaiting review.');
            }

            $this->db->execute(
                "INSERT INTO youth_barangay_transfers (profile_id, from_barangay, to_barangay, request_remark, requested_by) VALUES (?, ?, ?, ?, ?)",
                [$profileId, $profile['barangay'], $toBarangay, trim((string) $remark), $requestedBy],
                'isssi'
            );
            return ['success' => true, 'message' => 'Transfer request sent to the new barangay for verification.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function ensureTransferSchema(): void
    {
        if (file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
            return;
        }

        $this->db->execute(
            "CREATE TABLE IF NOT EXISTS `youth_barangay_transfers` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `profile_id` int(11) NOT NULL,
                `from_barangay` varchar(100) NOT NULL,
                `to_barangay` varchar(100) NOT NULL,
                `status` enum('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
                `request_remark` text DEFAULT NULL,
                `review_remark` text DEFAULT NULL,
                `requested_by` int(11) NOT NULL,
                `reviewed_by` int(11) DEFAULT NULL,
                `requested_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `reviewed_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_transfer_to_status` (`to_barangay`, `status`),
                KEY `idx_transfer_profile` (`profile_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function ensureKkSurveySchema(): void
    {
        if (file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
            return;
        }

        $statusColumn = $this->db->fetchOne("SHOW COLUMNS FROM `{$this->table}` LIKE 'civil_status'");
        if ($statusColumn && stripos((string) ($statusColumn['Type'] ?? ''), 'varchar') === false) {
            $this->db->execute("ALTER TABLE `{$this->table}` MODIFY COLUMN `civil_status` VARCHAR(50) DEFAULT 'Single'");
        }

        $newCols = [
            'region' => "VARCHAR(100) DEFAULT 'Region X (Northern Mindanao)'",
            'youth_age_group' => "VARCHAR(50) DEFAULT NULL",
            'youth_classification' => "VARCHAR(50) DEFAULT NULL",
            'specific_needs' => "TEXT DEFAULT NULL",
            'work_status' => "VARCHAR(60) DEFAULT NULL",
            'is_sk_voter' => "VARCHAR(10) DEFAULT NULL",
            'is_national_voter' => "VARCHAR(10) DEFAULT NULL",
            'attended_kk_assembly' => "VARCHAR(10) DEFAULT NULL",
            'kk_assembly_attendance_count' => "VARCHAR(50) DEFAULT NULL",
            'kk_assembly_absence_reason' => "VARCHAR(150) DEFAULT NULL",
            'voted_last_sk_election' => "VARCHAR(10) DEFAULT NULL"
        ];

        foreach ($newCols as $col => $def) {
            $colExists = $this->db->fetchOne("SHOW COLUMNS FROM `{$this->table}` LIKE '{$col}'");
            if (!$colExists) {
                $this->db->execute("ALTER TABLE `{$this->table}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }

    public function getPendingTransfersToBarangay(string $barangay): array
    {
        return $this->db->fetchAll(
            "SELECT p.*, t.id AS transfer_id, t.from_barangay, t.to_barangay, t.request_remark, t.requested_at, 1 AS is_transfer,
                    COALESCE(NULLIF(p.email, ''), u.email) AS email,
                    " . $this->profilePhoneExpression() . " AS phone,
                    " . $this->profileImageExpression() . " AS image_path
             FROM youth_barangay_transfers t
             INNER JOIN osy_profiles p ON p.id = t.profile_id
             LEFT JOIN users u ON u.id = COALESCE(p.created_by, t.requested_by) AND u.role = 'youth'
             WHERE t.to_barangay = ? AND t.status = 'Pending'
             ORDER BY t.requested_at ASC",
            [$barangay],
            's'
        );
    }

    /** Approving performs the actual ownership change atomically. */
    public function reviewBarangayTransfer(int $transferId, string $destinationBarangay, bool $approve, int $reviewedBy, ?string $remark = null): array
    {
        $conn = $this->db->getConnection();
        try {
            $conn->begin_transaction();
            $transfer = $this->db->fetchOne(
                "SELECT * FROM youth_barangay_transfers WHERE id = ? AND to_barangay = ? AND status = 'Pending' FOR UPDATE",
                [$transferId, $destinationBarangay],
                'is'
            );
            if (!$transfer) {
                throw new Exception('This transfer request is no longer available for review.');
            }

            $status = $approve ? 'Approved' : 'Rejected';
            $this->db->execute(
                "UPDATE youth_barangay_transfers SET status = ?, review_remark = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?",
                [$status, trim((string) $remark), $reviewedBy, $transferId],
                'ssii'
            );

            if ($approve) {
                $this->db->execute("UPDATE osy_profiles SET barangay = ?, updated_at = NOW() WHERE id = ?", [$destinationBarangay, $transfer['profile_id']], 'si');
                $this->db->execute("UPDATE users SET barangay = ? WHERE id = ?", [$destinationBarangay, $transfer['requested_by']], 'si');
            }
            $conn->commit();
            return ['success' => true, 'transfer' => $transfer, 'message' => $approve ? 'Youth transferred to your barangay.' : 'Transfer request declined; the youth remains in the old barangay.'];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get total profiles
     */
    public function getTotalCount(): int
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM {$this->table}");
        return (int) ($result['total'] ?? 0);
    }

    /**
     * Get profiles by status
     */
    public function getByStatus(string $status): int
    {
        $query = "SELECT COUNT(*) as count FROM {$this->table} WHERE status = ?";
        $result = $this->db->fetchOne($query, [$status], "s");
        return (int) ($result['count'] ?? 0);
    }

    /**
     * Search profiles
     */
    public function search(string $term): array
    {
        $query = $this->profileSelect(
            'p.first_name LIKE ? OR p.last_name LIKE ? OR COALESCE(NULLIF(p.email, \'\'), u.email) LIKE ? OR '
            . $this->profilePhoneExpression() . ' LIKE ?'
        ) .
            " ORDER BY p.created_at DESC";

        $searchTerm = "%{$term}%";
        return $this->db->fetchAll($query, [$searchTerm, $searchTerm, $searchTerm, $searchTerm], "ssss");
    }

    /**
     * Get total count by profile type
     */
    public function getCountByType(?string $type = null): int
    {
        if ($type) {
            $query = "SELECT COUNT(*) as total FROM {$this->table} WHERE profile_type = ?";
            $result = $this->db->fetchOne($query, [$type], "s");
        } else {
            $query = "SELECT COUNT(*) as total FROM {$this->table}";
            $result = $this->db->fetchOne($query);
        }
        return (int) ($result['total'] ?? 0);
    }

    /**
     * Get profiles by type
     */
    public function getByType(string $type): array
    {
        $query = $this->profileSelect('p.profile_type = ?') . " ORDER BY p.created_at DESC";
        return $this->db->fetchAll($query, [$type], "s");
    }
}
