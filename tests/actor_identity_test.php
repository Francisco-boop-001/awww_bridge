<?php
declare(strict_types=1);

$identityLib = __DIR__ . '/../server/lib/actor_identity.php';
check(is_file($identityLib), 'shared persistent actor identity module exists');
if (!is_file($identityLib)) {
    return;
}
require_once $identityLib;
require_once __DIR__ . '/../server/lib/estrus.php';

function chimGetGeneralSettingBool(string $name, bool $default): bool
{
    return $default;
}

$id = '0123456789abcdef0123456789abcdef';
$other = 'fedcba9876543210fedcba9876543210';
$claim = 'abababababababababababababababab';
$scope = ['character' => 'save-character', 'load' => 'load-a'];
$reload = ['character' => 'save-character', 'load' => 'load-b'];
$legacy = ['character' => 'legacy:old', 'load' => 'old', 'init_id' => 50];
$legacyReload = ['character' => 'legacy:new', 'load' => 'new', 'init_id' => 51];
$anotherCharacter = ['character' => 'other-character', 'load' => 'load-c'];
$name = 'FF Fixture';
$formid = (int) 0xFF001749 - 0x100000000;
$ref = 'FF001749';
$touchWire = [
    'v' => 2, 'kind' => 'touch', 'name' => $name, 'formid' => $formid, 'actor_id' => $id, 'seconds' => 10,
    'raw' => 'v=1;end=left;mood=content;rel=fixture;gentle=8;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=0;flicks=0;chin=0;lap=0;asleep=0',
];
$touch = awwwActorPacket(['awww_scene', '900', '600', json_encode($touchWire, JSON_THROW_ON_ERROR)]);
check(($touch['scene']['counts']['gentle'] ?? null) === 8 && $touch['ref'] === $ref, 'FF touch reuses the ordinary validated scene parser');
check(awwwActorPacket(['awww_scene', '900', '600', json_encode(['formid' => 0x13483] + $touchWire)]) === null, 'persistent pathway is limited to spawned actors');
check(awwwActorPacket(['awww_scene', '900', '600', json_encode(['actor_id' => 'unbound'] + $touchWire)]) === null, 'bad marker leaves no FF state');
check(awwwActorPacket(['awww_scene', '900', '600', json_encode(['unexpected' => 'x'] + $touchWire)]) === null, 'unknown fields cannot join the private touch event');
foreach (['Prepare' => [], 'Proof' => ['challenge' => $claim], 'Touch' => [
    'seconds' => $touchWire['seconds'], 'raw' => $touchWire['raw'],
]] as $kind => $facts) {
    $mixed = awwwActorPacket(['awww_scene', '900', '600', json_encode($facts + [
        'v' => 2, 'kind' => $kind, 'name' => $name, 'formid' => $formid, 'actor_id' => $id,
    ])]);
    check(($mixed['kind'] ?? null) === strtolower($kind) && $mixed['name'] === $name,
        "$kind accepts Skyrim capitalization and preserves the actor name");
}
$pending = awwwActorPropose([], $scope, $touch, 1000, $claim, 17);
check(awwwActorPropose($pending, $scope, $touch, 1001, $other, 17) === null, 'renewed observations retain the active confirmation claim');
check(awwwActorApprove($pending, $claim, $ref, 1001, 18) === null, 'a proposal copied to another CHIM row is unusable');
check($pending !== null && awwwActorBound($pending, $scope, 17) === null, 'game observation proposes a binding without granting authority');
check(awwwActorApprove($pending, $other, $ref, 1001, 17) === null, 'the settings confirmation nonce is single purpose');
check(awwwActorApprove($pending, $claim, 'FF001750', 1001, 17) === null, 'pending pairing cannot move between references');
check(awwwActorApprove($pending, $claim, $ref, 1201, 17) === null, 'pending pairing expires');
$bound = awwwActorApprove($pending, $claim, $ref, 1001, 17);
check($bound !== null && awwwActorBound($bound, $reload, 17) === $id, 'paired profile retains actor identity after an admitted load change');
check(awwwActorApprove($bound, $claim, $ref, 1002, 17) === null, 'a consumed confirmation cannot be replayed');
check(awwwActorBound($bound, $scope, 18) === null, 'a binding copied to another CHIM row is unusable');
check(awwwActorBound($bound, $anotherCharacter, 17) === null, 'a different character cannot use the profile binding');
check(awwwActorPropose($bound, $scope, ['actor_id' => $other] + $touch, 1002, $claim, 17) === null, 'same-name same-ref replacement cannot take over a paired profile');
$legacyBind = awwwActorApprove(awwwActorPropose([], $legacy, $touch, 1000, $claim, 17), $claim, $ref, 1001, 17);
check(awwwActorBound($legacyBind, $legacyReload, 17) === $id, 'persistent marker is recognizable in an ordinary later load');

