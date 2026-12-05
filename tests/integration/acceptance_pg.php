<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$installed = $core . '/ext/awww_bridge';
if (!is_file($installed . '/preprocessing.php')) {
    throw new RuntimeException('The candidate must be installed through the clone package manager first');
}

if (($argv[1] ?? '') === '--scene') {
    $decoded = base64_decode($argv[2] ?? '', true);
    $gameRequest = is_string($decoded) ? explode('|', $decoded, 4) : [];
    if (($argv[3] ?? '') === 'fault') {
        $GLOBALS['db'] = new class {
            public function escapeLiteral(string $value): never
            {
                throw new RuntimeException('fixture exception');
            }
        };
    }
    $GLOBALS['AUDIT_START_TIME'] = microtime(true);
    require_once $core . '/lib/auditing.php';
    require $installed . '/preprocessing.php';
    fwrite(STDERR, "Awww scene escaped preprocessing\n");
    exit(1);
}

require $core . '/lib/prompt_injections.php';

function startScene(string $text, int $gamets, bool $fault = false): array
{
    $wire = base64_encode("awww_scene|901234567800000$gamets|$gamets|$text");
    $arguments = [PHP_BINARY, __FILE__, '--scene', $wire, $fault ? 'fault' : 'normal'];
    $child = proc_open($arguments, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($child)) {
        throw new RuntimeException('Failed to start simulated client request');
    }
    return [$child, $pipes];
}

function finishScene(array $process): string
{
    [$child, $pipes] = $process;
    $response = stream_get_contents($pipes[1]);
    $diagnostics = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    check(proc_close($child) === 0 && trim($response) === 'X-CUSTOM-CLOSE',
        'scene stops before core dialogue or raw logging');
    check(!str_contains($diagnostics, 'v=1;end='), 'request diagnostics omit the raw scene summary');
    return $diagnostics;
}

function runScene(string $text, int $gamets, bool $fault = false): string
{
    return finishScene(startScene($text, $gamets, $fault));
}

