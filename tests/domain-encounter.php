<?php
declare(strict_types=1);

require_once __DIR__ . '/../awww-estrus/src/Encounter.php';

function expectTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) .
            "\nActual: " . var_export($actual, true));
    }
}

function baseSettings(): array
{
    return ['cries' => true, 'reactions' => true, 'chance' => 100, 'cooldown' => 25, 'aftermath' => 30];
}

function basePacket(string $scene = 'estrus_tentacle01_s1', int $count = 0, int $mode = 0, int $step = 1): array
{
    return ['run' => 1, 'step' => $step, 'ref' => -16711169, 'scene' => $scene, 'count' => $count, 'mode' => $mode];
}

function receipt(array $packet, string $ticket, string $turn, int $result = 1, string $reason = '', ?int $step = null): array
{
    $packet['step'] = $step ?? ($packet['step'] + 1);
    $packet['ticket'] = $ticket;
    $packet['turn'] = $turn;
    $packet['result'] = $result;
    $packet['reason'] = $reason;
    return $packet;
}

function uuid(int $n, bool $upper = false): string
{
    $id = sprintf('00000000-0000-4000-8000-%012d', $n);
    return $upper ? strtoupper($id) : $id;
}

$settings = baseSettings();
expectTrue(class_exists(\Awww\Estrus\Encounter::class), 'Encounter domain class must load');
expectTrue(class_exists(\Awww\Estrus\Scene::class), 'Scene domain class must load');

foreach (['tentacle01', 'tentacle02', 'machine01', 'machine02', 'etc01', 'etc02', 'etc07', 'etc08', 'etc09'] as $set) {
    $parsed = \Awww\Estrus\Scene::parse('estrus_' . $set . '_s1');
    expectSame($set, $parsed['set'] ?? null, 'Every approved scene family must parse: ' . $set);
}
$variationA = \Awww\Estrus\Scene::pose('tentacle01', 's44');
$variationB = \Awww\Estrus\Scene::pose('tentacle01', 's45');
expectTrue(is_string($variationA) && str_contains($variationA, 'knees pulled higher'), 'Known variation s44 must retain its distinct pose');
expectTrue(is_string($variationB) && str_contains($variationB, 'leaned far back'), 'Known variation s45 must retain its distinct pose');
expectSame(null, \Awww\Estrus\Scene::parse('estrus_etc07_e1'), 'Bed scenes do not have escape phases');
expectSame(null, \Awww\Estrus\Scene::parse('estrus_tentacle01_s47'), 'Unregistered variation must be rejected');

$tentacleContextState = [];
$tentacleContextPacket = basePacket('estrus_tentacle01_s44');
\Awww\Estrus\Encounter::pulse($tentacleContextState, $tentacleContextPacket, 50, $settings);
$tentacleContext = \Awww\Estrus\Encounter::context($tentacleContextState, 50);
expectTrue(is_string($tentacleContext) && str_contains($tentacleContext, 'plague of tentacle attacks') &&
    str_contains($tentacleContext, 'knees pulled higher'),
    'Context must preserve the Skyrim-wide tentacle plague and the observed s44 pose');
$machineContextState = [];
$machineContextPacket = basePacket('estrus_machine01_s1');
\Awww\Estrus\Encounter::pulse($machineContextState, $machineContextPacket, 50, $settings);
$machineContext = \Awww\Estrus\Encounter::context($machineContextState, 50);
expectTrue(is_string($machineContext) && str_contains($machineContext, 'Dwemer pressure plate') &&
    str_contains($machineContext, 'triggered a strange mechanical contraption'),
    'Context must explain the observed pressure plate trigger');

$state = [];
$bad = basePacket();
$bad['unexpected'] = 'must reject whole packet';
$before = $state;
$badResponse = \Awww\Estrus\Encounter::pulse($state, $bad, 100, $settings);
expectSame(0, $badResponse['accepted'], 'Unknown wire keys must be rejected');
expectSame($before, $state, 'Invalid wire must not mutate state');

$bad = basePacket();
$bad['ref'] = 2147483648;
$badResponse = \Awww\Estrus\Encounter::pulse($state, $bad, 100, $settings);
expectSame(0, $badResponse['accepted'], 'Out of range signed references must be rejected');
expectSame($before, $state, 'Bad signed reference must not mutate state');

$badSettings = $settings;
$badSettings['chance'] = 101;
$badResponse = \Awww\Estrus\Encounter::pulse($state, basePacket(), 100, $badSettings);
expectSame(0, $badResponse['accepted'], 'Invalid settings must be rejected');
expectSame($before, $state, 'Invalid settings must not mutate state');

$packet = basePacket('ESTRUS_TENTACLE01_S1');
$first = \Awww\Estrus\Encounter::pulse($state, $packet, 100, $settings);
expectSame(['accepted', 'step', 'ticket', 'kind', 'wait'], array_keys($first), 'Pulse response must be the flat wire DTO');
expectSame(1, $first['accepted'], 'Fresh active snapshot must be accepted');
expectSame(1, $first['step'], 'Accepted response must echo the accepted step');
expectSame('stage', $first['kind'], 'A fresh active scene may offer its first stage reaction');
expectTrue(preg_match('/\A[a-f0-9]{32}\z/', $first['ticket']) === 1, 'Tickets must be lowercase opaque tokens');

$duplicate = \Awww\Estrus\Encounter::pulse($state, $packet, 101, $settings);
expectSame($first['ticket'], $duplicate['ticket'], 'Exact duplicate step must return the same ticket');
expectSame($first['kind'], $duplicate['kind'], 'Exact duplicate must preserve its kind');

