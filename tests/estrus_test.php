<?php
declare(strict_types=1);

require_once __DIR__ . '/../server/lib/estrus.php';

function estrusFixture(string $kind, int $seq, array $facts = [], string $time = '900'): array
{
    return ['ext_passive_awww_estrus', '1710000000000', $time, json_encode(array_merge([
        'v' => 1, 'kind' => $kind, 'encounter_id' => '71-1', 'seq' => $seq,
        'name' => 'Estrus Companion', 'formid' => 0xA2C94,
    ], $facts), JSON_THROW_ON_ERROR)];
}

foreach ([
    'ESTRUS_TENTACLE01_S84' => ['tentacle01', 's84'],
    'estrus_tentacle02_s41' => ['tentacle02', 's41'],
    'estrus_machine01_e81' => ['machine01', 'e81'],
    'estrus_machine02_s66' => ['machine02', 's66'],
    'estrus_etc01_e61' => ['etc01', 'e61'],
    'estrus_etc02_s7' => ['etc02', 's7'],
    'estrus_etc07_s9' => ['etc07', 's9'],
    'estrus_etc08_s1' => ['etc08', 's1'],
    'estrus_etc09_s5' => ['etc09', 's5'],
    'estrus_tentacle01_e1' => ['tentacle01', 'e1'],
    'estrus_tentacle01_e11' => ['tentacle01', 'e11'],
    'estrus_etc09_e6' => null,
    'estrus_machine02_s8' => null,
    'estrus_tentacle01_s87' => null,
    'estrus_pose_common01down' => null,
    'estrus_unknown_s1' => null,
] as $scene => $expected) {
    check(awwwEstrusScene($scene) === $expected, "installed scene classification: $scene");
}

$start = awwwEstrusParse(estrusFixture('start', 1, ['set' => 'tentacle01']));
$sample = awwwEstrusParse(estrusFixture('sample', 2, ['scene' => 'estrus_tentacle01_s2', 'count' => 0]));
$count = awwwEstrusParse(estrusFixture('sample', 3, ['scene' => 'estrus_tentacle01_s41', 'count' => 2]));
$close = awwwEstrusParse(estrusFixture('end', 4, ['escape_started' => true, 'count' => 1]));
check($start !== null && $sample !== null && $count !== null && $close !== null, 'valid Estrus wire variants');
foreach (['0', '4', 'abc', '900a', '-1', '9999999999999999999'] as $invalidTime) {
    check(awwwEstrusParse(estrusFixture('start', 1, [], $invalidTime)) === null, "reject invalid game time $invalidTime");
}
$invalid = estrusFixture('start', 1);
$invalid[1] = '3e4';
check(awwwEstrusParse($invalid) === null, 'reject nondecimal client time');
check(awwwEstrusParse(estrusFixture('start', 1, ['name' => 'Name|Bystander'])) === null, 'reject audience delimiter');
check(awwwEstrusParse(estrusFixture('start', 1, ['count' => 0])) === null, 'start cannot assert a count');
check(awwwEstrusParse(estrusFixture('end', 4, ['escape_started' => 'yes'])) === null, 'escape is a boolean');

$character = str_repeat('c', 32);
$token = str_repeat('a', 32);
$session = json_encode(['status' => 'ready', 'profile_id' => 1, 'character_id' => $character, 'token' => $token]);
$sessionRow = ['mode' => 'true', 'session' => $session, 'character' => $character];
$lease = fopen('php://temp', 'r+');
$scope = awwwEstrusScope($sessionRow, $token, $lease);
check($scope !== null && $scope['load'] !== $token, 'accept ready bound character and keep a token fingerprint');
check(awwwEstrusScope($sessionRow, $token, null) === null, 'require core request lease');
check(awwwEstrusScope($sessionRow, '', $lease) === null, 'reject missing header');
check(awwwEstrusScope($sessionRow, str_repeat('b', 32), $lease) === null, 'reject retired header');
check(awwwEstrusScope(array_replace($sessionRow, ['mode' => 'false']), $token, $lease) === null, 'require Auto Switch');
check(awwwEstrusScope(array_replace($sessionRow, ['session' => null]), $token, $lease) === null, 'require server session');
check(awwwEstrusScope(array_replace($sessionRow, ['character' => str_repeat('d', 32)]), $token, $lease) === null, 'reject wrong character');

