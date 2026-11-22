<?php

/**
 * migrate.php – idempotent schema migrations.
 * Can be run directly or included after $database is initialized.
 */
if (!isset($database)) {
    require_once __DIR__ . '/init.php';
}
if (!isset($database)) {
    throw new RuntimeException('Database initialization failed; migrations cannot run.');
}

$providerMigrationInTransaction = false;
try {
    $conn = $database->getConnection();

    // ── 1. system_settings table ──────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `system_settings` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `setting_key` varchar(100) NOT NULL,
        `setting_value` TEXT DEFAULT NULL,
        `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_setting_key` (`setting_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $defaultSettings = [
        'brevo_api_key' => '',
        'brevo_sender_email' => ''
    ];
    foreach ($defaultSettings as $k => $val) {
        $conn->query("INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`)
                      VALUES ('" . $database->escape($k) . "', '" . $database->escape($val) . "')");
    }
    $conn->query("DELETE FROM `system_settings` WHERE `setting_key` = 'traccar_token'");

    $conn->query("CREATE TABLE IF NOT EXISTS `user_2fa_codes` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `channel` enum('email','phone') NOT NULL DEFAULT 'email',
        `purpose` enum('login','signup') NOT NULL DEFAULT 'login',
        `otp_hash` varchar(255) NOT NULL,
        `expires_at` datetime NOT NULL,
        `attempts` int(11) NOT NULL DEFAULT 0,
        `consumed_at` datetime DEFAULT NULL,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_user_2fa_codes` (`user_id`, `purpose`, `channel`),
        CONSTRAINT `fk_user_2fa_codes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $otpColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `user_2fa_codes`"), 'Field');
    if (!in_array('channel', $otpColumns, true)) {
        $conn->query("ALTER TABLE `user_2fa_codes` ADD COLUMN `channel` enum('email','phone') NOT NULL DEFAULT 'email' AFTER `user_id`");
    }
    if (!in_array('purpose', $otpColumns, true)) {
        $conn->query("ALTER TABLE `user_2fa_codes` ADD COLUMN `purpose` enum('login','signup') NOT NULL DEFAULT 'login' AFTER `channel`");
    }

    // ── 2. messages table ─────────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `messages` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `sender_type` ENUM('admin','osy') NOT NULL,
        `sender_id` int(11) NOT NULL,
        `recipient_type` ENUM('admin','osy') NOT NULL,
        `recipient_id` int(11) NOT NULL,
        `message` TEXT NOT NULL,
        `sms_status` ENUM('none','pending','success','failed') DEFAULT 'none',
        `email_status` ENUM('none','pending','success','failed') DEFAULT 'none',
        `sms_error` TEXT DEFAULT NULL,
        `email_error` TEXT DEFAULT NULL,
        `is_read` TINYINT(1) DEFAULT 0,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_messages_recipient` (`recipient_type`, `recipient_id`),
        KEY `idx_messages_sender` (`sender_type`, `sender_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Add any missing columns to messages
    $existingMsgCols = array_column($database->fetchAll("SHOW COLUMNS FROM `messages`"), 'Field');
    $msgColMigrations = [
        'sender_type'   => "ALTER TABLE `messages` ADD COLUMN `sender_type` ENUM('admin','osy') NOT NULL DEFAULT 'admin' AFTER `id`",
        'recipient_type' => "ALTER TABLE `messages` ADD COLUMN `recipient_type` ENUM('admin','osy') NOT NULL DEFAULT 'osy' AFTER `sender_id`",
        'recipient_id'  => "ALTER TABLE `messages` ADD COLUMN `recipient_id` int(11) NOT NULL DEFAULT 0 AFTER `recipient_type`",
        'sms_status'    => "ALTER TABLE `messages` ADD COLUMN `sms_status` ENUM('none','pending','success','failed') DEFAULT 'none' AFTER `message`",
        'email_status'  => "ALTER TABLE `messages` ADD COLUMN `email_status` ENUM('none','pending','success','failed') DEFAULT 'none' AFTER `sms_status`",
        'sms_error'     => "ALTER TABLE `messages` ADD COLUMN `sms_error` TEXT DEFAULT NULL AFTER `email_status`",
        'email_error'   => "ALTER TABLE `messages` ADD COLUMN `email_error` TEXT DEFAULT NULL AFTER `sms_error`",
        'is_read'       => "ALTER TABLE `messages` ADD COLUMN `is_read` TINYINT(1) DEFAULT 0 AFTER `email_error`",
    ];
    foreach ($msgColMigrations as $col => $sql) {
        if (!in_array($col, $existingMsgCols)) {
            $conn->query($sql);
        }
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `attachments` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `entity_type` enum('message','notification') NOT NULL,
        `entity_id` int(11) NOT NULL,
        `original_name` varchar(255) NOT NULL,
        `stored_name` varchar(255) NOT NULL,
        `mime_type` varchar(100) NOT NULL,
        `file_size` int(11) NOT NULL,
        `uploaded_by` int(11) NOT NULL,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_attachment_entity` (`entity_type`,`entity_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 2. users table – extend RBAC fields and workflows ───────────────────────
    $existingUserCols = array_column($database->fetchAll("SHOW COLUMNS FROM `users`"), 'Field');
    $roleColumn = $database->fetchOne("SHOW COLUMNS FROM `users` LIKE 'role'");
    if ($roleColumn && strpos($roleColumn['Type'], 'lydo') === false) {
        $conn->query("ALTER TABLE `users` MODIFY `role` ENUM('admin','lydo','sk_chairman','youth','employer','training_provider') DEFAULT 'lydo'");
    }

    if (!in_array('status', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `status` ENUM('Active','Pending','Declined','Suspended','Action Required') DEFAULT 'Active' AFTER `is_active`");
    }

    // Keep the users.status enum aligned with the states the SK Chairman verification
    // screens can write. Without 'Action Required', "Return for Correction" writes are
    // rejected/truncated by MySQL and the youth is left unable to log back in to fix
    // and resubmit their profile.
    $userStatusColumn = $database->fetchOne("SHOW COLUMNS FROM `users` LIKE 'status'");
    if ($userStatusColumn && stripos($userStatusColumn['Type'], 'action required') === false) {
        $conn->query("ALTER TABLE `users` MODIFY `status` ENUM('Active','Pending','Declined','Suspended','Action Required') DEFAULT 'Active'");
    }

    if (!in_array('barangay', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `barangay` varchar(100) DEFAULT NULL AFTER `status`");
    }

    if (!in_array('provider_type', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `provider_type` ENUM('employer','training_provider') DEFAULT NULL AFTER `barangay`");
    }

    if (!in_array('official_provider_key', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `official_provider_key` VARCHAR(20) DEFAULT NULL AFTER `provider_type`");
    }

    $officialProviderIndex = $database->fetchOne(
        "SHOW INDEX FROM `users` WHERE Key_name = 'uq_official_provider_key'"
    );
    if (!$officialProviderIndex) {
        $conn->query("ALTER TABLE `users` ADD UNIQUE KEY `uq_official_provider_key` (`official_provider_key`)");
    }

    if (!in_array('provider_document_path', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `provider_document_path` TEXT DEFAULT NULL AFTER `provider_type`");
    } else {
        $providerDocumentColumn = $database->fetchOne("SHOW COLUMNS FROM `users` LIKE 'provider_document_path'");
        if ($providerDocumentColumn && stripos($providerDocumentColumn['Type'], 'text') === false) {
            $conn->query("ALTER TABLE `users` MODIFY COLUMN `provider_document_path` TEXT DEFAULT NULL");
        }
    }

    if (!in_array('phone', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `phone` varchar(20) DEFAULT NULL AFTER `email`");
    }

    if (!in_array('image_path', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `image_path` varchar(255) DEFAULT NULL");
    }

    if (!in_array('email_verified_at', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `email_verified_at` datetime DEFAULT NULL AFTER `phone`");
    }

    if (!in_array('phone_verified_at', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `phone_verified_at` datetime DEFAULT NULL AFTER `email_verified_at`");
    }

    if (!in_array('temp_password_required', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `temp_password_required` TINYINT(1) DEFAULT 0 AFTER `provider_document_path`");
    }

    if (!in_array('approval_remark', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `approval_remark` TEXT DEFAULT NULL AFTER `temp_password_required`");
    }

    if (!in_array('created_by', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `created_by` int(11) DEFAULT NULL AFTER `approval_remark`");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS `user_role_profiles` (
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

    $providerMigrationInTransaction = true;
    $database->beginTransaction();

    $officialProviderAccounts = [
        'peso' => [
            'username' => 'PESO',
            'email' => 'dummyseeker22+peso@gmail.com',
            'fullname' => 'PESO',
            'role' => 'employer',
            'provider_type' => 'employer',
            'organization_name' => 'Public Employment Service Office',
            'office_function' => 'Public employment services',
            'office_services' => 'Provides job matching, employment referrals, career guidance, and applicant assistance. PESO manages job opportunities.',
        ],
        'tesda' => [
            'username' => 'TESDA',
            'email' => 'dummyseeker22+tesda@gmail.com',
            'fullname' => 'TESDA',
            'role' => 'training_provider',
            'provider_type' => 'training_provider',
            'organization_name' => 'Technical Education and Skills Development Authority',
            'office_designation' => 'Technical-vocational education and training authority',
            'office_services' => 'Provides technical-vocational education and training, assessment, and certification services. TESDA manages vocational training opportunities.',
        ],
    ];
    foreach ($officialProviderAccounts as $providerKey => $account) {
        $existingOfficial = $database->fetchOne(
            'SELECT id, role FROM users WHERE official_provider_key = ? LIMIT 1',
            [$providerKey],
            's'
        );
        if ($existingOfficial && $existingOfficial['role'] !== $account['role']) {
            throw new RuntimeException('The official provider key "' . $providerKey . '" is assigned to the wrong role.');
        }
        if (!$existingOfficial) {
            $existingByIdentity = $database->fetchOne(
                'SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1',
                [$account['username'], $account['email']],
                'ss'
            );
            if ($existingByIdentity) {
                throw new RuntimeException('The configured official provider username or email already belongs to another account.');
            }
            $initialPassword = strtoupper($providerKey) . '-' . strtoupper(bin2hex(random_bytes(6))) . '!';
            $database->execute(
                "INSERT INTO users
                    (username, email, password, fullname, role, is_active, status, provider_type, official_provider_key, temp_password_required, created_at)
                 VALUES (?, ?, ?, ?, ?, 1, 'Active', ?, ?, 1, NOW())",
                [
                    $account['username'],
                    $account['email'],
                    password_hash($initialPassword, PASSWORD_BCRYPT),
                    $account['fullname'],
                    $account['role'],
                    $account['provider_type'],
                    $providerKey,
                ],
                'sssssss'
            );
            $existingOfficial = ['id' => $database->lastInsertId(), 'role' => $account['role']];
            echo strtoupper($providerKey) . " account created. Initial password: " . $initialPassword . PHP_EOL;
        } else {
            $database->execute(
                "UPDATE users SET username = ?, email = ?, fullname = ?, status = 'Active', is_active = 1, provider_type = ? WHERE id = ?",
                [
                    $account['username'],
                    $account['email'],
                    $account['fullname'],
                    $account['provider_type'],
                    (int) $existingOfficial['id'],
                ],
                'ssssi'
            );
        }
        $officialProviderAccounts[$providerKey]['id'] = (int) $existingOfficial['id'];
        $database->execute(
            "INSERT INTO user_role_profiles (user_id, role, organization_name, organization_address)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE role = VALUES(role), organization_name = VALUES(organization_name)",
            [
                (int) $existingOfficial['id'],
                $account['role'],
                $account['organization_name'],
                'Panaon',
            ],
            'isss'
        );
        if ($providerKey === 'peso') {
            $database->execute(
                "UPDATE user_role_profiles
                 SET organization_name = ?, industry = ?, hiring_focus = ?, accreditation = NULL,
                     training_specializations = NULL
                 WHERE user_id = ? AND role = 'employer'",
                [
                    $account['organization_name'],
                    $account['office_function'],
                    $account['office_services'],
                    (int) $existingOfficial['id'],
                ],
                'sssi'
            );
        } else {
            $database->execute(
                "UPDATE user_role_profiles
                 SET organization_name = ?, accreditation = ?, training_specializations = ?, industry = NULL,
                     hiring_focus = NULL
                 WHERE user_id = ? AND role = 'training_provider'",
                [
                    $account['organization_name'],
                    $account['office_designation'],
                    $account['office_services'],
                    (int) $existingOfficial['id'],
                ],
                'sssi'
            );
        }
    }

    $providerTransferTables = [
        'opportunities' => ['provider_id', 'created_by'],
        'notifications' => ['created_by', 'recipient_id'],
        'notification_templates' => ['created_by'],
        'notification_groups' => ['created_by'],
        'audit_logs' => ['actor_id'],
        'user_login_events' => ['user_id'],
        'user_2fa_codes' => ['user_id'],
    ];
    $existingTables = [];
    foreach ($database->fetchAll('SHOW TABLES') as $tableRow) {
        $tableName = (string) reset($tableRow);
        $existingTables[] = strtolower($tableName);
    }
    foreach ($officialProviderAccounts as $providerKey => $account) {
        $replacementId = (int) $account['id'];
        $oldProviders = $database->fetchAll(
            "SELECT id FROM users WHERE role = ? AND (official_provider_key IS NULL OR official_provider_key <> ?)",
            [$account['role'], $providerKey],
            'ss'
        );
        foreach ($oldProviders as $oldProvider) {
            $oldId = (int) $oldProvider['id'];
            foreach ($providerTransferTables as $table => $columns) {
                if (!in_array(strtolower($table), $existingTables, true)) {
                    continue;
                }
                foreach ($columns as $column) {
                    if ($table === 'opportunities' && $column === 'created_by') {
                        $database->execute("UPDATE opportunities SET created_by = ? WHERE created_by = ?", [$replacementId, $oldId], 'ii');
                    } elseif ($table === 'notifications' && $column === 'recipient_id') {
                        $database->execute("UPDATE notifications SET recipient_id = ? WHERE recipient_type = 'Specific' AND recipient_id = ?", [$replacementId, $oldId], 'ii');
                    } else {
                        $database->execute("UPDATE {$table} SET {$column} = ? WHERE {$column} = ?", [$replacementId, $oldId], 'ii');
                    }
                }
            }
            if (in_array('user_role_profiles', $existingTables, true)) {
                $database->execute('DELETE FROM user_role_profiles WHERE user_id = ?', [$oldId], 'i');
            }
            if (in_array('notification_reads', $existingTables, true)) {
                $database->execute('DELETE FROM notification_reads WHERE user_id = ?', [$oldId], 'i');
            }
            if (in_array('push_notification_deliveries', $existingTables, true)) {
                $database->execute('DELETE FROM push_notification_deliveries WHERE user_id = ?', [$oldId], 'i');
            }
            if (in_array('push_subscriptions', $existingTables, true)) {
                $database->execute('DELETE FROM push_subscriptions WHERE user_id = ?', [$oldId], 'i');
            }
            $database->execute('DELETE FROM users WHERE id = ?', [$oldId], 'i');
        }
    }

    // Keep a single municipal LYDO account. Reassign records owned or created
    // by legacy LYDO accounts before removing those accounts.
    $primaryLydo = $database->fetchOne(
        "SELECT id FROM users WHERE username = 'admin1' AND role IN ('lydo', 'admin') LIMIT 1"
    );
    if (!$primaryLydo) {
        throw new RuntimeException('The primary LYDO account admin1 was not found.');
    }
    $primaryLydoId = (int) $primaryLydo['id'];
    $legacyLydoIds = $database->fetchAll(
        "SELECT id FROM users WHERE role IN ('lydo', 'admin') AND id <> ?",
        [$primaryLydoId],
        'i'
    );
    $lydoTransferTables = [
        'osy_profiles' => ['created_by', 'approved_by'],
        'opportunities' => ['created_by', 'provider_id'],
        'notifications' => ['created_by'],
        'notification_templates' => ['created_by'],
        'notification_groups' => ['created_by'],
        'audit_logs' => ['actor_id'],
        'user_login_events' => ['user_id'],
        'messages' => ['sender_id', 'recipient_id'],
    ];
    foreach ($legacyLydoIds as $legacyLydo) {
        $legacyLydoId = (int) $legacyLydo['id'];
        foreach ($lydoTransferTables as $table => $columns) {
            if (!in_array(strtolower($table), $existingTables, true)) {
                continue;
            }
            foreach ($columns as $column) {
                if ($table === 'messages' && $column === 'sender_id') {
                    $database->execute(
                        "UPDATE messages SET sender_id = ? WHERE sender_id = ? AND sender_type = 'admin'",
                        [$primaryLydoId, $legacyLydoId],
                        'ii'
                    );
                } elseif ($table === 'messages' && $column === 'recipient_id') {
                    $database->execute(
                        "UPDATE messages SET recipient_id = ? WHERE recipient_id = ? AND recipient_type = 'admin'",
                        [$primaryLydoId, $legacyLydoId],
                        'ii'
                    );
                } elseif ($table === 'opportunities' && $column === 'provider_id') {
                    $database->execute(
                        "UPDATE opportunities SET provider_id = ? WHERE provider_id = ? AND provider_id IS NOT NULL",
                        [$primaryLydoId, $legacyLydoId],
                        'ii'
                    );
                } else {
                    $database->execute(
                        "UPDATE {$table} SET {$column} = ? WHERE {$column} = ?",
                        [$primaryLydoId, $legacyLydoId],
                        'ii'
                    );
                }
            }
        }
        if (in_array('user_role_profiles', $existingTables, true)) {
            $database->execute('DELETE FROM user_role_profiles WHERE user_id = ?', [$legacyLydoId], 'i');
        }
        if (in_array('notification_reads', $existingTables, true)) {
            $database->execute('DELETE FROM notification_reads WHERE user_id = ?', [$legacyLydoId], 'i');
        }
        if (in_array('push_notification_deliveries', $existingTables, true)) {
            $database->execute('DELETE FROM push_notification_deliveries WHERE user_id = ?', [$legacyLydoId], 'i');
        }
        if (in_array('push_subscriptions', $existingTables, true)) {
            $database->execute('DELETE FROM push_subscriptions WHERE user_id = ?', [$legacyLydoId], 'i');
        }
        if (in_array('user_2fa_codes', $existingTables, true)) {
            $database->execute('DELETE FROM user_2fa_codes WHERE user_id = ?', [$legacyLydoId], 'i');
        }
        $database->execute('DELETE FROM users WHERE id = ?', [$legacyLydoId], 'i');
    }

    $database->execute(
        "UPDATE users SET username = 'admin1', email = 'admin1@civichorizon.ph',
            role = 'lydo', status = 'Active', is_active = 1
         WHERE id = ?",
        [$primaryLydoId],
        'i'
    );
    $database->commit();
    $providerMigrationInTransaction = false;

    if (!in_array('updated_at', $existingUserCols)) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`");
    }

    // Contact details belong to the user account. Preserve legacy profile
    // values for rollback/audit, backfill only missing account values, then
    // remove the duplicate profile columns.
    $conn->query("CREATE TABLE IF NOT EXISTS `osy_profile_contact_archive` (
        `profile_id` int(11) NOT NULL,
        `created_by` int(11) DEFAULT NULL,
        `email` varchar(100) DEFAULT NULL,
        `phone` varchar(20) DEFAULT NULL,
        `archived_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`profile_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 3. osy_profiles table – add youth verification workflow fields ─────────
    $existingProfileCols = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_profiles`"), 'Field');

    if (in_array('email', $existingProfileCols, true) || in_array('phone', $existingProfileCols, true)) {
        $profileEmailSelect = in_array('email', $existingProfileCols, true) ? 'email' : 'NULL';
        $profilePhoneSelect = in_array('phone', $existingProfileCols, true) ? 'phone' : 'NULL';
        $conn->query("INSERT IGNORE INTO `osy_profile_contact_archive` (`profile_id`, `created_by`, `email`, `phone`)
                      SELECT `id`, `created_by`, {$profileEmailSelect}, {$profilePhoneSelect} FROM `osy_profiles`");

        if (in_array('email', $existingProfileCols, true)) {
            $conn->query("UPDATE `users` u INNER JOIN `osy_profiles` p ON p.created_by = u.id AND u.role = 'youth'
                          SET u.email = p.email
                          WHERE (u.email IS NULL OR u.email = '') AND p.email IS NOT NULL AND p.email <> ''");
        }
        if (in_array('phone', $existingProfileCols, true)) {
            $conn->query("UPDATE `users` u INNER JOIN `osy_profiles` p ON p.created_by = u.id AND u.role = 'youth'
                          SET u.phone = p.phone
                          WHERE (u.phone IS NULL OR u.phone = '') AND p.phone IS NOT NULL AND p.phone <> ''");
        }

        if (in_array('email', $existingProfileCols, true)) {
            $conn->query("ALTER TABLE `osy_profiles` DROP COLUMN `email`");
        }
        if (in_array('phone', $existingProfileCols, true)) {
            $conn->query("ALTER TABLE `osy_profiles` DROP COLUMN `phone`");
        }
    }

    // Keep the official youth profiling fields available on older databases.
    $profileColMigrations = [
        'suffix' => "ALTER TABLE `osy_profiles` ADD COLUMN `suffix` varchar(20) DEFAULT NULL AFTER `last_name`",
        'province' => "ALTER TABLE `osy_profiles` ADD COLUMN `province` varchar(100) DEFAULT NULL AFTER `barangay`",
        'municipality' => "ALTER TABLE `osy_profiles` ADD COLUMN `municipality` varchar(100) DEFAULT NULL AFTER `province`",
        'purok' => "ALTER TABLE `osy_profiles` ADD COLUMN `purok` varchar(255) DEFAULT NULL AFTER `municipality`",
        'occupation' => "ALTER TABLE `osy_profiles` ADD COLUMN `occupation` varchar(255) DEFAULT NULL AFTER `education_level`",
    ];
    foreach ($profileColMigrations as $col => $sql) {
        if (!in_array($col, $existingProfileCols, true)) {
            $conn->query($sql);
        }
    }

    if (!in_array('verification_status', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `verification_status` ENUM('Drafting','Pending','Verified','Rejected','Action Required','Declined') DEFAULT 'Drafting' AFTER `registration_status`");
    }

    // Keep the database enum aligned with the verification states used by the
    // review screens, including older installations created before these states.
    $verificationStatusColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'verification_status'");
    if ($verificationStatusColumn && (stripos($verificationStatusColumn['Type'], 'rejected') === false || stripos($verificationStatusColumn['Type'], 'declined') === false)) {
        $conn->query("ALTER TABLE `osy_profiles` MODIFY `verification_status` ENUM('Drafting','Pending','Verified','Rejected','Action Required','Declined') DEFAULT 'Drafting'");
    }

    if (!in_array('verification_remark', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `verification_remark` TEXT DEFAULT NULL AFTER `verification_status`");
    }

    if (!in_array('consent_accepted', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `consent_accepted` TINYINT(1) DEFAULT 0 AFTER `verification_remark`");
    }

    if (!in_array('identity_document_path', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `identity_document_path` TEXT DEFAULT NULL AFTER `consent_accepted`");
    } else {
        $identityDocumentColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'identity_document_path'");
        if ($identityDocumentColumn && stripos($identityDocumentColumn['Type'], 'text') === false) {
            $conn->query("ALTER TABLE `osy_profiles` MODIFY COLUMN `identity_document_path` TEXT DEFAULT NULL");
        }
    }

    if (!in_array('certificate_document_path', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `certificate_document_path` TEXT DEFAULT NULL AFTER `identity_document_path`");
    } else {
        $certificateDocumentColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'certificate_document_path'");
        if ($certificateDocumentColumn && stripos($certificateDocumentColumn['Type'], 'text') === false) {
            $conn->query("ALTER TABLE `osy_profiles` MODIFY COLUMN `certificate_document_path` TEXT DEFAULT NULL");
        }
    }

    if (!in_array('approved_by', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `approved_by` int(11) DEFAULT NULL AFTER `identity_document_path`");
    }

    if (!in_array('approved_at', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `approved_at` datetime DEFAULT NULL AFTER `approved_by`");
    }

    if (!in_array('barangay_id', $existingProfileCols)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `barangay_id` int(11) DEFAULT NULL AFTER `barangay`");
    }

    // ── 4. notifications table – support specific recipients ────────────────────
    $existingNotifCols = array_column($database->fetchAll("SHOW COLUMNS FROM `notifications`"), 'Field');

    // Rename user_id to created_by if needed
    if (in_array('user_id', $existingNotifCols) && !in_array('created_by', $existingNotifCols)) {
        $conn->query("ALTER TABLE `notifications` CHANGE `user_id` `created_by` int(11) DEFAULT NULL");
    } elseif (!in_array('created_by', $existingNotifCols)) {
        $conn->query("ALTER TABLE `notifications` ADD COLUMN `created_by` int(11) DEFAULT NULL AFTER `type`");
    }

    if (!in_array('recipient_id', $existingNotifCols)) {
        $conn->query("ALTER TABLE `notifications` ADD COLUMN `recipient_id` int(11) DEFAULT NULL AFTER `recipient_type`");
    }

    if (!in_array('recipient_type', $existingNotifCols)) {
        $conn->query("ALTER TABLE `notifications` ADD COLUMN `recipient_type` ENUM('All','OSY','Specific') DEFAULT 'All' AFTER `type`");
    }
    $recipientTypeColumn = $database->fetchOne("SHOW COLUMNS FROM `notifications` LIKE 'recipient_type'");
    if ($recipientTypeColumn && stripos((string) $recipientTypeColumn['Type'], "'Role'") === false) {
        $conn->query("ALTER TABLE `notifications`
            MODIFY COLUMN `recipient_type` ENUM('All','OSY','Specific','Role') DEFAULT 'All'");
    }
    $notificationTypeColumn = $database->fetchOne("SHOW COLUMNS FROM `notifications` LIKE 'type'");
    if ($notificationTypeColumn && stripos((string) $notificationTypeColumn['Type'], "'AI_Credit'") === false) {
        $conn->query("ALTER TABLE `notifications`
            MODIFY COLUMN `type` ENUM('Opportunity','Match','System','Reminder','AI_Credit') DEFAULT 'System'");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `notification_role_recipients` (
        `notification_id` int(11) NOT NULL,
        `role` varchar(32) NOT NULL,
        PRIMARY KEY (`notification_id`, `role`),
        KEY `idx_notification_role` (`role`),
        CONSTRAINT `fk_notification_role_notification`
            FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS `notification_groups` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `name` varchar(255) NOT NULL,
        `created_by` int(11) NOT NULL,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS `group_members` (
        `group_id` int(11) NOT NULL,
        `osy_id` int(11) NOT NULL,
        PRIMARY KEY (`group_id`, `osy_id`),
        CONSTRAINT `fk_group_members_group`
            FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS `notification_group_users` (
        `group_id` int(11) NOT NULL,
        `user_id` int(11) NOT NULL,
        PRIMARY KEY (`group_id`, `user_id`),
        KEY `idx_notification_group_user` (`user_id`),
        CONSTRAINT `fk_notification_group_user_group`
            FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_notification_group_user_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 5. audit_logs table – create action history ─────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `audit_logs` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `actor_id` int(11) DEFAULT NULL,
        `actor_role` varchar(50) DEFAULT NULL,
        `action` varchar(255) NOT NULL,
        `target_type` varchar(100) DEFAULT NULL,
        `target_id` int(11) DEFAULT NULL,
        `metadata` text DEFAULT NULL,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_audit_actor` (`actor_id`),
        KEY `idx_audit_target` (`target_type`, `target_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 6. notification_templates – fix missing columns ────────────────────────
    $existingTmplCols = array_column($database->fetchAll("SHOW COLUMNS FROM `notification_templates`"), 'Field');
    $tmplColMigrations = [
        'subject'    => "ALTER TABLE `notification_templates` ADD COLUMN `subject` varchar(255) DEFAULT NULL AFTER `name`",
        'type'       => "ALTER TABLE `notification_templates` ADD COLUMN `type` ENUM('SMS','Email','SMS/Email') DEFAULT 'SMS' AFTER `body`",
        'created_by' => "ALTER TABLE `notification_templates` ADD COLUMN `created_by` int(11) DEFAULT NULL AFTER `type`",
        'updated_at' => "ALTER TABLE `notification_templates` ADD COLUMN `updated_at` datetime DEFAULT NULL AFTER `created_at`",
    ];
    foreach ($tmplColMigrations as $col => $sql) {
        if (!in_array($col, $existingTmplCols)) {
            $conn->query($sql);
        }
    }

    // ── 6a. notification_reads table – add per-user read tracking ─────────────
    $existingNotifReadTable = $database->fetchAll("SHOW TABLES LIKE 'notification_reads'");
    if (empty($existingNotifReadTable)) {
        $conn->query("CREATE TABLE IF NOT EXISTS `notification_reads` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `push_notification_deliveries` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 7. opportunities – extra columns ──────────────────────────────────────
    $oppCols = array_column($database->fetchAll("SHOW COLUMNS FROM `opportunities`"), 'Field');
    $oppColMigrations = [
        'employment_type'   => "ALTER TABLE `opportunities` ADD COLUMN `employment_type` varchar(50) DEFAULT NULL AFTER `type`",
        'work_schedule'     => "ALTER TABLE `opportunities` ADD COLUMN `work_schedule` varchar(50) DEFAULT NULL AFTER `employment_type`",
        'experience_req'    => "ALTER TABLE `opportunities` ADD COLUMN `experience_req` varchar(50) DEFAULT NULL AFTER `work_schedule`",
        'training_provider' => "ALTER TABLE `opportunities` ADD COLUMN `training_provider` varchar(255) DEFAULT NULL AFTER `experience_req`",
        'duration'          => "ALTER TABLE `opportunities` ADD COLUMN `duration` varchar(100) DEFAULT NULL AFTER `training_provider`",
        'modality'          => "ALTER TABLE `opportunities` ADD COLUMN `modality` varchar(100) DEFAULT NULL AFTER `duration`",
        'provider_id'       => "ALTER TABLE `opportunities` ADD COLUMN `provider_id` int(11) DEFAULT NULL AFTER `created_by`",
    ];
    foreach ($oppColMigrations as $col => $sql) {
        if (!in_array($col, $oppCols)) {
            $conn->query($sql);
        }
    }
    $opportunityTypeColumn = $database->fetchOne("SHOW COLUMNS FROM `opportunities` LIKE 'type'");
    $opportunityColType = (string) ($opportunityTypeColumn['Type'] ?? '');
    if ($opportunityTypeColumn && stripos($opportunityColType, 'enum') !== false) {
        $conn->query("ALTER TABLE `opportunities` MODIFY COLUMN `type` VARCHAR(100) NOT NULL");
    }
    $opportunityStatusColumn = $database->fetchOne("SHOW COLUMNS FROM `opportunities` LIKE 'status'");
    $opportunityStatusType = (string) ($opportunityStatusColumn['Type'] ?? '');
    if (
        $opportunityStatusColumn
        && (
            strpos($opportunityStatusType, "'Training Started'") === false
            || strpos($opportunityStatusType, "'Training Completed'") === false
        )
    ) {
        $conn->query("ALTER TABLE `opportunities`
            MODIFY COLUMN `status` ENUM('Open','Closed','Pending','Training Started','Training Completed')
            DEFAULT 'Open'");
    }

    // ── 8. osy_matches – AI insights column ──────────────────────────────────
    $matchCols = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_matches`"), 'Field');
    if (!in_array('ai_insight', $matchCols)) {
        $conn->query("ALTER TABLE `osy_matches` ADD COLUMN `ai_insight` TEXT DEFAULT NULL AFTER `notes`");
    }
    $matchStatusColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_matches` LIKE 'status'");
    $matchStatusType = (string) ($matchStatusColumn['Type'] ?? '');
    if (
        $matchStatusColumn
        && (
            strpos($matchStatusType, "'Cancelled'") === false
            || strpos($matchStatusType, "'Training Started'") === false
            || strpos($matchStatusType, "'Training Completed'") === false
        )
    ) {
        $conn->query("ALTER TABLE `osy_matches`
            MODIFY COLUMN `status` ENUM('Pending','Accepted','Rejected','Cancelled','Training Started','Training Completed','In Progress','Completed','Hired','Fired')
            DEFAULT 'Pending'");
    }

    // ── 7. Seed sample notification templates if none exist ───────────────────
    $tmplCount = $database->fetchOne("SELECT COUNT(*) as cnt FROM `notification_templates`");
    if (($tmplCount['cnt'] ?? 0) == 0) {
        $conn->query("INSERT INTO `notification_templates` (`name`, `subject`, `body`, `type`, `created_by`, `created_at`) VALUES
            ('Training Invitation', 'New Training Opportunity for You!', 'Hi {{name}}, maganda na balita! Nahanap kami ng training na para sa inyong skills: {{opportunity}}. Pumunta na sa Barangay Hall para mag-enroll. Salamat!', 'SMS/Email', 1, NOW()),
            ('Job Match Alert', 'Job Opportunity Found!', 'Hello {{name}}, isang bagong trabaho sa {{company}} ay nagrekomenda para sa iyo batay sa iyong skills. Mag-apply na ngayon sa pamamagitan ng aming Opportunity Hub!', 'Email', 1, NOW()),
            ('Registration Confirmation', NULL, 'Hi {{name}}, matagumpay na na-register ang inyong profile sa Municipal OSY Program. Ikaw na ay bahagi na ng aming Skills Matching System. Maraming salamat!', 'SMS', 1, NOW()),
            ('Skill Upgrade Suggestion', 'Upskill Recommendation', 'Hi {{name}}, ang pagkumpleto ng {{course}} course ay magpapataas ng iyong match score ng {{percentage}}%. Bisitahin ang Barangay Hall para sa detalye!', 'Email', 1, NOW()),
            ('Deadline Reminder', 'Application Deadline Soon!', 'Hi {{name}}, ang deadline para sa {{opportunity}} ay malapit na. Huwag palampasin ang pagkakataong ito! Makipag-ugnayan sa aming tanggapan agad.', 'SMS/Email', 1, NOW()),
            ('Employment Congratulations', 'Congratulations on Your Employment!', 'Maligayang Bati, {{name}}! Matagumpay kang natanggap bilang empleyado. Ito ay bunga ng iyong pagsisikap at ng iyong pagsali sa aming OSY Program. Patuloy kang lumago!', 'SMS/Email', 1, NOW())
        ");
    }

    // ── 7. Seed sample notifications if none exist ────────────────────────────
    $notifCount = $database->fetchOne("SELECT COUNT(*) as cnt FROM `notifications`");
    if (($notifCount['cnt'] ?? 0) == 0) {
        $conn->query("INSERT INTO `notifications` (`title`, `message`, `type`, `recipient_type`, `status`, `created_by`, `created_at`) VALUES
            ('New Opportunity Posted', 'TESDA NCII Welding training is now available with 15 slots. Qualified candidates will be notified.', 'Opportunity', 'OSY', 'Sent', 1, NOW()),
            ('Skills Match Found', 'You have been matched with a job opportunity in Logistics!', 'Match', 'Specific', 'Sent', 1, NOW()),
            ('Training Started', 'Congratulations! You have been enrolled in the Basic Web Design course.', 'System', 'Specific', 'Read', 1, NOW()),
            ('Application Deadline Reminder', 'STEM University Grant applications close in 5 days. Apply now!', 'Reminder', 'OSY', 'Sent', 1, NOW())
        ");
    }

    // ── 8. ai_usage_log table – track Gemini API usage ─────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `ai_usage_log` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `endpoint` varchar(100) NOT NULL DEFAULT 'generateContent',
        `model` varchar(100) DEFAULT NULL,
        `prompt_tokens` int(11) DEFAULT 0,
        `response_tokens` int(11) DEFAULT 0,
        `total_tokens` int(11) DEFAULT 0,
        `http_status` int(5) DEFAULT 200,
        `success` tinyint(1) DEFAULT 1,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_ai_usage_date` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 9. Merge admin → lydo role ────────────────────────────────────────────
    $adminCount = $database->fetchOne("SELECT COUNT(*) as cnt FROM users WHERE role = 'admin'");
    if (($adminCount['cnt'] ?? 0) > 0) {
        $conn->query("UPDATE users SET role = 'lydo' WHERE role = 'admin'");
    }

    // ── 10. user_security_settings table ──────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `user_security_settings` (
        `user_id` int(11) NOT NULL,
        `two_factor_enabled` tinyint(1) NOT NULL DEFAULT 1,
        `alert_email_enabled` tinyint(1) NOT NULL DEFAULT 1,
        `last_password_changed_at` datetime DEFAULT NULL,
        `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`user_id`),
        CONSTRAINT `fk_user_security_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("INSERT IGNORE INTO user_security_settings (user_id, two_factor_enabled, alert_email_enabled)
                  SELECT id, 1, 1 FROM users");

    // ── 11. user_password_history table ───────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `user_password_history` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `password_hash` varchar(255) NOT NULL,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_password_history_user` (`user_id`),
        CONSTRAINT `fk_password_history_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Backfill password history for existing users (one record each)
    $conn->query("INSERT INTO user_password_history (user_id, password_hash, created_at)
                  SELECT u.id, u.password, NOW()
                  FROM users u
                  WHERE NOT EXISTS (
                    SELECT 1 FROM user_password_history h WHERE h.user_id = u.id
                  )");

    // ── 12. user_2fa_codes table ──────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `user_2fa_codes` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `otp_hash` varchar(255) NOT NULL,
        `expires_at` datetime NOT NULL,
        `attempts` int(11) NOT NULL DEFAULT 0,
        `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
        `consumed_at` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_user_2fa_user` (`user_id`),
        KEY `idx_user_2fa_active` (`user_id`, `consumed_at`, `expires_at`),
        CONSTRAINT `fk_user_2fa_codes_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 13. user_login_events table ───────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS `user_login_events` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_id` int(11) NOT NULL,
        `ip_address` varchar(45) DEFAULT NULL,
        `user_agent` varchar(1000) DEFAULT NULL,
        `login_at` datetime DEFAULT CURRENT_TIMESTAMP,
        `login_result` enum('success','failed') NOT NULL,
        `failure_reason` varchar(255) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `idx_user_login_events_user` (`user_id`),
        KEY `idx_user_login_events_result` (`login_result`),
        CONSTRAINT `fk_user_login_events_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // ── 14. youth_barangay_transfers ──────────────────────────────────────
    // A transfer is kept separate from the youth profile until the receiving
    // barangay's SK Chairman has reviewed it. This prevents a youth from
    // disappearing from the old registry before the destination accepts them.
    $conn->query("CREATE TABLE IF NOT EXISTS `youth_barangay_transfers` (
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
        KEY `idx_transfer_destination` (`to_barangay`, `status`),
        KEY `idx_transfer_profile` (`profile_id`, `status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Keep the detailed street/purok address entered during youth registration.
    $profileColumns = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_profiles`"), 'Field');
    if (!in_array('address', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `address` varchar(255) DEFAULT NULL AFTER `barangay`");
        $profileColumns[] = 'address';
    }
    if (!in_array('suffix', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `suffix` varchar(20) DEFAULT NULL AFTER `last_name`");
        $profileColumns[] = 'suffix';
    }
    if (!in_array('province', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `province` varchar(100) DEFAULT NULL AFTER `barangay`");
        $profileColumns[] = 'province';
    }
    if (!in_array('municipality', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `municipality` varchar(100) DEFAULT NULL AFTER `province`");
        $profileColumns[] = 'municipality';
    }
    if (!in_array('purok', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `purok` varchar(255) DEFAULT NULL AFTER `municipality`");
        $profileColumns[] = 'purok';
    }
    if (!in_array('occupation', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `occupation` varchar(150) DEFAULT NULL AFTER `engagement_status`");
        $profileColumns[] = 'occupation';
    }
    $conn->query("UPDATE `osy_profiles` SET `province` = 'Misamis Occidental' WHERE `province` IS NULL OR `province` = ''");
    $conn->query("UPDATE `osy_profiles` SET `municipality` = 'Panaon' WHERE `municipality` IS NULL OR `municipality` = ''");
    if (in_array('address', $profileColumns, true)) {
        $conn->query("UPDATE `osy_profiles` SET `purok` = `address` WHERE (`purok` IS NULL OR `purok` = '') AND `address` IS NOT NULL AND `address` != ''");
    }
    $profilesForPurokCleanup = $database->fetchAll("SELECT id, purok, address, barangay FROM `osy_profiles`");
    foreach ($profilesForPurokCleanup as $profile) {
        $sourcePurok = trim((string) ($profile['purok'] ?? ($profile['address'] ?? '')));
        $normalizedPurok = Location::normalizePurok($sourcePurok, (string) ($profile['barangay'] ?? ''));
        if ($normalizedPurok !== $sourcePurok) {
            $database->execute(
                "UPDATE `osy_profiles` SET `purok` = ?, `address` = ? WHERE `id` = ?",
                [$normalizedPurok, $normalizedPurok, (int) $profile['id']],
                'ssi'
            );
        }
    }
    if (!in_array('eligibility_status', $profileColumns, true)) {
        $conn->query("ALTER TABLE `osy_profiles` ADD COLUMN `eligibility_status` varchar(40) NOT NULL DEFAULT 'Eligible' AFTER `engagement_status`");
    }
    $conn->query(
        "UPDATE `osy_profiles`
         SET `eligibility_status` = CASE
             WHEN `date_of_birth` IS NOT NULL AND `date_of_birth` <= DATE_SUB(CURDATE(), INTERVAL 31 YEAR)
                 THEN 'Youth Eligibility Ended'
             ELSE 'Eligible'
         END
         WHERE `date_of_birth` IS NOT NULL"
    );
    // Ensure osy_profiles.status and users.status support all statuses including Deactivated
    $conn->query("ALTER TABLE `osy_profiles` MODIFY COLUMN `status` VARCHAR(50) DEFAULT 'Active'");
    $conn->query("UPDATE `osy_profiles` SET `status` = 'Deactivated' WHERE `status` = 'Inactive'");
    $conn->query("ALTER TABLE `users` MODIFY COLUMN `status` VARCHAR(50) DEFAULT 'Active'");
    $conn->query("UPDATE `users` SET `status` = 'Deactivated' WHERE `status` = 'Inactive'");
} catch (Exception $e) {
    if ($providerMigrationInTransaction) {
        $database->rollback();
        throw $e;
    }
    error_log('OSY Migration Error: ' . $e->getMessage());
}
