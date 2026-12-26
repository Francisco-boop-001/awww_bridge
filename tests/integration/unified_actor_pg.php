<?php
declare(strict_types=1);

// This fixture only creates tables in a fresh, private Unix-socket database.
$socket = getenv('AWWW_ACTOR_PG_SOCKET');
if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Linux' || !is_string($socket) ||
    preg_match('/\A\/tmp\/awww-shared-pg\.[a-z0-9]+\/socket\z/i', $socket) !== 1) {
    throw new RuntimeException('A private actor fixture socket is required');
}
require __DIR__ . '/../support.php';
require_once __DIR__ . '/../../server/lib/estrus_cry.php';

final class ActorFixtureDb
{
    private PgSql\Connection $link;
    public bool $reconnectAfterLock = false;
    public bool $signalOnCommit = false;

    public function __construct(private string $socket)
    {
        $this->connect();
    }

    private function connect(): void
    {
        $link = pg_connect("host=$this->socket port=55437 dbname=awww_actor_fixture user=nobody connect_timeout=3", PGSQL_CONNECT_FORCE_NEW);
        if ($link === false || pg_dbname($link) !== 'awww_actor_fixture' || pg_host($link) !== $this->socket) {
            throw new RuntimeException('Fixture connection could not be verified');
        }
        $this->link = $link;
    }

    public function fetchOne(string $sql, array $parameters = []): array
    {
        $result = pg_query_params($this->link, $sql, $parameters);
        if ($result === false) {
            throw new RuntimeException('Fixture query failed');
        }
        $row = pg_fetch_assoc($result) ?: [];
        if ($this->signalOnCommit && str_contains($sql, 'WITH changed AS')) {
            $this->signalOnCommit = false;
            awwwEstrusSignalCry();
        }
        if ($this->reconnectAfterLock && str_contains($sql, 'pg_try_advisory_lock')) {
            $this->reconnectAfterLock = false;
            $this->connect();
        }
        return $row;
    }
}

function chimGetGeneralSettingBool(string $name, bool $default): bool
{
    return $name === 'awww_bridge_estrus_enabled' || $default;
}

function chimGetGeneralSettingInt(string $name, int $default): int
{
    return $default;
}

function chimRegisterPromptInjection(string $slot, string $key, Closure $render): void
{
    $GLOBALS['fixturePrompts'][$key] = $render;
}

function SemaphoreWait(string $id, int $timeout, int $tick, Closure $whileBusy): bool
{
    check($id === 'AWWW_ESTRUS_CRY', 'only another cry can delay this request');
    $finish = $GLOBALS['fixtureVoiceWait'] ?? null;
    if ($finish !== null) {
        return $finish($whileBusy);
    }
    return true;
}

final class SemaphoreManager
{
    public static function release(string $id): bool
    {
        check($id === 'AWWW_ESTRUS_CRY', 'only the separate admission semaphore is released before synthesis');
        return true;
    }
}

function chimInteractionAllowed(): bool
{
    return $GLOBALS['fixtureInteractionAllowed'] ?? true;
}

final class AwwwFixtureClosed extends RuntimeException
{
}

function terminate(): never
{
    throw new AwwwFixtureClosed();
}

function logEvent(array $event, string $people, bool $confirmed): int
{
    return 1;
}

function fixtureSelect(ActorFixtureDb $db, string $name): array
{
    $npc = awwwEstrusNpc($db, $name);
    return [
        'row' => $npc,
        'identity' => awwwActorState($npc['identity'] ?? null),
        'touch' => awwwActorState($npc['touch'] ?? null),
        'estrus' => awwwEstrusDecodeState($npc['state'] ?? null),
    ];
}

function fixtureSendActor(ActorFixtureDb $db, array $event, int $stamp, int $gamets): void
{
    $packet = awwwActorPacket(['awww_scene', (string) $stamp, (string) $gamets, json_encode($event, JSON_THROW_ON_ERROR)]);
    $scope = awwwEstrusCurrentScope($db, (string) $stamp);
    if ($packet === null || $scope === null) {
        throw new RuntimeException('Fixture actor envelope did not enter the route');
    }
    awwwActorHandle($db, $scope, $packet, time());
}

function fixtureSendEstrus(ActorFixtureDb $db, array $event, int $stamp, int $gamets): void
{
    $packet = awwwEstrusParse([AWWW_ESTRUS_EVENT, (string) $stamp, (string) $gamets, json_encode($event, JSON_THROW_ON_ERROR)]);
    $scope = awwwEstrusCurrentScope($db, (string) $stamp);
    if ($packet === null || $scope === null) {
        throw new RuntimeException('Fixture Estrus envelope did not enter the route');
    }
    awwwEstrusHandle($db, $scope, $packet, time(), static function (array $entry) use ($db): int {
        $db->fetchOne('INSERT INTO public.eventlog (type, ts) VALUES ($1, $2)', array_slice($entry, 0, 2));
        return 1;
    });
}

function fixturePairedSession(ActorFixtureDb $db, string $token, string $character): void
{
    $_SERVER['HTTP_X_CHIM_PLAYTHROUGH'] = $token;
    $db->fetchOne("UPDATE public.core_player SET value = $1 WHERE id = 'playthrough_id'", [$character]);
    $db->fetchOne("UPDATE chim_meta.settings SET value = $1 WHERE key = 'PLAYTHROUGH_SESSION'", [
        json_encode(['status' => 'ready', 'profile_id' => 1, 'character_id' => $character, 'token' => $token], JSON_THROW_ON_ERROR),
    ]);
}

