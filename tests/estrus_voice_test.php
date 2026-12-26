<?php
declare(strict_types=1);

require_once __DIR__ . '/../server/lib/estrus_reaction.php';

(function (): void {
    $keys = ['gameRequest', 'PROMPTS', 'awww_estrus_cry_source', 'awww_estrus_cry_event',
        'awww_estrus_cry_ended', 'awww_estrus_cry_phase', 'awww_estrus_cry_sound', 'PLAYER_NAME',
        'SCRIPTLINE_LISTENER', 'INLINE_NARRATION_MODE', 'CHIM_TTS_PRONUNCIATION_BYPASS',
        'PRESERVE_ASTERISKS_IN_CONTEXT', 'AVOID_TTS_CACHE'];
    $backup = array_intersect_key($GLOBALS, array_flip($keys));
    try {
        check(!function_exists('awwwEstrusQuickCry') && !function_exists('awwwEstrusQuickHold'),
            'canned cry and hold helpers are removed');
        global $gameRequest;
        $gameRequest = ['ext_awww_estrus_cry'];
        $GLOBALS['awww_estrus_cry_source'] = 'a Dwemer contraption';
        $GLOBALS['awww_estrus_cry_phase'] = 'While bound and naked, it is forcing relentless vaginal penetration on you.';
        $sounds = [];
        $cryDirections = [];
        for ($count = 1; $count <= 7; ++$count) {
            $GLOBALS['awww_estrus_cry_event'] = ['count' => $count, 'key' => [21, '000A2C94', '73-1', null]];
            $GLOBALS['awww_estrus_cry_ended'] = $count === 7;
            $GLOBALS['INLINE_NARRATION_MODE'] = 'narrator';
            $GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'] = true;
            $GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = false;
            $GLOBALS['AVOID_TTS_CACHE'] = false;
            $GLOBALS['SCRIPTLINE_LISTENER'] = 'Hawke';
            require __DIR__ . '/../server/prompts.php';
            $prompt = $GLOBALS['PROMPTS'][$gameRequest[0]];
            $render = $prompt['extra']['transformer'];
            if ($count < 7) {
                $cryDirections[] = $prompt['cue'][0];
                check(str_contains($prompt['cue'][0], 'While bound and naked'),
                    'active cry cue includes physical phase context');
            }
            if ($count > 1 && $count < 7) {
                check(str_contains($prompt['cue'][0], "climax #{$count}"),
                    'active cry cue tracks climax progression');
            }
            check(!str_contains($prompt['cue'][0], 'from restrained to startled'),
                'cry cue uses visceral direction rather than tame framing');
            $sounds[] = $sound = $render('Ah! Hawke, wait. Let me fall, let me breathe!');
            check(preg_match('/\A[A-Za-z]{2,7}—[a-z]{2,7}!\z/u', $sound) === 1 && str_contains($prompt['cue'][0], 'personality'),
                'one approved vocal fallback even when the first model line already contains a monologue');
            $parts = explode('—', rtrim($sound, '!'));
            check(count($parts) === 2 && strtolower($parts[0]) !== strtolower($parts[1]),
                'vocal fallback uses two distinct beats');
            check($render('Let me fall, let me breathe!') === '' && $render('Another line.') === '',
                'later streaming segments cannot extend the cry');
            check($GLOBALS['SCRIPTLINE_LISTENER'] === '' && $GLOBALS['INLINE_NARRATION_MODE'] === 'disabled',
                'outcry has no audience or competing inline narrator');
            check($GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] && !$GLOBALS['PRESERVE_ASTERISKS_IN_CONTEXT'] &&
                $GLOBALS['AVOID_TTS_CACHE'],
                'dictionary, raw context and shared TTS cache cannot corrupt the cry');
        }
        check(count(array_unique($cryDirections)) === 6, 'consecutive cries receive different acting directions');
        $GLOBALS['awww_estrus_cry_event']['recent'] = [awwwEstrusReactionSignature('Hah - the bell rings again!')];
        foreach (['Ohh - by the Nine, the bell rings again!', 'Hah - oh, the bell rings sweet!'] as $echo) {
            require __DIR__ . '/../server/prompts.php';
            $replacement = $GLOBALS['PROMPTS'][$gameRequest[0]]['extra']['transformer']($echo);
            check(!str_contains(strtolower($replacement), 'bell') && awwwEstrusVocalization($replacement),
                'a recycled image falls back to a vocalization instead of a canned phrase');
        }
        foreach (['The bell!' => 'Oh, the bell again!', 'Gods!' => 'Oh, gods!'] as $prior => $echo) {
            $test = $GLOBALS['awww_estrus_cry_event'];
            $test['recent'] = [awwwEstrusReactionSignature($prior)];
            check(awwwEstrusVocalization(awwwEstrusCryLine($test, $echo, [])) &&
                awwwEstrusCryLine($test, 'Gods, too much!', []) === 'Gods, too much!',
                'filler cannot disguise a one-word echo or veto an unrelated exclamation');
        }
        $repeatVocal = $GLOBALS['awww_estrus_cry_event'];
        $repeatVocal['recent'] = [awwwEstrusReactionSignature('Aah—nghh!')];
        $variedVocal = awwwEstrusCryLine($repeatVocal, 'Aah—nghh!', []);
        check($variedVocal !== 'Aah—nghh!' && awwwEstrusVocalization($variedVocal),
            'repeated organic vocalization falls back to a varied vocalization');
        unset($GLOBALS['awww_estrus_cry_event']['recent']);
        check(count(array_unique($sounds)) === 7, 'replaying the same model refrain across seven claims varies the cry');
        $GLOBALS['PLAYER_NAME'] = 'Rook of Riften';
        $GLOBALS['awww_estrus_cry_event']['name'] = 'Actor A';
        foreach (['Oh, gods…', 'By the Nine!', 'Gods!', 'I wasn’t expecting that!',
            'Ah! Too much!', 'Ngh! I can’t—!', 'Gods! Not again!', 'Aah—nghh!'] as $i => $words) {
            $GLOBALS['awww_estrus_cry_ended'] = $i % 2 === 1;
            $GLOBALS['SCRIPTLINE_LISTENER'] = 'Hawke';
            $wire = awwwEstrusCryWire('Actor A');
            require __DIR__ . '/../server/prompts.php';
            $prompt = $GLOBALS['PROMPTS'][$gameRequest[0]];
            $render = $prompt['extra']['transformer'];
            $spoken = $render($words);
            check($spoken === $words && $render('One more line!') === '',
                "a short organic cry survives once, including a queued cry ($i)");
            $frame = "Actor A|ScriptQueue|$spoken/fear/Hawke//$spoken/1/Lydia/abc\r\n";
            check($wire($frame . $frame) === "Actor A|ScriptQueue|$words/fear///$words/1/explicit_disable_rechat/abc\r\n",
                "one spoken cry reaches the final frame with no listener or rechat ($i)");
        }
        $GLOBALS['SCRIPTLINE_LISTENER'] = 'Ash';
        require __DIR__ . '/../server/prompts.php';
        $render = $GLOBALS['PROMPTS'][$gameRequest[0]]['extra']['transformer'];
        check($render('What a flash!') === 'What a flash!', 'a short name inside another word does not erase speech');
        foreach (['Ah, rOoK!', 'Hawke!', 'Actor A!', 'You startled me!', 'Help me!', 'Dragonborn!',
            '*gasps*', '[startled]', 'Look|command', 'My/voice', "First\nSecond", 'Ah! Another sentence.',
            'First! Second! Third!',
            'An unexpected cry of ecstasy escapes you.',
            'An involuntary climax cry escapes.',
            'I really cannot believe this is happening all over again and it just keeps going on forever!'] as $unsafe) {
            $GLOBALS['SCRIPTLINE_LISTENER'] = 'Hawke';
            require __DIR__ . '/../server/prompts.php';
            $render = $GLOBALS['PROMPTS'][$gameRequest[0]]['extra']['transformer'];
            check(awwwEstrusVocalization($render($unsafe)) && $render('Follow-up!') === '',
                'addressed, narrated, multi-sentence or malformed output gets only a short vocal fallback');
        }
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
    $allDirections = implode(' ', array_merge($directions, [
        awwwEstrusReactionDirection('s41', true),
        awwwEstrusReactionDirection('s61', true),
    ]));
    foreach (['moment of concentration', 'private source of courage', 'flicker of defiance', 'flash of indignation'] as $tame) {
        check(!str_contains(strtolower($allDirections), $tame), "reaction directions exclude tame phrase: $tame");
    }
    check(function_exists('awwwEstrusReactionCue'), 'reaction cue helper exists');
    if (function_exists('awwwEstrusReactionCue')) {
        $entryCue = awwwEstrusReactionCue(['set' => 'tentacle02', 'stage' => 's43', 'hold' => false, 'count' => 0]);
        $onceCue = awwwEstrusReactionCue(['set' => 'tentacle02', 'stage' => 's43', 'hold' => false, 'count' => 1]);
        $holdCue = awwwEstrusReactionCue(['set' => 'tentacle02', 'stage' => 's43', 'hold' => true, 'count' => 3, 'deferred' => true]);
        check(str_contains($entryCue, 'raw, visceral, and unfiltered, never polite or mild') &&
            !str_contains($entryCue, 'forced you to climax'),
            'entry reaction cue uses visceral register without phantom climax count');
        check(str_contains($onceCue, 'forced you to climax once'),
            'reaction cue notes a single forced climax');
        check(str_contains($holdCue, 'forced you to climax 3 times') &&
            str_contains($holdCue, 'relentless assault has dragged on') &&
            !str_contains($holdCue, 'going on for a while') &&
            str_contains($holdCue, 'ragged breath') &&
            !str_contains($holdCue, 'A quieter moment opens'),
            'hold and deferred reaction cues reflect cumulative toll and raw register');
    }

    $recent = [awwwEstrusReactionSignature('Hark - foul writhing dark!')];
    check(awwwEstrusRepeated('Aaagh - foul crawling dark!', $recent) &&
        awwwEstrusRepeated('HARK — foul writhing DARK...', $recent), 'catch a repeated motif across changed wording');
    check(!awwwEstrusRepeated('There must be a way out!', $recent) &&
        !awwwEstrusRepeated('Hark - foul writhing dark!', []), 'unrelated lines and fresh encounters can speak');
    $refrain = [awwwEstrusReactionSignature('Let me fall, let me breathe!')];
    check(awwwEstrusRepeated('Cold stone, let me fall! Let me breathe, just once!', $refrain),
        'a refrain with a new preamble stays a repeat');
    check(!str_contains(json_encode($recent), 'writhing'), 'signatures contain no dialogue text');

    // Live Twilla regressions: contractions/possessives + shared opener must not turn cries into vocal fallbacks.
    $liveCryBase = ['key' => [42, 'FEA18820', '1415152657-3', null], 'name' => 'Twilla Thistlewink', 'count' => 2,
        'recent' => [awwwEstrusReactionSignature("Oblivion's rafters - ah!")]];
    foreach ([
        "Oblivion's rafters -  oh gods, I'm coming apart again!",
        "Oblivion's - gods - my spine's melting - ahh, not again!",
        "Oblivion's rafters - ahh, gods, I'm shattering again!",
    ] as $freshCry) {
        check(awwwEstrusCryLine($liveCryBase, $freshCry, ['Hawke', 'Twilla Thistlewink']) === $freshCry,
            'distinct organic cry sharing a short opener must survive');
    }
    check(awwwEstrusVocalization(awwwEstrusCryLine($liveCryBase, "Oblivion's rafters - ah!", ['Hawke', 'Twilla Thistlewink'])),
        'verbatim cry repeat still falls back to a vocalization');
    $nineWordCry = "Oblivion take -  ahh! Seven -  seven and I'm still shaking!";
    check(awwwEstrusCryLine($liveCryBase, $nineWordCry, ['Hawke', 'Twilla Thistlewink']) === $nineWordCry,
        'nine-word organic cry survives within the 14-word ceiling');
    $liveReactRecent = [awwwEstrusReactionSignature('Cold brass on my knees!')];
    check(!awwwEstrusRepeated("Steady... brass doesn't tire, and my knees are about to give out before it does.", $liveReactRecent),
        'distinct longer reaction sharing two nouns with a short prior line must survive');

    // dev.26 live Twilla regressions (78578 and 78579): filler-heavy 4-word runs and breath spellings.
    $cry78578Base = $liveCryBase;
    $cry78578Base['recent'] = [awwwEstrusReactionSignature("Oh, gods, Oblivion's rafters, I'm breaking apart again!")];
    $cry78578 = "Ohh - damn the brass gears, I'm - I'm breaking apart again - ah!";
    check(awwwEstrusCryLine($cry78578Base, $cry78578, ['Hawke', 'Twilla Thistlewink']) === $cry78578,
        'four-word run with only two content words must not reject a fresh organic cry');
    $cry78579Base = $liveCryBase;
    $cry78579Base['recent'] = [awwwEstrusReactionSignature("Oblivion's - ahh, gods, brass and fire, I'm breaking -")];
    $cry78579 = "Oh gods - Dibella's silk, not again - ahh, I'm breaking apart!";
    check(awwwEstrusCryLine($cry78579Base, $cry78579, ['Hawke', 'Twilla Thistlewink']) === $cry78579,
        'breath spelling ahh must not count as a content word toward cry repeat overlap');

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
