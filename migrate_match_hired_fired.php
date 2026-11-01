<?php
require_once __DIR__ . '/init.php';

$statusColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_matches` LIKE 'status'");
if (!$statusColumn) {
    throw new RuntimeException('The osy_matches.status column was not found.');
}

$allowedStatuses = [
    'Pending',
    'Accepted',
    'Rejected',
    'Cancelled',
    'Training Started',
    'Training Completed',
    'In Progress',
    'Completed',
    'Hired',
    'Fired',
];
$currentType = (string) ($statusColumn['Type'] ?? '');
$missingStatuses = array_filter(
    $allowedStatuses,
    static fn(string $status): bool => strpos($currentType, "'" . $status . "'") === false
);

if ($missingStatuses) {
    $enumValues = implode(',', array_map(
        static fn(string $status): string => "'" . $status . "'",
        $allowedStatuses
    ));
    $database->execute(
        "ALTER TABLE `osy_matches` MODIFY COLUMN `status` ENUM({$enumValues}) DEFAULT 'Pending'"
    );
}

$updatedColumn = $database->fetchOne("SHOW COLUMNS FROM `osy_matches` LIKE 'status'");
$updatedType = (string) ($updatedColumn['Type'] ?? '');
foreach (['Cancelled', 'Training Started', 'Training Completed'] as $requiredStatus) {
    if (strpos($updatedType, "'" . $requiredStatus . "'") === false) {
        throw new RuntimeException($requiredStatus . ' match status could not be added to the database.');
    }
}

echo "Application statuses are available, including training lifecycle statuses.\n";
