<?php
declare(strict_types=1);

global $gameRequest;
$type = $gameRequest[0] ?? null;
if ($type === 'ext_passive_awww_estrus') {
    try {
        require_once __DIR__ . '/lib/estrus.php';
        if (awwwEstrusEnabled()) {
            $event = awwwEstrusParse($gameRequest);
            $db = $GLOBALS['db'];
            if ($event !== null && ($scope = awwwEstrusCurrentScope($db, $gameRequest[1] ?? null)) !== null) {
                awwwEstrusHandle($db, $scope, $event, time(), logEvent(...));
            }
        }
    } catch (Throwable) {
        error_log('awww_bridge estrus_intake_error');
    }
    if (function_exists('terminate')) {
        terminate();
    }
    exit;
}
if (!is_string($type) || strtolower(trim($type)) !== 'awww_scene') {
    return;
}

try {
    require_once __DIR__ . '/lib/intake.php';
    require_once __DIR__ . '/lib/core_host.php';
    $host = new AwwwCoreHost($gameRequest);
    $outcome = awwwHandle($gameRequest, $host);
    if ($outcome !== null) {
        $host->applyOutcome($outcome);
        return;
    }
} catch (Throwable) {
    error_log('awww_bridge internal_error');
}
if (function_exists('terminate')) {
    terminate();
}
exit;