function fixtureAnswer(Closure $operation, Closure $answer, array &$commands): mixed
{
    ob_start(static function (string $line) use ($answer, &$commands): string {
        if (preg_match('/\|command\|(ExtCmdAwww(?:ActorIdentity|EstrusListener)_Proof)@([a-f0-9]{32})\r?\n\z/', $line, $match) === 1) {
            $commands[] = $match[1];
            $answer($match[1], $match[2]);
        }
        return '';
    });
    try {
        return $operation();
    } finally {
        ob_end_clean();
    }
}

$db = new ActorFixtureDb($socket);
foreach ([
    'CREATE SCHEMA chim_meta',
    'CREATE TABLE chim_meta.settings (key text PRIMARY KEY, value text)',
    'CREATE TABLE public.core_player (id text PRIMARY KEY, value text)',
    'CREATE TABLE public.core_profiles (id integer PRIMARY KEY)',
    'CREATE TABLE public.core_npc_master (id bigint PRIMARY KEY, npc_name text, refid text, profile_id integer,
        plugin_extended_data jsonb DEFAULT \'{}\'::jsonb)',
    'CREATE TABLE public.eventlog (rowid bigserial PRIMARY KEY, type text, ts bigint)',
    "INSERT INTO chim_meta.settings VALUES ('PLAYTHROUGH_AUTO_SWITCH', 'true'), ('PLAYTHROUGH_SESSION', '')",
    "INSERT INTO public.core_player VALUES ('playthrough_id', '')",
    'INSERT INTO public.core_profiles VALUES (1)',
    "INSERT INTO public.core_npc_master (id, npc_name, refid, profile_id) VALUES
        (17, 'FF Fixture A', 'FF001749', 1), (18, 'FF Fixture B', 'FF001750', 1),
        (19, 'FF Fixture Legacy', 'FF001751', 1), (20, 'Stable Fixture', '00013483', 1)",
] as $sql) {
    $db->fetchOne($sql);
}
$GLOBALS['db'] = $db;
$GLOBALS['ptr_runtime_lease'] = fopen('php://memory', 'r+');
$GLOBALS['PLAYER_NAME'] = 'Dova';
require __DIR__ . '/../../server/context_pre.php';

$name = 'FF Fixture A';
$otherName = 'FF Fixture B';
$legacyName = 'FF Fixture Legacy';
$id = '0123456789abcdef0123456789abcdef';
$otherId = 'fedcba9876543210fedcba9876543210';
$legacyId = str_repeat('c', 32);
$ref = 'FF001749';
$formid = (int) hexdec($ref) - 0x100000000;
$otherRef = (int) 0xFF001750 - 0x100000000;
$legacyRef = (int) 0xFF001751 - 0x100000000;
$now = time();
$stamp = 9000000000;
$gamets = 10000;
$base = ['v' => 2, 'name' => $name, 'formid' => $formid, 'actor_id' => $id];
$touch = ['kind' => 'Touch', 'seconds' => 10,
    'raw' => 'v=1;end=left;mood=content;rel=fixture;gentle=8;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=0;flicks=0;chin=0;lap=0;asleep=0'] + $base;
$start = ['kind' => 'start', 'encounter_id' => '77-1', 'seq' => 1, 'set' => 'machine01'] + $base;
$sample = ['kind' => 'sample', 'encounter_id' => '77-2', 'seq' => 2, 'scene' => 'estrus_machine01_s45', 'count' => 1] + $base;
$end = ['kind' => 'end', 'seq' => 3] + $sample;
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

fixturePairedSession($db, 'fixture-token-a', 'fixture-player-a');
$scope = awwwEstrusCurrentScope($db, (string) $stamp);
check($scope !== null, 'paired request is admitted');
fixtureSendActor($db, $touch, $stamp, $gamets);
check(fixtureSelect($db, $name)['touch'] === [], 'FF touch before enrollment is dropped');

fixtureSendEstrus($db, $start, $stamp, $gamets);
fixtureSendActor($db, ['kind' => 'Prepare'] + $base, $stamp + 1, $gamets);
$prepared = fixtureSelect($db, $name);
$claim = $prepared['identity']['pending']['claim'];
check(($prepared['estrus']['active']['id'] ?? null) === '77-1' && !isset($prepared['estrus']['actor_id']), 'older unpaired FF encounter retains its current-load state');
check(awwwActorApproveProfile($db, $name, $claim, $now) === 'active', 'pairing waits for a currently active unbound encounter');
check(str_contains(awwwActorPanel($db, $name, 'fixture', $escape), 'Wait for the current Estrus encounter'), 'the Plugin Page explains the active-encounter deferral');
fixtureSendEstrus($db, ['encounter_id' => '77-1'] + $end, $stamp + 2, $gamets);
$db->reconnectAfterLock = true;
check(awwwActorApproveProfile($db, $name, $claim, $now) === 'invalid', 'a database reconnect cannot approve without its original advisory lock');
check(awwwActorApproveProfile($db, $name, $claim, $now) === 'paired', 'the exact FF row is paired under real PostgreSQL');
check(awwwActorApproveProfile($db, $name, $claim, $now) === 'invalid', 'the confirmation is single-use');

