<?php
declare(strict_types=1);

global $gameRequest;
if (($gameRequest[0] ?? null) !== 'ext_awww_estrus_cry') {
    return;
}
require_once __DIR__ . '/lib/estrus_cry.php';

try {
    $prepared = $GLOBALS['awww_estrus_cry_event'] ?? null;
    if (is_array($prepared) && awwwEstrusEnabled() && chimInteractionAllowed() &&
        (!function_exists('_getNsfwSetting') || _getNsfwSetting('NSFW_SCENE_SPEAK_ON_ORGASM', true))) {
        $cry = awwwEstrusClaimCry($GLOBALS['db'], $gameRequest, $prepared, $GLOBALS['HERIKA_NAME'] ?? null, $_GET['profile'] ?? null);
        if (is_string($cry['source'] ?? null)) {
            $GLOBALS['awww_estrus_cry_source'] = $cry['source'];
            $GLOBALS['awww_estrus_cry_ended'] = $cry['ended'];
            $gameRequest[3] = 'An involuntary cry rings out.';
            return;
        }
    }
} catch (Throwable) {
    error_log('awww_bridge estrus_cry_error');
}
terminate();
exit;
