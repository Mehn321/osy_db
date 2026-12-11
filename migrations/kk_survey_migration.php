<?php
/**
 * Migration for KK Survey Questionnaire (Annex 3) enhancements
 * Backfills only youth age groups that can be derived from existing profile data.
 */
require_once __DIR__ . '/../init.php';

echo "Running KK Survey Questionnaire migrations...\n";

// 1. Modify civil_status in osy_profiles to VARCHAR(50) so all 8 Annex 3 statuses fit
try {
    $database->execute("ALTER TABLE `osy_profiles` MODIFY COLUMN `civil_status` VARCHAR(50) DEFAULT 'Single'");
    echo "✓ osy_profiles civil_status modified to VARCHAR(50)\n";
} catch (Exception $e) {
    echo "- osy_profiles civil_status modify note: " . $e->getMessage() . "\n";
}

// 2. Add columns to osy_profiles
$newColumns = [
    "region" => "VARCHAR(100) DEFAULT 'Region X (Northern Mindanao)' AFTER `province`",
    "youth_age_group" => "VARCHAR(50) DEFAULT NULL AFTER `age`",
    "youth_classification" => "VARCHAR(50) DEFAULT NULL AFTER `education_level`",
    "specific_needs" => "TEXT DEFAULT NULL AFTER `youth_classification`",
    "work_status" => "VARCHAR(60) DEFAULT NULL AFTER `specific_needs`",
    "is_sk_voter" => "VARCHAR(10) DEFAULT NULL AFTER `work_status`",
    "is_national_voter" => "VARCHAR(10) DEFAULT NULL AFTER `is_sk_voter`",
    "attended_kk_assembly" => "VARCHAR(10) DEFAULT NULL AFTER `is_national_voter`",
    "kk_assembly_attendance_count" => "VARCHAR(50) DEFAULT NULL AFTER `attended_kk_assembly`",
    "kk_assembly_absence_reason" => "VARCHAR(150) DEFAULT NULL AFTER `kk_assembly_attendance_count`",
    "voted_last_sk_election" => "VARCHAR(10) DEFAULT NULL AFTER `kk_assembly_absence_reason`",
];

foreach ($newColumns as $col => $def) {
    $check = $database->fetchOne("SHOW COLUMNS FROM `osy_profiles` LIKE '{$col}'");
    if (!$check) {
        try {
            $database->execute("ALTER TABLE `osy_profiles` ADD COLUMN `{$col}` {$def}");
            echo "✓ Added column {$col} to osy_profiles\n";
        } catch (Exception $e) {
            echo "- Error adding {$col}: " . $e->getMessage() . "\n";
        }
    } else {
        echo "✓ Column {$col} already exists in osy_profiles\n";
    }
}

// 3. Backfill only age groups that can be derived from an existing date of birth or age.
try {
    $profilesMissingAgeGroup = $database->fetchAll(
        "SELECT `id`, `date_of_birth`, `age`
         FROM `osy_profiles`
         WHERE `youth_age_group` IS NULL OR TRIM(`youth_age_group`) = ''"
    );
    $ageGroupsBackfilled = 0;
    $today = new DateTime('today');

    foreach ($profilesMissingAgeGroup as $profile) {
        $age = null;
        $dateOfBirth = trim((string) ($profile['date_of_birth'] ?? ''));

        if ($dateOfBirth !== '' && $dateOfBirth !== '0000-00-00') {
            $birthDate = DateTime::createFromFormat('!Y-m-d', $dateOfBirth);
            $dateErrors = DateTime::getLastErrors();
            if (
                $birthDate
                && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
                && $birthDate <= $today
            ) {
                $age = $birthDate->diff($today)->y;
            }
        } elseif (isset($profile['age']) && filter_var($profile['age'], FILTER_VALIDATE_INT) !== false) {
            $age = (int) $profile['age'];
        }

        $ageGroup = Location::ageGroupFromAge($age);
        if ($ageGroup === null) {
            continue;
        }

        $updatedRows = $database->execute(
            "UPDATE `osy_profiles`
             SET `youth_age_group` = ?, `updated_at` = `updated_at`
             WHERE `id` = ? AND (`youth_age_group` IS NULL OR TRIM(`youth_age_group`) = '')",
            [$ageGroup, (int) $profile['id']],
            'si'
        );
        $ageGroupsBackfilled += $updatedRows;
    }

    echo "✓ Backfilled {$ageGroupsBackfilled} missing youth age group(s); unanswered survey and consent fields were left unchanged\n";
} catch (Exception $e) {
    fwrite(STDERR, "Youth age group backfill failed: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

// 4. Update education_level references in system_references
$annexEducationLevels = [
    'Elementary Level',
    'Elementary Grad',
    'High school level',
    'High school Grad',
    'Vocational Grad',
    'College Level',
    'College Grad',
    'Masters Level',
    'Masters Grad',
    'Doctorate Level',
    'Doctorate Graduate'
];

// Deactivate old education_level entries
try {
    $database->execute("UPDATE `system_references` SET `is_active` = 0 WHERE `category` = 'education_level'");
    echo "✓ Old education levels deactivated\n";
} catch (Exception $e) {
    echo "- Error updating old education levels: " . $e->getMessage() . "\n";
}

// Insert new standardized levels
foreach ($annexEducationLevels as $edu) {
    $existing = $database->fetchOne(
        "SELECT id FROM `system_references` WHERE `category` = 'education_level' AND `value` = ?",
        [$edu],
        "s"
    );
    if ($existing) {
        $database->execute(
            "UPDATE `system_references` SET `is_active` = 1 WHERE `id` = ?",
            [$existing['id']],
            "i"
        );
    } else {
        $database->execute(
            "INSERT INTO `system_references` (`category`, `value`, `is_active`) VALUES ('education_level', ?, 1)",
            [$edu],
            "s"
        );
    }
    echo "✓ Reference set: {$edu}\n";
}

echo "KK Survey migration completed successfully!\n";
