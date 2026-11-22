<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$hostFile = __DIR__ . '/../../server/lib/core_host.php';
if (!is_file($hostFile)) {
    fwrite(STDERR, "FAIL missing AwwwCoreHost implementation\n");
    exit(1);
}
require_once $hostFile;

pg_query($pg, "INSERT INTO public.core_npc_master (id, npc_name, refid, md5)
    VALUES (7, 'Lydia', '000A2C94', md5('Lydia')), (8, 'Mjoll', '0001A692', md5('Mjoll'))");
$host = new AwwwCoreHost(['awww_scene', '90123', '600']);
$npc = ['id' => 7, 'name' => 'Lydia', 'refid' => '000A2C94'];
check($host->resolveNpc('Lydia') === $npc, 'core lookup returns ID, stored name and reference ID');
$caseLookup = $host->resolveNpc('LYDIA');
check($caseLookup === null || $caseLookup === $npc, 'different case either resolves safely or rejects');
check($host->resolveNpc('Unknown Name') === null, 'unknown NPC rejected');
check($host->playerName() === 'Dova', 'authoritative player name');

$line = "Dova gently patted Lydia's head for a while.";
check($host->writeHistory($line, 'Lydia', 'Dova'), 'core reports a written history row');
$rows = pg_fetch_all(pg_query_params($pg, 'SELECT type, data, people, gamets FROM public.eventlog WHERE data = $1', [$line]));
check(count($rows) === 1 && $rows[0]['type'] === 'infoaction' && $rows[0]['gamets'] === '600', 'one narrated event with the incoming game time');
$people = explode('|', trim($rows[0]['people'] ?? '', '|'));
check(in_array('Lydia', $people, true) && in_array('Dova', $people, true), 'only the intended history audience is used');
check(($rows[0]['people'] ?? null) === '|Lydia|Dova|', 'history uses core-delimited audience tokens');

check($host->readMemory(7) === null, 'missing plugin memory is null');
$npcApi = new NpcMaster();
check($npcApi->setPluginData(7, 'awww_fixture_other', ['keep' => 5]), 'seed another namespace');
$memory = [
    'v' => 1, 'scenes' => 1, 'last_end' => 'left', 'last_mood' => 'content',
    'last_gamets' => 600, 'last_real' => time() - 601, 'last_reply_real' => 0,
];
check($host->writeMemory(7, $memory), 'core reports a written memory object');
check($host->readMemory(7) == $memory, 'memory round-trips through real NPC plugin data');
check($npcApi->getPluginData(7, 'awww_fixture_other') === ['keep' => 5], 'other namespace remains intact');
pg_query($pg, "UPDATE public.core_npc_master
    SET plugin_extended_data = jsonb_set(plugin_extended_data, '{awww_bridge}', '4'::jsonb)
    WHERE id = 8");
check(awwwMemoryClassify($host->readMemory(8), 600)['state'] === 'malformed', 'non-object core value is malformed');
check($host->writeMemory(8, $memory) && $host->readMemory(8) == $memory, 'malformed value can be replaced');

check($host->enabled() && $host->mentionKisses() && !$host->repliesOn(), 'history and wording default on, replies disabled');
check(chimSetGeneralSetting('awww_bridge_replies', true) && !$host->repliesOn(), 'a stale reply setting cannot enable replies');
check(chimSetGeneralSetting('awww_bridge_mention_kisses', false) && !$host->mentionKisses(), 'wording switch uses core settings');
check(chimSetGeneralSetting('awww_bridge_enabled', false) && !$host->enabled(), 'enabled switch uses core settings');
check($host->promptContext('Lydia') === null, 'disabled context contributes nothing');
check(chimSetGeneralSetting('awww_bridge_enabled', true), 're-enable for prompt checks');
check(($host->promptContext('Lydia')['recentEnough'] ?? false) === true, 'old enough memory is available');
$future = new AwwwCoreHost(['inputtext', '90124', '599']);
check($future->promptContext('Lydia') === null, 'memory from a future save is hidden');
$stale = new AwwwCoreHost(['inputtext', '90124', '70000601']);
check(($stale->promptContext('Lydia')['recentEnough'] ?? false) === false, 'memory older than seven game days is hidden');
finishFixture();
