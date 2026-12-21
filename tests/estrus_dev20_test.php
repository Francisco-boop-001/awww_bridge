<?php
declare(strict_types=1);
require_once __DIR__ . '/../server/lib/estrus_reaction.php';

(function (): void {
    $active = ['stage' => 's64', 'set' => 'etc09', 'phase_at' => 100, 'at' => 295, 'seq' => 14];
    $slot = static fn(array $extra = [], int $now = 300) =>
        awwwEstrusReactionSlot($extra + $active, true, $now, 25);
    check($slot() === 's6_hold' && awwwEstrusReactionSlot($active, false, 101, 25) === null,
        'a short-set sixth phase can speak after settling, never upon climax entry');
    check($slot(['stage' => 's86', 'set' => 'tentacle02']) === null, 'the final eighth phase stays quiet');
    check($slot(['count' => 18, 'count_at' => 296, 'cry_count' => 18]) === null &&
        $slot(['count' => 18, 'count_at' => 289, 'cry_count' => 18]) === 's6_hold',
        'a confirmed cry has priority before a quiet gap');
    $old = ['reactions' => ['s6_hold' => 270], 'hold_seq' => 13];
    check($slot($old, 299) === null && $slot($old) === 's6_hold' && $slot(['seq' => 13] + $old) === null,
        'another long hold needs both 30 seconds and a new observation');
    check(!awwwEstrusReactionText('Oh!', 'Hawke') && !awwwEstrusReactionText('Ah, ngh!', 'Hawke') &&
        awwwEstrusReactionText('Still standing!', 'Hawke'), 'stage speech carries a thought, not just a sound');
    $prepared = ['key' => [21,'000A2C94','73-1',null], 'count' => 1, 'name' => 'Actor A'];
    $other = ['key' => [22,'000A2C95','73-1',null], 'name' => 'Actor B'] + $prepared;
    $voice = static fn(array $p): array => array_map(static fn(int $i) =>
        awwwEstrusCrySound(['count' => $i] + $p), range(1,18));
    check(count(array_unique($voice($prepared))) >= 16 && $voice($prepared) !== $voice($other),
        'a repeated model response produces varied actor-specific short sounds over 18 counts');
    check(awwwEstrusCrySound($prepared, 'Aah!') !== awwwEstrusCrySound($prepared, 'Hnn!'),
        'a valid in-character first breath influences the delivered voice');
    foreach (['Hawke!', 'Ah! Hawke!', 'Olava', 'Stop! Please.', 'Ngh|command', "Ugh!\nBye", 'Oh, Dova!'] as $unsafe) {
        check(awwwEstrusCrySound($prepared, $unsafe) === awwwEstrusCrySound($prepared), 'fallback rejects unsafe cry text');
    }
    check(AWWW_ESTRUS_CRY_SAMPLE_WAIT_MS >= 1900, 'allow the logged 1.786 second sample delay');
    $entry = $active;
    $entry['stage'] = 's4';
    $entry['phase_at'] = 291;
    check(awwwEstrusReactionSlot($entry, false, 300, 25, true) === 's4' &&
        awwwEstrusReactionSlot(['reactions'=>['s4'=>true]] + $entry, false, 300, 25, true) === null,
        'retry a missed entry but never reroll spent probability');
    $pending = ['reaction_id'=>'line', 'reaction_slot'=>'s6_hold', 'reaction_at'=>290] + $old + $active;
    awwwEstrusInterruptReaction($pending, 300);
    check(awwwEstrusDeferredSlot($pending, 300) === null,
        'a count arriving after empty or filtered output cannot start a fresh request');
    awwwEstrusReturnOpportunity($pending, 'line', 300);
    check(!isset($pending['reaction_id']) && awwwEstrusReactionSlot($pending, true, 315, 25) === 's6_hold' &&
        awwwEstrusReactionSlot(['stage'=>'s4'] + $pending, true, 315, 25) !== 's6_hold',
        'defer only in the same phase, respecting cooldown');
    check(awwwEstrusDeferredSlot($pending, 346) === null, 'deferral cannot resurrect a stale turn');
    foreach (['Oh, oh, oh!', 'Ah... ngh?', 'Ngh, hngh!', 'Oh—oh—oh!', 'Aaaahhhh!', 'Ooh! Hah!'] as $empty) {
        check(!awwwEstrusReactionText($empty, 'Hawke'), 'a string of breaths is not a situational thought');
    }
    check(awwwEstrusReactionText('Oh, the ground moved!', 'Hawke'), 'a thought may begin with a sound');
    $offer = ['deferred'=>true,'stage'=>'s4','reaction_id'=>'r1'];
    $advancing = ['set'=>'tentacle02','stage'=>'s5','phase_at'=>306,'reaction_at'=>300,'reaction_id'=>'r1'];
    check(!awwwEstrusReactionTimely($advancing, $offer, 307) &&
        awwwEstrusReactionTimely($advancing, ['deferred'=>false] + $offer, 307),
        'adjacent phase grace is for a first response only');
})();
