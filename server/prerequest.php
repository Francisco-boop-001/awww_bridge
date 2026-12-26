<?php
declare(strict_types=1);

global $gameRequest;
if (($gameRequest[0] ?? null) === 'ext_awww_estrus_reaction') {
    $offer = $GLOBALS['awww_estrus_offer'] ?? null;
    // Do not hold up a cry through model retries or voice synthesis. CHIM skips
    // its normal lock for this route, so try MAIN again only at delivery.
    if (is_array($offer) && awwwEstrusReactionCurrent($offer) && SemaphoreManager::release('MAIN')) {
        $current = static function (string $line, string $spoken) use ($offer): bool {
            if (!SemaphoreWait('MAIN', 0, 1, static fn(): bool => false) || !awwwEstrusCryIdle()) {
                awwwEstrusDeferReaction($offer);
                return false;
            }
            return awwwEstrusDeliverReaction($offer, $line, $spoken);
        };
        $wire = awwwEstrusReactionWire($offer['name'], (string) ($GLOBALS['PLAYER_NAME'] ?? ''), $current);
        if (ob_start($wire, 1)) {
            $GLOBALS['FUNCTIONS_ARE_ENABLED'] = false;
            $GLOBALS['AVOID_TTS_CACHE'] = true;
            $gameRequest[3] = 'A spontaneous reaction to the current situation.';
            return;
        }
    }
    terminate();
    exit;
}
if (($gameRequest[0] ?? null) !== 'ext_awww_estrus_cry') {
    return;
}
require_once __DIR__ . '/lib/estrus_cry.php';

try {
    $prepared = $GLOBALS['awww_estrus_cry_event'] ?? null;
    if (is_array($prepared) && awwwEstrusCryEnabled() && chimInteractionAllowed()) {
        $cry = awwwEstrusClaimCry($GLOBALS['db'], $gameRequest, $prepared, $GLOBALS['HERIKA_NAME'] ?? null, $_GET['profile'] ?? null);
        // The claim and per-count ticket now protect order. A stalled
        // provider must not hold either global lock beyond its deadline.
        if (is_string($cry['source'] ?? null) && SemaphoreManager::release('AWWW_ESTRUS_CRY') &&
            ob_start(awwwEstrusCryWire($prepared['name'], null, $prepared), 1)) {
            unset($GLOBALS['awww_estrus_cry_signal']);
            $GLOBALS['FUNCTIONS_ARE_ENABLED'] = false;
            $GLOBALS['AVOID_TTS_CACHE'] = true;
            $GLOBALS['awww_estrus_cry_source'] = $cry['source'];
            $GLOBALS['awww_estrus_cry_ended'] = $cry['ended'];
            $GLOBALS['awww_estrus_cry_phase'] = $cry['phase'] ?? null;
            $GLOBALS['awww_estrus_cry_event']['recent'] = $cry['recent'];
            $gameRequest[3] = 'A spontaneous exclamation.';
            return;
        }
    }
} catch (Throwable) {
    error_log('awww_bridge estrus_cry_error');
}
terminate();
exit;
