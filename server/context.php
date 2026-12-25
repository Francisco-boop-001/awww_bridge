<?php
declare(strict_types=1);

// CHIM has loaded the NPC voice and prompt transformer. Use its normal
// subtitle, TTS and ScriptQueue path, without waiting on a dialogue model.
$type = $GLOBALS['gameRequest'][0] ?? null;
$cry = $GLOBALS['awww_estrus_cry_event'] ?? null;
$offer = $GLOBALS['awww_estrus_offer'] ?? null;
if ($type !== 'ext_awww_estrus_cry' && !($type === 'ext_awww_estrus_reaction' && !empty($offer['quick']))) {
    return;
}
try {
    $player = trim((string) ($GLOBALS['PLAYER_NAME'] ?? ''));
    $transform = $GLOBALS['PROMPTS'][$type]['extra']['transformer'] ?? null;
    if (!$transform instanceof Closure) {
        terminate();
        exit;
    }
    if ($type === 'ext_awww_estrus_cry') {
        if (!is_array($cry) || !isset($GLOBALS['awww_estrus_cry_source']) || !awwwEstrusClaimView($cry)) {
            terminate();
            exit;
        }
        $line = awwwEstrusQuickCry($cry, [$player, explode(' ', $player, 2)[0], $cry['name']]);
    } else {
        $line = awwwEstrusQuickHold($offer, $player);
    }
    if ($line !== '') {
        $GLOBALS['TRANSFORMER_FUNCTION'] = $transform;
        $GLOBALS['SCRIPTLINE_LISTENER'] = '';
        $GLOBALS['INLINE_NARRATION_MODE'] = 'disabled';
        $GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = true;
        // CHIM's subtitle hash alone cannot distinguish two NPC voices.
        $GLOBALS['AVOID_TTS_CACHE'] = true;
        if (class_exists('Translation', false)) {
            Translation::$response = false;
        }
        returnLines([$line]);
    }
} catch (Throwable) {
    error_log('awww_bridge estrus_voice_error');
}
terminate();
exit;