$otherPrepare = ['kind' => 'Prepare', 'name' => $otherName, 'formid' => $otherRef] + $base;
fixtureSendActor($db, $otherPrepare, $stamp + 3, $gamets);
$otherClaim = fixtureSelect($db, $otherName)['identity']['pending']['claim'];
check(awwwActorApproveProfile($db, $otherName, $otherClaim, $now) === 'invalid', 'the same actor marker cannot bind another row in the same realm');
fixtureSendActor($db, ['actor_id' => $otherId] + $otherPrepare, $stamp + 4, $gamets);
$otherClaim = fixtureSelect($db, $otherName)['identity']['pending']['claim'];
check(awwwActorApproveProfile($db, $otherName, $otherClaim, $now) === 'paired', 'a second FF actor can establish its independent pairing');
$db->fetchOne('INSERT INTO public.core_npc_master (id, npc_name, refid, profile_id) VALUES (21, $1, $2, 1)', [$name, $ref]);
check(awwwEstrusNpc($db, $name) === [], 'duplicate exact stored names cannot resolve to either actor');
$db->fetchOne('DELETE FROM public.core_npc_master WHERE id = 21');

fixtureSendActor($db, $touch, $stamp + 6, $gamets);
fixtureSendActor($db, $touch, $stamp + 6, $gamets);
fixtureSendActor($db, ['actor_id' => $otherId] + $touch, $stamp + 7, $gamets);
check((fixtureSelect($db, $name)['touch']['scenes'] ?? 0) === 1, 'real FF touch CAS accepts once and blocks same-name and same-ref replacement');
check(fixtureSelect($db, $otherName)['touch'] === [], 'the other paired actor has no migrated touch');
fixtureSendEstrus($db, ['encounter_id' => '77-2'] + $start, $stamp + 8, $gamets);
fixtureSendEstrus($db, $sample, $stamp + 9, $gamets);
$fixture = fixtureSelect($db, $name);
check(($fixture['estrus']['active']['count'] ?? null) === 1 && $fixture['estrus']['actor_id'] === $id,
    'real paired Estrus start and sample use the shared ID and atomic identity guard');

$cryRequest = ['ext_awww_estrus_cry', (string) ($stamp + 9), (string) $gamets];
$capture = awwwEstrusPrepareCry($db, $cryRequest, ['name' => $name, 'set' => 'machine01'], md5($name));
check($capture !== null, 'verified FF count is captured before waiting for the dialogue lock');
$cry = static fn() => awwwEstrusClaimCry($db, $cryRequest, $capture, $name, md5($name));
$db->fetchOne('UPDATE public.core_npc_master SET refid = $1 WHERE id = 17', ['00023456']);
check($cry() === null, 'a stable replacement cannot claim a retained active FF outcry without proof');
$db->fetchOne('UPDATE public.core_npc_master SET refid = $1 WHERE id = 17', [$ref]);
$answer = static function (string $command, string $challenge, string $marker, string $encounter) use ($db, $base, $stamp, $gamets): void {
    $wire = ['kind' => 'Proof', 'actor_id' => $marker, 'challenge' => $challenge] + $base;
    if ($command === 'ExtCmdAwwwEstrusListener_Proof') {
        fixtureSendEstrus($db, ['encounter_id' => $encounter] + $wire, $stamp + 10, $gamets);
    } else {
        fixtureSendActor($db, $wire, $stamp + 10, $gamets);
    }
};
$commands = [];
check(fixtureAnswer($cry, static fn($command, $challenge) => $answer($command, $challenge, $otherId, '77-2'), $commands) === null,
    'a correct encounter mark with the wrong actor ID cannot claim an outcry');
check(fixtureAnswer($cry, static fn($command, $challenge) => $answer($command, $challenge, $id, '77-2'), $commands) !== null,
    'one real outcry claim applies when both marks agree');
check($cry() === null && count($commands) === 2, 'the outcry claim is not repeatable');

$GLOBALS['HERIKA_NAME'] = $name;
$_GET['profile'] = md5($name);
$ffWire = static function () use ($name, $capture): string {
    $wire = awwwEstrusCryWire($name, 'Oh, mercy!', $capture);
    return $wire("$name|ScriptQueue|Oh, mercy!/fear////1//abc\r\n");
};
check($ffWire() !== '', 'paired FF cry still owns its speaker');
$db->fetchOne('BEGIN');
$db->fetchOne("UPDATE core_npc_master SET plugin_extended_data = plugin_extended_data - 'awww_actor_identity' WHERE id=17");
check($ffWire() === '', 'pairing loss during synthesis blocks an old FF claim');
$db->fetchOne('ROLLBACK');
$render = static function (int $stamp) use ($name, $gamets): array {
    $context = ['herika_name' => $name, 'game_request' => ['inputtext', (string) $stamp, (string) $gamets]];
    $lines = [];
    foreach (['awww_bridge_memory', 'awww_bridge_estrus'] as $key) {
        $lines[] = $GLOBALS['fixturePrompts'][$key]('character_bottom', $context);
    }
    return $lines;
};

final class NpcMaster
{
    public function getByName(string $name): array
    {
        return awwwEstrusNpc($GLOBALS['db'], $name);
    }
}
$commands = [];
$lines = fixtureAnswer(static fn() => $render($stamp + 11),
    static fn($command, $challenge) => $answer($command, $challenge, $id, '77-2'), $commands);
check(str_contains($lines[0], 'fussed over') && str_contains($lines[1], 'physically happening') && count($commands) === 2,
    'an active FF turn verifies touch and the exact active encounter separately');