$changedSameStep = $packet;
$changedSameStep['count'] = 1;
$before = $state;
$rejected = \Awww\Estrus\Encounter::pulse($state, $changedSameStep, 102, $settings);
expectSame(0, $rejected['accepted'], 'A changed snapshot cannot reuse its step');
expectSame($before, $state, 'Conflicting duplicate step must not mutate state');

$receiptOnOldStep = receipt($packet, $first['ticket'], uuid(1), 1, '', 1);
$rejected = \Awww\Estrus\Encounter::pulse($state, $receiptOnOldStep, 102, $settings);
expectSame(0, $rejected['accepted'], 'A receipt must use a new step, not alter an old step');
expectSame($before, $state, 'Receipt attached to an old step must not mutate state');

$oldStep = basePacket('estrus_tentacle01_s2', 0, 0, 0);
$rejected = \Awww\Estrus\Encounter::pulse($state, $oldStep, 103, $settings);
expectSame(0, $rejected['accepted'], 'Reordered snapshot must be rejected');
expectSame($before, $state, 'Reordered snapshot must not mutate state');

$substituted = basePacket('estrus_tentacle01_s2', 0, 0, 2);
$substituted['ref'] = -16711170;
$rejected = \Awww\Estrus\Encounter::pulse($state, $substituted, 104, $settings);
expectSame(0, $rejected['accepted'], 'Signed actor reference substitution must be rejected');
expectSame($before, $state, 'Actor reference substitution must not mutate state');

$stale = [];
$staleSettings = $settings;
$staleSettings['cooldown'] = 5;
$offer1 = \Awww\Estrus\Encounter::pulse($stale, basePacket(), 200, $staleSettings);
$nextScene = basePacket('estrus_tentacle01_s2', 0, 0, 2);
$staleWire = receipt($nextScene, $offer1['ticket'], '', 0, 'stale', 2);
$offer2 = \Awww\Estrus\Encounter::pulse($stale, $staleWire, 206, $staleSettings);
expectSame(1, $offer2['accepted'], 'Matching stale offer receipt and newer scene must be accepted together');
expectTrue($offer1['ticket'] !== $offer2['ticket'], 'A fresh scene must get a new ticket after stale decline');
expectSame(null, \Awww\Estrus\Encounter::claim($stale, $offer1['ticket'], 'stage', uuid(9), 206, $staleSettings),
    'A stale scene ticket must not be claimed');
expectTrue(is_array(\Awww\Estrus\Encounter::claim($stale, $offer2['ticket'], 'stage', uuid(10), 206, $staleSettings)),
    'The current scene ticket must remain claimable');
expectSame(null, \Awww\Estrus\Encounter::claim($stale, $offer2['ticket'], 'stage', uuid(10), 206, $staleSettings),
    'A claimed turn cannot be claimed a second time, even with the same turn ID');

$queueState = [];
$queueSettings = $settings;
$queueSettings['cooldown'] = 5;
$stagePacket = basePacket();
$stageOffer = \Awww\Estrus\Encounter::pulse($queueState, $stagePacket, 300, $queueSettings);
$stageTurn = uuid(20);
$stageClaim = \Awww\Estrus\Encounter::claim($queueState, strtoupper($stageOffer['ticket']), 'STAGE', strtoupper($stageTurn), 300, $queueSettings);
expectTrue(is_array($stageClaim), 'Initial stage should claim with Papyrus case normalization');
expectTrue(str_contains($stageClaim['instruction'], 'no addressee') &&
    !str_contains(strtolower($stageClaim['instruction']), 'player'),
    'Stage direction must request unaddressed in-character words without naming the player');
\Awww\Estrus\Encounter::generated($queueState, $stageTurn, 'A very brief original reaction.', 301);
$stageReceipt = receipt($stagePacket, strtoupper($stageOffer['ticket']), strtoupper($stageTurn), 1, '', 2);
$played = \Awww\Estrus\Encounter::pulse($queueState, $stageReceipt, 302, $queueSettings);
expectSame(1, $played['accepted'], 'Generated-before-receipt order must work');
expectSame(1, \Awww\Estrus\Encounter::status($queueState, 302)['heard'], 'Only a successful playback receipt counts as heard');
expectSame('played', \Awww\Estrus\Encounter::status($queueState, 302)['last'], 'Status must expose the verified playback code');
expectSame('stage', \Awww\Estrus\Encounter::status($queueState, 302)['lastKind'], 'Status must expose the verified playback kind');

