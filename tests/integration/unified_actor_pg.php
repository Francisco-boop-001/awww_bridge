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
$cry = static fn() => awwwEstrusClaimCry($db, $cryRequest, ['name' => $name, 'set' => 'machine01'], $name, md5($name));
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

foreach ($failures as $label) {
    fwrite(STDERR, "FAIL $label\n");
}
if ($failures !== []) {
    exit(1);
}
echo "OK $checks isolated PostgreSQL actor integration checks\n";