function overlappingScenes(PgSql\Connection $pg, string $text, int $first, int $second): void
{
    // Stall the first request inside its history write so the second enters while it is in flight.
    pg_query($pg, 'SELECT pg_advisory_lock(99318)');
    $firstProcess = startScene($text, $first);
    try {
        $deadline = hrtime(true) + 1500000000;
        do {
            $waiting = pg_fetch_result(pg_query($pg, "SELECT count(*) FROM pg_stat_activity
                WHERE datname = current_database() AND wait_event = 'advisory'
                  AND query ILIKE '%INSERT%eventlog%'"), 0, 0);
            if ($waiting === '1') {
                break;
            }
            usleep(20000);
        } while (hrtime(true) < $deadline);
        check($waiting === '1', 'first request is blocked inside its history insert');
        $secondProcess = startScene($text, $second);
        usleep(250000);
    } finally {
        pg_query($pg, 'SELECT pg_advisory_unlock(99318)');
    }
    finishScene($firstProcess);
    finishScene($secondProcess);
}

function results(PgSql\Connection $pg): array
{
    return pg_fetch_all(pg_query($pg, 'SELECT type, data, people, gamets FROM eventlog ORDER BY rowid'));
}

function memoryPrompt(string $installed, string $name, string $gamets, ?string $speaker = null): string
{
    $GLOBALS['HERIKA_NAME'] = $speaker ?? $name;
    require $installed . '/context_pre.php';
    return trim(chimRenderPromptInjections('character_bottom', [
        'herika_name' => $name, 'game_request' => ['inputtext', '901234567', $gamets], 'player_name' => 'Dova',
    ]));
}

pg_query($pg, "INSERT INTO public.core_npc_master (id, npc_name, refid, md5)
    VALUES (7, 'Lydia', '000A2C94', md5('Lydia')), (8, 'Mjoll', '0001A692', md5('Mjoll'))");
$npcApi = new NpcMaster();
$siblings = ['mind_poisoning', 'private_conversation', 'sworn_and_scorned'];
foreach ($siblings as $sibling) {
    check($npcApi->setPluginData(7, $sibling, ['fixture' => true]), 'seed sibling namespace');
}

$log = '{"v":1,"formid":666772,"seconds":12,"name":"Lydia","raw":"v=1;end=left;mood=content;rel=follower;gentle=9;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=1;flicks=0;chin=0;lap=0;asleep=0"}';
$expected = "Dova gently patted Lydia's head for a while and booped Lydia's nose. Lydia seemed content.";
runScene($log, 600);
$rows = results($pg);
$first = $npcApi->getPluginData(7, 'awww_bridge');
check($rows === [['type' => 'infoaction', 'data' => $expected, 'people' => '|Lydia|Dova|', 'gamets' => '600']],
    'log path adds exactly one narrated history row with the intended audience');
check(($first['scenes'] ?? null) === 1 && ($first['last_reply_real'] ?? null) === 0,
    'log path adds one memory without reply cooldown');

check(chimSetGeneralSetting('awww_bridge_replies', true), 'seed older reply setting');
runScene('(Context location: Whiterun)Dova:' . $log, 700);
$second = $npcApi->getPluginData(7, 'awww_bridge');
check(count(results($pg)) === 2 && ($second['scenes'] ?? null) === 2 && $second['last_reply_real'] === 0,
    'request-shaped input records one scene without a directive or cooldown');
runScene($log, 700);
check(count(results($pg)) === 2 && $npcApi->getPluginData(7, 'awww_bridge') === $second,
    'repeat timestamp leaves history and memory alone');

check(chimSetGeneralSetting('awww_bridge_enabled', false), 'disable bridge for fixture');
runScene($log, 800);
check(count(results($pg)) === 2 && $npcApi->getPluginData(7, 'awww_bridge') === $second,
    'disabled bridge leaves history and memory alone');
check(memoryPrompt($installed, 'Lydia', '800') === '', 'disabled bridge has no prompt line');
check(chimSetGeneralSetting('awww_bridge_enabled', true), 'enable bridge for fixture');
check(memoryPrompt($installed, 'Lydia', '800') === '', 'recent scenes only appear through history');
check(memoryPrompt($installed, 'Mjoll', '800') === '', 'no prompt for an NPC without memory');
$second['last_real'] = time() - 601;
check($npcApi->setPluginData(7, 'awww_bridge', $second), 'age fixture memory');
check(memoryPrompt($installed, 'Lydia', '800') ===
    'Dova has fussed over you playfully (head pats and the like) twice; last time you seemed content',
    'aged memory enters the correct NPC prompt');
check(memoryPrompt($installed, 'Lydia', '800', 'The Narrator') === '', 'a Narrator alias matching Lydia gets no NPC memory');
check(memoryPrompt($installed, 'Lydia', '800', 'Mjoll') === '', 'render name cannot override the canonical NPC');
check(memoryPrompt($installed, 'Lydia', '699') === '', 'future memory stays out of a restored prompt');

runScene($log, 599);
$restored = $npcApi->getPluginData(7, 'awww_bridge');
check(count(results($pg)) === 3 && $restored['scenes'] === 1 && $restored['last_gamets'] === 599,
    'older timestamp resets memory and counts the accepted scene once');

pg_query($pg, "UPDATE public.core_npc_master
    SET plugin_extended_data = jsonb_set(plugin_extended_data, '{awww_bridge}', '4'::jsonb)
    WHERE id = 7");
runScene($log, 810);
check(count(results($pg)) === 4 && $npcApi->getPluginData(7, 'awww_bridge')['scenes'] === 1,
    'bad memory leaves one narrated event and is replaced');

runScene('{"v":1}', 900);
runScene(str_replace('666772', '666773', $log), 901);
runScene($log, 902, true);
$beforeWrongActor = $npcApi->getPluginData(7, 'awww_bridge');
runScene(str_replace('666772', (string)0x050A2C94, $log), 903);
check($npcApi->getPluginData(7, 'awww_bridge') === $beforeWrongActor,
    'same-name actor with a different full ID leaves stored memory untouched');
$final = results($pg);
check(count($final) === 4, 'malformed payload, other reference and thrown exception leave no history rows');
check(array_column($final, 'type') === array_fill(0, 4, 'infoaction'), 'no directive or player-speech row is present');
foreach ($final as $entry) {
    check(!str_contains($entry['data'], '{"v":1'), 'no raw payload is present in event history');
}
foreach ($siblings as $sibling) {
    check($npcApi->getPluginData(7, $sibling) === ['fixture' => true], 'sibling namespace is untouched');
}

pg_query($pg, 'CREATE FUNCTION fixture_gate() RETURNS trigger LANGUAGE plpgsql AS $$
    BEGIN PERFORM pg_advisory_xact_lock(99318); RETURN NEW; END $$');
pg_query($pg, 'CREATE TRIGGER fixture_gate BEFORE INSERT ON eventlog FOR EACH ROW EXECUTE FUNCTION fixture_gate()');
overlappingScenes($pg, $log, 920, 920);
$count = count(results($pg));
check($count === 5 && $npcApi->getPluginData(7, 'awww_bridge')['scenes'] === 2,
    'concurrent duplicate writes one history row and counts one scene');
$sceneCount = $npcApi->getPluginData(7, 'awww_bridge')['scenes'];
overlappingScenes($pg, $log, 921, 922);
check(count(results($pg)) === $count + 2 && $npcApi->getPluginData(7, 'awww_bridge')['scenes'] === $sceneCount + 2,
    'concurrent distinct scenes each keep their history and count');

pg_query($pg, "CREATE FUNCTION fixture_reject_memory() RETURNS trigger LANGUAGE plpgsql AS $$
    BEGIN RAISE EXCEPTION 'fixture memory write failure'; END $$");
pg_query($pg, 'CREATE TRIGGER fixture_reject_memory BEFORE UPDATE OF plugin_extended_data ON core_npc_master
    FOR EACH ROW WHEN (OLD.id = 7) EXECUTE FUNCTION fixture_reject_memory()');
$beforeFault = $npcApi->getPluginData(7, 'awww_bridge');
$beforeFaultHistory = count(results($pg));
runScene($log, 923);
check(count(results($pg)) === $beforeFaultHistory + 1 && $npcApi->getPluginData(7, 'awww_bridge') === $beforeFault,
    'memory write failure still leaves the narrated history row');

pg_query($pg, 'ALTER TABLE core_npc_master RENAME TO fixture_npc_unavailable');
try {
    $lookupDiagnostics = runScene($log, 924);
    check(str_contains($lookupDiagnostics, 'SQL: FetchOne failed'), 'forced lookup failure exercises core SQL diagnostics');
} finally {
    pg_query($pg, 'ALTER TABLE fixture_npc_unavailable RENAME TO core_npc_master');
}
check(count(results($pg)) === $beforeFaultHistory + 1, 'failed lookup leaves history untouched');

if ($failures !== []) {
    finishFixture();
}
$beforeRemoval = $npcApi->getPluginData(7, 'awww_bridge');
$removalOutput = [];
$removalExit = 1;
exec('python3 ' . escapeshellarg(__DIR__ . '/remove_clone_package.py'), $removalOutput, $removalExit);
echo implode(PHP_EOL, $removalOutput) . PHP_EOL;
clearstatcache();
check($removalExit === 0 && !is_dir($installed), 'Plugin Manager removed Awww! extension files');
check($beforeRemoval !== null && $npcApi->getPluginData(7, 'awww_bridge') === $beforeRemoval,
    'removing the plugin files leaves its NPC memory unchanged');

finishFixture();