$ffWire = ['v' => 2, 'formid' => 0xff001749 - 0x100000000, 'set' => 'tentacle01'];
$ffStart = awwwEstrusParse(estrusFixture('start', 1, $ffWire));
check($ffStart !== null, 'an FF encounter has its own marker-bearing wire version');
check(awwwEstrusParse(estrusFixture('start', 1, array_replace($ffWire, ['v' => 1]))) === null,
    'v1 cannot admit an unmarked FF reference');
if ($ffStart !== null) {
    $ffActive = awwwEstrusAdvance([], $scope, $ffStart, 100) ?? [];
    $matchMarker = '71-1';
    $otherMarker = '71-2';
    check(awwwEstrusPrompt($ffActive, $scope, 101, 10, 20, '0xff001749', $matchMarker) !== '',
        'an FF responder with the encounter mark can see active context');
    check(awwwEstrusPrompt($ffActive, $scope, 101, 10, 20, 'FF001749') === '' &&
        awwwEstrusPrompt($ffActive, $scope, 101, 10, 20, 'FF001749', $otherMarker) === '' &&
        awwwEstrusPrompt($ffActive, $scope, 101, 10, 20, 'FF001750', $matchMarker) === '',
        'missing or different mark or full reference withholds FF context');
    $ffEnd = awwwEstrusParse(estrusFixture('end', 2, ['v' => 2, 'formid' => $ffWire['formid']]));
    $ffDone = awwwEstrusAdvance($ffActive, $scope, $ffEnd, 102) ?? [];
    check(str_contains(awwwEstrusPrompt($ffDone, $scope, 103, 10, 20, 'FF001749', $matchMarker), 'The encounter has ended'),
        'the verified FF responder can see its aftermath inside the load');
    $newLoad = array_replace($scope, ['load' => str_repeat('b', 64)]);
    check(awwwEstrusPrompt($ffDone, $newLoad, 103, 10, 20, 'FF001749', $matchMarker) === '',
        'a new load hides even proved FF aftermath');
    $ffNew = awwwEstrusParse(estrusFixture('start', 1, array_replace($ffWire, ['encounter_id' => '71-2'])));
    $ffReplacement = awwwEstrusAdvance($ffDone, $scope, $ffNew, 104) ?? [];
    check(($ffReplacement['completed'] ?? null) === null &&
        awwwEstrusPrompt($ffReplacement, $scope, 115, 10, 20, 'FF001749', $matchMarker) === '',
        'a new encounter on a recycled FF reference discards older aftermath');
}
$ffProof = ['v' => 2, 'kind' => 'proof', 'encounter_id' => '71-1', 'challenge' => str_repeat('b', 32),
    'name' => 'Estrus Companion', 'formid' => $ffWire['formid']];
$ffRequest = estrusFixture('start', 1);
$ffRequest[3] = json_encode($ffProof, JSON_THROW_ON_ERROR);
check((awwwEstrusParse($ffRequest)['challenge'] ?? null) === $ffProof['challenge'], 'FF proof has a valid one-turn challenge');
$ffRequest[3] = json_encode(array_replace($ffProof, ['challenge' => str_repeat('z', 32)]), JSON_THROW_ON_ERROR);
check(awwwEstrusParse($ffRequest) === null, 'malformed FF challenges are refused');
$ffRequest[3] = json_encode(array_replace($ffProof, ['formid' => 0xA2C94]), JSON_THROW_ON_ERROR);
check(awwwEstrusParse($ffRequest) === null, 'stable reference cannot submit an FF proof');
$ffRequest[3] = json_encode($ffProof + ['count' => 1], JSON_THROW_ON_ERROR);
check(awwwEstrusParse($ffRequest) === null, 'proof cannot carry encounter updates');

$mixed = ['v' => 2, 'formid' => $ffWire['formid'], 'name' => 'MixedCase Fixture'];
$mixedStart = awwwEstrusParse(estrusFixture('Start', 1, $mixed + ['set' => 'Tentacle02']));
check(($mixedStart['kind'] ?? null) === 'start' && ($mixedStart['set'] ?? null) === 'tentacle02' &&
    ($mixedStart['name'] ?? null) === 'MixedCase Fixture', 'Skyrim start normalizes the event tokens and preserves the exact name');
