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
$phase = $GLOBALS['awww_estrus_cry_phase'] ?? null;
$prepared = $GLOBALS['awww_estrus_cry_event'];
$count = max(1, (int) ($prepared['count'] ?? 1));
$opening = !empty($GLOBALS['awww_estrus_cry_ended'])
    ? "Your encounter with {$source} just ended, and a sharp involuntary climax still hits you. "
    : "You are caught by {$source}. " . (is_string($phase) && $phase !== '' ? $phase . ' ' : '') .
      ($count > 1 ? "Another involuntary climax tears through you (climax #{$count}). " : "An involuntary climax tears through you. ");
unset($GLOBALS['awww_estrus_cry_sound']);
// Keep narration and translation from replacing the approved line in returnLines().
$GLOBALS['INLINE_NARRATION_MODE'] = 'disabled';
$GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'] = false;
$GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = true;
$GLOBALS['AVOID_TTS_CACHE'] = true;
$GLOBALS['PROMPTS'][$gameRequest[0]] = [
    'cue' => [
        $opening . "Let out one raw, involuntary climax cry into the air — breathless, visceral, and unfiltered, never polite or mild. " .
        "It has no addressee. Let your own voice and personality shape it: a broken gasp, moan, curse, or ragged handful of words in one breath (at most 8 words). " .
        awwwEstrusCryDirection($prepared) . " Use fresh wording; avoid repeating earlier cries, prayers, or refrains. " .
        "No names, second person, requests, narration, actions, or follow-up.",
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
