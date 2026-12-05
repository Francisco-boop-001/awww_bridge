<?php
declare(strict_types=1);

require_once __DIR__ . '/payload.php';
require_once __DIR__ . '/sentence.php';
require_once __DIR__ . '/estrus_proof.php';

function awwwActorId(mixed $id): ?string
{
    return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/i', $id) === 1 &&
        $id !== str_repeat('0', 32) ? strtolower($id) : null;
}

function awwwActorPacket(#[SensitiveParameter] array $request): ?array
{
    $raw = $request[3] ?? null;
    $ts = awwwEstrusTimestamp($request[1] ?? null, 1);
    $gamets = awwwEstrusTimestamp($request[2] ?? null, 5);
    if (!is_string($raw) || strlen($raw) > 1024 || $ts === null || $gamets === null) {
        return null;
    }
    $event = json_decode($raw, true, 4);
    if (!is_array($event) || ($event['v'] ?? null) !== 2 || !awwwEstrusName($event['name'] ?? null)) {
        return null;
    }
    $id = awwwActorId($event['actor_id'] ?? null);
    $formid = $event['formid'] ?? null;
    $wireKind = $event['kind'] ?? null;
    $kind = is_string($wireKind) ? strtolower($wireKind) : null;
    $keys = match ($kind) {
        'prepare' => [],
        'proof' => ['challenge'],
        'touch' => ['seconds', 'raw'],
        default => null,
    };
    if ($id === null || !is_int($formid) || $formid < -16777216 || $formid >= 0 ||
        $keys === null || array_diff(array_keys($event), ['v', 'kind', 'name', 'formid', 'actor_id', ...$keys]) !== []) {
        return null;
    }
    $event['kind'] = $kind;
    $event['actor_id'] = $id;
    $event['ref'] = sprintf('%08X', $formid & 0xffffffff);
    $event['ts'] = $ts;
    $event['gamets'] = $gamets;
    if ($kind === 'proof') {
        $challenge = $event['challenge'] ?? null;
        if (!is_string($challenge) || preg_match('/\A[0-9a-f]{32}\z/i', $challenge) !== 1) {
            return null;
        }
        $event['challenge'] = strtolower($challenge);
    }
    if ($kind === 'touch') {
        if (!is_int($event['seconds'] ?? null) || !is_string($event['raw'] ?? null)) {
            return null;
        }
        $scene = json_encode([
            'v' => 1, 'formid' => $formid, 'seconds' => $event['seconds'],
            'name' => $event['name'], 'raw' => $event['raw'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $event['scene'] = awwwParseRequestText($scene);
        if ($event['scene'] === null) {
            return null;
        }
    }
    return $event;
}

function awwwActorState(mixed $raw): array
{
    $state = is_string($raw) ? json_decode($raw, true, 8) : null;
    return is_array($state) && ($state['v'] ?? null) === 1 ? $state : [];
}

function awwwActorRealm(array $scope): string
{
    return isset($scope['init_id']) ? 'legacy' : 'paired:' . $scope['character'];
}

function awwwActorBound(array $state, array $scope, int $npcId): ?string
{
    $binding = $state['binding'] ?? null;
    return $npcId > 0 && ($binding['npc_id'] ?? null) === $npcId && ($binding['realm'] ?? null) === awwwActorRealm($scope)
        ? awwwActorId($binding['id'] ?? null) : null;
}

function awwwActorPendingMatches(array $pending, array $scope, string $ref, int $npcId, int $now): bool
{
    return $npcId > 0 && ($pending['npc_id'] ?? null) === $npcId && ($pending['ref'] ?? null) === $ref &&
        ($pending['realm'] ?? null) === awwwActorRealm($scope) && ($pending['load'] ?? null) === $scope['load'] &&
        is_int($pending['expires'] ?? null) && $pending['expires'] >= $now;
}

function awwwActorPropose(array $state, array $scope, array $event, int $now, string $claim, int $npcId): ?array
{
    $pending = $state['pending'] ?? [];
    if ($npcId < 1 || awwwActorBound($state, $scope, $npcId) !== null ||
        (($pending['id'] ?? null) === $event['actor_id'] &&
            awwwActorPendingMatches($pending, $scope, $event['ref'], $npcId, $now))) {
        return null;
    }
    return ['v' => 1, 'binding' => $state['binding'] ?? null, 'pending' => [
        'id' => $event['actor_id'], 'realm' => awwwActorRealm($scope), 'npc_id' => $npcId,
        'ref' => $event['ref'], 'claim' => $claim, 'expires' => $now + 180,
        'load' => $scope['load'],
    ]];
}

function awwwActorApprove(array $state, string $claim, string $ref, int $now, int $npcId): ?array
{
    $pending = $state['pending'] ?? null;
    $id = awwwActorId($pending['id'] ?? null);
    if ($id === null || $npcId < 1 || ($pending['npc_id'] ?? null) !== $npcId ||
        ($pending['ref'] ?? null) !== $ref || !str_starts_with($ref, 'FF') ||
        !is_int($pending['expires'] ?? null) || $pending['expires'] < $now ||
        !is_string($pending['claim'] ?? null) || !hash_equals($pending['claim'], $claim) ||
        !is_string($pending['realm'] ?? null)) {
        return null;
    }
    return ['v' => 1, 'binding' => ['id' => $id, 'realm' => $pending['realm'], 'npc_id' => $npcId]];
}

function awwwActorTouchAdvance(
    array $old,
    array $scope,
    #[SensitiveParameter] array $event,
    #[SensitiveParameter] string $line,
    int $now
): ?array {
    if (($old['id'] ?? null) !== $event['actor_id'] || ($old['character'] ?? null) !== $scope['character']) {
        $old = [];
    }
    if (($old['load'] ?? null) === $scope['load'] && ($old['last_ts'] ?? 0) >= $event['ts']) {
        return null;
    }
    if (($old['last_gamets'] ?? 0) > $event['gamets']) {
        $old = [];
    }
    $scenes = is_int($old['scenes'] ?? null) ? $old['scenes'] : 0;
    $history = is_array($old['history'] ?? null) ? array_slice($old['history'], -11) : [];
    $history[] = $line;

    return [
        'v' => 1, 'id' => $event['actor_id'], 'character' => $scope['character'], 'load' => $scope['load'],
        'last_ts' => $event['ts'], 'last_gamets' => $event['gamets'], 'last_real' => $now,
        'scenes' => $scenes < PHP_INT_MAX ? $scenes + 1 : $scenes,
        'last_end' => $event['scene']['end'], 'last_mood' => awwwMoodKey($event['scene']['mood']), 'history' => $history,
    ];
}

function awwwActorTouchPrompt(array $state, array $scope, ?string $provedId, int $gamets, string $player): string
{
    $last = $state['last_gamets'] ?? null;
    if ($provedId === null || ($state['id'] ?? null) !== $provedId ||
        ($state['character'] ?? null) !== $scope['character'] || !is_int($last) ||
        $last > $gamets || $gamets - $last > 70000000 || !is_int($state['scenes'] ?? null) ||
        !is_string($state['last_end'] ?? null) || !is_string($state['last_mood'] ?? null)) {
        return '';
    }
    return awwwPromptLine($state, $player, true);
}

function awwwActorCommit(
    object $db,
    #[SensitiveParameter] array $npc,
    string $slot,
    #[SensitiveParameter] array $next,
    ?int $initId = null,
    ?int $backendPid = null
): ?string {
    $namespace = match ($slot) {
        'identity' => 'awww_actor_identity',
        'touch' => 'awww_ff_touch',
    };
    $params = [$namespace, json_encode($next, JSON_THROW_ON_ERROR), $npc['id'], $npc['npc_name'],
        $npc['refid'], $npc[$slot] ?? null, $npc['identity'] ?? null];
    $loadGuard = '';
    if ($initId !== null) {
        $settings = awwwEstrusSettingsTableExists($db);
        if ($settings === null) {
            return null;
        }
        $mode = awwwEstrusLegacyModePredicate($settings);
        $loadGuard = <<<SQL
            AND \$8::bigint = (SELECT rowid FROM public.eventlog WHERE type = 'init' ORDER BY rowid DESC LIMIT 1)
            AND ($mode)
            SQL;
        $params[] = $initId;
    }
    $approvalGuard = '';
    if ($backendPid !== null) {
        $params[] = $backendPid;
        $pid = '$' . count($params);
        $params[] = $npc['state'] ?? null;
        $estrus = '$' . count($params);
        // PostgreSQL drops the advisory lock when the wrapper reconnects.
        $approvalGuard = "AND pg_backend_pid() = $pid::integer
            AND (plugin_extended_data -> 'awww_estrus') IS NOT DISTINCT FROM $estrus::jsonb";
    }
    $row = $db->fetchOne(<<<SQL
        WITH changed AS (
            UPDATE public.core_npc_master
            SET plugin_extended_data = jsonb_set(COALESCE(plugin_extended_data, '{}'::jsonb), ARRAY[\$1::text], \$2::jsonb)
            WHERE id = \$3 AND npc_name = \$4 AND refid = \$5
                AND (plugin_extended_data -> \$1::text) IS NOT DISTINCT FROM \$6::jsonb
                AND (plugin_extended_data -> 'awww_actor_identity') IS NOT DISTINCT FROM \$7::jsonb
                $loadGuard $approvalGuard
            RETURNING id
        )
        SELECT CASE WHEN EXISTS (SELECT 1 FROM changed) THEN 'applied' ELSE 'conflict' END AS outcome
        SQL, $params);
    return $row['outcome'] ?? null;
}

function awwwActorProofDigest(array $npc, array $scope, string $id): string
{
    return hash('sha256', json_encode([
        'actor-identity', (int) $npc['id'], $npc['npc_name'], awwwEstrusRef($npc['refid']),
        $scope['character'], $scope['load'], $id,
    ], JSON_THROW_ON_ERROR));
}

function awwwActorHandle(object $db, array $scope, #[SensitiveParameter] array $event, int $now): void
{
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $npc = awwwEstrusNpc($db, $event['name']);
        if (($npc['npc_name'] ?? null) !== $event['name'] || awwwEstrusRef($npc['refid'] ?? null) !== $event['ref']) {
            return;
        }
        $identity = awwwActorState($npc['identity'] ?? null);
        $npcId = (int) $npc['id'];
        $id = awwwActorBound($identity, $scope, $npcId);
        $slot = 'identity';
        if ($event['kind'] === 'prepare') {
            $next = awwwActorPropose($identity, $scope, $event, $now, bin2hex(random_bytes(16)), $npcId);
        } elseif ($id === null || $id !== $event['actor_id']) {
            return;
        } elseif ($event['kind'] === 'proof') {
            awwwMarkAcceptProof($event['challenge'], 'actor', awwwActorProofDigest($npc, $scope, $id));
            return;
        } else {
            if (!chimGetGeneralSettingBool('awww_bridge_enabled', true)) {
                return;
            }
            $player = (string) ($GLOBALS['PLAYER_NAME'] ?? '');
            if ($player === '') {
                return;
            }
            $sentence = awwwBuildSentence($event['scene'], $npc['npc_name'], $player,
                chimGetGeneralSettingBool('awww_bridge_mention_kisses', true));
            if ($sentence['kind'] === 'nothing') {
                return;
            }
            $slot = 'touch';
            $next = awwwActorTouchAdvance(awwwActorState($npc['touch'] ?? null), $scope, $event, $sentence['text'], $now);
        }
        if ($next === null) {
            return;
        }
        $outcome = awwwActorCommit($db, $npc, $slot, $next, $scope['init_id'] ?? null);
        if ($outcome === 'conflict') {
            continue;
        }
        if ($outcome !== 'applied') {
            error_log('awww_bridge actor_write_unconfirmed');
        }
        return;
    }
}

function awwwActorVerifyPrompt(object $db, array $request, array $scope, array $npc, string $id): ?array
{
    if (!in_array($request[0] ?? null, ['inputtext', 'inputtext_s'], true) ||
        ($_GET['profile'] ?? null) !== md5($npc['npc_name'])) {
        return null;
    }
    $digest = awwwActorProofDigest($npc, $scope, $id);
    static $proofs = [];
    $key = ($request[1] ?? '') . ':' . $digest;
    $proofs[$key] ??= awwwMarkRequestProof($npc['npc_name'], 'actor', 'ExtCmdAwwwActorIdentity_Proof', $digest);
    if (!$proofs[$key] || awwwEstrusCurrentScope($db, $request[1] ?? null) !== $scope) {
        return null;
    }
    $current = awwwEstrusNpc($db, $npc['npc_name']);
    return ($current['id'] ?? null) === $npc['id'] && ($current['npc_name'] ?? null) === $npc['npc_name'] &&
        awwwEstrusRef($current['refid'] ?? null) === awwwEstrusRef($npc['refid']) &&
        awwwActorBound(awwwActorState($current['identity'] ?? null), $scope, (int) $current['id']) === $id ? $current : null;
}

function awwwActorTouchContext(string $name, array $request): string
{
    if (!in_array($request[0] ?? null, ['inputtext', 'inputtext_s'], true) ||
        ($_GET['profile'] ?? null) !== md5($name) ||
        !chimGetGeneralSettingBool('awww_bridge_enabled', true)) {
        return '';
    }
    $db = $GLOBALS['db'] ?? null;
    $gamets = awwwEstrusTimestamp($request[2] ?? null, 5);
    if (!is_object($db) || $gamets === null) {
        return '';
    }
    $npc = awwwEstrusNpc($db, $name);
    $ref = awwwEstrusRef($npc['refid'] ?? null);
    if (($npc['npc_name'] ?? null) !== $name || !str_starts_with($ref ?? '', 'FF')) {
        return '';
    }
    $scope = awwwEstrusCurrentScope($db, $request[1] ?? null);
    if ($scope === null) {
        return '';
    }
    $actorId = awwwActorBound(awwwActorState($npc['identity'] ?? null), $scope, (int) $npc['id']);
    $player = (string) ($GLOBALS['PLAYER_NAME'] ?? '');
    if ($actorId === null || $player === '' ||
        awwwActorTouchPrompt(awwwActorState($npc['touch'] ?? null), $scope, $actorId, $gamets, $player) === '') {
        return '';
    }
    $verified = awwwActorVerifyPrompt($db, $request, $scope, $npc, $actorId);
    return $verified === null ? '' :
        awwwActorTouchPrompt(awwwActorState($verified['touch'] ?? null), $scope, $actorId, $gamets, $player);
}

function awwwActorPageScope(object $db): ?array
{
    $lease = $GLOBALS['ptr_runtime_lease'] ?? null;
    if (!is_resource($lease)) {
        return null;
    }
    $settings = awwwEstrusSettingsTableExists($db);
    if ($settings === null) {
        return null;
    }
    $row = $settings ? $db->fetchOne(<<<'SQL'
        SELECT
            (SELECT value FROM chim_meta.settings WHERE key = 'PLAYTHROUGH_AUTO_SWITCH') AS mode,
            (SELECT value FROM chim_meta.settings WHERE key = 'PLAYTHROUGH_SESSION') AS session,
            (SELECT value FROM public.core_player WHERE id = 'playthrough_id') AS character
        SQL) : ['mode' => null];
    if ($row === []) {
        return null;
    }
    if (($row['mode'] ?? null) === 'true') {
        $session = json_decode((string) ($row['session'] ?? ''), true, 4);
        return awwwEstrusScope($row, $session['token'] ?? null, $lease);
    }
    $init = $db->fetchOne(<<<'SQL'
        SELECT rowid::text AS init_id, ts::text AS init_ts
        FROM public.eventlog WHERE type = 'init' ORDER BY rowid DESC LIMIT 1
        SQL);
    $ts = awwwEstrusTimestamp($init['init_ts'] ?? null, 1);
    if ($ts === null || $ts === PHP_INT_MAX) {
        return null;
    }
    return awwwEstrusScope($row + $init, 'legacy', $lease, (string) ($ts + 1));
}

function awwwActorUnboundEstrusActive(array $npc, array $scope, string $ref, int $now): bool
{
    $state = awwwEstrusDecodeState($npc['state'] ?? null);
    $snapshot = awwwEstrusPromptSnapshot($state, $scope, $now,
        AWWW_ESTRUS_ACTIVE_SECONDS, 0, $ref);
    return !isset($state['actor_id']) && ($snapshot['active'] ?? false);
}

function awwwActorApproveProfile(object $db, string $name, string $claim, int $now): string
{
    if (!is_resource($GLOBALS['ptr_runtime_lease'] ?? null)) {
        return 'invalid';
    }
    $npc = awwwEstrusNpc($db, $name);
    $ref = awwwEstrusRef($npc['refid'] ?? null);
    if (($npc['npc_name'] ?? null) !== $name || $ref === null) {
        return 'invalid';
    }
    $npcId = (int) $npc['id'];
    $state = awwwActorState($npc['identity'] ?? null);
    $approved = awwwActorApprove($state, $claim, $ref, $now, $npcId);
    $scope = awwwActorPageScope($db);
    if ($approved === null || $scope === null || !awwwActorPendingMatches($state['pending'], $scope, $ref, $npcId, $now)) {
        return 'invalid';
    }
    if (awwwActorUnboundEstrusActive($npc, $scope, $ref, $now)) {
        return 'active';
    }
    $id = $approved['binding']['id'];
    $realm = $approved['binding']['realm'];
    $lockKey = "awww-actor:$realm:$id";
    $lock = $db->fetchOne("SELECT pg_try_advisory_lock(hashtextextended($1, 0))::text AS locked,
        pg_backend_pid()::text AS backend", [$lockKey]);
    if (($lock['locked'] ?? null) !== 'true') {
        return 'invalid';
    }
    try {
        $duplicate = $db->fetchOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1 FROM public.core_npc_master WHERE id <> $1
                AND plugin_extended_data #>> '{awww_actor_identity,binding,realm}' = $2
                AND plugin_extended_data #>> '{awww_actor_identity,binding,id}' = $3
                AND plugin_extended_data #>> '{awww_actor_identity,binding,npc_id}' = id::text
            )::text AS found
            SQL, [$npcId, $realm, $id]);
        $backend = (int) ($lock['backend'] ?? 0);
        return $backend > 0 && ($duplicate['found'] ?? null) === 'false' &&
            awwwActorCommit($db, $npc, 'identity', $approved, $scope['init_id'] ?? null, $backend) === 'applied'
            ? 'paired' : 'invalid';
    } finally {
        $db->fetchOne("SELECT pg_advisory_unlock(hashtextextended($1, 0))", [$lockKey]);
    }
}

function awwwActorPanel(object $db, string $name, string $csrf, Closure $escape): string
{
    $npc = awwwEstrusNpc($db, $name);
    $ref = awwwEstrusRef($npc['refid'] ?? null);
    if (($npc['npc_name'] ?? null) !== $name || !str_starts_with($ref ?? '', 'FF')) {
        return '<p>No uniquely managed FF profile matched that exact name.</p>';
    }
    $scope = awwwActorPageScope($db);
    if ($scope === null) {
        return '<p>Load the game and reconnect CHIM before reviewing this actor.</p>';
    }
    $state = awwwActorState($npc['identity'] ?? null);
    $pending = $state['pending'] ?? [];
    $npcId = (int) $npc['id'];
    $actorId = awwwActorBound($state, $scope, $npcId);
    $now = time();
    $html = '<p>' . $escape($name) . ' (' . $escape($ref) . ')</p>';
    if (is_string($pending['claim'] ?? null) && awwwActorPendingMatches($pending, $scope, $ref, $npcId, $now)) {
        if (awwwActorUnboundEstrusActive($npc, $scope, $ref, $now)) {
            return $html . '<p>Wait for the current Estrus encounter to finish, then look up this actor again.</p>';
        }
        $html .= '<form method="post"><input type="hidden" name="csrf" value="' . $escape($csrf) .
            '"><input type="hidden" name="npc" value="' . $escape($name) .
            '"><input type="hidden" name="claim" value="' . $escape($pending['claim']) .
            '"><button name="action" value="pair_actor">Confirm this actor pairing</button></form>';
    } elseif ($actorId === null) {
        return $html . '<p>No current pairing proposal.</p>';
    }
    if ($actorId === null) {
        return $html;
    }
    $html .= '<p>This profile has a paired FF actor.</p>';
    $touch = awwwActorState($npc['touch'] ?? null);
    if (($touch['id'] ?? null) === $actorId && ($touch['character'] ?? null) === $scope['character'] &&
        (!isset($scope['init_id']) || ($touch['load'] ?? null) === $scope['load']) && is_array($touch['history'] ?? null)) {
        $html .= '<h3>Paired actor’s recent Awww! history</h3><ul>';
        foreach (array_slice($touch['history'], -12) as $line) {
            if (is_string($line)) {
                $html .= '<li>' . $escape($line) . '</li>';
            }
        }
        $html .= '</ul>';
    }
    $estrus = awwwEstrusDecodeState($npc['state'] ?? null);
    if (($estrus['actor_id'] ?? null) === $actorId && ($estrus['character'] ?? null) === $scope['character'] &&
        is_array($estrus['completed'] ?? null) &&
        (!isset($scope['init_id']) || ($estrus['completed']['load'] ?? null) === $scope['load'])) {
        $html .= '<h3>Paired actor’s last completed Estrus encounter</h3><p>' .
            $escape(awwwEstrusHistory($name, $estrus['completed'])) . '</p>';
    }
    return $html;
}