$prior = \Awww\Estrus\Encounter::pulse($queueState, basePacket('estrus_tentacle01_s41', 0, 0, 3), 307, $queueSettings);
expectSame('stage', $prior['kind'], 'The remark has been waiting since before the count rose');
$countPacket = basePacket('estrus_tentacle01_s41', 2, 0, 4);
$countOne = \Awww\Estrus\Encounter::pulse($queueState, $countPacket, 311, $queueSettings);
expectSame('cry', $countOne['kind'], 'Confirmed count increase must schedule a cry');
$cryOneClaim = \Awww\Estrus\Encounter::claim($queueState, $countOne['ticket'], 'cry', uuid(21), 311, $queueSettings);
expectTrue(is_array($cryOneClaim), 'First queued count must be claimable');
expectTrue(str_contains($cryOneClaim['situation'], 'first'), 'First confirmed count must retain its own ordinal evidence');
$cryOneReceipt = receipt($countPacket, $countOne['ticket'], uuid(21), 1, '', 5);
$cryOneAck = \Awww\Estrus\Encounter::pulse($queueState, $cryOneReceipt, 315, $queueSettings, static fn()=>10);
expectSame(1, $cryOneAck['accepted'], 'First cry receipt must be accepted');
$fairStage = \Awww\Estrus\Encounter::pulse($queueState, $cryOneReceipt, 316, $queueSettings);
expectSame('stage', $fairStage['kind'], 'Stage opportunity must be interleaved before later queued cries');
$stageTwoClaim = \Awww\Estrus\Encounter::claim($queueState, $fairStage['ticket'], 'stage', uuid(22), 316, $queueSettings);
expectTrue(is_array($stageTwoClaim), 'Interleaved stage must be claimable');
$stageTwoReceipt = receipt($countPacket, $fairStage['ticket'], uuid(22), 1, '', 6);
$stageTwoAck = \Awww\Estrus\Encounter::pulse($queueState, $stageTwoReceipt, 317, $queueSettings);
expectSame(1, $stageTwoAck['accepted'], 'Interleaved stage receipt must be accepted');
$cryTwo = \Awww\Estrus\Encounter::pulse($queueState, $stageTwoReceipt, 318, $queueSettings);
expectSame('cry', $cryTwo['kind'], 'Second count must remain queued after the stage reaction');
$cryTwoClaim = \Awww\Estrus\Encounter::claim($queueState, $cryTwo['ticket'], 'cry', uuid(23), 318, $queueSettings);
expectTrue(is_array($cryTwoClaim), 'Second confirmed count must be independently claimable');
expectTrue(str_contains($cryTwoClaim['situation'], 'second'), 'Second cry must retain its own ordinal evidence');
$cryTwoReceipt = receipt($countPacket, $cryTwo['ticket'], uuid(23), 1, '', 7);
$cryTwoAck = \Awww\Estrus\Encounter::pulse($queueState, $cryTwoReceipt, 319, $queueSettings);
expectSame(1, $cryTwoAck['accepted'], 'Second cry receipt must be accepted');
expectSame(4, \Awww\Estrus\Encounter::status($queueState, 319)['heard'], 'Stage and both count cries must each be confirmed once');
expectSame('', $cryTwoAck['ticket'], 'A claimed or completed ticket must not be advertised as a new ticket');

// Prefer two fresh counts to an unclaimed remark but do not starve a waiting remark.
foreach ([[1,10,'cry'], [4,10,'stage'], [5,10,'cry'], [8,10,'cry'], [5,30,'cry'], [11,30,'cry']] as [$elapsed,$gap,$expected]) {
    $burst = [];
    $first = \Awww\Estrus\Encounter::pulse($burst, basePacket(), 6000, $settings);
    $rise = basePacket('estrus_tentacle01_s1', 2, 0, 2);
    $fresh = \Awww\Estrus\Encounter::pulse($burst, $rise, 6001, $settings);
    expectSame('cry', $fresh['kind'], 'A new burst takes the first slot');
    \Awww\Estrus\Encounter::claim($burst, $fresh['ticket'], 'cry', uuid(160), 6001, $settings);
    $reply = receipt($rise, $fresh['ticket'], uuid(160), 1, '', 3);
    $next = \Awww\Estrus\Encounter::pulse($burst, $reply, 6001+$elapsed, $settings, static fn()=>$gap);
    expectSame($expected, $next['kind'], 'Priority depends on stage age and remaining cry deadline');
    if ($expected === 'cry') {
        expectSame(2, $burst['pending']['count'], 'No count reordering');
        \Awww\Estrus\Encounter::claim($burst, $next['ticket'], 'cry', uuid(161), 6001+$elapsed, $settings);
        $last = receipt($rise, $next['ticket'], uuid(161), 1, '', 4);
        expectSame('stage', \Awww\Estrus\Encounter::pulse($burst, $last, 6002+$elapsed, $settings)['kind'],
            'A current stage remains eligible after the burst');
    }
}

$packed = [];
$packet = basePacket('estrus_tentacle01_s1', 1);
$admitted = \Awww\Estrus\Encounter::pulse($packed, $packet, 7000, $settings);
\Awww\Estrus\Encounter::claim($packed, $admitted['ticket'], 'cry', uuid(162), 7000, $settings);
foreach ([2=>9,3=>17] as $step=>$rise) {
    $packet = basePacket('estrus_tentacle01_s1', $rise, 0, $step);
    expectSame(1, \Awww\Estrus\Encounter::pulse($packed, $packet, 7000+$step, $settings)['accepted'], 'Bounded burst');
}
$back = receipt($packet, $admitted['ticket'], uuid(162), 0, 'busy', 4);
$rest = \Awww\Estrus\Encounter::pulse($packed, $back, 7004, $settings);
expectSame(1, $rest['accepted'], 'Busy plus a full queue cannot invalidate the encounter');
expectSame(1, $packed['pending']['count'], 'Earliest retry retains its place');
expectSame(2, $packed['queue'][0]['count'], 'The second confirmed count keeps its place');

