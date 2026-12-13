<?php

declare(strict_types=1);

function assertFeatureInventory(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$matrixPath = __DIR__ . '/e2e/feature-matrix.json';
$matrixContents = file_get_contents($matrixPath);
if ($matrixContents === false) {
    throw new RuntimeException('Unable to read the automated feature matrix.');
}

$matrix = json_decode($matrixContents, true, 512, JSON_THROW_ON_ERROR);
$classifiedApis = array_merge(
    $matrix['safeReadApis'] ?? [],
    array_keys($matrix['notProbedApis'] ?? [])
);
$actualApis = array_map(
    'basename',
    glob(__DIR__ . '/../api/*.php') ?: []
);
sort($classifiedApis);
sort($actualApis);

assertFeatureInventory(
    count($classifiedApis) === count(array_unique($classifiedApis)),
    'Every live API endpoint must be classified exactly once.'
);
assertFeatureInventory(
    $classifiedApis === $actualApis,
    'Feature matrix endpoint classifications must stay aligned with api/*.php.'
);

foreach (($matrix['roleNavigation'] ?? []) as $role => $routes) {
    assertFeatureInventory($routes !== [], "Role {$role} must have navigation routes to exercise.");
    foreach ($routes as $route) {
        $page = explode('?', $route, 2)[0];
        if (substr($page, -4) !== '.php') {
            $page .= '.php';
        }
        assertFeatureInventory(
            is_file(__DIR__ . '/../pages/' . $page),
            "The {$role} navigation route {$route} must resolve to a page file."
        );
    }
}

foreach (($matrix['directFeaturePages'] ?? []) as $role => $routes) {
    foreach ($routes as $route) {
        assertFeatureInventory(
            is_file(__DIR__ . '/../pages/' . $route),
            "The {$role} feature route {$route} must resolve to a page file."
        );
    }
}

foreach (($matrix['authorizedApiChecks'] ?? []) as $role => $apis) {
    foreach ($apis as $api) {
        assertFeatureInventory(
            in_array($api, $matrix['safeReadApis'], true),
            "The {$role} API check {$api} must be classified as read-only."
        );
    }
}

echo sprintf(
    "Feature inventory checks passed (%d page routes across %d roles; %d APIs classified).\n",
    array_sum(array_map('count', $matrix['roleNavigation'])),
    count($matrix['roleNavigation']),
    count($actualApis)
);
