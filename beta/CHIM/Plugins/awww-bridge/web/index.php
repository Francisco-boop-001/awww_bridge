<?php
declare(strict_types=1);

require_once __DIR__ . '/render.php';

$rawCharacterId = $_GET['character_id'] ?? null;
$hasCharacterQuery = array_key_exists('character_id', $_GET);
$characterId = null;
$invalidCharacterQuery = false;

if ($hasCharacterQuery && $rawCharacterId !== '') {
    if (!is_string($rawCharacterId) || filter_var($rawCharacterId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        $invalidCharacterQuery = true;
    } else {
        $characterId = (int) $rawCharacterId;
    }
}

$overview = [
    'version' => 1,
    'title' => 'Awww! Journal',
    'summary' => 'The Awww! journal is unavailable right now.',
    'items' => [],
];

if ($invalidCharacterQuery) {
    $overview['summary'] = 'The selected CHIM character ID is invalid.';
} else {
    try {
        // The web page reads the owner adapter directly. It never calls the game route.
        $overview = (new \AwwwBridge\DepartmentOverview($context))->webOverview($characterId);
    } catch (Throwable) {
        // Keep the page useful when the plugin or active save is not available.
    }
}

$assetBase = isset($web->baseUrl) && is_string($web->baseUrl) ? $web->baseUrl : '';
echo awwwJournalRender($overview, $characterId, !$hasCharacterQuery || $rawCharacterId === '', $assetBase);