$line = 'Dova patted the fixture.';
$state = awwwActorTouchAdvance([], $scope, $touch, $line, 1002);
check(($state['scenes'] ?? 0) === 1 && count($state['history']) === 1, 'accepted FF touch writes one scoped summary and count');
check(awwwActorTouchAdvance($state, $scope, $touch, $line, 1003) === null, 'exact FF touch replay cannot write twice');
check(awwwActorTouchPrompt($state, $reload, $id, 601, 'Dova') !== '', 'paired FF touch is recallable after load only with actor proof');
check(awwwActorTouchPrompt($state, $reload, null, 601, 'Dova') === '', 'missing proof discloses no touch memory');
check(awwwActorTouchPrompt($state, $reload, $other, 601, 'Dova') === '', 'same-name replacement receives no touch memory');
check(awwwActorTouchPrompt($state, $anotherCharacter, $id, 601, 'Dova') === '', 'another CHIM character receives no touch memory');
check(awwwActorTouchPrompt($state, $reload, $id, 599, 'Dova') === '', 'future touch facts stay out of a restored prompt');
check(awwwActorTouchPrompt($state, $reload, $id, 70000600, 'Dova') !== '', 'paired FF recall includes the exact seven-day edge');
check(awwwActorTouchPrompt($state, $reload, $id, 70000601, 'Dova') === '', 'paired FF recall expires after seven game days');
$legacyState = awwwActorTouchAdvance([], $legacy, $touch, $line, 1002);
check(awwwActorTouchPrompt($legacyState, $legacyReload, $id, 600, 'Dova') === '', 'equal game time cannot replay memory across an ordinary load');

$estrus = [
    'v' => 2, 'name' => $name, 'formid' => $formid, 'actor_id' => $id,
    'encounter_id' => '77-1', 'nonce' => '77', 'counter' => 1, 'set' => 'machine01', 'gamets' => 600,
    'kind' => 'start', 'seq' => 1, 'ts' => 901,
];
$active = awwwEstrusAdvance([], $scope, $estrus, 1010);
$end = ['kind' => 'end', 'seq' => 2, 'gamets' => 601] + $estrus;
$closed = awwwEstrusAdvance($active, $scope, $end, 1011);
check(awwwEstrusPrompt($active, $reload, 1012, 300, 1800, $ref, null, $id, 602) === '', 'persistent identity never resumes stale active Estrus state');
check(awwwEstrusPromptSnapshot($active, $scope, 1012, 300, 0, '00013483', $id) === null,
    'a stable replacement cannot use a paired FF active snapshot');
check(awwwEstrusPromptSnapshot($active, $scope, 1012, 300, 0, 'FE003841', $id) === null,
    'a light-plugin replacement cannot use a paired FF active snapshot');
check(awwwEstrusPromptSnapshot($active, $scope, 1012, 300, 0, 'FF001750', $id) === null,
    'active facts still require the same FF reference within the load');
check(awwwEstrusPrompt($closed, $reload, 1012, 300, 1800, $ref, null, $id, 602) !== '', 'finished Estrus facts survive a paired reload with proof of the same actor');
check(awwwEstrusPrompt($closed, $reload, 1012, 300, 1800, $ref, null, $other, 602) === '', 'a replacement cannot inherit paired Estrus aftermath');
check(awwwEstrusPrompt($closed, $reload, 1012, 300, 1800, $ref, '77-1') === '', 'a stale encounter mark alone cannot expose persistent aftermath');

