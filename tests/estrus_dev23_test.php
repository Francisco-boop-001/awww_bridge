<?php
declare(strict_types=1);
require_once __DIR__ . '/../server/lib/estrus_reaction.php';

(function (): void {
    check(awwwEstrusCryWasClaimed(['cry_claims'=>[2,3], 'cry_count'=>3, 'cry_floor'=>0], 1),
        'a late callback must not play #1 behind #2 and #3');
    check(!awwwEstrusCryWasClaimed(['cry_count'=>3], 4), 'higher verified counts remain eligible');
    check(awwwEstrusCryFresh(['count_at'=>100], 115) && !awwwEstrusCryFresh(['count_at'=>100], 116) &&
        !awwwEstrusCryFresh(['count_at'=>100], 99) && !awwwEstrusCryFresh([], 101),
        'carry the original freshness bound through the final voice frame');

    unset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']);
    $frame = "Actor A|ScriptQueue|No giving up!/fear/Hawke///1/Lydia/abc\r\n";
    $veto = awwwEstrusReactionWire('Actor A', 'Hawke', static fn(): bool => false);
    check($veto($frame) === '' && isset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']),
        'a late veto must cancel CHIM emitted history as well as the speech frame');
    unset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']);
    $valid = awwwEstrusReactionWire('Actor A', 'Hawke', static fn(): bool => true);
    check($valid($frame) !== '' && !isset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']),
        'one approved line retains normal history');
    $GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB'] = true;
    $muted = awwwEstrusReactionWire('Actor A', 'Hawke', static fn(): bool => true);
    check($muted($frame) !== '' && isset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']),
        'never re-enable history disabled by the host');
    unset($GLOBALS['PATCH_DONT_STORE_SPEECH_ON_DB']);

    check(!function_exists('awwwEstrusQuickCry') && !function_exists('awwwEstrusQuickHold'),
        'canned cry and hold helpers are removed');

    // Seconds from the top of the minute. The opening turns occupied MAIN until 49s.
    $counts = [8,37,59,81,103,125,146,167,188,209,233,257];
    $holds = [21,42,52,62,72,83,93,104,113,123,132,139,154,164,174,195,205,212,216,226,236,247,267];
    $organicCries = [
        'Ah! Too much!',
        'Ngh—stop, I can’t—!',
        'Gods, it tore right through!',
        'Aah—nghh!',
        'Hnn! Make it quit!',
        'No, no, I’m breaking—!',
        'Ngh! My legs went numb!',
        'Hah—chest is burning!',
        'Dammit, it hits deeper!',
        'Ooh—whole body’s shaking!',
        'Ugh! Not a breath left!',
        'Ahh—still rushing through!',
    ];
    $organicHolds = [
        'My jaw aches from biting it back.',
        'These straps cut deeper every time I pull.',
        'Just stay upright and breathe between waves.',
        'Arms are trembling, barely hanging on now.',
        'Steel nerve is wearing thin down here.',
    ];
    $holdIndex = 0;
    $a = ['set'=>'tentacle01','stage'=>'s41','phase_at'=>-47,'seq'=>1];
    $cries = $slots = $words = [];
    foreach (range(0, 267) as $t) {
        if ($t === 122) {
            $a['stage'] = 's61';
            $a['phase_at'] = $t;
        }
        if (in_array($t, $counts, true)) {
            $n = count($cries) + 1;
            $p = ['key'=>[1,'000198BB','77-1',null],'name'=>'Legate Rikke','count'=>$n,'recent'=>$words];
            $raw = $organicCries[$n - 1];
            $line = awwwEstrusCryLine($p, $raw, ['Hawke','Legate Rikke']);
            check($line === $raw && (awwwEstrusCryWords($line, ['Hawke']) || awwwEstrusVocalization($line)) &&
                !awwwEstrusRepeated($line, $words, true),
                "short, distinct organic cry for count $n");
            $words[] = awwwEstrusReactionSignature($line);
            $words = array_slice($words, -8);
            $a['cry_count'] = $a['count'] = $n;
            $a['count_at'] = $t;
            $cries[] = $line;
        }
        if ($t <= 49 || !in_array($t, $holds, true)) continue;
        $a['at'] = $t;
        ++$a['seq'];
        $slot = awwwEstrusReactionSlot($a, true, $t, 25);
        if ($slot === null) continue;
        $offer = $a + ['hold'=>true,'id'=>'77-1','name'=>'Legate Rikke','recent'=>awwwEstrusRecentSignatures($a)];
        $line = $organicHolds[$holdIndex % count($organicHolds)];
        ++$holdIndex;
        check($t - $a['count_at'] > 5 && awwwEstrusReactionText($line, 'Hawke') &&
            !awwwEstrusRepeated($line, $offer['recent']), "a gap at $t carries a distinct organic thought");
        $a['recent_reactions'][] = [awwwEstrusReactionSignature($line)];
        $slots[$slot][] = $t;
        $a['reaction_at'] = $a['reactions'][$slot] = $t;
        $a['hold_seq'] = $a['seq'];
    }
    check(count(array_unique($cries)) === 12 && count($slots['s4_hold'] ?? []) >= 2 &&
        count($slots['s6_hold'] ?? []) >= 2, 'twelve distinct organic cries leave multiple opportunities in both prolonged phases');
})();
