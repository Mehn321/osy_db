<?php

/**
 * Schema and Migration Runner
 * 
 * Ensures all required tables and columns exist in the database.
 * Executed once during setup/deploy or when .schema_upgraded is missing.
 */

function ensureApplicationMarkerColumn(Database $database): void
{
    $matchColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_matches`"), 'Field');
    if (in_array('is_application', $matchColumns, true)) {
        return;
    }

    $database->execute(
        "ALTER TABLE `osy_matches` ADD COLUMN `is_application` TINYINT(1) NOT NULL DEFAULT 0 AFTER `match_score`"
    );
    $database->execute(
        "UPDATE `osy_matches`
         SET `is_application` = 1
         WHERE `status` IN ('Accepted', 'Rejected', 'In Progress', 'Completed')"
    );
}

function ensureProfileContactColumns(Database $database): void
{
    $profileColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_profiles`"), 'Field');
    $contactColumns = [
        'email' => "VARCHAR(255) DEFAULT NULL AFTER `last_name`",
        'phone' => "VARCHAR(50) DEFAULT NULL AFTER `email`",
    ];

    foreach ($contactColumns as $column => $definition) {
        if (!in_array($column, $profileColumns, true)) {
            $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `{$column}` {$definition}");
            $profileColumns[] = $column;
        }
    }
}

function ensureUserNameColumns(Database $database): void
{
    $userColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `users`"), 'Field');
    foreach ([
        'first_name' => "VARCHAR(100) DEFAULT NULL AFTER `password`",
        'last_name' => "VARCHAR(100) DEFAULT NULL AFTER `first_name`",
    ] as $column => $definition) {
        if (!in_array($column, $userColumns, true)) {
            $database->execute("ALTER TABLE `users` ADD COLUMN `{$column}` {$definition}");
            $userColumns[] = $column;
        }
    }

    $database->execute(
        "UPDATE `users` u
         SET first_name = CASE
                 WHEN u.role = 'youth' THEN COALESCE(
                     (SELECT NULLIF(TRIM(p.first_name), '')
                      FROM `osy_profiles` p
                      WHERE p.created_by = u.id
                      ORDER BY p.id DESC
                      LIMIT 1),
                     NULLIF(SUBSTRING_INDEX(TRIM(u.fullname), ' ', 1), '')
                 )
                 ELSE NULLIF(SUBSTRING_INDEX(TRIM(u.fullname), ' ', 1), '')
             END,
             last_name = CASE
                 WHEN u.role = 'youth' THEN COALESCE(
                     (SELECT NULLIF(TRIM(p.last_name), '')
                      FROM `osy_profiles` p
                      WHERE p.created_by = u.id
                      ORDER BY p.id DESC
                      LIMIT 1),
                     CASE WHEN LOCATE(' ', TRIM(u.fullname)) > 0
                          THEN NULLIF(TRIM(SUBSTRING(TRIM(u.fullname), LOCATE(' ', TRIM(u.fullname)) + 1)), '')
                          ELSE NULL
                     END
                 )
                 ELSE CASE WHEN LOCATE(' ', TRIM(u.fullname)) > 0
                           THEN NULLIF(TRIM(SUBSTRING(TRIM(u.fullname), LOCATE(' ', TRIM(u.fullname)) + 1)), '')
                           ELSE NULL
                      END
             END
         WHERE u.role IN ('admin', 'lydo', 'sk_chairman', 'youth')
           AND NULLIF(TRIM(u.first_name), '') IS NULL
           AND NULLIF(TRIM(u.last_name), '') IS NULL"
    );
}

