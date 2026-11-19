<?php

require_once __DIR__ . '/../Classes/OSYProfile.php';

function assertProfileDocumentUpdate(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$reflection = new ReflectionClass(OSYProfile::class);
$profile = $reflection->newInstanceWithoutConstructor();
$getDocumentPaths = $reflection->getMethod('getDocumentPaths');
$getDocumentPaths->setAccessible(true);
$mergeDocumentPaths = $reflection->getMethod('mergeDocumentPaths');
$mergeDocumentPaths->setAccessible(true);

$existingPaths = [
    '/uploads/certifications/first.jpg',
    '/uploads/certifications/second.pdf',
];
$addedPaths = ['/uploads/certifications/third.png'];

$preservedPaths = $mergeDocumentPaths->invoke($profile, $existingPaths, $addedPaths, []);
assertProfileDocumentUpdate(
    $preservedPaths === array_merge($existingPaths, $addedPaths),
    'Adding a supporting document must retain every existing document.'
);

$removedOnePath = $mergeDocumentPaths->invoke($profile, $existingPaths, $addedPaths, [0]);
assertProfileDocumentUpdate(
    $removedOnePath === [$existingPaths[1], $addedPaths[0]],
    'Removing one supporting document must retain unselected files and append new files.'
);

$removedAllPaths = $mergeDocumentPaths->invoke($profile, $existingPaths, [], [0, 1]);
assertProfileDocumentUpdate($removedAllPaths === [], 'Removing all selected supporting documents should clear the list.');

assertProfileDocumentUpdate(
    $getDocumentPaths->invoke($profile, $existingPaths[0]) === [$existingPaths[0]],
    'A legacy single-path supporting document must remain readable.'
);
assertProfileDocumentUpdate(
    $getDocumentPaths->invoke($profile, json_encode($existingPaths)) === $existingPaths,
    'A JSON supporting-document list must remain readable.'
);

echo "Profile document update checks passed.\n";