fixtureSendEstrus($db, $end, $stamp + 12, $gamets);
check((fixtureSelect($db, $name)['estrus']['completed']['seq'] ?? 0) === 3, 'real paired Estrus end commits an aftermath');
$otherEncounter = ['name' => $otherName, 'formid' => $otherRef, 'actor_id' => $otherId, 'encounter_id' => '77-3'];
fixtureSendEstrus($db, $otherEncounter + $start, $stamp + 13, $gamets);
fixtureSendEstrus($db, $otherEncounter + $end, $stamp + 14, $gamets);
check((fixtureSelect($db, $name)['estrus']['completed']['id'] ?? null) === '77-2' &&
    (fixtureSelect($db, $otherName)['estrus']['completed']['id'] ?? null) === '77-3',
    'a back-to-back Estrus encounter on another actor leaves both completed histories on their own rows');
check(($db->fetchOne("SELECT count(*)::integer AS n FROM public.eventlog WHERE type = 'infoaction'")['n'] ?? '') === '0',
    'no FF event writes to stock name-scoped history');

fixturePairedSession($db, 'fixture-token-b', 'fixture-player-a');
$commands = [];
$lines = fixtureAnswer(static fn() => $render($stamp + 13),
    static fn($command, $challenge) => $answer($command, $challenge, $id, '77-2'), $commands);
check(str_contains($lines[0], 'fussed over') && str_contains($lines[1], 'physically happening') && count($commands) === 1,
    'same paired character in a new load reuses fresh actor proof for touch and completed aftermath');
$commands = [];
$lines = fixtureAnswer(static fn() => $render($stamp + 14),
    static fn($command, $challenge) => $answer($command, $challenge, $otherId, '77-2'), $commands);
check($lines === ['', ''] && count($commands) === 1, 'the same name and full FF reference with another marker get neither kind of recall');
check(str_contains(awwwActorPanel($db, $name, 'fixture', $escape), 'recent Awww! history'), 'paired browser history is available in the owning realm');
fixturePairedSession($db, 'fixture-token-c', 'fixture-player-other');
check($render($stamp + 15) === ['', ''] &&
    !str_contains(awwwActorPanel($db, $name, 'fixture', $escape), 'recent Awww! history'),
    'a different paired realm receives no actor prompt or browser facts');

$db->fetchOne("UPDATE chim_meta.settings SET value = 'false' WHERE key = 'PLAYTHROUGH_AUTO_SWITCH'");
$_SERVER['HTTP_X_CHIM_PLAYTHROUGH'] = 'legacy';
$db->fetchOne("INSERT INTO public.eventlog (type, ts) VALUES ('init', $1)", [$stamp + 20]);
$legacyBase = ['name' => $legacyName, 'formid' => $legacyRef, 'actor_id' => $legacyId] + $base;
fixtureSendActor($db, ['kind' => 'Prepare'] + $legacyBase, $stamp + 21, $gamets);
$legacyClaim = fixtureSelect($db, $legacyName)['identity']['pending']['claim'];
check(awwwActorApproveProfile($db, $legacyName, $legacyClaim, $now) === 'paired', 'legacy enrollment honors both the init and database backend guards');
fixtureSendActor($db, $legacyBase + $touch, $stamp + 22, $gamets);
check(str_contains(awwwActorPanel($db, $legacyName, 'fixture', $escape), 'recent Awww! history'), 'legacy browser scope shows the current load');
$db->fetchOne("INSERT INTO public.eventlog (type, ts) VALUES ('init', $1)", [$stamp + 23]);
check(!str_contains(awwwActorPanel($db, $legacyName, 'fixture', $escape), 'recent Awww! history'),
    'another legacy init hides the history even if the game timestamp is identical');

$stableBase = ['v' => 1, 'name' => 'Stable Fixture', 'formid' => 0x00013483, 'encounter_id' => '80-1'];
fixtureSendEstrus($db, $stableBase + array_diff_key($start, ['actor_id' => null]), $stamp + 24, $gamets);
fixtureSendEstrus($db, $stableBase + array_diff_key($end, ['actor_id' => null]), $stamp + 25, $gamets);
check((fixtureSelect($db, 'Stable Fixture')['estrus']['completed']['id'] ?? null) === '80-1' &&
    ($db->fetchOne("SELECT count(*) AS n FROM public.eventlog WHERE type = 'infoaction'")['n'] ?? '') === '1',
    'a stable actor receives the existing scoped Estrus history without FF pairing');

// End can overtake a fresh cry before it acquires the voice semaphore.
$queueName = 'Stable Fixture';
$queueStamp = 12000000000;
$queue = ['encounter_id' => '80-2'] + $stableBase;
fixtureSendEstrus($db, $queue + array_diff_key($start, ['actor_id' => null]), $queueStamp, $gamets);
fixtureSendEstrus($db, $queue + array_diff_key($sample, ['actor_id' => null]), $queueStamp + 1, $gamets);
$GLOBALS['HERIKA_NAME'] = $queueName;
$_GET['profile'] = md5($queueName);
$gameRequest = ['ext_nsfw_npc_orgasm', (string) ($queueStamp + 2), (string) $gamets,
    '(Context location: A ruin) Dova:Stable Fixture^^Estrus_Machine01_S45^'];
$GLOBALS['fixtureVoiceWait'] = static function (Closure $whileBusy) use ($db, $queue, $end, $queueStamp, $gamets): bool {
    check($whileBusy(), 'connected cry can keep waiting');
    fixtureSendEstrus($db, $queue + array_diff_key($end, ['actor_id' => null]), $queueStamp + 3, $gamets);
    return true;
};
$wire = '';
ob_start(static function (string $bytes) use (&$wire): string {
    $wire .= $bytes;
    return '';
});
try {
    require __DIR__ . '/../../server/preprocessing.php';
} catch (AwwwFixtureClosed) {
} finally {
    ob_end_flush();
    unset($GLOBALS['fixtureVoiceWait']);
}
check($wire === "\r\n\r\n" && in_array('ext_awww_estrus_cry', $GLOBALS['external_fast_commands'] ?? [], true),
    'a cry sends only empty pulses and skips MAIN');