$mixedSample = awwwEstrusParse(estrusFixture('SaMpLe', 2, $mixed + ['scene' => 'Estrus_Tentacle02_s43', 'count' => 1]));
check(($mixedSample['kind'] ?? null) === 'sample' && ($mixedSample['scene'] ?? null) === 'estrus_tentacle02_s43' &&
    ($mixedSample['count'] ?? null) === 1, 'accept the mixed-case stage sample and preserve its count');
$mixedEnd = awwwEstrusParse(estrusFixture('END', 3, $mixed + ['escape_started' => false]));
check(($mixedEnd['kind'] ?? null) === 'end' && ($mixedEnd['escape_started'] ?? null) === false, 'accept the mixed-case close');
$ffRequest[3] = json_encode(array_replace($ffProof, ['kind' => 'PrOoF', 'challenge' => str_repeat('B', 32)]), JSON_THROW_ON_ERROR);
$proof = awwwEstrusParse($ffRequest);
check(($proof['kind'] ?? null) === 'proof' && ($proof['challenge'] ?? null) === $ffProof['challenge'],
    'accept mixed-case proof and canonicalize its hex challenge');
$caseEnvelope = estrusFixture('start', 1, ['set' => 'tentacle02']);
$caseEnvelope[0] = 'Ext_Passive_Awww_Estrus';
check(awwwEstrusParse($caseEnvelope) !== null, 'accept capitalization of the exact reserved event type');
check(awwwEstrusParse(estrusFixture('Start ', 1, ['set' => 'Tentacle02'])) === null &&
    awwwEstrusParse(estrusFixture('Start', 1, ['set' => 'UnlistedSet'])) === null &&
    awwwEstrusParse(estrusFixture('Start', 1, ['set' => ['Tentacle02']])) === null,
    'capitalization support preserves the wire grammar and set allowlist');

// Ordinary CHIM initializes a load even when automatic playthrough switching is off.
$legacyRow = ['mode' => null, 'init_id' => '81', 'init_ts' => '1709999999999'];
$legacy = awwwEstrusScope($legacyRow, 'legacy', $lease, '1710000000000');
check($legacy !== null, 'ordinary Skyrim load works with Auto Switch unset');
check(awwwEstrusScope(array_replace($legacyRow, ['mode' => 'false']), 'legacy', $lease, '1710000000000') === $legacy,
    'explicitly disabled Auto Switch uses the same ordinary load');
check(awwwEstrusScope($legacyRow, 'legacy', $lease, '1709999999999') === null,
    'ordinary load refuses packets stamped at or before its initialization');
check(awwwEstrusScope(array_replace($legacyRow, ['init_id' => null]), 'legacy', $lease, '1710000000000') === null,
    'ordinary mode requires an accepted native game load');
foreach (['', 'blocked', $token] as $wrongHeader) {
    check(awwwEstrusScope($legacyRow, $wrongHeader, $lease, '1710000000000') === null,
        'only the native legacy header admits an ordinary load');
}
check(awwwEstrusScope(array_replace($legacyRow, ['mode' => 'true']), 'legacy', $lease, '1710000000000') === null,
    'Auto Switch still requires an accepted playthrough session');

$nextLegacy = awwwEstrusScope(
    array_replace($legacyRow, ['init_id' => '82', 'init_ts' => '1710000000001']),
    'legacy',
    $lease,
    '1710000000002'
);
check($legacy !== null && $nextLegacy !== null && $legacy['load'] !== $nextLegacy['load'],
    'a subsequent ordinary Skyrim load has its own scope');
if ($legacy !== null && $nextLegacy !== null) {
    $legacyActive = awwwEstrusAdvance([], $legacy, $start, 100);
    $legacyClosed = awwwEstrusAdvance($legacyActive, $legacy, $close, 101);
    check(awwwEstrusPrompt($legacyClosed, $legacy, 101, 10, 20, '000A2C94') !== '',
        'ordinary gameplay receives the same actor-scoped aftermath in the current load');
    check(awwwEstrusPrompt($legacyActive, $nextLegacy, 101, 10, 20, '000A2C94') === '' &&
        awwwEstrusPrompt($legacyClosed, $nextLegacy, 101, 10, 20, '000A2C94') === '',
        'ordinary reload hides both active and completed prompt state from the retired load');
    check(awwwEstrusAdvance($legacyActive, $nextLegacy, $close, 101) === null,
        'orphan close cannot write after an ordinary reload');
}
fclose($lease);