$busyReasons = ['busy', 'director_scene', 'push_to_talk', 'comment_owned'];
foreach ($busyReasons as $index => $reason) {
    $busyState = [];
    $busyPacket = basePacket('estrus_machine01_s1');
    $old = \Awww\Estrus\Encounter::pulse($busyState, $busyPacket, 400 + $index * 30, $settings);
    $busyReceipt = receipt($busyPacket, $old['ticket'], uuid(30 + $index), 0, strtoupper($reason), 2);
    $retry = \Awww\Estrus\Encounter::pulse($busyState, $busyReceipt, 405 + $index * 30, $settings);
    expectSame(1, $retry['accepted'], 'Known pre-asking native floor refusal should be processed');
    expectTrue($retry['ticket'] !== '' && $retry['ticket'] !== $old['ticket'],
        'Known busy refusal should mint one fresh ticket');
    $duplicateRetry = \Awww\Estrus\Encounter::pulse($busyState, $busyReceipt, 406 + $index * 30, $settings);
    expectSame($retry['ticket'], $duplicateRetry['ticket'], 'Exact duplicate busy receipt must not mint another retry');
}

$claimedBusy = [];
$claimedPacket = basePacket();
$claimedOffer = \Awww\Estrus\Encounter::pulse($claimedBusy, $claimedPacket, 550, $settings);
$claimedTurn = uuid(45);
expectTrue(is_array(\Awww\Estrus\Encounter::claim($claimedBusy, $claimedOffer['ticket'], 'stage', $claimedTurn, 550, $settings)),
    'Admitted request must claim the offered turn');
$claimedRetry = \Awww\Estrus\Encounter::pulse($claimedBusy,
    receipt($claimedPacket, $claimedOffer['ticket'], $claimedTurn, 0, 'busy', 2), 551, $settings);
expectTrue($claimedRetry['ticket'] !== '' && $claimedRetry['ticket'] !== $claimedOffer['ticket'],
    'A matching busy receipt after claim may retry while the original event is fresh');

$noRetryState = [];
$noRetryPacket = basePacket();
$noRetryOffer = \Awww\Estrus\Encounter::pulse($noRetryState, $noRetryPacket, 600, $settings);
$noRetryTurn = uuid(50);
\Awww\Estrus\Encounter::claim($noRetryState, $noRetryOffer['ticket'], 'stage', $noRetryTurn, 600, $settings);
$unknownSkipReceipt = receipt($noRetryPacket, $noRetryOffer['ticket'], $noRetryTurn, 0, 'server_skipped', 2);
$unknownSkip = \Awww\Estrus\Encounter::pulse($noRetryState, $unknownSkipReceipt, 601, $settings);
expectSame('', $unknownSkip['ticket'], 'Unknown skip must not replay');
$unrelated = basePacket('estrus_tentacle01_s2', 0, 0, 3);
$wrongReceipt = receipt($unrelated, $noRetryOffer['ticket'], uuid(999), 0, 'busy', 4);
$unrelatedAdvance = \Awww\Estrus\Encounter::pulse($noRetryState, $wrongReceipt, 602, $settings);
expectSame(1, $unrelatedAdvance['accepted'], 'A wrong or reused receipt must not block a valid newer observation');
expectSame('', $unrelatedAdvance['ticket'], 'An unrelated receipt must not revive an old ticket');
expectSame(null, \Awww\Estrus\Encounter::claim($noRetryState, $noRetryOffer['ticket'], 'stage', uuid(51), 603, $settings),
    'Spent ticket must not claim after an ambiguous result');

$notQueuedState = [];
$notQueuedPacket = basePacket();
$notQueuedOffer = \Awww\Estrus\Encounter::pulse($notQueuedState, $notQueuedPacket, 650, $settings);
$notQueuedReceipt = receipt($notQueuedPacket, $notQueuedOffer['ticket'], '', 0, 'not_queued', 2);
$notQueued = \Awww\Estrus\Encounter::pulse($notQueuedState, $notQueuedReceipt, 651, $settings);
expectSame(1, $notQueued['accepted'], 'Synchronous not_queued must settle an exact unclaimed offer');
expectSame('', $notQueued['ticket'], 'Synchronous not_queued must not replay');

$expiredState = [];
$expiredPacket = basePacket();
$expired = \Awww\Estrus\Encounter::pulse($expiredState, $expiredPacket, 700, $settings);
$expiredTurn = uuid(60);
\Awww\Estrus\Encounter::claim($expiredState, $expired['ticket'], 'stage', $expiredTurn, 700, $settings);
$expiredReceipt = receipt($expiredPacket, $expired['ticket'], $expiredTurn, 0, 'busy', 2);
$expiredRetry = \Awww\Estrus\Encounter::pulse($expiredState, $expiredReceipt, 721, $settings);
expectSame('', $expiredRetry['ticket'], 'Busy retry must obey the original hard age limit');
expectSame(null, \Awww\Estrus\Encounter::claim($expiredState, $expired['ticket'], 'stage', uuid(61), 721, $settings),
    'Expired stage ticket must be spent');

$endState = [];
$endStart = basePacket();
$endOffer = \Awww\Estrus\Encounter::pulse($endState, $endStart, 800, $settings);
$endTurn = uuid(70);
expectTrue(is_array(\Awww\Estrus\Encounter::claim($endState, $endOffer['ticket'], 'stage', $endTurn, 800, $settings)),
    'Pre-end turn can claim while scene is active');
$endPacket = basePacket('estrus_tentacle01_s9', 0, 1, 2);
$ended = \Awww\Estrus\Encounter::pulse($endState, $endPacket, 801, $settings);
expectSame(1, $ended['accepted'], 'End snapshot must be accepted');
expectSame('', $ended['ticket'], 'End snapshot cannot issue new speech');
expectSame(0, $ended['wait'], 'Finished encounter must stop polling');
expectSame(null, \Awww\Estrus\Encounter::claim($endState, $endOffer['ticket'], 'stage', uuid(71), 802, $settings),
    'No new claim is allowed after end');