$stale = ['count_at'=>time()-41] + $GLOBALS['awww_estrus_cry_event'];
check(awwwEstrusClaimCry($db, $gameRequest, $stale, $queueName, md5($queueName)) === null,
    'a suspended callback cannot spend a claim 41 seconds later');
$level = ob_get_level();
try {
    require __DIR__ . '/../../server/prerequest.php';
} catch (AwwwFixtureClosed) {
}
check(($GLOBALS['awww_estrus_cry_source'] ?? null) === 'a Dwemer contraption' &&
    (fixtureSelect($db, $queueName)['estrus']['completed']['cry_count'] ?? null) === 1,
    'a verified fresh cry survives the scene closing');
require __DIR__ . '/../../server/prompts.php';
$prompts = $GLOBALS['PROMPTS']['ext_awww_estrus_cry'] ?? [];
$GLOBALS['SCRIPTLINE_LISTENER'] = 'Dova';
check(str_contains($prompts['cue'][0] ?? '', 'just ended') &&
    preg_match('/\A[A-Za-z]+—[a-z]+!\z/u', ($prompts['extra']['transformer'])('Ah! A long refrain.')) === 1 &&
    ($prompts['extra']['transformer'])('A second line!') === '' &&
    $GLOBALS['SCRIPTLINE_LISTENER'] === '', 'the delayed cry uses past tense, one sound and an empty listener');
check(ob_get_level() === $level + 1, 'only the claimed outcry installs a final wire guard');
if (ob_get_level() > $level) ob_end_clean();
check(awwwEstrusClaimView($stale) === null, 'expiry applies at the wire even after a successful claim');

// The live ESL reference differs only at the load-order index.
$remapName = 'Light Fixture';
$oldRef = 'FE9D780A';
$newRef = 'FE9DE80A';
$db->fetchOne('INSERT INTO public.core_npc_master (id, npc_name, refid, profile_id) VALUES (22, $1, $2, 1)', [$remapName, $oldRef]);
$remapped = ['v' => 3, 'name' => $remapName, 'formid' => (int) hexdec($newRef) - 0x100000000,
    'encounter_id' => '81-1'];
$remapStart = $remapped + array_diff_key($start, ['actor_id' => null]);
$remapSample = $remapped + array_diff_key($sample, ['actor_id' => null]);
$remapEnd = $remapped + array_diff_key($end, ['actor_id' => null]);
fixtureSendEstrus($db, ['v' => 1] + $remapStart, $queueStamp + 10, $gamets);
check(fixtureSelect($db, $remapName)['estrus'] === [], 'legacy stable packets cannot borrow a different full reference');
$parsedRemap = awwwEstrusParse([AWWW_ESTRUS_EVENT, (string) ($queueStamp + 11), (string) $gamets,
    json_encode($remapStart, JSON_THROW_ON_ERROR)]);