$GLOBALS['PLAYER_NAME'] = 'Dova';
$synthetic = new class {
    public array $npc = [];
    public int $writes = 0;

    public function fetchOne(string $sql, array $parameters = []): array
    {
        if (str_contains($sql, 'FROM named npc')) {
            return $this->npc['npc_name'] === $parameters[0] ? $this->npc : [];
        }
        $this->writes++;
        if ($parameters[0] === 'awww_actor_identity' || $parameters[0] === 'awww_ff_touch') {
            $slot = $parameters[0] === 'awww_actor_identity' ? 'identity' : 'touch';
            $this->npc[$slot] = $parameters[1];
        } else {
            $this->npc['state'] = $parameters[0];
        }
        return ['outcome' => 'applied'];
    }
};
$synthetic->npc = ['id' => '17', 'npc_name' => $name, 'refid' => $ref, 'state' => null];
awwwActorHandle($synthetic, $scope, $touch, 1002);
check($synthetic->writes === 0, 'the real FF intake writes nothing before pairing');
awwwActorHandle($synthetic, $scope, ['kind' => 'prepare'] + $touch, 1002);
$prepared = awwwActorState($synthetic->npc['identity']);
check($synthetic->writes === 1 && !isset($synthetic->npc['touch']), 'the actual prepare handler records only a proposal');
$approved = awwwActorApprove($prepared, $prepared['pending']['claim'], $ref, 1003, 17);
$synthetic->npc['identity'] = json_encode($approved, JSON_THROW_ON_ERROR);
awwwActorHandle($synthetic, $scope, $touch, 1004);
awwwActorHandle($synthetic, $scope, $touch, 1005);
awwwActorHandle($synthetic, $scope, ['actor_id' => $other, 'ts' => 902] + $touch, 1006);
check($synthetic->writes === 2 && (awwwActorState($synthetic->npc['touch'])['scenes'] ?? null) === 1,
    'the actual FF intake accepts one paired touch and rejects the replay and same-ref replacement');

$publicHistory = 0;
$historyCallback = static function () use (&$publicHistory): int { return ++$publicHistory; };
awwwEstrusHandle($synthetic, $scope, $estrus, 1010, $historyCallback);
awwwEstrusHandle($synthetic, $scope, ['actor_id' => $other] + $end, 1011, $historyCallback);
check($synthetic->writes === 3 && !isset(awwwEstrusDecodeState($synthetic->npc['state'])['completed']),
    'the actual Estrus intake rejects a replacement with the exact same ref');
awwwEstrusHandle($synthetic, $scope, $end, 1012, $historyCallback);
check($synthetic->writes === 4 && $publicHistory === 0 &&
    (awwwEstrusDecodeState($synthetic->npc['state'])['actor_id'] ?? null) === $id,
    'the same pairing accepts the correct Estrus ending without a name-scoped history write');

$proof = bin2hex(random_bytes(16));
$path = awwwMarkProofPath('actor', $proof);
$digest = awwwActorProofDigest($synthetic->npc, $reload, $id);
try {
    file_put_contents($path, $digest, LOCK_EX);
    $callback = ['kind' => 'proof', 'challenge' => $proof] + $touch;
    awwwActorHandle($synthetic, $scope, $callback, 1020);
    awwwActorHandle($synthetic, $reload, ['actor_id' => $other] + $callback, 1020);
    check(file_get_contents($path) === $digest, 'a wrong actor or old load cannot answer the new proof challenge');
    awwwActorHandle($synthetic, $reload, $callback, 1020);
    awwwActorHandle($synthetic, $reload, $callback, 1020);
    check(file_get_contents($path) === $digest . '+', 'the passive FF proof callback claims the challenge once');
} finally {
    @unlink($path);
}
unset($GLOBALS['PLAYER_NAME']);
