<?php
declare(strict_types=1);

(function (): void {
    $file = __DIR__ . '/../server/lib/estrus_reaction.php';
    check(is_file($file), 'Awww! has a separate optional reaction route');
    if (!is_file($file)) {
        return;
    }
    require_once $file;
    $hold = ['set' => 'tentacle02', 'stage' => 's42', 'phase_at' => 100, 'count' => 0];
    $slot = static fn(array $change = [], int $time = 101, bool $late = false) =>
        awwwEstrusReactionSlot($change + $hold, $late, $time, 25);
    check($slot() === 's4', 'a stage variation is an opportunity for its base phase');
    check($slot(['stage' => 's46', 'reactions' => ['s4' => true]]) === null, 'changing pose cannot repeat the base roll');
    check($slot(['reaction_at' => 77]) === null && $slot(['reaction_at' => 76]) === 's4', 'cooldown has an inclusive 25 second boundary');
    check($slot([], 109) === null && $slot([], 99) === null, 'late and future stage entries expire');
    check($slot([], 129, true) === null && $slot([], 130, true) === 's4_hold', 'a long hold offers a separate chance at 30 seconds');
    check($slot(['at' => 174], 185, true) === 's4_hold', 'an 85-second hold with a fresh pose survives a pause');
    check($slot(['reactions' => ['s4_hold' => true]], 133, true) === null &&
        $slot(['stage' => 's2'], 132, true) === null && $slot(['at' => 100], 185, true) === null &&
        $slot(['at' => 220], 221, true) === 's4_hold', 'only a fresh observation keeps a long hold alive');
    check($slot(['stage' => 's86']) === null && $slot(['stage' => 's61', 'set' => 'machine02']) === null,
        'neither long nor short climax animations offer speech');
    check($slot(['stage' => 's63']) === 's6' && $slot(['stage' => 'e41']) === 'e41' && $slot(['stage' => 's9']) === 's9',
        'a long sixth phase, confirmed escape and exhausted ending remain distinct');
    check($slot(['stage' => 'unknown']) === null, 'unmapped phases cannot speak');
    check($slot(['count' => 1, 'count_at' => 100]) === null &&
        $slot(['count' => 1, 'count_at' => 100, 'cry_count' => 1]) === null &&
        $slot(['count' => 1, 'count_at' => 10]) === 's4', 'recent cries win but an expired unclaimed count cannot mute the encounter');
    check($slot(['count' => 1, 'count_at' => 10, 'cry_count' => 1]) === 's4', 'a past claim does not permanently mute later stages');
    check(awwwEstrusReactionWins(60, 60) && !awwwEstrusReactionWins(60, 61) &&
        !awwwEstrusReactionWins(0, 1) && awwwEstrusReactionWins(100, 100), 'chance endpoints and threshold');
    $state = ['v' => 2, 'actor_ref' => '00013483', 'character' => 'legacy', 'active' => $hold +
        ['id' => '72-1', 'load' => 'a', 'reaction_id' => 'initial', 'reaction_at' => 97]];
    foreach (['s46', 's5', 's42'] as $i => $stage) {
        $state = awwwEstrusAdvance($state, ['character' => 'legacy', 'load' => 'a'],
            ['v' => 3, 'kind' => 'sample', 'formid' => 0x13483, 'encounter_id' => '72-1', 'seq' => 2 + $i,
             'ts' => 400 + $i, 'gamets' => 10, 'scene' => 'Estrus_Tentacle02_' . $stage, 'count' => 0], 101 + $i);
        check(isset($state['active']['reaction_id']) === ($i < 2) && $state['active']['reaction_at'] === 97,
            'one forward phase may keep a pending line but returning to the old phase retires it');
    }
    $body = '(Context location: A ruin) Hawke:awww_suggestion@81-2@-23238400@7@0@Estrus_Tentacle02_S41@entry@Actor A';
    $event = awwwEstrusReactionParse($body);
    check(($event['name'] ?? '') === 'Actor A' && $event['stage'] === 's41' && !$event['hold'] &&
        $event['ref'] === sprintf('%08X', -23238400 & 0xffffffff), 'native wrapper and actor ref decoded without routing text');
    check(awwwEstrusReactionParse(str_replace('@entry@', '@bad@', $body)) === null &&
        awwwEstrusReactionParse(str_replace('@7@', '@-7@', $body)) === null &&
        awwwEstrusReactionParse(str_replace('Tentacle02', 'Other', $body)) === null, 'malformed suggestions fail closed');
    $filter = awwwEstrusReactionWire('Actor A', 'Hawke', static fn() => true);
    $line = "Actor A|ScriptQueue|That click!/fear/Hawke//That click!/1/Lydia/abc\r\n";
    check($filter($line) === "Actor A|ScriptQueue|That click!/fear///That click!/1/explicit_disable_rechat/abc\r\n" &&
        $filter($line) === '', 'one ambient line explicitly suppresses even open rechat');
    foreach (['Hawke!', 'HAWKE, wait!', 'Can you hear me?', 'Your fault!', 'One. Two. Three.', 'Wait! Hawke, run!', 'Stay still! Help me!', 'Stop! You there!', 'A/B', 'A|B', str_repeat('word ', 19)] as $addressed) {
        $filter = awwwEstrusReactionWire('Actor A', 'Hawke', static fn() => true);
        check($filter(str_replace('That click!', $addressed, $line)) === '', 'reject addressed, multi-sentence or oversized output');
    }
    $short = 'No! The stone is shifting again and the whole floor is shaking beneath me!';
    $filter = awwwEstrusReactionWire('Actor A', 'Hawke', static fn() => true);
    $out = $filter(str_replace('That click!', $short, $line));
    check(str_contains($out, $short . '/fear///') && str_contains($out, '/explicit_disable_rechat/'),
        'two short breath groups and over ten words fit one ambient frame');
    check(awwwEstrusReactionText(str_repeat('word ', 18), 'Hawke'), '18 words fit');
    check(awwwEstrusReactionText('Brass... still going... my laces have given up before my spine does.', 'Hawke'),
        'mid-sentence ellipses do not count as extra sentences');
    $filter = awwwEstrusReactionWire('Actor A', 'Hawke', static fn() => false);
    check($filter($line) === '', 'a cry or scene change during synthesis cancels the queued speech');
    $filter = awwwEstrusReactionWire('Actor A', 'Hawke', static fn() => true);
    check($filter("Actor A|command|Follow@\r\n") === '' && $filter(str_replace('Actor A|', 'Actor B|', $line)) === '' &&
        $filter("X-CUSTOM-CLOSE\r\n") === "X-CUSTOM-CLOSE\r\n", 'only the chosen speaker and transport closure pass');
    $offer = ['stage' => 's1', 'reaction_id' => 'first'];
    $pending = ['stage' => 's2', 'set' => 'tentacle02', 'reaction_at' => 100, 'phase_at' => 104, 'reaction_id' => 'first'];
    $allows = static fn(array $change = [], int $now = 111, array $req = []) =>
        awwwEstrusReactionTimely($change + $pending, $req + $offer, $now);
    check($allows() && $allows([], 124) && !$allows([], 125), 'a first response may trail one step by at most 20 seconds');
    check($allows(['stage' => 's43', 'phase_at' => 108], 122, ['stage' => 's3']),
        'the observed 22-second response survives 14 seconds into the next normal phase');
    check($allows(['stage' => 's1'], 135) && !$allows(['stage' => 's1'], 136), '35 seconds is the delivery deadline');
    $busy = $pending + ['reaction_slot' => 's2'];
    awwwEstrusInterruptReaction($busy, 122);
    check(awwwEstrusReturnOpportunity($busy, 'first', 134), 'late preemption can return a same-phase opportunity');
    $expired = $pending + ['reaction_slot' => 's2'];
    check(!awwwEstrusReturnOpportunity($expired, 'first', 136), 'expired speech cannot return a new opportunity');
    check(!$allows(['stage' => 's3']) && !$allows(['stage' => 'e1']) && !$allows(['stage' => 's9']),
        'skip, escape and exhaustion cancel delayed reactions');
    check(!$allows(['stage' => 's8'], 111, ['stage' => 's7']) &&
        !$allows(['set' => 'machine02', 'stage' => 's61'], 111, ['stage' => 's5']), 'no grace into either climax phase');
    check($allows(['stage' => 's46'], 120, ['stage' => 's41']) &&
        !$allows(['stage' => 's46'], 153, ['stage' => 's41']), 'same phase is still bounded, 53-second generation is stale');
    check(!$allows(['reaction_id' => 'other']) && !$allows(['reaction_at' => 115]) &&
        !$allows(['phase_at' => 120]), 'replacement and future timestamps fail closed');
})();