check($parsedRemap !== null, 'a managed stable actor can send the marked encounter protocol');
if ($parsedRemap !== null) {
    fixtureSendEstrus($db, $remapStart, $queueStamp + 11, $gamets);
    fixtureSendEstrus($db, $remapSample, $queueStamp + 12, $gamets);
    $native = ['ext_nsfw_npc_orgasm', (string) ($queueStamp + 13), (string) $gamets,
        '(Context location: A ruin) Dova:Light Fixture^^Estrus_Machine01_S45^'];
    $profile = md5($remapName);
    $remapCry = awwwEstrusPrepareCry($db, $native, awwwEstrusCryParse($native), $profile);
    check($remapCry !== null, 'the exact marked ESL reference supplies the fresh cry count');
    fixtureSendEstrus($db, $remapEnd, $queueStamp + 15, $gamets);
    $record = fixtureSelect($db, $remapName);
    check(($record['estrus']['actor_ref'] ?? null) === $newRef &&
        ($record['estrus']['completed']['count'] ?? null) === 1 && $record['row']['refid'] === $oldRef,
        'the exact Aylin reference pattern persists a completed encounter without changing the host row reference');
    $skewed = ['ext_nsfw_npc_orgasm', (string) ($queueStamp + 100000015), (string) $gamets, $native[3]];
    check(awwwEstrusPrepareCry($db, $skewed, awwwEstrusCryParse($skewed), $profile) !== null,
        'native callback skew can put the same verified count shortly after End');
    $scope = awwwEstrusCurrentScope($db, $native[1]);
    $encounter = $record['estrus']['completed'];
    check(empty($encounter['history_claimed']) &&
        awwwEstrusPrompt($record['estrus'], $scope, time(), 300, 1800, $oldRef, null, null, $gamets) === '',
        'a stale-reference encounter stays out of stock history and cannot enter a prompt without proof');
    $tryRemapCry = static fn() => awwwEstrusClaimCry($db, $native, $remapCry, $remapName, $profile);
    $proveRemap = static function (string $challenge, int $actorRef, string $mark = '81-1') use ($db, $remapped, $queueStamp, $gamets): void {
        $proof = ['formid' => $actorRef, 'encounter_id' => $mark, 'kind' => 'proof', 'challenge' => $challenge] + $remapped;
        fixtureSendEstrus($db, $proof, $queueStamp + 16, $gamets);
    };
    $wires = [];
    $wrongFullRef = (int) hexdec('FE9DF80A') - 0x100000000;
    check(fixtureAnswer($tryRemapCry, static fn($command, $challenge) => $proveRemap($challenge, $wrongFullRef), $wires) === null,
        'another full ESL reference with the same local record ID cannot answer the cry proof');
    $GLOBALS['HERIKA_NAME'] = $remapName;
    $_GET['profile'] = $profile;
    $prompt = static fn() => $GLOBALS['fixturePrompts']['awww_bridge_estrus']('character_bottom', [
        'herika_name' => $remapName, 'game_request' => ['inputtext', (string) ($queueStamp + 18), (string) $gamets],
    ]);
    $rendered = fixtureAnswer($prompt, static fn($command, $challenge) => $proveRemap($challenge, $remapped['formid']), $wires);
    check(str_contains($rendered, 'The encounter has ended.'), 'direct dialogue can recover the remapped actor’s verified aftermath');
    $confirmed = fixtureAnswer($tryRemapCry, static function ($command, $challenge) use ($db, $proveRemap, $remapped, $newRef): void {
        $proveRemap($challenge, $remapped['formid']);
        // A legitimate profile refresh during the streamed round trip forces the CAS to retry.
        $db->fetchOne('UPDATE public.core_npc_master SET refid = $1 WHERE id = 22', [$newRef]);
    }, $wires);
    check(($confirmed['source'] ?? null) === 'a Dwemer contraption' && ($confirmed['ended'] ?? null) === true &&
        $tryRemapCry() === null && count($wires) === 3,
        'the remapped cry is delivered after End and profile refresh, with one proof and one claim');

    $nearEnd = ['ext_nsfw_npc_orgasm', (string) ($queueStamp + 100000015), (string) $gamets, $native[3]];
    check(awwwEstrusPrepareCry($db, $nearEnd, awwwEstrusCryParse($nearEnd), $profile) === null,
        'a late callback for the claimed count cannot duplicate the delivered cry');
    $late = ['ext_nsfw_npc_orgasm', (string) ($queueStamp + 4000000015), (string) $gamets, $native[3]];
    check(awwwEstrusPrepareCry($db, $late, awwwEstrusCryParse($late), $profile) === null,
        'a native cry from after End does not attach to the previous scene');
    $db->fetchOne("INSERT INTO public.eventlog (type, ts) VALUES ('init', $1)", [$queueStamp + 19]);
    check($tryRemapCry() === null && $prompt() === '', 'ordinary reload retires the previously captured cry and marked aftermath');
}

// A suspended worker cannot speak after a newer count has already won.
$reverseStamp = 100000000000;
$reverse = ['encounter_id' => '82-1'] + $stableBase;
fixtureSendEstrus($db, $reverse + array_diff_key($start, ['actor_id' => null]), $reverseStamp, $gamets);
$reverseSample = $reverse + array_diff_key($sample, ['actor_id' => null]);
fixtureSendEstrus($db, $reverseSample, $reverseStamp + 1, $gamets);
$reverseEvent = ['name' => $queueName, 'set' => 'machine01'];
$reverseProfile = md5($queueName);
$firstRequest = ['ext_awww_estrus_cry', (string) ($reverseStamp + 2), (string) $gamets];
$first = awwwEstrusPrepareCry($db, $firstRequest, $reverseEvent, $reverseProfile);
$nextStamp = $reverseStamp + 31000000000;
fixtureSendEstrus($db, ['seq' => 3, 'count' => 2] + $reverseSample, $nextStamp, $gamets);
$secondRequest = ['ext_awww_estrus_cry', (string) ($nextStamp + 1), (string) $gamets];
$second = awwwEstrusPrepareCry($db, $secondRequest, $reverseEvent, $reverseProfile);
check($first !== null && $second !== null, 'both counts are independently verified at their own arrivals');
if ($first !== null && $second !== null) {
    $secondCry = awwwEstrusClaimCry($db, $secondRequest, $second, $queueName, $reverseProfile);
    $firstCry = awwwEstrusClaimCry($db, $firstRequest, $first, $queueName, $reverseProfile);
    check($secondCry !== null && $firstCry === null &&
        awwwEstrusClaimCry($db, $firstRequest, $first, $queueName, $reverseProfile) === null,
        'a superseded count cannot play out of order even if a worker resumes late');
}

// Test the actual delivery write while the actor and original load remain current.
require_once __DIR__ . '/../../server/lib/estrus_reaction.php';
unset($GLOBALS['awww_estrus_cry_signal']);
$GLOBALS['HERIKA_NAME'] = $queueName;
$_GET['profile'] = $reverseProfile;
$reactionScope = awwwEstrusCurrentScope($db, $secondRequest[1]);
$liveRow = awwwEstrusNpc($db, $queueName);
$liveView = awwwEstrusCrySnapshot($liveRow, $reactionScope, $queueName);
$fresh = $liveView['state'];
$fresh['active']['reaction_at'] = time();
$fresh['active']['reaction_id'] = 'fixture-line';
check(awwwEstrusCommit($db, $liveRow, $fresh, $reactionScope['init_id'] ?? null) === 'applied',
    'set up an actor-verified pending reaction');
$delivery = ['name' => $queueName, 'key' => $liveView['key'], 'ref' => $liveView['ref'],
    'ts' => $secondRequest[1], 'scope' => $reactionScope] + $fresh['active'];
