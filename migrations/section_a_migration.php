<?php
/**
 * Migration for Section A enhancements
 */
require_once __DIR__ . '/../init.php';

echo "Running Section A migrations...\n";

// 1. Add columns to opportunities
$oppCols = [
    "ALTER TABLE `opportunities` ADD COLUMN `education_level` VARCHAR(100) DEFAULT NULL AFTER `certification`",
    "ALTER TABLE `opportunities` ADD COLUMN `course` VARCHAR(255) DEFAULT NULL AFTER `education_level`",
    "ALTER TABLE `opportunities` ADD COLUMN `experience_years` INT DEFAULT NULL AFTER `course`"
];
foreach ($oppCols as $sql) {
    try {
        $database->execute($sql);
        echo "✓ Opportunities column added\n";
    } catch (Exception $e) {
        echo "- Opportunities column already exists or skipped: " . $e->getMessage() . "\n";
    }
}

// 2. Add columns to osy_profiles
$profileCols = [
    "ALTER TABLE `osy_profiles` ADD COLUMN `course` VARCHAR(255) DEFAULT NULL AFTER `education_level`",
    "ALTER TABLE `osy_profiles` ADD COLUMN `experience_years` INT DEFAULT NULL AFTER `course`",
    "ALTER TABLE `osy_profiles` ADD COLUMN `preferred_employment_type` VARCHAR(50) DEFAULT NULL AFTER `experience_years`",
    "ALTER TABLE `osy_profiles` ADD COLUMN `certificates` TEXT DEFAULT NULL AFTER `preferred_employment_type`"
];
foreach ($profileCols as $sql) {
    try {
        $database->execute($sql);
        echo "✓ osy_profiles column added\n";
    } catch (Exception $e) {
        echo "- osy_profiles column already exists or skipped: " . $e->getMessage() . "\n";
    }
}

// 3. Add image_path to users table
try {
    $database->execute("ALTER TABLE `users` ADD COLUMN `image_path` VARCHAR(255) DEFAULT NULL AFTER `provider_document_path`");
    echo "✓ users image_path column added\n";
} catch (Exception $e) {
    echo "- users image_path already exists or skipped: " . $e->getMessage() . "\n";
}

// 4. Create push_subscriptions table
try {
    $database->execute("CREATE TABLE IF NOT EXISTS `push_subscriptions` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `endpoint` TEXT NOT NULL,
        `p256dh` VARCHAR(255) DEFAULT NULL,
        `auth` VARCHAR(255) DEFAULT NULL,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✓ push_subscriptions table created/ready\n";
} catch (Exception $e) {
    echo "- push_subscriptions table error: " . $e->getMessage() . "\n";
}

try {
    $database->execute("CREATE TABLE IF NOT EXISTS `push_notification_deliveries` (
        `notification_id` INT NOT NULL,
        `user_id` INT NOT NULL,
        `status` ENUM('processing', 'sent') NOT NULL DEFAULT 'processing',
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`notification_id`, `user_id`),
        KEY `idx_push_delivery_user` (`user_id`, `status`),
        CONSTRAINT `fk_push_delivery_notification`
            FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_push_delivery_user`
            FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    echo "✓ push_notification_deliveries table created/ready\n";
} catch (Exception $e) {
    echo "- push_notification_deliveries table error: " . $e->getMessage() . "\n";
}

try {
    $database->execute("ALTER TABLE `push_subscriptions` ADD COLUMN `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`");
    echo "✓ push_subscriptions updated_at column added\n";
} catch (Exception $e) {
    echo "- push_subscriptions updated_at already exists or skipped: " . $e->getMessage() . "\n";
}

echo "Section A migration complete.\n";
