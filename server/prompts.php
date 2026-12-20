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
    $direction = awwwEstrusReactionDirection($offer['stage'], $offer['hold']);
    $GLOBALS['PROMPTS'][$gameRequest[0]] = [
        'cue' => [
            "The cause is {$source}. {$phase} {$timing}{$direction} React aloud in your own voice and personality. " .
            "Find fresh words and rhythm. Avoid repeating earlier openings, imagery, prayers or refrains. " .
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
                    awwwEstrusRepeated($line, $offer['recent']) || !awwwEstrusReactionCurrent($offer)) {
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
$sound = awwwEstrusCrySound($GLOBALS['awww_estrus_cry_event']);
// A wordless cry needs no narration or translation. Either can replace the
// transformer's result in returnLines(). These switches are request-local.
$GLOBALS['INLINE_NARRATION_MODE'] = 'disabled';
$GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'] = false;
$GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = true;
$GLOBALS['PROMPTS'][$gameRequest[0]] = [
    'cue' => [
        $opening . "Make one short wordless cry into the air. It has no addressee. " .
        "The entire spoken message must be “{$sound}” with no dialogue, names, action or follow-up.",
    ],
    'extra' => [
        'transformer' => static function (string $line) use ($sound): string {
            static $used = false;
            $GLOBALS['SCRIPTLINE_LISTENER'] = '';
            if (class_exists('Translation', false)) {
                Translation::$response = false;
            }
            if ($used || trim($line) === '') {
                return '';
            }
            $used = true;
            return $sound;
        },
    ],
];