check(awwwEstrusAdvance([], $scope, $sample, 100) === null, 'sample requires start');
check(awwwEstrusAdvance([], $scope, $close, 100) === null, 'close requires start');
$state = awwwEstrusAdvance([], $scope, $start, 100);
check(!array_key_exists('count', $state['active']), 'unsampled count is unknown');
$state = awwwEstrusAdvance($state, $scope, $sample, 101);
check($state['active']['count'] === 0, 'observed zero is stored');
$state = awwwEstrusAdvance($state, $scope, $count, 102);
check($state['active']['stage'] === 's41' && $state['active']['count'] === 2, 'same-tick samples follow sequence and retain the variation scene');
check(awwwEstrusAdvance($state, $scope, $sample, 103) === null, 'duplicate sequence cannot replace a newer sample');
$foreign = awwwEstrusParse(estrusFixture('sample', 4, ['scene' => 'estrus_machine01_s1', 'count' => 8]));
check(awwwEstrusAdvance($state, $scope, $foreign, 103) === null, 'different animation set cannot contribute stage or count');
check(str_contains(awwwEstrusPrompt($state, $scope, 102, 10, 20, '000A2C94'), 'It forced you to climax repeatedly (at least 2 times).'),
    'active prompt identifies the sample as a count with a verified lower bound at age zero');
check(awwwEstrusPrompt($state, $scope, 111, 10, 20, '000A2C94') !== '', 'active prompt includes the last allowed second');
check(awwwEstrusPrompt($state, $scope, 112, 10, 20, '000A2C94') === '', 'active prompt expires on wall time without a new game tick');
$reloaded = array_replace($scope, ['load' => str_repeat('d', 64)]);
check(awwwEstrusPrompt($state, $reloaded, 103, 10, 20, '000A2C94') === '', 'a retired load hides active facts');
check(awwwEstrusAdvance($state, $reloaded, $close, 103) === null, 'orphan close cannot change memory after reload');
$done = awwwEstrusAdvance($state, $scope, $close, 103);
check($done['active'] === null && $done['completed']['count'] === 2 &&
    $done['completed']['escape_started'], 'one close keeps the largest observed count and escape-start fact');
check(awwwEstrusAdvance($done, $scope, $close, 104) === null, 'second close cannot claim history');
check(awwwEstrusAdvance($done, $scope, $start, 104) === null, 'replayed start cannot reopen a closed encounter');
check(awwwEstrusAdvance($done, $scope, $sample, 104) === null, 'late sample cannot reopen a closed encounter');
check(awwwEstrusPrompt($done, $scope, 103, 10, 20, '000A2C94') !== '', 'completed prompt appears at age zero');
check(awwwEstrusPrompt($done, $reloaded, 122, 10, 20, '000A2C94') !== '', 'restored completed snapshot survives the new token through the last allowed second');
check(awwwEstrusPrompt($done, $reloaded, 123, 10, 20, '000A2C94') === '', 'aftermath has its own exact expiry');
check(awwwEstrusPrompt([], $reloaded, 103, 10, 20, '000A2C94') === '', 'restored earlier snapshot contains no aftermath');
check(awwwEstrusPrompt($done, array_replace($scope, ['character' => str_repeat('d', 32)]), 103, 10, 20, '000A2C94') === '', 'no cross-character prompt');


check(str_contains(awwwEstrusPrompt($state, $scope, 102, 10, 20, '0x000a2c94'),
    "Dark conjured tentacles — the kind whispered of in Sanguine's curses or Apocrypha's horrors — erupted around you and caught you. The encounter is still happening. While bound and naked, it is forcing relentless vaginal penetration on you. You are hoisted high in midair in an upright posture with your hands bound behind your back and your knees parted."),
    'a verified variation gives the NPC the set, phase, and exact extracted posture');
$bound = awwwEstrusAdvance(awwwEstrusAdvance([], $scope, $start, 100), $scope, $sample, 101);
check(str_contains(awwwEstrusPrompt($bound, $scope, 101, 10, 20, '000A2C94'), 'You are bound tightly and immobilized.'),
    'the named binding stage describes immobilization in present tense while active');