expectTrue(is_string(\Awww\Estrus\Encounter::context($endState, 802)),
    'Same-session aftermath context must be available after a clean end');
expectSame(1, \Awww\Estrus\Encounter::status($endState, 802)['pending'],
    'An admitted pre-end turn remains pending until its exact receipt settles');
$afterEndReceipt = receipt($endPacket, $endOffer['ticket'], $endTurn, 1, '', 3);
$afterEnd = \Awww\Estrus\Encounter::pulse($endState, $afterEndReceipt, 803, $settings);
expectSame(1, $afterEnd['accepted'], 'A receipt for a pre-end claimed turn must settle after end');
expectSame(1, \Awww\Estrus\Encounter::status($endState, 803)['heard'], 'Post-end receipt must count confirmed playback');
$lateEnd = $endPacket;
$lateEnd['step'] = 4;
\Awww\Estrus\Encounter::pulse($endState, $lateEnd, 803 + 31 * 60, $settings);
expectSame(null, \Awww\Estrus\Encounter::context($endState, 803 + 31 * 60),
    'Aftermath context must expire at its configured bound');

$orderState = [];
$orderPacket = basePacket();
$orderOffer = \Awww\Estrus\Encounter::pulse($orderState, $orderPacket, 900, $settings);
$orderTurn = uuid(80);
\Awww\Estrus\Encounter::claim($orderState, $orderOffer['ticket'], 'stage', $orderTurn, 900, $settings);
\Awww\Estrus\Encounter::pulse($orderState, receipt($orderPacket, $orderOffer['ticket'], $orderTurn, 1, '', 2), 901, $settings);
\Awww\Estrus\Encounter::generated($orderState, strtoupper($orderTurn), 'A much longer sentence, shaped carefully.', 902);
expectTrue(isset($orderState['last_style']) && !str_contains(json_encode($orderState), 'much longer sentence'),
    'Receipt-before-generation must retain only a safe style shape, never raw model text');

$failedState = [];
$failedPacket = basePacket();
$failedOffer = \Awww\Estrus\Encounter::pulse($failedState, $failedPacket, 1000, $settings);
$failedTurn = uuid(90);
\Awww\Estrus\Encounter::claim($failedState, $failedOffer['ticket'], 'stage', $failedTurn, 1000, $settings);
\Awww\Estrus\Encounter::generated($failedState, $failedTurn, 'Never retain this failed sentence.', 1001);
\Awww\Estrus\Encounter::pulse($failedState,
    receipt($failedPacket, $failedOffer['ticket'], $failedTurn, -1, 'playback_failed', 2), 1002, $settings);
expectTrue(!str_contains(json_encode($failedState), 'Never retain this failed sentence'),
    'Failed generation must not be retained in state');

$aftermathOff = $settings;
$aftermathOff['aftermath'] = 0;
$noAftermath = [];
$endPacketNoAftermath = basePacket('estrus_machine01_s9', 0, 1);
\Awww\Estrus\Encounter::pulse($noAftermath, $endPacketNoAftermath, 1100, $aftermathOff);
expectSame(null, \Awww\Estrus\Encounter::context($noAftermath, 1100), 'Disabled aftermath must not be exposed');

$initialCountState = [];
$initialCount = \Awww\Estrus\Encounter::pulse($initialCountState,
    basePacket('estrus_tentacle01_s1', 1), 1200, $settings);
expectSame('cry', $initialCount['kind'], 'A nonzero confirmed first sample must prioritize its fresh cry');
$initialCountClaim = \Awww\Estrus\Encounter::claim($initialCountState, $initialCount['ticket'], 'cry', uuid(110), 1200, $settings);
expectTrue(is_array($initialCountClaim) && str_contains($initialCountClaim['situation'], 'first'),
    'A nonzero first sample must carry only its confirmed count evidence');

foreach (['estrus_tentacle01_s9', 'estrus_tentacle01_e11', 'estrus_machine01_e41'] as $closingScene) {
    $closingState = [];
    $closing = \Awww\Estrus\Encounter::pulse($closingState, basePacket($closingScene), 1300, $settings);
    expectSame(1, $closing['accepted'], 'Validated OStim closing scene must remain accepted while mode is active');
    expectSame('', $closing['ticket'], 'S9 and completed escape phases must not start a new stage turn');
}

$abandonedState = [];
\Awww\Estrus\Encounter::pulse($abandonedState, basePacket(), 1400, $settings);
$abandonedPacket = basePacket('estrus_tentacle01_s9', 0, 3, 2);
\Awww\Estrus\Encounter::pulse($abandonedState, $abandonedPacket, 1401, $settings);
expectSame(null, \Awww\Estrus\Encounter::context($abandonedState, 1401),
    'Mode 3 abandoned state must not expose aftermath context');

$preemptState = [];
$preemptedStage = \Awww\Estrus\Encounter::pulse($preemptState, basePacket(), 1500, $settings);
$preemptCry = \Awww\Estrus\Encounter::pulse($preemptState,
    basePacket('estrus_tentacle01_s1', 1, 0, 2), 1501, $settings);
expectSame('cry', $preemptCry['kind'], 'A fresh count rise must preempt an unclaimed stage ticket in the same pose');
expectSame(null, \Awww\Estrus\Encounter::claim($preemptState, $preemptedStage['ticket'], 'stage', uuid(120), 1501, $settings),
    'The preempted stage ticket must not be claimed');
