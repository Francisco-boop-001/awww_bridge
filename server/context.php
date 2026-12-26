<?php
declare(strict_types=1);

// Gate organic Estrus cries and reactions right before call_llm().
// Both paths now go through the character model; never emit canned lines here.
$type = $GLOBALS['gameRequest'][0] ?? null;
$cry = $GLOBALS['awww_estrus_cry_event'] ?? null;
$offer = $GLOBALS['awww_estrus_offer'] ?? null;
if ($type === 'ext_awww_estrus_cry') {
    if (!is_array($cry) || !isset($GLOBALS['awww_estrus_cry_source']) || !awwwEstrusClaimView($cry)) {
        terminate();
        exit;
    }
    // CHIM's subtitle hash alone cannot distinguish two NPC voices.
    $GLOBALS['AVOID_TTS_CACHE'] = true;
    return;
}
if ($type === 'ext_awww_estrus_reaction') {
    if (!is_array($offer) || !awwwEstrusReactionCurrent($offer)) {
        terminate();
        exit;
    }
    $GLOBALS['AVOID_TTS_CACHE'] = true;
}