$stripped = awwwEstrusAdvance(
    awwwEstrusAdvance([], $scope, $start, 100),
    $scope,
    awwwEstrusParse(estrusFixture('sample', 2, ['scene' => 'estrus_tentacle01_s3'])),
    101
);
check(str_contains(awwwEstrusPrompt($stripped, $scope, 101, 10, 20, '000A2C94'), 'It stripped your clothes off, leaving you naked and exposed.'),
    'S3 describes full stripping rather than an attempt');
$exhausted = awwwEstrusAdvance(
    awwwEstrusAdvance([], $scope, $start, 100),
    $scope,
    awwwEstrusParse(estrusFixture('sample', 2, ['scene' => 'estrus_tentacle01_s9'])),
    101
);
check(str_contains(awwwEstrusPrompt($exhausted, $scope, 101, 10, 20, '000A2C94'), 'leaving you collapsed, flushed, and exhausted afterward.'),
    'S9 describes afterclimax exhaustion');
$brokeFree = awwwEstrusAdvance(
    awwwEstrusAdvance([], $scope, $start, 100),
    $scope,
    awwwEstrusParse(estrusFixture('end', 2, ['scene' => 'estrus_tentacle01_e11', 'escape_started' => true, 'count' => 1])),
    101
);
$brokeFreePrompt = awwwEstrusPrompt($brokeFree, $scope, 101, 10, 20, '000A2C94');
check(str_contains($brokeFreePrompt, 'You managed to tear free from its grip.') &&
    str_contains($brokeFreePrompt, 'It forced you to climax.') &&
    !str_contains($brokeFreePrompt, 'uncertain'),
    'E11 escaped confirms breaking free and singular climax wording without repeating uncertain-escape text');
$struggling = awwwEstrusAdvance(
    awwwEstrusAdvance([], $scope, $start, 100),
    $scope,
    awwwEstrusParse(estrusFixture('sample', 2, ['scene' => 'estrus_tentacle01_e1'])),
    101
);
check(str_contains(awwwEstrusPrompt($struggling, $scope, 101, 10, 20, '000A2C94'), 'You are struggling desperately to tear free.'),
    'E1 escape transition stays distinct from E11 escaped');
foreach (['000B2C94', 'FF001749', '', 'invalid'] as $replacementRef) {
    check(awwwEstrusPrompt($state, $scope, 102, 10, 20, $replacementRef) === '' &&
        awwwEstrusPrompt($done, $scope, 103, 10, 20, $replacementRef) === '',
        "replacement ref receives neither active nor completed state: $replacementRef");
}
$legacy = $done;
unset($legacy['actor_ref']);
$legacy['v'] = 1;
check(awwwEstrusPrompt($legacy, $scope, 103, 10, 20, '000A2C94') === '',
    'unbound previous memory stays out of prompts');
$otherStart = awwwEstrusParse(estrusFixture('start', 1, ['set' => 'machine02', 'formid' => 0xB2C94]));
$otherState = awwwEstrusAdvance($done, $scope, $otherStart, 103);
check(($otherState['actor_ref'] ?? null) === '000B2C94' && ($otherState['completed'] ?? null) === null,
    'a verified replacement start cannot inherit the prior actor’s aftermath or replay cursor');
$otherSample = awwwEstrusParse(estrusFixture('sample', 2, [
    'scene' => 'estrus_machine02_s66', 'formid' => 0xB2C94,
]));
$otherState = awwwEstrusAdvance($otherState ?? [], $scope, $otherSample, 104);
$otherPrompt = awwwEstrusPrompt($otherState ?? [], $scope, 104, 10, 20, '000B2C94');
check(str_contains($otherPrompt, 'A strange Dwemer mechanical contraption snapped into place around you') &&
    str_contains($otherPrompt, 'The forced penetration has turned frantic and overwhelming, driving you toward climax.') &&
    !str_contains($otherPrompt, 'forced you to climax') && !str_contains($otherPrompt, 'fighting not to climax') &&
    !str_contains($otherPrompt, 'did not climax'),
    'Machine II stage 6 describes frantic forced penetration without inventing an orgasm count');
$unmatched = awwwEstrusParse(estrusFixture('end', 4, ['escape_started' => true, 'formid' => 0xB2C94]));
check(awwwEstrusAdvance($state, $scope, $unmatched, 103) === null, 'a close cannot adopt a previous actor’s active state');