expectTrue(is_array(\Awww\Estrus\Encounter::claim($preemptState, $preemptCry['ticket'], 'cry', uuid(121), 1501, $settings)),
    'The prioritized fresh cry must be claimable');

$disabledState = [];
$disabledOffer = \Awww\Estrus\Encounter::pulse($disabledState, basePacket(), 1600, $settings);
$disabledSettings = $settings;
$disabledSettings['reactions'] = false;
expectSame(null, \Awww\Estrus\Encounter::claim($disabledState, $disabledOffer['ticket'], 'stage', uuid(130), 1601, $disabledSettings),
    'Settings changed before claim must suppress the old offer');
expectSame(0, \Awww\Estrus\Encounter::status($disabledState, 1601)['pending'],
    'A disabled offer must not remain pending');

$jsonbState = [];
$jsonbPacket = basePacket();
$jsonbOffer = \Awww\Estrus\Encounter::pulse($jsonbState, $jsonbPacket, 1700, $settings);
$jsonbState['last_wire'] = array_reverse($jsonbState['last_wire'], true);
$jsonbDuplicate = \Awww\Estrus\Encounter::pulse($jsonbState, $jsonbPacket, 1701, $settings);
expectSame(1, $jsonbDuplicate['accepted'], 'JSONB key reordering must not invalidate an exact duplicate');
expectSame($jsonbOffer['ticket'], $jsonbDuplicate['ticket'], 'JSONB reordering must preserve the exact ticket');

$styleState = [];
$stylePacket = basePacket('estrus_tentacle01_s41');
$styleFirst = \Awww\Estrus\Encounter::pulse($styleState, $stylePacket, 1800, $settings);
$styleTurnA = uuid(140);
\Awww\Estrus\Encounter::claim($styleState, $styleFirst['ticket'], 'stage', $styleTurnA, 1800, $settings);
\Awww\Estrus\Encounter::pulse($styleState, receipt($stylePacket, $styleFirst['ticket'], $styleTurnA, 1, '', 2), 1801, $settings);
$styleHoldPacket = basePacket('estrus_tentacle01_s42', 0, 0, 3);
$styleSecond = \Awww\Estrus\Encounter::pulse($styleState, $styleHoldPacket, 1831, $settings);
expectSame('stage', $styleSecond['kind'], 'Long verified hold can receive one fresh stage turn');
$styleTurnB = uuid(141);
\Awww\Estrus\Encounter::claim($styleState, $styleSecond['ticket'], 'stage', $styleTurnB, 1831, $settings);
\Awww\Estrus\Encounter::generated($styleState, $styleTurnB,
    'This confirmed sentence uses a steady cadence with enough words to show the shape clearly.', 1832);
\Awww\Estrus\Encounter::pulse($styleState,
    receipt($styleHoldPacket, $styleSecond['ticket'], $styleTurnB, 1, '', 4), 1833, $settings);
$latestStyle = $styleState['last_style'];
\Awww\Estrus\Encounter::generated($styleState, $styleTurnA, 'Brief words.', 1834);
expectSame($latestStyle, $styleState['last_style'],
    'A late older generated callback must not overwrite a newer confirmed style fingerprint');

$lost = [];
$lostWire = basePacket('estrus_tentacle01_s41', 1);
$onlyCries = ['reactions'=>false] + $settings;
$lostOffer = \Awww\Estrus\Encounter::pulse($lost, $lostWire, 2000, $onlyCries);
\Awww\Estrus\Encounter::claim($lost, $lostOffer['ticket'], 'cry', uuid(150), 2000, $onlyCries);
for ($i = 1; $i <= 17; ++$i) {
    $lostWire['step']++;
    $poll = \Awww\Estrus\Encounter::pulse($lost, $lostWire, 2000 + 5 * $i, $onlyCries);
    expectSame('', $poll['ticket'], 'Never replay a claimed line when the receipt is missing');
}
$lostWire['step']++;
$lostWire['count'] = 2;
$afterTimeout = \Awww\Estrus\Encounter::pulse($lost, $lostWire, 2091, $onlyCries);
expectSame('cry', $afterTimeout['kind'], 'A missing callback cannot block a fresh count past the 90 s listener timeout');
expectTrue($lostOffer['ticket'] !== $afterTimeout['ticket'], 'Never recycle the lost ticket');
expectSame(0, $lost['heard'], 'A timeout does not prove playback');
expectSame(2, $lost['pending']['count'], 'The new offer is for the second count only');

$queued = [];
$queuedWire = basePacket('estrus_tentacle01_s41', 1);
$first = \Awww\Estrus\Encounter::pulse($queued, $queuedWire, 2100, $settings);
expectSame(2, \Awww\Estrus\Encounter::status($queued, 2100)['pending'], 'Report the queued remark along with the cry');
$queuedWire['step']++;
\Awww\Estrus\Encounter::pulse($queued, $queuedWire, 2101, ['chance'=>0] + $settings);
expectSame(1, \Awww\Estrus\Encounter::status($queued, 2101)['pending'], 'A zero chance must remove queued stage offers');
expectSame(0, \Awww\Estrus\Encounter::status($queued, 2125)['pending'], 'No stale waiting count');

$escapeState = [];
\Awww\Estrus\Encounter::pulse($escapeState, basePacket('estrus_tentacle01_s41'), 2200, $settings);
\Awww\Estrus\Encounter::pulse($escapeState, basePacket('estrus_tentacle01_s41', 0, 2, 2), 2201, $settings);
expectTrue(str_contains(\Awww\Estrus\Encounter::context($escapeState, 2202), 'broke free'),
    'A confirmed escape needs a distinct result even if the last observed pose was still active');
