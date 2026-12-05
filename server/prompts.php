<?php
declare(strict_types=1);

global $gameRequest;
$source = $GLOBALS['awww_estrus_cry_source'] ?? null;
if (($gameRequest[0] ?? null) !== 'ext_awww_estrus_cry' || !is_string($source)) {
    return;
}
$opening = !empty($GLOBALS['awww_estrus_cry_ended'])
    ? "Your encounter with {$source} has ended. This is a brief involuntary reaction to what just happened. "
    : "You are caught by {$source}, the cause of your involuntary climax. ";
$GLOBALS['PROMPTS'][$gameRequest[0]] = [
    'cue' => [
        $opening .
        "Let out one brief cry aloud into the air. The cry has no addressee. Anyone nearby may overhear it. " .
        "Give only the audible cry.",
    ],
    'extra' => [
        'force_tokens_max' => 64,
        'transformer' => static function (string $line): string {
            // An ambient outcry has no listener in CHIM's speech record.
            $GLOBALS['SCRIPTLINE_LISTENER'] = '';
            return $line;
        },
    ],
];
