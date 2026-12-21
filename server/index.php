<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/estrus.php';

(static function (): void {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");

    $user = $_SERVER['REMOTE_USER'] ?? null;
    $host = $_SERVER['HTTP_HOST'] ?? null;
    $local = in_array($_SERVER['REMOTE_ADDR'] ?? null, ['127.0.0.1', '::1'], true) &&
        is_string($host) &&
        preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::([1-9][0-9]{0,4}))?\z/i', $host, $hostMatch) === 1 &&
        (!isset($hostMatch[1]) || (int) $hostMatch[1] <= 65535) &&
        !array_key_exists('HTTP_FORWARDED', $_SERVER) &&
        !array_key_exists('HTTP_X_FORWARDED_FOR', $_SERVER) &&
        !array_key_exists('HTTP_X_REAL_IP', $_SERVER);
    if (!$local && (!is_string($user) || trim($user) === '')) {
        http_response_code(403);
        echo 'Open the settings page through localhost or an authenticated CHIM connection.';
        return;
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        http_response_code(405);
        return;
    }

    try {
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException('session_unavailable');
        }
        $csrf = $_SESSION['awww_bridge_csrf'] ?? null;
        if (!is_string($csrf) || preg_match('/\A[a-f0-9]{64}\z/', $csrf) !== 1) {
            $csrf = bin2hex(random_bytes(32));
            $_SESSION['awww_bridge_csrf'] = $csrf;
        }

        if ($method === 'POST' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf']))) {
            http_response_code(403);
            echo 'The form token was invalid. Reload the page and try again.';
            return;
        }

        $core = dirname(__DIR__, 2);
        if (!isset($GLOBALS['db']) || !function_exists('chimGetGeneralSettingBool')) {
            require_once $core . '/lib/runtime_bootstrap.php';
            chimRuntimeBootstrapIfNeeded($core, [
                'run_db_updates' => false,
                'load_general_settings' => false,
                'load_stt_connector' => false,
                'load_itt_connector' => false,
            ]);
        }
        if (!class_exists(NpcMaster::class, false)) {
            require_once $core . '/lib/core/npc_master.class.php';
        }

        $keys = ['enabled' => 'Record Awww! scenes', 'mention_kisses' => 'Mention kisses and chin holds'];
        $estrusKeys = ['estrus_enabled' => 'Record Estrus encounters'];
        $numbers = [
            'active_seconds' => ['Active context (seconds)', 1, AWWW_ESTRUS_MAX_SECONDS, awwwEstrusDuration('active', AWWW_ESTRUS_ACTIVE_SECONDS)],
            'aftermath_seconds' => ['Aftermath context (seconds)', 1, AWWW_ESTRUS_MAX_SECONDS, awwwEstrusDuration('aftermath', AWWW_ESTRUS_AFTERMATH_SECONDS)],
            'reaction_chance' => ['Spontaneous reaction chance (%)', 0, 100, awwwEstrusReactionChance()],
            'reaction_cooldown_seconds' => ['Time between spontaneous reactions (seconds)', 1, AWWW_ESTRUS_MAX_SECONDS,
                awwwEstrusDuration('reaction_cooldown', AWWW_ESTRUS_REACTION_COOLDOWN)],
        ];
        $message = '';
        $actorQuery = $method === 'POST' ? ($_POST['npc'] ?? '') : ($_GET['npc'] ?? '');
        $actorQuery = awwwEstrusName($actorQuery) ? $actorQuery : '';
        if ($actorQuery !== '') {
            require_once $core . '/lib/playthrough_runtime.php';
            ptr_runtime_enter();
        }
        if ($method === 'POST') {
            $action = $_POST['action'] ?? null;
            switch ($action) {
                case 'pair_actor':
                    $claim = $_POST['claim'] ?? null;
                    if ($actorQuery === '' || !is_string($claim) || preg_match('/\A[0-9a-f]{32}\z/', $claim) !== 1) {
                        http_response_code(400);
                        echo 'The actor pairing confirmation is invalid.';
                        return;
                    }
                    $message = match (awwwActorApproveProfile($GLOBALS['db'], $actorQuery, $claim, time())) {
                        'paired' => 'Actor paired with this CHIM profile.',
                        'active' => 'Wait for the current Estrus encounter to finish, then try confirming again.',
                        default => 'Pairing could not be confirmed. Prepare the exact actor again in Skyrim.',
                    };
                    break;
                case 'save':
                case 'save_estrus':
                    $switches = $action === 'save' ? $keys : $estrusKeys;
                    $values = [];
                    foreach ($switches as $key => $label) {
                        if (array_key_exists($key, $_POST) && $_POST[$key] !== 'on') {
                            http_response_code(400);
                            echo 'The form contained an invalid setting.';
                            return;
                        }
                        $values[$key] = [isset($_POST[$key]), $label];
                    }
                    if ($action === 'save_estrus') {
                        foreach ($numbers as $key => [$label, $min, $max]) {
                            $number = awwwEstrusTimestamp($_POST[$key] ?? null, $min);
                            if ($number === null || $number > $max) {
                                http_response_code(400);
                                echo "Enter a whole number between $min and $max for $label.";
                                return;
                            }
                            $values['estrus_' . $key] = [$number, $label];
                            $numbers[$key][3] = $number;
                        }
                    }
                    $db = $GLOBALS['db'];
                    $rows = [];
                    foreach ($values as $key => [$setting, $label]) {
                        $id = $db->escapeLiteral("awww_bridge_$key");
                        $value = $db->escapeLiteral(chimSettingsStringifyValue($setting));
                        $description = $db->escapeLiteral($label);
                        $rows[] = "($id, $value, $description, CURRENT_TIMESTAMP)";
                    }
                    // One statement keeps both settings atomic even if core reconnects.
                    if ($db->execQuery('INSERT INTO public.general_settings (id, value, description, updated_at) VALUES ' .
                        implode(', ', $rows) . ' ON CONFLICT (id) DO UPDATE SET value = EXCLUDED.value, ' .
                        'description = EXCLUDED.description, updated_at = EXCLUDED.updated_at') === false) {
                        throw new RuntimeException('settings_write_failed');
                    }
                    $message = 'Settings saved.';
                    break;
                case 'delete_memory':
                    $npcs = new NpcMaster();
                    foreach ($npcs->getAll("jsonb_exists(plugin_extended_data, 'awww_bridge')") as $npc) {
                        if (!$npcs->deletePluginData((int) $npc['id'], 'awww_bridge')) {
                            throw new RuntimeException('memory_delete_failed');
                        }
                    }
                    if ($GLOBALS['db']->execQuery("UPDATE public.core_npc_master
                        SET plugin_extended_data = plugin_extended_data - 'awww_ff_touch'
                        WHERE jsonb_exists(plugin_extended_data, 'awww_ff_touch')") === false) {
                        throw new RuntimeException('ff_memory_delete_failed');
                    }
                    $message = 'Current Awww! memory cleared.';
                    break;
                case 'delete_estrus_memory':
                    if ($GLOBALS['db']->execQuery("UPDATE public.core_npc_master
                        SET plugin_extended_data = plugin_extended_data - 'awww_estrus'
                        WHERE jsonb_exists(plugin_extended_data, 'awww_estrus')") === false) {
                        throw new RuntimeException('estrus_memory_delete_failed');
                    }
                    $message = 'Current Estrus memory cleared.';
                    break;
                default:
                    http_response_code(400);
                    echo 'Unknown form action.';
                    return;
            }
        }

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $checkboxes = static function (array $keys, bool $default) use ($escape): string {
            $html = '';
            foreach ($keys as $key => $label) {
                $checked = chimGetGeneralSettingBool("awww_bridge_$key", $default) ? ' checked' : '';
                $html .= '<p><label><input type="checkbox" name="' . $escape($key) . '" value="on"' .
                    $checked . '> ' . $escape($label) . '</label></p>';
            }
            return $html;
        };
        $numberFields = '';
        foreach ($numbers as $key => [$label, $min, $max, $current]) {
            $numberFields .= '<p><label>' . $escape($label) . ' <input type="number" min="' . $min . '" max="' .
                $max . '" name="' . $escape($key) . '" value="' . $current . '" required></label></p>';
        }
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Awww! settings</title><main>',
            '<h1>Awww! history and memory</h1>';
        if ($message !== '') {
            echo '<p role="status">', $escape($message), '</p>';
        }
        $form = '<form method="post"><input type="hidden" name="csrf" value="' . $escape($csrf) . '">';
        $actorPanel = '<h2>Pair a spawned actor</h2><p>In Skyrim, select the managed actor and run ' .
            '<code>cqf AwwwActorIdentityQuest Prepare FFxxxxxx</code> with their full reference. ' .
            'Then look up the exact CHIM profile name here.</p>' .
            '<form method="get"><label>CHIM profile <input name="npc" maxlength="80" value="' . $escape($actorQuery) .
            '" required></label> <button>Look up</button></form>';
        if ($actorQuery !== '') {
            $actorPanel .= awwwActorPanel($GLOBALS['db'], $actorQuery, $csrf, $escape);
        }
        echo '<p>Restoring a CHIM snapshot can bring it back.</p>',
            $form, $checkboxes($keys, true), '<button name="action" value="save">Save Awww! settings</button> ',
            '<button name="action" value="delete_memory">Delete current Awww! memory</button></form>',
            $form, $checkboxes($estrusKeys, false), $numberFields,
            '<p>Each eligible stage gets one chance to speak. Sustained stages 4 and 6 can speak again in quiet gaps after 30 seconds. ' .
            'Set the chance to 0 to silence these reactions. Recording and orgasm cries keep their own settings.</p>',
            '<button name="action" value="save_estrus">Save Estrus settings</button> ',
            '<button name="action" value="delete_estrus_memory" formnovalidate>Delete current Estrus memory</button></form>',
            $actorPanel, '</main></html>';
    } catch (Throwable) {
        http_response_code(503);
        echo 'The settings request could not be completed.';
    }
})();