$retold = \Awww\Estrus\Encounter::context($escapeState, 2202);
expectTrue(str_contains($retold, 'Before you escaped') && str_ends_with($retold, 'You broke free. The encounter is over.'),
    'The last real observation must be marked as past. Nothing can reinstate the old pose after the escape.');
$conflict = \Awww\Estrus\Voice::situation(['set'=>'tentacle01','stage'=>'s9','mode'=>2,'count'=>0], false);
expectTrue(!str_contains($conflict, 'let up') && str_contains($conflict, 'broke free'),
    'A stale normal ending cannot override an observed escape');
$lateCount = \Awww\Estrus\Voice::situation($escapeState, true, 21);
expectTrue(str_contains($lateCount, '21st'), 'Count descriptions need a correct ordinal above the tenth occurrence');
$cue = \Awww\Estrus\Voice::instruction('cry', false, null)['instruction'];
expectTrue(str_contains($cue,'restrained') && str_contains($cue,'startled') && str_contains($cue,'no addressee'),
    'Keep the established range of in-character verbal reactions without a named addressee');

// A verified OStim stop and the Estrus result can be far apart. No second speech request.
$threadOnly = [];
$packet = basePacket('estrus_tentacle01_s41', 1);
$offer = \Awww\Estrus\Encounter::pulse($threadOnly, $packet, 4000, $settings);
$admitted = uuid(401);
\Awww\Estrus\Encounter::claim($threadOnly, $offer['ticket'], 'cry', $admitted, 4001, $settings);
$closed = ['mode'=>4,'step'=>2] + $packet;
$answer = \Awww\Estrus\Encounter::pulse($threadOnly, $closed, 4002, $settings);
expectSame(1, $answer['accepted'], 'A marked thread end must close without an abandonment timer');
expectSame('', $answer['ticket'], 'Thread closure never issues another ticket');
expectSame(0, $answer['wait'], 'No active polling during a delayed outcome');
expectSame(false, \Awww\Estrus\Encounter::status($threadOnly, 4006)['active'], 'A closed thread is never active');
expectTrue(str_contains(\Awww\Estrus\Encounter::context($threadOnly, 4017), 'encounter has ended'),
    'An observed end remains available before its cause is known');
expectTrue(!str_contains(\Awww\Estrus\Encounter::context($threadOnly, 4017), 'broke free'), 'Never invent escape');
$normal = $threadOnly;
$before = $threadOnly;
expectTrue(\Awww\Estrus\Encounter::outcome($threadOnly, 2, 4122), 'Accept escape a full two minutes later');
expectSame(['outcome'=>2] + $before, ['outcome'=>$threadOnly['outcome']] + $threadOnly, 'Only the outcome may change');
expectTrue(\Awww\Estrus\Encounter::outcome($threadOnly, 2, 4123), 'Exact retry is idempotent');
expectSame(false, \Awww\Estrus\Encounter::outcome($threadOnly, 1, 4124), 'Do not flip a confirmed verdict');
expectTrue(str_contains(\Awww\Estrus\Encounter::context($threadOnly, 4124), 'broke free'), 'Escape fact reaches recall');
expectTrue(\Awww\Estrus\Encounter::outcome($normal, 1, 4012), 'A late ordinary release can be confirmed');
expectSame(false, \Awww\Estrus\Encounter::outcome($normal, 2, 4013), 'Confirmed normal release is immutable');
$expired = $before;
expectSame(false, \Awww\Estrus\Encounter::outcome($expired, 2, $before['aftermath_until']+1), 'Expired outcome is inert');
expectSame($before, $expired, 'Late evidence cannot extend the window');
expectSame(null, \Awww\Estrus\Encounter::context($threadOnly, $before['aftermath_until']+1), 'Original deadline wins');
$admission = $before;
expectTrue(\Awww\Estrus\Encounter::outcome($admission, 2, 4011), 'Verdict can arrive ahead of an outstanding line');
$confirmed = receipt($closed, $offer['ticket'], $admitted, 1, '', 3);
foreach ([$confirmed, array_reverse($confirmed, true)] as $packet) {
    $receiptAck = \Awww\Estrus\Encounter::pulse($admission, $packet, 4015, $settings);
    expectSame(1, $receiptAck['accepted'], 'Result can follow a delayed outcome');
    expectSame('', $receiptAck['ticket'], 'No speech on post-close receipt');
    expectSame(1, $admission['heard'], 'Only one playback was confirmed');
    expectTrue(str_contains(\Awww\Estrus\Encounter::context($admission, 4015), 'broke free'), 'Receipt preserves verdict');
}
foreach ([0,1,2,3,4] as $mode) {
    $other = [];
    \Awww\Estrus\Encounter::pulse($other, basePacket(), 5000, $settings);
    \Awww\Estrus\Encounter::pulse($other, basePacket('estrus_tentacle01_s1', 0, $mode, 2), 5001,
        $mode === 4 ? ['aftermath'=>0] + $settings : $settings);
    expectSame(false, \Awww\Estrus\Encounter::outcome($other, 2, 5005), 'No revival or rewriting of an unrelated state');
}

