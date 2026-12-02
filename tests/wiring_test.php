<?php
declare(strict_types=1);

$server = __DIR__ . '/../server';
$preprocessing = is_file($server . '/preprocessing.php') ? file_get_contents($server . '/preprocessing.php') : '';
$context = is_file($server . '/context_pre.php') ? file_get_contents($server . '/context_pre.php') : '';
$manifest = is_file($server . '/manifest.json') ? json_decode(file_get_contents($server . '/manifest.json'), true) : null;

check(str_contains($preprocessing, "require_once __DIR__ . '/lib/intake.php'"), 'preprocessing loads intake');
check(str_contains($preprocessing, "require_once __DIR__ . '/lib/core_host.php'"), 'preprocessing loads core host');
check(preg_match_all('/\bawwwHandle\s*\(/', $preprocessing) === 1, 'preprocessing calls intake once');
check(preg_match('/if \(\$outcome !== null\)\s*\{\s*\$host->applyOutcome\(\$outcome\)/', $preprocessing) === 1, 'preprocessing applies handled outcomes only');
check(preg_match('/\b(?:echo|print|var_dump)\b/', $preprocessing) === 0, 'preprocessing stays silent');
check(str_contains($context, "chimRegisterPromptInjection('character_bottom', 'awww_bridge_memory'"), 'context registers NPC memory');
check(preg_match('/\btry\s*\{.*?\}\s*catch\s*\(Throwable\b/s', $context) === 1, 'context traps failures');
check(is_array($manifest) && ($manifest['name'] ?? '') === 'awww_bridge' &&
    ($manifest['version'] ?? '') === '0.1.0-dev.14' && ($manifest['schema_version'] ?? null) === 2 &&
    ($manifest['git_repo'] ?? '') === 'Francisco-boop-001/awww_bridge' &&
    ($manifest['config_url'] ?? '') === '../ext/awww_bridge/index.php' &&
    is_string($manifest['description'] ?? null) && trim($manifest['description']) !== '', 'inner manifest fields');


check(preg_match_all('/\bawwwEstrusHandle\s*\(/', $preprocessing) === 1, 'preprocessing calls Estrus intake once');
check(str_contains($context, "chimRegisterPromptInjection('character_bottom', 'awww_bridge_estrus'"), 'context registers scoped Estrus memory');
