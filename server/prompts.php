<?php
declare(strict_types=1);

global $gameRequest;
if (($gameRequest[0] ?? null) === 'ext_awww_estrus_reaction') {
    $offer = $GLOBALS['awww_estrus_offer'] ?? null;
    if (!is_array($offer) || !awwwEstrusReactionCurrent($offer)) {
        terminate();
        exit;
    }
    $source = awwwEstrusSource($offer['set']);
    $phase = awwwEstrusPhase($offer['set'], $offer['stage'], true, true);
    $timing = $offer['hold'] ? 'This has been going on for a while. ' : '';
    $GLOBALS['PROMPTS'][$gameRequest[0]] = [
        'cue' => [
            "The cause is {$source}. {$phase} {$timing}React aloud in your own voice and personality. " .
            "Give one brief spontaneous reaction, up to two short sentences and 18 words total. " .
            "It has no addressee. No names, second person, requests, replies, narration or actions. " .
            "Do not assume anyone caused this or is present. Do not describe or imitate a climax. " .
            "Give only the sound or words spoken.",
        ],
        'extra' => [
            // The connector budget covers reasoning and the entire JSON object. Limit speech below.
            'transformer' => static function (string $line) use ($offer): string {
                static $used = false;
                $GLOBALS['SCRIPTLINE_LISTENER'] = '';
                if ($used || !awwwEstrusReactionText($line, (string) ($GLOBALS['PLAYER_NAME'] ?? '')) ||
                    !awwwEstrusReactionCurrent($offer)) {
                    return '';
                }
                $used = true;
                return $line;
            },
        ],
    ];
    return;
}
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
