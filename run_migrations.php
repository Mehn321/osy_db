<?php

/**
 * run_migrations.php
 * Run this ONCE to fix all database schema issues.
 * It is safe to run multiple times (uses IF NOT EXISTS / column checks).
 */
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/includes/schema_updates.php';

$errors = [];
$success = [];

// ─── 0. Base application schema & tables ─────────────────────────────────────
try {
    ensureApplicationSchemaUpdated($database, true);
    $success[] = "✔ core application schema verified";
} catch (Throwable $e) {
    $errors[] = "✘ core application schema: " . $e->getMessage();
}

// ─── 0.1. Clear match scores for non-job opportunities ───────────────────────
try {
    $database->execute(
        "UPDATE osy_matches m
         JOIN opportunities o ON o.id = m.opportunity_id
        SET m.match_score = NULL, m.semantic_status = 'not_applicable', m.score_breakdown = NULL
         WHERE o.type <> 'Job Opening'
          AND (
              m.match_score IS NOT NULL
              OR m.semantic_status <> 'not_applicable'
              OR m.score_breakdown IS NOT NULL
          )"
    );
    $success[] = "✔ training opportunity match scores cleared";
} catch (Throwable $e) {
    $errors[] = "✘ training opportunity match scores: " . $e->getMessage();
}

// ─── 1. system_settings table ────────────────────────────────────────────────
try {
    $database->getConnection()->query("
        CREATE TABLE IF NOT EXISTS `system_settings` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `setting_key` varchar(100) NOT NULL UNIQUE,
            `setting_value` TEXT DEFAULT NULL,
            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
            `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $success[] = "✔ system_settings table OK";
} catch (Exception $e) {
    $errors[] = "✘ system_settings table: " . $e->getMessage();
}

// Seed default rows for system_settings
$defaultSettings = [
    'brevo_api_key'      => '',
    'brevo_sender_email' => '',
    'system_name'      => 'Youth Profiling System',
    'system_version'   => '1.0.0',
];
foreach ($defaultSettings as $key => $value) {
    try {
        $database->getConnection()->query(
            "INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) 
             VALUES ('" . $database->escape($key) . "', '" . $database->escape($value) . "')"
        );
    } catch (Exception $e) {
        $errors[] = "✘ system_settings seed ($key): " . $e->getMessage();
    }
}
$success[] = "✔ system_settings default rows seeded";

// ─── 2. Multiple certification/supporting documents ─────────────────────────
try {
    $database->getConnection()->query(
        "ALTER TABLE `osy_profiles` MODIFY COLUMN `identity_document_path` TEXT DEFAULT NULL"
    );
    $success[] = "✔ osy_profiles.identity_document_path supports multiple documents";
} catch (Exception $e) {
    $errors[] = "✘ osy_profiles document storage migration: " . $e->getMessage();
}

try {
    $certificateColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE 'certificate_document_path'");
    if (!$certificateColumn) {
        $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `certificate_document_path` TEXT DEFAULT NULL");
    }
    $success[] = "✔ osy_profiles.certificate_document_path is available";
} catch (Exception $e) {
    $errors[] = "✘ osy_profiles certificate document migration: " . $e->getMessage();
}

// ─── Purok/address normalization ─────────────────────────────────────────────
try {
    $profiles = $database->fetchAll("SELECT id, purok, address, barangay FROM `osy_profiles`");
    $normalizedCount = 0;
    foreach ($profiles as $profile) {
        $source = trim((string) ($profile['purok'] ?? ($profile['address'] ?? '')));
        $normalized = Location::normalizePurok($source, (string) ($profile['barangay'] ?? ''));
        if ($normalized !== $source) {
            $database->execute(
                "UPDATE `osy_profiles` SET `purok` = ?, `address` = ? WHERE `id` = ?",
                [$normalized, $normalized, (int) $profile['id']],
                'ssi'
            );
            $normalizedCount++;
        }
    }
    $success[] = "✔ Purok/address normalization completed ({$normalizedCount} profile(s) cleaned)";
} catch (Exception $e) {
    $errors[] = "✘ Purok/address normalization: " . $e->getMessage();
}

echo "<h2>Migration Results</h2>";
echo "<h3 style='color:green'>Success (" . count($success) . ")</h3><ul>";
foreach ($success as $s) echo "<li>$s</li>";
echo "</ul>";
if ($errors) {
    echo "<h3 style='color:red'>Errors (" . count($errors) . ")</h3><ul>";
    foreach ($errors as $e) echo "<li>$e</li>";
    echo "</ul>";
} else {
    echo "<p style='color:green;font-weight:bold'>All migrations completed successfully! You can delete this file now.</p>";
}
