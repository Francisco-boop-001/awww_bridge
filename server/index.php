<?php
declare(strict_types=1);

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
        $message = '';
        if ($method === 'POST') {
            switch ($_POST['action'] ?? null) {
                case 'save':
                    foreach ($keys as $key => $label) {
                        if (array_key_exists($key, $_POST) && $_POST[$key] !== 'on') {
                            http_response_code(400);
                            echo 'The form contained an invalid setting.';
                            return;
                        }
                    }
                    $db = $GLOBALS['db'];
                    $rows = [];
                    foreach ($keys as $key => $label) {
                        $id = $db->escapeLiteral("awww_bridge_$key");
                        $value = $db->escapeLiteral(chimSettingsStringifyValue(isset($_POST[$key])));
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
                    $message = 'Current Awww! memory cleared.';
                    break;
                default:
                    http_response_code(400);
                    echo 'Unknown form action.';
                    return;
            }
        }

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fields = '';
        foreach ($keys as $key => $label) {
            $checked = chimGetGeneralSettingBool("awww_bridge_$key", true) ? ' checked' : '';
            $fields .= '<p><label><input type="checkbox" name="' . $escape($key) . '" value="on"' . $checked . '> ' . $escape($label) . '</label></p>';
        }
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Awww! settings</title><main>',
            '<h1>Awww! history and memory</h1>';
        if ($message !== '') {
            echo '<p role="status">', $escape($message), '</p>';
        }
        echo '<form method="post"><input type="hidden" name="csrf" value="', $escape($csrf), '">',
            $fields, '<button name="action" value="save">Save settings</button> ',
            '<p>Restoring a CHIM snapshot can bring it back.</p>',
            '<button name="action" value="delete_memory">Delete current Awww! memory</button></form></main></html>';
    } catch (Throwable) {
        http_response_code(503);
        echo 'The settings request could not be completed.';
    }
})();