// Changing the privacy preference must use the original instant of release.
$private = $before;
expectSame(null, \Awww\Estrus\Encounter::context($private, 4120, 1), 'Current shorter window caps direct recall');
expectSame(null, \Awww\Estrus\Encounter::context($private, 4011, 0), 'Zero always suppresses released context');
\Awww\Estrus\Encounter::restrictRecall($private, 1);
expectTrue(\Awww\Estrus\Encounter::context($private, 4040, 30) !== null, 'Shorter grant stays valid before the deadline');
\Awww\Estrus\Encounter::restrictRecall($private, 60);
expectSame(null, \Awww\Estrus\Encounter::context($private, 4120, 60), 'Increasing the setting cannot extend the grant');
expectSame(false, \Awww\Estrus\Encounter::outcome($private, 2, 4120), 'A revoked grant refuses late enrichment');
expectTrue(\Awww\Estrus\Encounter::status($private, 4120) !== null, 'Neutral delivery counts are separate');

// The game may return a newer sample without retiring the original offer.
$overlap = [];
$firstCount = basePacket('estrus_tentacle01_s41', 1);
$secondCount = basePacket('estrus_tentacle01_s42', 2, 0, 2);
$older = \Awww\Estrus\Encounter::pulse($overlap, $firstCount, 7300, $onlyCries);
$newer = \Awww\Estrus\Encounter::pulse($overlap, $secondCount, 7301, $onlyCries);
expectSame($older['ticket'], $newer['ticket'], 'Advancing count one to two preserves the earlier ticket');
$claim = \Awww\Estrus\Encounter::claim($overlap, $newer['ticket'], 'cry', uuid(176), 7301, $onlyCries);
expectTrue(str_contains($claim['situation'], 'first'), 'The first count is still first');
$next = \Awww\Estrus\Encounter::pulse($overlap, receipt($secondCount, $newer['ticket'], uuid(176), 1, '', 3), 7302, $onlyCries);
expectSame('cry', $next['kind'], 'The second count remains waiting');
expectSame(2, $overlap['pending']['count'], 'A delayed offer never skips the second count');

$changed = [];
$old = \Awww\Estrus\Encounter::pulse($changed, basePacket('estrus_tentacle01_s41'), 7310, $settings);
$pose = \Awww\Estrus\Encounter::pulse($changed, basePacket('estrus_tentacle01_s42', 0, 0, 2), 7311, $settings);
expectSame($old['ticket'], $pose['ticket'], 'Pose variations preserve a current phase offer');
$phase = \Awww\Estrus\Encounter::pulse($changed, basePacket('estrus_tentacle01_s61', 0, 0, 3), 7312, $settings);
expectTrue($phase['ticket'] !== $old['ticket'], 'A changed phase retires the older stage');

foreach ([1, 4] as $mode) {
    $different = [];
    \Awww\Estrus\Encounter::pulse($different, basePacket(), 7400, $settings);
    \Awww\Estrus\Encounter::pulse($different, basePacket('estrus_tentacle01_e11', 0, $mode, 2), 7401, $settings);
    $account = \Awww\Estrus\Encounter::context($different, 7402);
    expectTrue(!str_contains($account, 'managed to tear free'), 'An escape animation cannot override a missing or contrary verdict');
    expectTrue(str_contains($account, 'encounter has ended'), 'The release itself stays available');
}

$lineState=[];
$packet=basePacket('estrus_machine01_s41');
$offer=\Awww\Estrus\Encounter::pulse($lineState,$packet,8000,$settings);
$notice=\Awww\Estrus\Encounter::claim($lineState,$offer['ticket'],'stage',uuid(221),8001,$settings);
expectTrue(str_contains($notice['instruction'],'mechanism'), 'First mechanical detail is grounded');
expectTrue(!isset($lineState['last_purpose']), 'An attempt is not a delivered purpose');
\Awww\Estrus\Encounter::pulse($lineState,receipt($packet,$offer['ticket'],uuid(221)),8002,$settings);
expectSame('notice',$lineState['last_purpose'],'Receipt owns the spoken purpose');
$packet=basePacket('estrus_machine01_s42',0,0,3);
$next=\Awww\Estrus\Encounter::pulse($lineState,$packet,8032,$settings);
$line=\Awww\Estrus\Encounter::claim($lineState,$next['ticket'],'stage',uuid(222),8033,$settings);
expectTrue(str_contains($line['instruction'],'assess'), 'Long phase changes the purpose');
// The actor still owns this turn when the next 30-second sampling interval arrives.
$slow=$lineState;
$waiting=basePacket('estrus_machine01_s43',0,0,4);
\Awww\Estrus\Encounter::pulse($slow,$waiting,8064,$settings);
$reported=\Awww\Estrus\Encounter::pulse($slow,receipt($waiting,$next['ticket'],uuid(222)),8065,$settings);
expectSame('',$reported['ticket'],'A late receipt cannot unlock a duplicate assessment in the same phase');
$raised=\Awww\Estrus\Encounter::pulse($slow,basePacket('estrus_machine01_s43',1,0,6),8066,$settings);
expectSame('cry',$raised['kind'],'A delayed stage result cannot exclude the next count');
\Awww\Estrus\Encounter::pulse($lineState,receipt($packet,$next['ticket'],uuid(222)),8034,$settings);
expectSame('assess',$lineState['last_purpose'],'Delivered assessment');
$again=\Awww\Estrus\Encounter::pulse($lineState,basePacket('estrus_machine01_s43',0,0,5),8064,$settings);
expectSame('',$again['ticket'],'No repeated assessment of an unchanged situation');
$cry=\Awww\Estrus\Encounter::pulse($lineState,basePacket('estrus_machine01_s43',1,0,6),8065,$settings);
expectSame('cry',$cry['kind'],'Quiet remark policy never suppresses a count');

echo "domain encounter checks passed\n";

