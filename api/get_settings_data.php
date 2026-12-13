<?php
/**
 * API: Settings Data
 * Serves sync and Gemini usage metrics for settings.php (LYDO only).
 */
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Cache.php';
require_once __DIR__ . '/../Classes/GeminiService.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, private');

if (!$user->isLoggedIn() || ($_SESSION['role'] ?? '') !== 'lydo') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$cache = new Cache(30);

try {
    require_once __DIR__ . '/../Classes/Matching.php';
    $matching = new Matching($database);

    $syncStats = $cache->remember(
        'settings_sync_stats',
        static fn() => $matching->getGlobalSyncStats(),
        30
    );
    $gemini = new GeminiService($database);

    echo json_encode([
        'success' => true,
        'data' => [
            'sync_stats' => $syncStats,
            'ai_usage_stats' => $gemini->getUsageStats(),
            'configured_gemini_api_keys' => $gemini->getConfiguredApiKeyCount(),
        ],
    ]);

} catch (Throwable $e) {
    error_log('Settings data API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error fetching settings data']);
}
