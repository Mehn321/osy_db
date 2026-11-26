<?php

/**
 * Schema and Migration Runner
 * 
 * Ensures all required tables and columns exist in the database.
 * Executed once during setup/deploy or when .schema_upgraded is missing.
 */

function ensureApplicationSchemaUpdated(Database $database, bool $force = false): void
{
    $schemaLockFile = dirname(__DIR__) . '/.schema_upgraded';
    if (!$force && file_exists($schemaLockFile)) {
        return;
    }

    try {
        $database->initializeSchema(dirname(__DIR__) . '/database_dump.sql');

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

        $notificationColumns = $database->fetchAll("SHOW COLUMNS FROM `notifications`");
        $notificationType = '';
        foreach ($notificationColumns as $column) {
            if (($column['Field'] ?? '') === 'recipient_type') {
                $notificationType = (string) ($column['Type'] ?? '');
                break;
            }
        }
        if ($notificationType !== '' && stripos($notificationType, "'Role'") === false) {
            $database->execute(
                "ALTER TABLE `notifications`
                 MODIFY COLUMN `recipient_type` ENUM('All','OSY','Specific','Role') DEFAULT 'All'"
            );
        }

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `notification_role_recipients` (
                `notification_id` int(11) NOT NULL,
                `role` varchar(32) NOT NULL,
                PRIMARY KEY (`notification_id`, `role`),
                KEY `idx_notification_role` (`role`),
                CONSTRAINT `fk_notification_role_notification`
                    FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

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

        $database->execute(
            "CREATE TABLE IF NOT EXISTS `application_migrations` (
                `migration_key` varchar(100) NOT NULL,
                `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`migration_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $migrationStarted = false;
        try {
            if ($database->beginTransaction()) {
                $migrationStarted = true;
                $migrationInserted = $database->execute(
                    "INSERT IGNORE INTO `application_migrations` (`migration_key`) VALUES (?)",
                    ['clear_non_youth_profile_account_links'],
                    's'
                );
                if ($migrationInserted > 0) {
                    $database->execute(
                        "UPDATE `osy_profiles` p
                         JOIN `users` u ON u.id = p.created_by
                         SET p.created_by = NULL
                         WHERE COALESCE(u.role, '') <> 'youth'"
                    );
                }
                $database->commit();
                $migrationStarted = false;
            }
        } catch (Throwable $e) {
            if ($migrationStarted) {
                $database->rollback();
            }
        }

        foreach ($notificationColumns as $column) {
            if (($column['Field'] ?? '') === 'type' && stripos((string) ($column['Type'] ?? ''), "'AI_Credit'") === false) {
                $database->execute(
                    "ALTER TABLE `notifications`
                     MODIFY COLUMN `type`
                     ENUM('Opportunity','Match','System','Reminder','AI_Credit') DEFAULT 'System'"
                );
            }
            if (($column['Field'] ?? '') === 'recipient_type' && stripos((string) ($column['Type'] ?? ''), "'Role'") === false) {
                $database->execute(
                    "ALTER TABLE `notifications`
                     MODIFY COLUMN `recipient_type`
                     ENUM('All','OSY','Specific','Role') DEFAULT 'All'"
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

        @file_put_contents($schemaLockFile, '1');
    } catch (Throwable $e) {
        error_log('ensureApplicationSchemaUpdated error: ' . $e->getMessage());
        if ($force) {
            throw $e;
        }
    }
}
