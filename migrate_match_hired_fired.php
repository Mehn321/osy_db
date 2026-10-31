<?php
require_once __DIR__ . '/init.php';

$database->execute(
    "ALTER TABLE `osy_matches` MODIFY COLUMN `status` ENUM('Pending','Accepted','Rejected','In Progress','Completed','Hired','Fired') DEFAULT 'Pending'"
);

echo "Hired and Fired match statuses are available.\n";