function ensureApplicationSchemaUpdated(Database $database, bool $force = false): void
{
    $schemaLockFile = dirname(__DIR__) . '/.schema_upgraded';
    $schemaVersion = '11';
    if (
        !$force
        && file_exists($schemaLockFile)
        && trim((string) file_get_contents($schemaLockFile)) === $schemaVersion
    ) {
        return;
    }

    try {
        $database->disablePrimaryKeyRequirement();
        $database->initializeSchema(dirname(__DIR__) . '/database_dump.sql');
        $database->execute(
            "CREATE TABLE IF NOT EXISTS `user_trusted_devices` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `token_hash` varchar(255) NOT NULL,
                `device_label` varchar(255) DEFAULT NULL,
                `ip_address` varchar(45) DEFAULT NULL,
                `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                `last_used_at` datetime DEFAULT NULL,
                `expires_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_user_trusted_devices_user` (`user_id`),
                KEY `idx_user_trusted_devices_expires` (`expires_at`),
                CONSTRAINT `fk_user_trusted_devices_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        ensureProfileContactColumns($database);
        ensureUserNameColumns($database);

        $opportunityIndexRows = $database->fetchAll("SHOW INDEX FROM `opportunities`");
        $opportunityIndexes = [];
        foreach ($opportunityIndexRows as $indexRow) {
            $indexName = (string) ($indexRow['Key_name'] ?? '');
            $sequence = (int) ($indexRow['Seq_in_index'] ?? 0);
            if ($indexName !== '' && $sequence > 0) {
                $opportunityIndexes[$indexName][$sequence] = (string) ($indexRow['Column_name'] ?? '');
            }
        }
        $hasProviderCreatedIndex = false;
        foreach ($opportunityIndexes as $columns) {
            ksort($columns);
            if (array_slice(array_values($columns), 0, 2) === ['provider_id', 'created_at']) {
                $hasProviderCreatedIndex = true;
                break;
            }
        }
        if (!$hasProviderCreatedIndex) {
            $database->execute(
                "ALTER TABLE `opportunities` ADD INDEX `idx_opportunity_provider_created` (`provider_id`, `created_at`)"
            );
        }

        $notificationIndexRows = $database->fetchAll("SHOW INDEX FROM `notifications`");
        $notificationIndexes = [];
        foreach ($notificationIndexRows as $indexRow) {
            $indexName = (string) ($indexRow['Key_name'] ?? '');
            $sequence = (int) ($indexRow['Seq_in_index'] ?? 0);
            if ($indexName !== '' && $sequence > 0) {
                $notificationIndexes[$indexName][$sequence] = (string) ($indexRow['Column_name'] ?? '');
            }
        }
        $hasNotificationCreatedIndex = false;
        foreach ($notificationIndexes as $columns) {
            ksort($columns);
            if (array_slice(array_values($columns), 0, 2) === ['created_at', 'id']) {
                $hasNotificationCreatedIndex = true;
                break;
            }
        }
        if (!$hasNotificationCreatedIndex) {
            $database->execute(
                "ALTER TABLE `notifications` ADD INDEX `idx_notification_created_id` (`created_at`, `id`)"
            );
        }

        $tuitionColumn = $database->fetchOne("SHOW COLUMNS FROM `opportunities` LIKE 'tuition_fee'");
        if (!$tuitionColumn) {
            $database->execute(
                "ALTER TABLE `opportunities` ADD COLUMN `tuition_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `training_provider`"
            );
        }

        $matchStatusColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_matches` LIKE 'status'");
        if ($matchStatusColumn && stripos((string) ($matchStatusColumn['Type'] ?? ''), "'Did Not Pass'") === false) {
            $database->execute(
                "ALTER TABLE `osy_matches`
                 MODIFY COLUMN `status`
                 ENUM('Pending','Accepted','Rejected','Cancelled','Training Started','Training Completed','Did Not Pass','In Progress','Completed','Hired','Fired')
                 DEFAULT 'Pending'"
            );
        }

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `attachments` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `entity_type` enum('notification') NOT NULL,
                `entity_id` int(11) NOT NULL,
                `original_name` varchar(255) NOT NULL,
                `stored_name` varchar(255) NOT NULL,
                `mime_type` varchar(100) NOT NULL,
                `file_size` int(11) NOT NULL,
                `uploaded_by` int(11) NOT NULL,
                `recipient_user_id` int(11) DEFAULT NULL,
                `share_token` char(64) DEFAULT NULL,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_attachment_entity` (`entity_type`,`entity_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $attachmentColumns = $database->fetchAll("SHOW COLUMNS FROM `attachments`");
        $hasRecipientUserId = false;
        foreach ($attachmentColumns as $column) {
            if (($column['Field'] ?? '') === 'recipient_user_id') {
                $hasRecipientUserId = true;
                break;
            }
        }
        if (!$hasRecipientUserId) {
            $database->execute("ALTER TABLE `attachments` ADD COLUMN `recipient_user_id` int(11) DEFAULT NULL AFTER `uploaded_by`");
        }
        $attachmentColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `attachments`"), 'Field');
        if (!in_array('share_token', $attachmentColumns, true)) {
            $database->execute("ALTER TABLE `attachments` ADD COLUMN `share_token` char(64) DEFAULT NULL AFTER `recipient_user_id`");
        }

        $notificationColumns = $database->fetchAll("SHOW COLUMNS FROM `notifications`");
        $notificationType = '';
        foreach ($notificationColumns as $column) {
            if (($column['Field'] ?? '') === 'recipient_type') {
                $notificationType = (string) ($column['Type'] ?? '');
                break;
            }
        }
        if ($notificationType !== '' && stripos($notificationType, "'Role'") !== false) {
            $database->execute("UPDATE `notifications` SET `recipient_type` = 'All' WHERE `recipient_type` = 'Role'");
            $database->execute(
                "ALTER TABLE `notifications`
                 MODIFY COLUMN `recipient_type` ENUM('All','OSY','Specific') DEFAULT 'All'"
            );
        }

        $database->execute("DROP TABLE IF EXISTS `notification_role_recipients`");

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `matching_score_sync_queue` (
                `work_key` varchar(32) NOT NULL,
                `generation` bigint unsigned NOT NULL DEFAULT 1,
                `requested_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`work_key`),
                KEY `idx_matching_sync_requested` (`requested_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `push_subscriptions` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `endpoint` varchar(500) NOT NULL,
                `p256dh` varchar(255) NOT NULL,
                `auth` varchar(255) NOT NULL,
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_push_user_endpoint` (`user_id`, `endpoint`(255)),
                KEY `idx_push_user` (`user_id`),
                CONSTRAINT `fk_push_subscriptions_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `push_notification_deliveries` (
                `notification_id` int(11) NOT NULL,
                `user_id` int(11) NOT NULL,
                `status` enum('processing','sent') NOT NULL DEFAULT 'processing',
                `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`notification_id`, `user_id`),
                KEY `idx_push_delivery_user` (`user_id`, `status`),
                CONSTRAINT `fk_push_delivery_notification`
                    FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_push_delivery_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `notification_groups` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL,
                `created_by` int(11) NOT NULL,
                `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `group_members` (
                `group_id` int(11) NOT NULL,
                `osy_id` int(11) NOT NULL,
                PRIMARY KEY (`group_id`, `osy_id`),
                CONSTRAINT `fk_group_members_group`
                    FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `notification_group_users` (
                `group_id` int(11) NOT NULL,
                `user_id` int(11) NOT NULL,
                PRIMARY KEY (`group_id`, `user_id`),
                KEY `idx_notification_group_user` (`user_id`),
                CONSTRAINT `fk_notification_group_user_group`
                    FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_notification_group_user_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute("DROP TABLE IF EXISTS `application_migrations`");

        foreach ($notificationColumns as $column) {
            if (($column['Field'] ?? '') === 'type' && stripos((string) ($column['Type'] ?? ''), "'AI_Credit'") === false) {
                $database->execute(
                    "ALTER TABLE `notifications`
                     MODIFY COLUMN `type`
                     ENUM('Opportunity','Match','System','Reminder','AI_Credit') DEFAULT 'System'"
                );
            }
            if (($column['Field'] ?? '') === 'recipient_type' && stripos((string) ($column['Type'] ?? ''), "'Role'") !== false) {
                $database->execute("UPDATE `notifications` SET `recipient_type` = 'All' WHERE `recipient_type` = 'Role'");
                $database->execute(
                    "ALTER TABLE `notifications`
                     MODIFY COLUMN `recipient_type`
                     ENUM('All','OSY','Specific') DEFAULT 'All'"
                );
            }
        }

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `notification_reads` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `notification_id` int(11) NOT NULL,
                `user_id` int(11) NOT NULL,
                `read_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_notification_user` (`notification_id`, `user_id`),
                KEY `idx_notification` (`notification_id`),
                KEY `idx_user` (`user_id`),
                FOREIGN KEY (`notification_id`) REFERENCES `notifications`(`id`) ON DELETE CASCADE,
                FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `user_remember_tokens` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `selector` char(32) NOT NULL,
                `validator_hash` varchar(255) NOT NULL,
                `expires_at` datetime NOT NULL,
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `last_used_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_user_remember_selector` (`selector`),
                KEY `idx_user_remember_user` (`user_id`),
                KEY `idx_user_remember_expiry` (`expires_at`),
                CONSTRAINT `fk_user_remember_tokens_user`
                    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `login_attempts` (
                `attempt_key` char(64) NOT NULL,
                `failed_attempts` tinyint unsigned NOT NULL DEFAULT 0,
                `locked_until` datetime DEFAULT NULL,
                `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`attempt_key`),
                KEY `idx_login_attempts_updated_at` (`updated_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // ── OSYProfile schema migrations (moved here from OSYProfile::__construct) ─────
        // These were previously running on EVERY request; now they run only once at deploy.

        // Ensure osy_profiles exists (created by database_dump.sql, but guard just in case)
        $database->execute(
            "CREATE TABLE IF NOT EXISTS `osy_profiles` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `created_by` int(11) DEFAULT NULL,
                `first_name` varchar(100) DEFAULT NULL,
                `last_name` varchar(100) DEFAULT NULL,
                `middle_name` varchar(100) DEFAULT NULL,
                `suffix` varchar(20) DEFAULT NULL,
                `age` int(11) DEFAULT NULL,
                `gender` varchar(20) DEFAULT NULL,
                `civil_status` VARCHAR(50) DEFAULT 'Single',
                `date_of_birth` date DEFAULT NULL,
                `barangay` varchar(100) DEFAULT NULL,
                `municipality` varchar(100) DEFAULT NULL,
                `province` varchar(100) DEFAULT NULL,
                `region` VARCHAR(100) DEFAULT 'Region X (Northern Mindanao)',
                `purok` varchar(100) DEFAULT NULL,
                `address` text DEFAULT NULL,
                `education_level` varchar(100) DEFAULT NULL,
                `occupation` varchar(100) DEFAULT NULL,
                `primary_skill` varchar(100) DEFAULT NULL,
                `skills` text DEFAULT NULL,
                `interests` text DEFAULT NULL,
                `status` VARCHAR(50) DEFAULT 'Active',
                `deactivation_reason` TEXT DEFAULT NULL,
                `verification_status` varchar(50) DEFAULT 'Drafting',
                `verification_remark` text DEFAULT NULL,
                `registration_status` varchar(50) DEFAULT 'Not Submitted',
                `engagement_status` varchar(50) DEFAULT NULL,
                `eligibility_status` varchar(50) DEFAULT NULL,
                `profile_type` varchar(50) DEFAULT 'OSY',
                `consent_accepted` tinyint(1) DEFAULT 0,
                `data_privacy_accepted` tinyint(1) DEFAULT 0,
                `identity_document_path` TEXT DEFAULT NULL,
                `certificate_document_path` TEXT DEFAULT NULL,
                `govt_id_type` varchar(100) DEFAULT NULL,
                `govt_id_number` varchar(100) DEFAULT NULL,
                `govt_id_image` TEXT DEFAULT NULL,
                `image_path` TEXT DEFAULT NULL,
                `email` varchar(255) DEFAULT NULL,
                `phone` varchar(50) DEFAULT NULL,
                `approved_by` int(11) DEFAULT NULL,
                `approved_at` datetime DEFAULT NULL,
                `youth_age_group` VARCHAR(50) DEFAULT NULL,
                `youth_classification` VARCHAR(50) DEFAULT NULL,
                `specific_needs` TEXT DEFAULT NULL,
                `work_status` VARCHAR(60) DEFAULT NULL,
                `is_sk_voter` VARCHAR(10) DEFAULT NULL,
                `is_national_voter` VARCHAR(10) DEFAULT NULL,
                `attended_kk_assembly` VARCHAR(10) DEFAULT NULL,
                `kk_assembly_attendance_count` VARCHAR(50) DEFAULT NULL,
                `kk_assembly_absence_reason` VARCHAR(150) DEFAULT NULL,
                `voted_last_sk_election` VARCHAR(10) DEFAULT NULL,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_osy_created_by` (`created_by`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // youth_barangay_transfers table
        $database->execute(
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

        // Ensure identity_document_path is TEXT (not VARCHAR)
        $documentColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'identity_document_path'");
        if (!$documentColumn) {
            $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `identity_document_path` TEXT DEFAULT NULL");
        } elseif (stripos((string) ($documentColumn['Type'] ?? ''), 'text') === false) {
            $database->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `identity_document_path` TEXT DEFAULT NULL");
        }

        // Ensure certificate_document_path is TEXT
        $certColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'certificate_document_path'");
        if (!$certColumn) {
            $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `certificate_document_path` TEXT DEFAULT NULL");
        } elseif (stripos((string) ($certColumn['Type'] ?? ''), 'text') === false) {
            $database->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `certificate_document_path` TEXT DEFAULT NULL");
        }

        $profileOpportunityColumns = [
            'course' => 'VARCHAR(255) DEFAULT NULL',
            'experience_years' => 'INT DEFAULT NULL',
            'preferred_employment_type' => 'VARCHAR(50) DEFAULT NULL',
            'certificates' => 'TEXT DEFAULT NULL',
        ];
        foreach ($profileOpportunityColumns as $column => $definition) {
            $profileColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE '{$column}'");
            if (!$profileColumn) {
                $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `{$column}` {$definition}");
            }
        }

        // Deactivation schema: ensure status is VARCHAR (not ENUM) and deactivation_reason exists
        $statusColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'status'");
        if ($statusColumn && stripos((string) ($statusColumn['Type'] ?? ''), 'enum(') === 0
            && stripos((string) $statusColumn['Type'], "'Deactivated'") === false) {
            $database->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `status` VARCHAR(50) DEFAULT 'Active'");
        }
        $reasonColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'deactivation_reason'");
        if (!$reasonColumn) {
            $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `deactivation_reason` TEXT DEFAULT NULL");
        }

        $eligibilityColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'eligibility_status'");
        if (!$eligibilityColumn) {
            $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `eligibility_status` VARCHAR(40) NOT NULL DEFAULT 'Eligible' AFTER `engagement_status`");
            $database->execute(
                "UPDATE `osy_profiles`
                 SET `eligibility_status` = CASE
                     WHEN `date_of_birth` IS NOT NULL AND `date_of_birth` <= DATE_SUB(CURDATE(), INTERVAL 31 YEAR)
                         THEN 'Youth Eligibility Ended'
                     ELSE 'Eligible'
                 END
                 WHERE `date_of_birth` IS NOT NULL"
            );
        }

        // KK Survey schema: civil_status VARCHAR and new columns
        $civilStatusCol = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'civil_status'");
        if ($civilStatusCol && stripos((string) ($civilStatusCol['Type'] ?? ''), 'varchar') === false) {
            $database->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `civil_status` VARCHAR(50) DEFAULT 'Single'");
        }
        $kkNewCols = [
            'region'                      => "VARCHAR(100) DEFAULT 'Region X (Northern Mindanao)'",
            'youth_age_group'             => "VARCHAR(50) DEFAULT NULL",
            'youth_classification'        => "VARCHAR(50) DEFAULT NULL",
            'specific_needs'              => "TEXT DEFAULT NULL",
            'work_status'                 => "VARCHAR(60) DEFAULT NULL",
            'is_sk_voter'                 => "VARCHAR(10) DEFAULT NULL",
            'is_national_voter'           => "VARCHAR(10) DEFAULT NULL",
            'attended_kk_assembly'        => "VARCHAR(10) DEFAULT NULL",
            'kk_assembly_attendance_count'=> "VARCHAR(50) DEFAULT NULL",
            'kk_assembly_absence_reason'  => "VARCHAR(150) DEFAULT NULL",
            'voted_last_sk_election'      => "VARCHAR(10) DEFAULT NULL",
            'consent_accepted'            => "TINYINT(1) DEFAULT 0",
            'data_privacy_accepted'       => "TINYINT(1) DEFAULT 0",
            'document_consent_accepted'   => "TINYINT(1) DEFAULT 0",
            'matching_consent_accepted'   => "TINYINT(1) DEFAULT 0",
            'notification_consent_accepted'=> "TINYINT(1) DEFAULT 0",
            'minor_consent_accepted'      => "TINYINT(1) DEFAULT 0",
            'consent_recorded_at'         => "DATETIME DEFAULT NULL",
        ];
        foreach ($kkNewCols as $col => $def) {
            $colExists = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE '{$col}'");
            if (!$colExists) {
                $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `{$col}` {$def}");
            }
        }
        // ── End OSYProfile schema migrations ────────────────────────────────────────

        // ── User / Provider / AccountProfile schema migrations ─────────────
        $userColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `users`"), 'Field');
        if (!in_array('phone', $userColumns, true)) {
            $database->execute("ALTER TABLE `users` ADD COLUMN `phone` varchar(20) DEFAULT NULL AFTER `email`");
        }
        if (!in_array('image_path', $userColumns, true)) {
            $database->execute("ALTER TABLE `users` ADD COLUMN `image_path` varchar(255) DEFAULT NULL");
        }

        $database->execute("CREATE TABLE IF NOT EXISTS `user_role_profiles` (
            `user_id` int(11) NOT NULL,
            `role` varchar(32) NOT NULL,
            `job_title` varchar(150) DEFAULT NULL,
            `department` varchar(150) DEFAULT NULL,
            `office_location` varchar(255) DEFAULT NULL,
            `bio` text DEFAULT NULL,
            `official_position` varchar(150) DEFAULT NULL,
            `term_start` date DEFAULT NULL,
            `term_end` date DEFAULT NULL,
            `office_contact` varchar(50) DEFAULT NULL,
            `organization_name` varchar(180) DEFAULT NULL,
            `industry` varchar(120) DEFAULT NULL,
            `organization_address` varchar(255) DEFAULT NULL,
            `website` varchar(255) DEFAULT NULL,
            `hiring_focus` text DEFAULT NULL,
            `accreditation` varchar(180) DEFAULT NULL,
            `training_specializations` text DEFAULT NULL,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`user_id`),
            KEY `idx_user_role_profiles_role` (`role`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $statusColumn = $database->fetchOne("SHOW COLUMNS FROM `users` LIKE 'status'");
        if ($statusColumn && stripos((string) ($statusColumn['Type'] ?? ''), 'action required') === false) {
            $database->execute(
                "ALTER TABLE `users`
                 MODIFY COLUMN `status` ENUM('Active','Pending','Declined','Suspended','Action Required')
                 DEFAULT 'Active'"
            );
        }

        $provDocCol = $database->fetchOne("SHOW COLUMNS FROM `users` LIKE 'provider_document_path'");
        if (!$provDocCol) {
            $database->execute("ALTER TABLE `users` ADD COLUMN `provider_document_path` TEXT DEFAULT NULL AFTER `provider_type`");
        } elseif (stripos((string) ($provDocCol['Type'] ?? ''), 'text') === false) {
            $database->execute("ALTER TABLE `users` MODIFY COLUMN `provider_document_path` TEXT DEFAULT NULL");
        }
        // ── End User / Provider / AccountProfile schema migrations ─────────

        // ── Matching and AI Semantic Synonyms schema migrations ───────────
        $database->execute(
            "CREATE TABLE IF NOT EXISTS `ai_semantic_synonyms` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `term_a` varchar(100) NOT NULL,
                `term_b` varchar(100) NOT NULL,
                `category` varchar(50) DEFAULT 'general',
                `source` enum('system_seed','gemini_learned') DEFAULT 'gemini_learned',
                `confidence` float DEFAULT 1.0,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_synonym_pair` (`term_a`, `term_b`),
                KEY `idx_term_a` (`term_a`),
                KEY `idx_term_b` (`term_b`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        ensureApplicationMarkerColumn($database);

        $matchColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_matches`"), 'Field');
        if (!in_array('semantic_status', $matchColumns, true)) {
            $database->execute("ALTER TABLE `osy_matches` ADD COLUMN `semantic_status` varchar(30) NOT NULL DEFAULT 'fallback' AFTER `match_score`");
            $database->execute("ALTER TABLE `osy_matches` ADD INDEX `idx_semantic_status` (`semantic_status`)");
        }
        if (!in_array('score_breakdown', $matchColumns, true)) {
            $database->execute("ALTER TABLE `osy_matches` ADD COLUMN `score_breakdown` text DEFAULT NULL AFTER `semantic_status`");
        }

        // Seed core system vocational synonyms if table is empty
        $existingSynonymCount = (int) ($database->fetchOne("SELECT COUNT(*) as cnt FROM `ai_semantic_synonyms`")['cnt'] ?? 0);
        if ($existingSynonymCount === 0) {
            $seedSynonymGroups = [
                'culinary' => ['cooking', 'kitchen', 'food', 'chef', 'baking', 'cook', 'food preparation', 'culinary arts', 'pastry'],
                'automotive' => ['mechanic', 'auto repair', 'car maintenance', 'engine repair', 'technician', 'vehicle maintenance'],
                'welding' => ['welder', 'metal', 'fabrication', 'construction', 'smaw', 'steel fabrication'],
                'it' => ['computer', 'tech', 'software', 'hardware', 'programming', 'developer', 'coding', 'web developer', 'information technology'],
                'sales' => ['retail', 'cashier', 'marketing', 'customer service', 'store', 'store clerk', 'sales clerk'],
                'housekeeping' => ['cleaning', 'maid', 'maintenance', 'janitor', 'janitorial', 'hotel maintenance'],
                'driving' => ['driver', 'truck', 'delivery', 'transport', 'logistics', 'vehicle', 'courier'],
                'construction' => ['carpentry', 'carpenter', 'masonry', 'mason', 'building', 'scaffolding'],
                'electrical' => ['electrician', 'wiring', 'electronics', 'power maintenance', 'electrical installation'],
                'agriculture' => ['farming', 'crop production', 'gardening', 'horticulture', 'livestock', 'farmer'],
                'plumbing' => ['plumber', 'pipe fitting', 'water installation', 'pipe installer'],
                'tailoring' => ['sewing', 'dressmaking', 'garments', 'tailor', 'apparel', 'needlework']
            ];

            foreach ($seedSynonymGroups as $canonical => $synonyms) {
                foreach ($synonyms as $syn) {
                    $tA = strtolower(trim($canonical));
                    $tB = strtolower(trim($syn));
                    if ($tA !== $tB) {
                        $database->execute(
                            "INSERT IGNORE INTO `ai_semantic_synonyms` (`term_a`, `term_b`, `category`, `source`, `confidence`) VALUES (?, ?, 'vocational', 'system_seed', 1.0)",
                            [$tA, $tB],
                            'ss'
                        );
                        $database->execute(
                            "INSERT IGNORE INTO `ai_semantic_synonyms` (`term_a`, `term_b`, `category`, `source`, `confidence`) VALUES (?, ?, 'vocational', 'system_seed', 1.0)",
                            [$tB, $tA],
                            'ss'
                        );
                    }
                }
            }
        }
        // ── End Matching and AI Semantic Synonyms schema migrations ───────

        @file_put_contents($schemaLockFile, $schemaVersion);
    } catch (Throwable $e) {
        error_log('ensureApplicationSchemaUpdated error: ' . $e->getMessage());
        if ($force) {
            throw $e;
        }
    }
}