$frame = static function (string $text, string $audio) use ($queueName, $delivery): string {
    $check = static fn(string $line, string $spoken = '') => awwwEstrusDeliverReaction($delivery, $line, $spoken);
    $filter = awwwEstrusReactionWire($queueName, 'Dova', $check);
    return $filter("$queueName|ScriptQueue|$text/fear///$audio/1//abc\r\n");
};
check(awwwEstrusReactionCurrent($delivery) && $frame('The ground shook!', 'Cold and dark!') !== '',
    'first translated reaction accepted');
check($frame('No time to think!', 'Cold and dark!') === '' && $frame('Cold and dark!', '') === '',
    'a repeated voice cannot hide behind new subtitles or switch fields');
check($frame('Listen to that!', 'The ground shook!') === '', 'a former subtitle cannot return as the voice');
$rowForVeto = awwwEstrusNpc($db, $queueName);
$stateForVeto = awwwEstrusDecodeState($rowForVeto['state']);
$stateForVeto['active']['reaction_slot'] = awwwEstrusBaseStage($stateForVeto['active']['stage']);
check(awwwEstrusCommit($db, $rowForVeto, $stateForVeto, $reactionScope['init_id'] ?? null) === 'applied',
    'arm a real outstanding opportunity before the conflict');
$db->signalOnCommit = true;
check($frame('What a flash!', '') === '' && !$db->signalOnCommit && !awwwEstrusCryIdle(),
    'a cry starting inside the last write cancels the optional speech');
unset($GLOBALS['awww_estrus_cry_signal']);

$afterVeto = fixtureSelect($db, $queueName)['estrus']['active'];
check(awwwEstrusDeferredSlot($afterVeto, time()) === $stateForVeto['active']['reaction_slot']
    && $afterVeto['recent_reactions'] === $stateForVeto['active']['recent_reactions'],
    'a cry during CAS defers the opportunity and never records the vetoed words');

// A distinct signal can precede its own count while still near the prior claim.
$rapidStamp = $nextStamp + 2_400_000_000;
$rapidRequest = ['ext_nsfw_npc_orgasm', (string)$rapidStamp, (string)$gamets];
$rapidDb = new class($db, $reverseSample, $rapidStamp, $gamets) {
    public int $reads = 0;
    public function __construct(private object $db, private array $sample, public int $stamp, private int $gamets, public int $next = 3) {}
    public function fetchOne($sql, $params = []) {
        if (str_contains($sql, 'WITH named') && ++$this->reads === 2) {
            fixtureSendEstrus($this->db, ['seq'=>$this->next + 1,'count'=>$this->next] + $this->sample, $this->stamp + 200_000_000, $this->gamets);
        }
        return $this->db->fetchOne($sql, $params);
    }
};
$rapid = awwwEstrusPrepareCry($rapidDb, $rapidRequest, $reverseEvent, $reverseProfile);
check(($rapid['count'] ?? 0) === 3, 'a new callback 2.4s after a claimed count must wait for its own closer sample');

// A slow voice can leave the first count unclaimed when the second callback arrives.
$pendingStamp = $rapidStamp + 200_000_000;
$lateStamp = $pendingStamp + 2_400_000_000;
$heldRequest = [1=>(string)($pendingStamp + 100_000_000)] + $rapidRequest;
$held = awwwEstrusPrepareCry($db, $heldRequest, $reverseEvent, $reverseProfile);
$nextRequest = [1=>(string)$lateStamp] + $rapidRequest;
$rapidDb->reads = 0;
$rapidDb->stamp = $lateStamp;
$rapidDb->next = 4;
$later = awwwEstrusPrepareCry($rapidDb, $nextRequest, $reverseEvent, $reverseProfile);
check(($held['count'] ?? null) === 3 && ($later['count'] ?? null) === 4,
    'a distinct callback must wait for the closer count even when the first claim is waiting for its voice');
if ($held && $later) {
    check(awwwEstrusClaimCry($db, $heldRequest, $held, $queueName, $reverseProfile) !== null &&
        awwwEstrusClaimCry($db, $nextRequest, $later, $queueName, $reverseProfile) !== null,
        'both queued rapid cries are delivered');
}
// Replay a stamp that was closer to the old count at the time it was spent.
fixtureSendEstrus($db, ['seq'=>6,'count'=>5] + $reverseSample, $lateStamp + 5_000_000_000, $gamets);
$spentRequest = [1=>(string)($lateStamp + 5_120_000_000)] + $rapidRequest;
$spent = awwwEstrusPrepareCry($db, $spentRequest, $reverseEvent, $reverseProfile);
check($spent && awwwEstrusClaimCry($db, $spentRequest, $spent, $queueName, $reverseProfile) !== null,
    'first use of a slightly late stamp succeeds');
fixtureSendEstrus($db, ['seq'=>7,'count'=>6] + $reverseSample, $lateStamp + 5_160_000_000, $gamets);
check(awwwEstrusPrepareCry($db, $spentRequest, $reverseEvent, $reverseProfile) === null &&
    awwwEstrusClaimCry($db, $spentRequest, ['count'=>6] + $spent, $queueName, $reverseProfile) === null,
    'exact replay cannot consume a later, closer sample, even after waiting for its voice');

