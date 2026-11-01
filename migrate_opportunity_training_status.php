<?php
require_once __DIR__ . '/init.php';

$statusColumn = $database->fetchOne("SHOW COLUMNS FROM `opportunities` LIKE 'status'");
if (!$statusColumn) {
    throw new RuntimeException('The opportunities.status column was not found.');
}

$allowedStatuses = ['Open', 'Closed', 'Pending', 'Training Started', 'Training Completed'];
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
        "ALTER TABLE `opportunities` MODIFY COLUMN `status` ENUM({$enumValues}) DEFAULT 'Open'"
    );
}

$updatedColumn = $database->fetchOne("SHOW COLUMNS FROM `opportunities` LIKE 'status'");
$updatedType = (string) ($updatedColumn['Type'] ?? '');
foreach (['Training Started', 'Training Completed'] as $requiredStatus) {
    if (strpos($updatedType, "'" . $requiredStatus . "'") === false) {
        throw new RuntimeException($requiredStatus . ' opportunity status could not be added to the database.');
    }
}

echo "Training program statuses are available.\n";
