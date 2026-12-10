<?php
require_once __DIR__ . '/../init.php';
requireLogin();

require_once __DIR__ . '/../Classes/Reference.php';
$ref = new Reference($database);
$barangays = $ref->getByCategory('barangay');
$eduLevels = $ref->getEducationLevels();
$govtIdTypes = $ref->getGovtIdTypes();

header('Content-Type: application/json');
echo json_encode([
    'barangays' => $barangays,
    'eduLevels' => $eduLevels,
    'govtIdTypes' => $govtIdTypes
]);
