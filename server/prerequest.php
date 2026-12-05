<?php
declare(strict_types=1);

global $gameRequest;
if (($gameRequest[0] ?? null) !== 'ext_awww_estrus_cry') {
    return;
}
require_once __DIR__ . '/lib/estrus_cry.php';

try {
    $event = $GLOBALS['awww_estrus_cry_event'] ?? null;
    if (is_array($event) && chimInteractionAllowed() &&
        (!function_exists('_getNsfwSetting') || _getNsfwSetting('NSFW_SCENE_SPEAK_ON_ORGASM', true))) {
        $source = awwwEstrusClaimCry($GLOBALS['db'], $gameRequest, $event, $GLOBALS['HERIKA_NAME'] ?? null, $_GET['profile'] ?? null);
        if ($source !== null) {
            $GLOBALS['awww_estrus_cry_source'] = $source;
            $gameRequest[3] = 'An involuntary cry rings out.';
            return;
        }
    }
} catch (Throwable) {
    error_log('awww_bridge estrus_cry_error');
}
terminate();
exit;