// The positive count arrived on S45, then S44 and End overtook the offer.
$proposal = ['cry'=>true, 'ref'=>'00013483', 'id'=>'82-1', 'seq'=>7, 'count'=>6, 'stage'=>'s45'] + $reverseEvent;
$proposalRequest = [1=>(string)($lateStamp + 5_170_000_000)] + $rapidRequest;
$tryOffer = static fn(array $delta) => awwwEstrusPrepareCry($db, $proposalRequest, $delta + $proposal, $reverseProfile);
fixtureSendEstrus($db, ['seq'=>8,'scene'=>'estrus_machine01_s44','count'=>6] + $reverseSample, $lateStamp + 5_165_000_000, $gamets);
check($tryOffer([]) !== null && $tryOffer(['seq'=>1]) === null && $tryOffer(['stage'=>'s44']) === null &&
    $tryOffer(['seq'=>8,'stage'=>'s44']) === null, 'bind only the original sequence and pose, even after the next variation');
$verified = $tryOffer([]);
check($verified !== null && awwwEstrusClaimCry($db, $proposalRequest, $verified, $queueName, $reverseProfile) !== null,
    'the original counter can win once after a variation');
if ($verified !== null) {
    $GLOBALS['awww_estrus_cry_source'] = 'a Dwemer contraption';
    $GLOBALS['awww_estrus_cry_event'] = $verified;
    $gameRequest = $proposalRequest;
    $gameRequest[0] = 'ext_awww_estrus_cry';
    $GLOBALS['HERIKA_NAME'] = $queueName;
    $_GET['profile'] = $reverseProfile;
    $renderCry = static function (): Closure {
        require __DIR__ . '/../../server/prompts.php';
        return $GLOBALS['PROMPTS']['ext_awww_estrus_cry']['extra']['transformer'];
    };
    $sendCry = static function () use ($verified, $queueName): string {
        $wire = awwwEstrusCryWire($queueName, 'Oh, mercy!', $verified);
        return $wire("$queueName|ScriptQueue|Oh, mercy!/fear////1//abc\r\n");
    };
    check($renderCry()('Oh, mercy!') === 'Oh, mercy!' && $sendCry() !== '', 'current count reaches synthesis and delivery');
    $db->fetchOne("UPDATE core_npc_master SET refid='00023483' WHERE id = 20");
    check($renderCry()('Oh, mercy!') === '' && $renderCry()('Hawke, help me!') === '' && $sendCry() === '',
        'a changed actor during generation or synthesis blocks words and fallback sounds');
    $db->fetchOne("UPDATE core_npc_master SET refid='00013483' WHERE id = 20");
    fixtureSendEstrus($db, ['kind'=>'end','seq'=>9,'count'=>7] + $reverseSample, $lateStamp + 5_190_000_000, $gamets);
    check($sendCry() !== '', 'a later count and End on the original actor do not invalidate an existing claim');
    $db->fetchOne('BEGIN');
    $db->fetchOne("INSERT INTO public.eventlog (type, ts) VALUES ('init', $1)", [$lateStamp + 5_210_000_000]);
    check($renderCry()('Still here!') === '' && $sendCry() === '', 'the old claim cannot follow an ordinary reload');
    $db->fetchOne('ROLLBACK');
    check($sendCry() !== '', 'undoing the fixture reload restores the original control');
    fixtureSendEstrus($db, ['encounter_id'=>'82-2'] + $reverse + array_diff_key($start, ['actor_id'=>null]), $lateStamp + 5_200_000_000, $gamets);
    check($renderCry()('Still here!') === '' && $sendCry() === '', 'new encounter invalidates both pending synthesis and speech');
}

// A newer pose or End can be the first packet to commit a positive count.
// Race both directions, including the terminal carrying the first evidence.
foreach (['sample', 'end'] as $kind) {
    foreach ([false, true] as $overtaken) {
        $number = ($kind === 'end' ? 5 : 3) + (int) $overtaken;
        $id = '82-' . $number;
        $origin = $lateStamp + $number * 10_000_000_000;
        $startEvent = ['encounter_id'=>$id] + $reverse + array_diff_key($start, ['actor_id'=>null]);
        fixtureSendEstrus($db, $startEvent, $origin, $gamets);
        $pose = ['encounter_id'=>$id] + $reverseSample;
        fixtureSendEstrus($db, ['seq'=>2,'count'=>0] + $pose, $origin + 1, $gamets);
        $firstPose = ['seq'=>3,'scene'=>'estrus_machine01_s43'] + $pose;
        $otherPose = ['kind'=>$kind,'seq'=>4,'scene'=>'estrus_machine01_s44'] + $pose;
        foreach (($overtaken ? [4,3] : [3,4]) as $seq) {
            fixtureSendEstrus($db, $seq === 4 ? $otherPose : $firstPose, $origin + $seq, $gamets);
        }
        $req = [1=>(string)($origin + 5)] + $rapidRequest;
        $propose = static fn(int $seq) => awwwEstrusPrepareCry($db, $req,
            ['id'=>$id,'count'=>1,'seq'=>$seq,'stage'=>'s4'.$seq] + $proposal, $reverseProfile);
        $winner = $propose($overtaken ? 4 : 3);
        check($winner !== null && $propose($overtaken ? 3 : 4) === null &&
            awwwEstrusClaimCry($db, $req, $winner, $queueName, $reverseProfile) !== null &&
            $propose(3) === null && $propose(4) === null,
            'only the first persisted positive sample can authorize speech across ' . $kind . ' order ' . $number);
    }
}

foreach ($failures as $label) {
    fwrite(STDERR, "FAIL $label\n");
}
if ($failures !== []) {
    exit(1);
}
echo "OK $checks isolated PostgreSQL actor integration checks\n";
