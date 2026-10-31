<?php

/**
 * Gemini API Configuration
 */
// Load local configuration if available
$localConfigFile = __DIR__ . '/local.php';
$localConfig = file_exists($localConfigFile) ? require $localConfigFile : [];
$localApiKey = $localConfig['gemini']['api_key'] ?? '';
$environmentApiKey = getenv('GEMINI_API_KEY');
$apiKey = is_string($localApiKey) && trim($localApiKey) !== ''
    ? trim($localApiKey)
    : (is_string($environmentApiKey) && trim($environmentApiKey) !== ''
        ? trim($environmentApiKey)
        : trim((string) ($_ENV['GEMINI_API_KEY'] ?? ($_SERVER['GEMINI_API_KEY'] ?? ''))));

return [
    'api_key' => $apiKey,
    'model' => $localConfig['gemini']['model'] ?? 'gemini-3.8-flash',
    'api_url' => $localConfig['gemini']['api_url'] ?? 'https://generativelanguage.googleapis.com/v1beta/models/'
];
