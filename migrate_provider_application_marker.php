<?php
require_once __DIR__ . '/init.php';

$columns = array_column($database->fetchAll("SHOW COLUMNS FROM `osy_matches`"), 'Field');
if (!in_array('is_application', $columns, true)) {
    $database->execute("ALTER TABLE `osy_matches` ADD COLUMN `is_application` TINYINT(1) NOT NULL DEFAULT 0 AFTER `match_score`");
}

// Decided statuses identify historical applications; legacy Pending rows are ambiguous.
$database->execute("UPDATE `osy_matches` SET `is_application` = 1 WHERE `status` IN ('Accepted', 'Rejected', 'In Progress', 'Completed')");

echo "Provider application marker migration completed. Legacy Pending rows remain unclassified.\n";