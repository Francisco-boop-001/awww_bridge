<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$page = __DIR__ . '/../../server/index.php';
if (!is_file($page)) {
    fwrite(STDERR, "FAIL missing Awww settings page\n");
    exit(1);
}

function pageRequest(string $page, string $method = 'GET', #[SensitiveParameter] array $post = [], array $overrides = []): array
{
    $_SERVER = $overrides + [
        'REQUEST_METHOD' => $method,
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTP_HOST' => 'localhost:8081',
    ];
    $_POST = $post;
    http_response_code(200);
    ob_start();
    try {
        require $page;
        return [http_response_code(), ob_get_contents()];
    } finally {
        ob_end_clean();
    }
}

[$denied] = pageRequest($page, 'GET', [], ['REMOTE_ADDR' => '192.0.2.22']);
check($denied === 403, 'unauthenticated remote GET denied');
[$spoofed] = pageRequest($page, 'GET', [], ['HTTP_HOST' => 'rebound.invalid']);
check($spoofed === 403, 'loopback with a nonlocal Host denied');
[$forwarded] = pageRequest($page, 'GET', [], ['HTTP_X_FORWARDED_FOR' => '127.0.0.1']);
check($forwarded === 403, 'forwarded client is denied on the loopback route');

[$status, $html] = pageRequest($page);
check($status === 200 && str_contains($html, 'name="estrus_enabled"') &&
    str_contains($html, 'name="enabled"') && str_contains($html, 'name="mention_kisses"'), 'GET offers separate Awww and Estrus switches');
check(str_contains($html, 'Delete current Awww! memory') && str_contains($html, 'Restoring a CHIM snapshot can bring it back.'),
    'page explains the scope of deletion and snapshot restores');
check(preg_match('/<input type="hidden" name="csrf" value="([a-f0-9]{64})"/', $html, $token) === 1, 'GET includes a session CSRF token');
[$authenticated] = pageRequest($page, 'GET', [], ['REMOTE_ADDR' => '192.0.2.22', 'REMOTE_USER' => 'authenticated-operator']);
check($authenticated === 200, 'web-server-authenticated remote user may open the page');

[$badToken] = pageRequest($page, 'POST', ['action' => 'save']);
check($badToken === 403 && chimGetGeneralSettingBool('awww_bridge_enabled', true), 'POST without token leaves settings unchanged');
[$saved] = pageRequest($page, 'POST', ['action' => 'save', 'csrf' => $token[1], 'mention_kisses' => 'on']);
check($saved === 200 && !chimGetGeneralSettingBool('awww_bridge_enabled', true), 'missing checkbox saves disabled');
check(chimGetGeneralSettingBool('awww_bridge_mention_kisses', false), 'checked wording is on');
[$invalid] = pageRequest($page, 'POST', ['action' => 'save', 'csrf' => $token[1], 'enabled' => 'unexpected']);
check($invalid === 400 && !chimGetGeneralSettingBool('awww_bridge_enabled', true) &&
    chimGetGeneralSettingBool('awww_bridge_mention_kisses', false), 'invalid form leaves both settings unchanged');

pg_query($pg, "ALTER TABLE public.general_settings ADD CHECK (id <> 'awww_bridge_mention_kisses' OR value = 'true')");
[$failedSave] = pageRequest($page, 'POST', ['action' => 'save', 'csrf' => $token[1], 'enabled' => 'on']);
check($failedSave === 503 && !chimGetGeneralSettingBool('awww_bridge_enabled', true) &&
    chimGetGeneralSettingBool('awww_bridge_mention_kisses', false), 'second setting failure rolls back the first write');

pg_query($pg, "INSERT INTO public.core_npc_master (id, npc_name)
    VALUES (7, 'Private Fixture Lydia'), (8, 'Private Fixture Mjoll')");
$npc = new NpcMaster();
$npc->setPluginData(7, 'awww_bridge', ['scenes' => 2]);
$npc->setPluginData(8, 'awww_bridge', ['scenes' => 4]);
$npc->setPluginData(7, 'awww_fixture_other', ['keep' => 5]);
[$deleted, $result] = pageRequest($page, 'POST', ['action' => 'delete_memory', 'csrf' => $token[1]]);
check(str_contains($result, 'Current Awww! memory cleared.'), 'deletion confirmation states its scope');
check($deleted === 200 && $npc->getPluginData(7, 'awww_bridge') === null &&
    $npc->getPluginData(8, 'awww_bridge') === null, 'memory deletion clears both NPCs');
check($npc->getPluginData(7, 'awww_fixture_other') === ['keep' => 5], 'memory deletion preserves other namespaces');
check(!str_contains($result, 'Private Fixture'), 'settings response never lists NPC names');

check(str_contains($html, 'name="reaction_chance" value="60"') &&
    str_contains($html, 'name="reaction_cooldown_seconds" value="25"'), 'reaction defaults are visible');
$estrusForm = ['action' => 'save_estrus', 'csrf' => $token[1], 'estrus_enabled' => 'on',
    'active_seconds' => '90', 'aftermath_seconds' => '600',
    'reaction_chance' => '0', 'reaction_cooldown_seconds' => '45'];
[$estrusSaved, $savedHtml] = pageRequest($page, 'POST', $estrusForm);
check(str_contains($savedHtml, 'name="reaction_chance" value="0"') &&
    str_contains($savedHtml, 'name="reaction_cooldown_seconds" value="45"') &&
    str_contains($savedHtml, 'name="active_seconds" value="90"') &&
    str_contains($savedHtml, 'name="aftermath_seconds" value="600"'), 'save response shows the four newly committed values');
check($estrusSaved === 200 && chimGetGeneralSettingBool('awww_bridge_estrus_enabled', false) &&
    !chimGetGeneralSettingBool('awww_bridge_enabled', true), 'Estrus enable leaves the existing Awww toggle unchanged');
check(chimGetGeneralSettingInt('awww_bridge_estrus_active_seconds') === 90 &&
    chimGetGeneralSettingInt('awww_bridge_estrus_aftermath_seconds') === 600, 'save independent window lengths');
check(chimGetGeneralSettingInt('awww_bridge_estrus_reaction_chance', -1) === 0 &&
    chimGetGeneralSettingInt('awww_bridge_estrus_reaction_cooldown_seconds') === 45, 'zero chance disables only reactions');
foreach ([['reaction_chance', '101'], ['reaction_chance', '-1'], ['reaction_chance', '10.5'],
    ['reaction_chance', []], ['reaction_cooldown_seconds', '0'], ['reaction_cooldown_seconds', '86401']] as [$key, $bad]) {
    [$code] = pageRequest($page, 'POST', array_replace($estrusForm, [$key => $bad, 'active_seconds' => '123']));
    check($code === 400 && chimGetGeneralSettingInt('awww_bridge_estrus_active_seconds') === 90, 'invalid reaction settings reject the whole form');
}
foreach (['0', 'abc', '86401'] as $invalidSeconds) {
    [$invalidEstrus] = pageRequest($page, 'POST', array_replace($estrusForm, ['active_seconds' => $invalidSeconds]));
    check($invalidEstrus === 400 && chimGetGeneralSettingInt('awww_bridge_estrus_active_seconds') === 90,
        'invalid duration leaves stored window untouched');
}
$npc->setPluginData(7, 'awww_bridge', ['scenes' => 3]);
$npc->setPluginData(7, 'awww_estrus', ['completed' => true]);
[$deletedEstrus] = pageRequest($page, 'POST', ['action' => 'delete_estrus_memory', 'csrf' => $token[1]]);
check($deletedEstrus === 200 && $npc->getPluginData(7, 'awww_estrus') === null &&
    $npc->getPluginData(7, 'awww_bridge') === ['scenes' => 3], 'Estrus clear preserves Awww memory');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
finishFixture();