$tentacleAftermath = awwwEstrusPrompt($done, $scope, 103, 10, 20, '000A2C94');
check(str_contains($tentacleAftermath, "Sanguine's curses or Apocrypha's horrors") &&
    str_contains($tentacleAftermath, 'The encounter has ended.'), 'the aftermath identifies the tentacle framing in-world');
check(str_contains($tentacleAftermath, 'You tried to break free, though how the encounter ended is uncertain.'),
    'the end flag gives an attempt and leaves its result open when E*1 was not observed');
$machineEnd = awwwEstrusParse(estrusFixture('end', 3, ['escape_started' => false, 'formid' => 0xB2C94]));
$machineDone = awwwEstrusAdvance($otherState, $scope, $machineEnd, 105);
$machineAftermath = awwwEstrusPrompt($machineDone, $scope, 105, 10, 20, '000B2C94');
check(str_contains($machineAftermath, 'Dwemer mechanical contraption') &&
    str_contains($machineAftermath, 'The encounter has ended.'), 'machine aftermath retains the in-world trigger without inventing a pressure plate');
foreach ([$tentacleAftermath, $otherPrompt, $machineAftermath] as $inWorldPrompt) {
    check(str_contains($inWorldPrompt, 'You do not know who conjured or triggered this unless you witnessed it yourself.') &&
        preg_match('/shout|greybeards|silent ruin|blackreach|player|chaurus eggs|birth|pressure plate|estrus plague/i', $inWorldPrompt) === 0,
        'keep the affected NPC’s knowledge in-world and omit unestablished mechanics or invented causes');
}
check(!str_contains($machineAftermath, "Sanguine's curses") && !str_contains($tentacleAftermath, 'Dwemer mechanical contraption'),
    'the two accounts follow the verified set');
foreach ([
    'tentacle01' => [
        ['estrus_tentacle01_s45', 'hoisted high in midair and leaned far back with your thighs spread wide apart'],
        ['estrus_tentacle01_s61', 'both legs hoisted above your head and spread wide open'],
        ['estrus_tentacle01_s83', 'arched nearly flat on your back with your knees splayed wide and one foot hooked higher'],
    ],
    'machine01' => [
        ['estrus_machine01_s44', 'suspended nearly horizontal on your back in the contraption with your hands locked behind your back'],
        ['estrus_machine01_s7', 'stretched flat on your back along the frame with your arms pinned straight back behind your head'],
    ],
    'etc01' => [
        ['estrus_etc01_s44', 'suspended pitched forward in the creature mass with your arms spread out wide'],
        ['estrus_etc01_s45', 'hoisted leaning back with your knees tucked high and wide'],
    ],
    'etc07' => [
        ['estrus_etc07_s1', 'lying flat on your back on the bedroll'],
        ['estrus_etc07_s61', 'hips tilted up and your knees pulled back and spread wide open'],
    ],
    'etc09' => [
        ['estrus_etc09_s1', 'lying flat on your back on the ground'],
        ['estrus_etc09_s61', 'pinned on your back with your hips tilted up'],
    ],
] as $poseSet => $cases) {
    $poseStart = awwwEstrusAdvance([], $scope, awwwEstrusParse(estrusFixture('start', 1, ['set' => $poseSet, 'formid' => 0xD2C94])), 100);
    $seq = 2;
    foreach ($cases as [$poseScene, $phrase]) {
        $poseState = awwwEstrusAdvance($poseStart, $scope, awwwEstrusParse(estrusFixture('sample', $seq++, ['scene' => $poseScene, 'formid' => 0xD2C94])), 101);
        $rendered = awwwEstrusPrompt($poseState, $scope, 101, 10, 20, '000D2C94');
        check(str_contains($rendered, $phrase) && !str_contains($rendered, strtoupper(explode('_', $poseScene)[2])),
            "$poseScene includes verified posture ($phrase) without leaking raw scene codes");
        if ($poseSet === 'etc09') {
            check(!str_contains($rendered, 'bedroll') && !str_contains($rendered, ' on the bed.'),
                "$poseScene does not hallucinate a bedroll or bed onto living ooze");
        }
    }
}
foreach ([
    'etc07' => 'ambushed you on a bedroll and pinned you down',
    'etc08' => 'ambushed you on a bed and pinned you down',
    'etc09' => 'living, viscous ooze surged over you',
] as $set => $expectedPhrase) {
    $setState = awwwEstrusAdvance([], $scope, awwwEstrusParse(estrusFixture('start', 1, ['set' => $set, 'formid' => 0xC2C94])), 100);
    check(str_contains(awwwEstrusPrompt($setState, $scope, 100, 10, 20, '000C2C94'), $expectedPhrase),
        "$set prompt uses concrete encounter opening");
}
$plainStart = awwwEstrusParse(estrusFixture('start', 1));
$plainState = awwwEstrusAdvance([], $scope, $plainStart, 100);
$plainPrompt = awwwEstrusPrompt($plainState, $scope, 100, 10, 20, '000A2C94');
check(str_contains($plainPrompt, 'The encounter is still happening.') &&
    !str_contains($plainPrompt, "Sanguine's curses") && !str_contains($plainPrompt, 'Dwemer mechanical contraption'),
    'unknown set keeps an active encounter without inventing its origin');

