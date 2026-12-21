<?php
declare(strict_types=1);

require_once __DIR__ . '/../server/lib/estrus_reaction.php';

(function (): void {
    $keys = ['gameRequest', 'PROMPTS', 'awww_estrus_cry_source', 'awww_estrus_cry_event',
        'awww_estrus_cry_ended', 'SCRIPTLINE_LISTENER', 'INLINE_NARRATION_MODE',
        'CHIM_TTS_PRONUNCIATION_BYPASS', 'PRESERVE_ASTERISKS_IN_CONTEXT'];
    $backup = array_intersect_key($GLOBALS, array_flip($keys));
    try {
        global $gameRequest;
        $gameRequest = ['ext_awww_estrus_cry'];
        $GLOBALS['awww_estrus_cry_source'] = 'a Dwemer contraption';
        $sounds = [];
        for ($count = 1; $count <= 7; ++$count) {
            $GLOBALS['awww_estrus_cry_event'] = ['count' => $count, 'key' => [21, '000A2C94', '73-1', null]];
            $GLOBALS['awww_estrus_cry_ended'] = $count === 7;
            $GLOBALS['INLINE_NARRATION_MODE'] = 'narrator';
            $GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'] = true;
            $GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = false;
            $GLOBALS['SCRIPTLINE_LISTENER'] = 'Hawke';
            require __DIR__ . '/../server/prompts.php';
            $prompt = $GLOBALS['PROMPTS'][$gameRequest[0]];
            $render = $prompt['extra']['transformer'];
            $sounds[] = $sound = $render('Ah! Hawke, wait. Let me fall, let me breathe!');
            check(preg_match('/\A[A-Za-z]{2,7}, [a-z]{2,7}!\z/', $sound) === 1 && str_contains($prompt['cue'][0], 'personality'),
                'one approved sound even when the first model line already contains a monologue');
            check($render('Let me fall, let me breathe!') === '' && $render('Another line.') === '',
                'later streaming segments cannot extend the cry');
            check($GLOBALS['SCRIPTLINE_LISTENER'] === '' && $GLOBALS['INLINE_NARRATION_MODE'] === 'disabled',
                'outcry has no audience or competing inline narrator');
            check($GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] && !$GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'],
                'dictionary and raw context cannot restore rejected words');
        }
        check(count(array_unique($sounds)) === 7, 'replaying the same model refrain across seven claims varies the cry');
    } finally {
        foreach ($keys as $key) {
            unset($GLOBALS[$key]);
        }
        foreach ($backup as $key => $value) {
            $GLOBALS[$key] = $value;
        }
    }

    $directions = [];
    foreach (['s1', 's2', 's3', 's41', 's5', 's61', 's7', 's9', 'e1', 'e11'] as $stage) {
        $directions[] = awwwEstrusReactionDirection($stage, false);
    }
    check(count(array_unique($directions)) === count($directions) && !in_array('', $directions, true),
        'progression, exhaustion, escape attempt and successful escape have distinct directions');
    check(awwwEstrusReactionDirection('s46', false) === awwwEstrusReactionDirection('s4', false) &&
        awwwEstrusReactionDirection('s46', true) !== awwwEstrusReactionDirection('s4', false) &&
        awwwEstrusReactionDirection('s46', true) !== awwwEstrusReactionDirection('s62', true),
        'variations preserve the emotional beat, long holds change it');

    $recent = [awwwEstrusReactionSignature('Hark - foul writhing dark!')];
    check(awwwEstrusRepeated('Aaagh - foul crawling dark!', $recent) &&
        awwwEstrusRepeated('HARK — foul writhing DARK...', $recent), 'catch a repeated motif across changed wording');
    check(!awwwEstrusRepeated('There must be a way out!', $recent) &&
        !awwwEstrusRepeated('Hark - foul writhing dark!', []), 'unrelated lines and fresh encounters can speak');
    $refrain = [awwwEstrusReactionSignature('Let me fall, let me breathe!')];
    check(awwwEstrusRepeated('Cold stone, let me fall! Let me breathe, just once!', $refrain),
        'a refrain with a new preamble stays a repeat');
    check(!str_contains(json_encode($recent), 'writhing'), 'signatures contain no dialogue text');

    $filter = awwwEstrusCryWire('Actor A', 'Ah!');
    $frame = "Actor A|ScriptQueue|Ah!/fear/Hawke///1/Lydia/abc\r\n";
    $expected = "Actor A|ScriptQueue|Ah!/fear////1/explicit_disable_rechat/abc\r\n";
    check($filter("Actor B|ScriptQueue|Ah!/fear/Hawke///1/Lydia/def\r\n") === '' &&
        $filter(substr($frame, 0, 14)) === '' &&
        $filter(substr($frame, 14) . $frame . "X-CUSTOM-CLOSE\n") === $expected . "X-CUSTOM-CLOSE\n",
        'one unaddressed cry survives a split and batched wire response');
    foreach (['Hawke!', 'Ah! Something else!', 'A/B', ''] as $bad) {
        $filter = awwwEstrusCryWire('Actor A', 'Ah!');
        check($filter(str_replace('Ah!', $bad, $frame)) === '', 'no substituted speech reaches the cry frame');
    }
    $filter = awwwEstrusCryWire('Actor A', 'Ah!');
    check($filter(str_replace('///1/', '//Long spoken translation/1/', $frame)) === '',
        'a phonetic override cannot smuggle a speech into a short subtitle');
})();
