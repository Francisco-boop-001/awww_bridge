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
    if (!empty($offer['deferred'])) {
        $direction .= ' A quieter moment opens. React to what is still happening now.';
    }
    $GLOBALS['PROMPTS'][$gameRequest[0]] = [
        'cue' => [
            "The cause is {$source}. {$phase} {$timing}{$direction} React aloud in your own voice and personality. " .
            "Find fresh words and rhythm. Avoid repeating earlier openings, imagery, prayers or refrains. " .
            "Give one brief spontaneous reaction, up to two short sentences and 18 words total. " .
            "It has no addressee. No names, second person, requests, replies, narration or actions. " .
            "Do not assume anyone caused this or is present. Do not describe or imitate a climax. " .
            "Speak a short thought in words. A gasp alone is not a comment.",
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
$prepared = $GLOBALS['awww_estrus_cry_event'];
unset($GLOBALS['awww_estrus_cry_sound']);
// Keep narration and translation from replacing the approved line in returnLines().
$GLOBALS['INLINE_NARRATION_MODE'] = 'disabled';
$GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'] = false;
$GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = true;
$GLOBALS['PROMPTS'][$gameRequest[0]] = [
    'cue' => [
        $opening . "Let out one unexpected cry of ecstasy into the air. It has no addressee. " .
        "Use a few words of your own, at most eight in one breath. " .
        "Let your personality shape the delivery, from restrained to startled. " .
        awwwEstrusCryDirection($prepared) . " Use fresh, direct language. Avoid recurring metaphors, prayers and refrains. " .
        "No names, second person, requests, narration, actions or follow-up.",
    ],
    'extra' => [
        'transformer' => static function (string $line) use ($prepared): string {
            static $used = false;
            $listener = $GLOBALS['SCRIPTLINE_LISTENER'] ?? '';
            $GLOBALS['SCRIPTLINE_LISTENER'] = '';
            if (class_exists('Translation', false)) {
                Translation::$response = false;
            }
            if ($used || trim($line) === '') {
                return '';
            }
            $used = true;
            $line = trim($line);
            $player = trim((string) ($GLOBALS['PLAYER_NAME'] ?? ''));
            $names = [$player, explode(' ', $player, 2)[0], $prepared['name'] ?? '', $listener];
            $approved = awwwEstrusCryLine($prepared, $line, $names);
            if (isset($prepared['scope']) && !awwwEstrusApproveCry($prepared, $approved)) {
                return '';
            }
            return $GLOBALS['awww_estrus_cry_sound'] = $approved;
        },
    ],
];