$second = awwwEstrusParse(estrusFixture('start', 1, ['encounter_id' => '71-2', 'set' => 'machine02']));
$overlapping = awwwEstrusAdvance($done, $scope, $second, 105);
$activeOnly = awwwEstrusPrompt($overlapping, $scope, 105, 10, 20, '000A2C94');
check(str_contains($activeOnly, 'Dwemer mechanical contraption') && !str_contains($activeOnly, "Sanguine's curses"),
    'a current encounter takes priority over recent aftermath for the same actor');
check(str_contains(awwwEstrusPrompt($overlapping, $scope, 115, 10, 20, '000A2C94'), "Sanguine's curses"),
    'earlier aftermath returns during its own window when current context expires');
$unknownEscape = awwwEstrusParse(estrusFixture('end', 4));
check($unknownEscape !== null && awwwEstrusAdvance($state, $scope, $unknownEscape, 103)['completed']['escape_started'] === null,
    'a verified close can carry an unknown escape signal');

final class EstrusCasFixture
{
    public int $reads = 0;
    public int $writes = 0;

    public function __construct(private array $outcomes, private array $active)
    {
    }

    public function fetchOne(string $query, array $parameters): array
    {
        if (str_starts_with($query, 'WITH changed')) {
            return $this->outcomes[$this->writes++] ?? [];
        }
        $this->reads++;
        return ['id' => '17', 'npc_name' => 'Estrus Companion', 'refid' => '000A2C94',
            'state' => json_encode($this->active, JSON_THROW_ON_ERROR)];
    }
}

foreach ([
    ['responses' => [['outcome' => 'conflict'], ['outcome' => 'applied']], 'queries' => 2, 'history' => 1],
    ['responses' => [[], ['outcome' => 'applied']], 'queries' => 1, 'history' => 0],
    ['responses' => [['outcome' => 'conflict'], ['outcome' => 'conflict']], 'queries' => 2, 'history' => 0],
] as $case) {
    $db = new EstrusCasFixture($case['responses'], $state);
    $calls = 0;
    awwwEstrusHandle($db, $scope, $close, 103, static function (array $info, string $audience, bool $returnId) use (&$calls): int {
        $calls++;
        check($info[0] === 'infoaction' && $audience === '|Estrus Companion|' && $returnId,
            'only the affected actor receives the winning history call');
        check(str_contains($info[3], 'encounter with conjured tentacles ended') &&
            str_contains($info[3], 'forced relentless vaginal penetration on them') &&
            str_contains($info[3], 'They were hoisted high in midair in an upright posture with their hands bound behind their back and their knees parted.') &&
            str_contains($info[3], 'It forced them to climax at least 2 times.') &&
            str_contains($info[3], 'They tried to break free, though the outcome was uncertain.') &&
            !str_contains($info[3], 'S41') && !str_contains($info[3], 'S4') && !str_contains($info[3], 'pressure plate') &&
            !str_contains($info[3], 'Estrus plague'),
            'history uses concrete observed facts without raw IDs or invented lore');
        return 1;
    });
    check($db->reads === $case['queries'] && $db->writes === $case['queries'] && $calls === $case['history'],
        'only explicit conflict may reread and retry the CAS once');
}
