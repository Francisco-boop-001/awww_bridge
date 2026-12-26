"""Probe the pinned CHIM comm.php with a synthetic Estrus marker and a fresh database."""

import argparse
import base64
from concurrent.futures import ThreadPoolExecutor
from http.cookiejar import CookieJar
from hashlib import md5
import json
import os
import re
from pathlib import Path
import shutil
import signal
import subprocess
import tempfile
import time
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, Request, build_opener, urlopen

REV = "3b40f9abfb135e22b4abb578e98ac0270b778760"
EVENT = "ext_passive_awww_estrus"
TOKEN, OLD_TOKEN, CHARACTER = (digit * 32 for digit in "abc")
CLOSE = b"X-CUSTOM-CLOSE"
PG = Path("/usr/lib/postgresql/15/bin")
DOCUMENT_ROOT = Path("/var/www/html")

HANDLER = r"""<?php
if (($gameRequest[0] ?? '') !== 'ext_passive_awww_estrus' || getenv('AWWW_PROBE') !== '1') return;
if (file_exists(getenv('AWWW_TRACE') . '/disabled')) return;
function fixtureTrace(string $entry): void {
    file_put_contents(getenv('AWWW_TRACE') . '/entries', $entry . PHP_EOL, FILE_APPEND | LOCK_EX);
}
fixtureTrace('intake');
$db = $GLOBALS['db'];
$mode = $db->fetchOne("SELECT value FROM chim_meta.settings WHERE key='PLAYTHROUGH_AUTO_SWITCH'");
$row = $db->fetchOne("SELECT value FROM chim_meta.settings WHERE key='PLAYTHROUGH_SESSION'");
$session = json_decode($row['value'] ?? '{}', true);
$player = $db->fetchOne("SELECT value FROM public.core_player WHERE id='playthrough_id'");
if (($mode['value'] ?? '') !== 'true' || ($session['status'] ?? '') !== 'ready'
    || (int) ($session['profile_id'] ?? 0) < 1 || ($session['character_id'] ?? '') !== ($player['value'] ?? null)
    || !is_resource($GLOBALS['ptr_runtime_lease'] ?? null)
    || !hash_equals($session['token'] ?? '', $_SERVER['HTTP_X_CHIM_PLAYTHROUGH'] ?? '')
    || !ctype_digit($gameRequest[2] ?? '') || (int) $gameRequest[2] < 5) terminate();
if (($gameRequest[3] ?? '') === 'hold') {
    fixtureTrace('holding');
    $deadline = microtime(true) + 8;
    do {
        clearstatcache();
        if (file_exists(getenv('AWWW_TRACE') . '/release')) break;
        usleep(20000);
    } while (microtime(true) < $deadline);
}
fixtureTrace('receipt');
terminate();
"""

SWITCH = r"""<?php
require $argv[1] . '/lib/playthrough_runtime.php';
try {
    $state = ptr_runtime_begin_switch(0.2);
    ptr_runtime_release_switch($state);
    echo "acquired\n";
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), 'Background work is still busy')) throw $error;
    echo "busy\n";
}
"""


def run(*args, timeout=90, **options):
    return subprocess.run(args, check=True, timeout=timeout, **options)


class Probe:
    def __init__(self, root, source):
        self.root = root
        self.site = root / "HerikaServer"
        self.trace = root / "trace"
        self.log = root / "php.log"
        self.database = root / "pg"
        self.server = None
        self.bound = False
        self.stamp = 1000000000000
        shutil.copytree(source, self.site, ignore=shutil.ignore_patterns(".git"))
        self.handler = self.site / "ext/awww_bridge/preprocessing.php"
        self.handler.parent.mkdir()
        self.trace.mkdir()
        self.trace.joinpath("entries").touch()
        self.trace.joinpath("switch.php").write_text(SWITCH)

    def sql(self, text=None, *, database="dwemer", **options):
        return run("psql", "-h", "127.0.0.1", "-U", "dwemer", "-XqAt", "-v", "ON_ERROR_STOP=1",
                   "-d", database, input=text, text=True, capture_output=True, **options).stdout.strip()

    def instrument(self, file, anchor, addition):
        path = self.site / file
        source = path.read_text()
        if source.count(anchor) != 1:
            raise RuntimeError(f"Unexpected pinned code at {file}")
        path.write_text(source.replace(anchor, anchor + "\n    " + addition, 1))

    def start(self):
        self.database.mkdir()
        shutil.chown(self.database, "postgres", "postgres")
        self.root.chmod(0o755)
        run("runuser", "-u", "postgres", "--", PG / "initdb", "-A", "trust",
            "--no-locale", "-E", "UTF8", "-U", "dwemer", "-D", self.database, stdout=subprocess.DEVNULL)
        self.pg_ctl("-l", self.database / "server.log", "-o",
                    f"-h 127.0.0.1 -k {self.database} -p 5432 -F -c synchronous_commit=off", "-w", "start")
        run("createdb", "-h", "127.0.0.1", "-U", "dwemer", "dwemer")
        with (self.site / "data/database_default.sql").open() as schema:
            self.sql(stdin=schema, timeout=180)
        self.sql("""
            CREATE SCHEMA IF NOT EXISTS chim_meta;
            CREATE TABLE IF NOT EXISTS chim_meta.settings (key text PRIMARY KEY, value text);
            CREATE TABLE IF NOT EXISTS public.core_player (id text PRIMARY KEY, value text);
        """)
        self.set_session(True, TOKEN)
        self.handler.write_text(HANDLER)
        self.instrument("lib/semaphore_manager.class.php",
                        "function SemaphoreWait(string $semaphore_id, int $timeout = 300, int $tick_time = 1003, $callback = null): bool {",
                        r"""if ($semaphore_id === 'MAIN') file_put_contents(getenv('AWWW_TRACE').'/entries', "main\n", FILE_APPEND | LOCK_EX);""")
        self.instrument("lib/core/llm_connector.class.php", "public function getConnector($currentConnectorData)\n    {",
                        r"""file_put_contents(getenv('AWWW_TRACE').'/entries', "connector\n", FILE_APPEND | LOCK_EX);
        return new class { public function __call($name, $args) { return false; } };""")
        # Keep the stock TTS preparation, subtitle, history and actual ScriptQueue
        # emission. Replace only the external synthesis call in the private copy.
        helper = self.site / "lib/chat_helper_functions.php"
        native = helper.read_text()
        call = "$ttsOutput = callNpcTtsWithFallback($responseForSpeech, $mood, $responseForSubtitles);"
        assert native.count(call) == 1
        helper.write_text(native.replace(call, r"""
                if (empty($GLOBALS['AVOID_TTS_CACHE'])) throw new RuntimeException('Text-only cache may reuse a different NPC voice');
                $ttsOutput = 'offline.wav';
                $trace = getenv('AWWW_TRACE');
                $fixture = $GLOBALS['AWWW_TEST_VOICE'] ?? null;
                if (!is_array($fixture)) throw new RuntimeException('Unexpected voice path');
                $rows = [['source' => rtrim($responseForTTS, '!'), 'spoken' => 'An unwanted phrase']];
                $spoken = chimApplyTtsPronunciationDictionary($responseForSpeech, $rows);
                $fixture['audio'] = [[$responseForSubtitles, $spoken, $responseForContext]];
                $fixture['speech'] = $responseForSubtitles;
                $fixture['listener'] = $GLOBALS['SCRIPTLINE_LISTENER'];
                $fixture['vocal_only'] = awwwEstrusVocalization($responseForSubtitles);
                $stem = $fixture['event'] === 'ext_awww_estrus_cry' ? 'cry-' : 'hold-';
                $path = $trace . '/' . $stem . md5($GLOBALS['HERIKA_NAME']) . '-' . $GLOBALS['gameRequest'][1];
                file_put_contents($path, json_encode($fixture, JSON_THROW_ON_ERROR));
                $stall = $stem === 'cry-' && $GLOBALS['awww_estrus_cry_event']['count'] === 1;
                $deadline = microtime(true) + 30;
                while ((is_file($trace . '/pause-' . $stem . 'voice') || ($stall && is_file($trace . '/stall'))) &&
                    microtime(true) < $deadline) {
                    clearstatcache();
                    usleep(20000);
                }
                if ($stem === 'cry-') file_put_contents($trace . '/voice-order',
                    $GLOBALS['awww_estrus_cry_event']['count'] . PHP_EOL, FILE_APPEND | LOCK_EX);
                """, 1))
        # Install the prompt capture before any worker loads the pinned dispatcher.
        main = self.site / "main.php"
        code = main.read_text()
        flag = "($_GET['awww_fixture_prompt'] ?? '') === '1'"
        before = 'requireFilesRecursively(__DIR__.DIRECTORY_SEPARATOR."ext".DIRECTORY_SEPARATOR,"preprocessing.php");'
        assert code.count(before) == 1
        code = code.replace(before, f"if ({flag}) $GLOBALS['AUTOFILL_CUSTOM_PROFILES'] = true;\n" + before)
        autofill = "if (!empty($GLOBALS['AUTOFILL_CUSTOM_PROFILES'])) {"
        assert code.count(autofill) == 2
        guard = r"""if (""" + flag + r""") {
            $awwwSpeech = in_array($gameRequest[0], ['ext_awww_estrus_cry','ext_awww_estrus_reaction'], true);
            if ($awwwSpeech === !empty($GLOBALS['AUTOFILL_CUSTOM_PROFILES'])) {
                throw new RuntimeException('Autofill must be suppressed only on Awww! speech');
            }
        }
        """
        code = code.replace(autofill, guard + f"if (!({flag}) && !empty($GLOBALS['AUTOFILL_CUSTOM_PROFILES'])) {{")
        anchor = "$latestDiaryContext = function_exists('chimBuildLatestDiaryContextBlock')"
        assert code.count(anchor) == 1
        capture = r"""if (""" + flag + r""" && ($_GET['awww_fixture_cry'] ?? '') !== '1') {
    echo 'AWWW_PROMPT=' . json_encode($characterBottomInjections, JSON_THROW_ON_ERROR) . "\n";
    return;
}
"""
        context = 'requireFilesRecursively(__DIR__.DIRECTORY_SEPARATOR."ext".DIRECTORY_SEPARATOR,"context.php");'
        assert code.count(context) == 1
        prepare = r"""if (($_GET['awww_fixture_cry'] ?? '') === '1') {
            $GLOBALS['SCRIPTLINE_LISTENER'] = 'Hawke';
            Translation::$response = true;
            Translation::$sentences = ['A translated monologue.', 'More translated prose.'];
            $GLOBALS['AWWW_TEST_VOICE'] = [
                'event'=>$gameRequest[0], 'actor'=>$GLOBALS['HERIKA_NAME'], 'data'=>$gameRequest[3],
                'cue'=>$request, 'sharmat_fallback'=>isset($GLOBALS['AWWW_FIXTURE_SHARMAT_FALLBACK']),
                'history_clean'=>!str_contains(json_encode([$head, $contextDataFull]), 'PreviousRefrainMarker'),
            ];
        }
        """
        code = code.replace(context, prepare + context, 1)
        main.write_text(code.replace(anchor, capture + anchor, 1))
        self.instrument("main.php", '$contextDataFull = array_merge($contextDataWorld, $contextDataHistoric);',
                        r"""if (($gameRequest[0] ?? '') === 'ext_awww_estrus_cry') {
            $contextDataFull[] = ['role'=>'assistant', 'content'=>'PreviousRefrainMarker'];
            $compactHistoryBlock = 'PreviousRefrainMarker';
            $GLOBALS['PROMPT_NEARBY_SECTIONS'] = 'NearbyBloatMarker';
            $GLOBALS['OGHMA_HINT'] = 'OghmaBloatMarker';
            $rumorsText = 'RumorsBloatMarker';
            $bookReadingTaskText = 'BookBloatMarker';
        }""")
        self.instrument("main.php", 'requireFilesRecursively(__DIR__.DIRECTORY_SEPARATOR."ext".DIRECTORY_SEPARATOR,"context.php");',
                        r"""if (($_GET['awww_fixture_cry'] ?? '') === '1') {
        $GLOBALS['SCRIPTLINE_LISTENER'] = 'Hawke';
        $trace = getenv('AWWW_TRACE');
        if ($gameRequest[0] === 'ext_awww_estrus_reaction') {
            file_put_contents($trace . '/stage-cue', json_encode([$request, $gameRequest[3], $GLOBALS['HERIKA_NAME'],
                $GLOBALS['FORCE_MAX_TOKENS'] ?? null]));
            file_put_contents($trace . '/entries', "model_stage\n", FILE_APPEND | LOCK_EX);
            $offer = $GLOBALS['awww_estrus_offer'];
            $text = $offer['hold'] ? 'I can still think!' :
                'No! The whole floor is shaking and the gears are still turning!';
            if ($offer['hold'] && ($offer['count'] ?? 0) > 0) {
                $holdLines = [
                    'My jaw aches from biting it back.',
                    'These straps tighten every time I pull.',
                    'Steady breath, just stay upright now.',
                    'Arms are shaking, barely holding on.',
                    'Steel nerve is wearing thin here.',
                    'Cold sweat running down my ribs.',
                ];
                $idxFile = $trace . '/hold-idx';
                $idx = is_file($idxFile) ? (int) file_get_contents($idxFile) : 0;
                file_put_contents($idxFile, (string) ($idx + 1), LOCK_EX);
                $text = $holdLines[$idx % count($holdLines)];
            }
            if ($offer['stage'] === 's6') $text = 'Still standing!';
            if ($offer['deferred']) $text = 'A moment to breathe!';
            if ($offer['stage'] === 's62') $text = 'My resolve holds!';
            if ($offer['hold']) {
                if (empty($GLOBALS['AVOID_TTS_CACHE'])) throw new RuntimeException('AVOID_TTS_CACHE must be set for hold');
                Translation::$response = false;
                $GLOBALS['LAST_LLM_RESPONSE']['mood'] = 'fear';
                $GLOBALS['TRANSFORMER_FUNCTION'] = $TRANSFORMER_FUNCTION;
                $GLOBALS['INLINE_NARRATION_MODE'] = 'disabled';
                $GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = true;
                returnLines([$text]);
                return;
            }
            $line = $TRANSFORMER_FUNCTION($text);
            if (is_file($trace . '/repeat-stage')) {
                if ($line !== '') throw new RuntimeException('Repeated motif reached TTS');
                echo "X-CUSTOM-CLOSE\n";
                return;
            }
            if ($line !== $text || $GLOBALS['SCRIPTLINE_LISTENER'] !== '' ||
                $TRANSFORMER_FUNCTION('A second sentence.') !== '') throw new RuntimeException('Bad reaction');
            // Simulate a slow voice provider between prompt processing and the final CHIM stream.
            $deadline = microtime(true) + 10;
            while (is_file($trace . '/hold-stage') && microtime(true) < $deadline) {
                clearstatcache();
                usleep(20000);
            }
            echo $GLOBALS['HERIKA_NAME'] . "|ScriptQueue|$line/fear/Hawke///1/Lydia/abc\r\n";
            echo $GLOBALS['HERIKA_NAME'] . "|ScriptQueue|Extra line/fear/Hawke///1/Lydia/def\r\n";
            return;
        }
        if ($gameRequest[0] === 'ext_awww_estrus_cry') {
            if (isset($GLOBALS['FORCE_MAX_TOKENS'])) throw new RuntimeException('FORCE_MAX_TOKENS must stay unset for cries');
            if (empty($GLOBALS['AVOID_TTS_CACHE'])) throw new RuntimeException('AVOID_TTS_CACHE must be set for cries');
            if (!empty($contextDataFull) || ($compactHistoryBlock ?? '') !== '' ||
                ($GLOBALS['PROMPT_NEARBY_SECTIONS'] ?? '') !== '' || ($GLOBALS['OGHMA_HINT'] ?? '') !== '' ||
                ($rumorsText ?? '') !== '' || ($bookReadingTaskText ?? '') !== '') {
                throw new RuntimeException('Non-essential cry prompt bloat was not cleared');
            }
            if (!$GLOBALS['AWWW_TEST_VOICE']['history_clean']) {
                throw new RuntimeException('Old dialogue leaked into cry prompt');
            }
            file_put_contents($trace . '/entries', "model_cry\n", FILE_APPEND | LOCK_EX);
            $organic = [
                'Ah! Too much!', 'Ngh—can’t stop!', 'Gods, it hit hard!', 'Aah—nghh!',
                'Hnn! Make it quit!', 'No, breaking apart!', 'Ooh—legs went numb!', 'Hah—chest is burning!',
                'Dammit, deeper still!', 'Ugh—no breath left!', 'Ahh—still shaking!', 'Ngh! My mind blanked!',
                'Hah! Straight through!', 'Oh—heat won’t fade!', 'Hnn—barely standing!', 'Aah! Nerve on fire!',
                'Ugh—spine locked up!', 'Gods! Pulse is roaring!', 'Oh—knees gave out!', 'Hah—lost control!',
            ];
            $count = (int) ($GLOBALS['awww_estrus_cry_event']['count'] ?? 1);
            $line = $organic[($count - 1) % count($organic)];
            $GLOBALS['LAST_LLM_RESPONSE']['mood'] = 'fear';
            $GLOBALS['TRANSFORMER_FUNCTION'] = $TRANSFORMER_FUNCTION;
            $GLOBALS['INLINE_NARRATION_MODE'] = 'disabled';
            $GLOBALS['CHIM_TTS_PRONUNCIATION_BYPASS'] = true;
            returnLines([$line]);
            return;
        }
        $result = $GLOBALS['AWWW_TEST_VOICE'] + ['listener'=>$GLOBALS['SCRIPTLINE_LISTENER']];
        echo "AWWW_CRY=" . json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
        return;
    }""")
        run("mount", "--bind", self.site, DOCUMENT_ROOT / "HerikaServer")
        self.bound = True
        env = dict(os.environ, AWWW_PROBE="1", AWWW_TRACE=str(self.trace), PHPUNIT_TEST="1", PHP_CLI_SERVER_WORKERS="4")
        with self.log.open("wb") as output:
            self.server = subprocess.Popen(["php", "-d", "display_errors=0", "-d", "opcache.enable=0", "-S", "127.0.0.1:8081",
                                            "-t", str(DOCUMENT_ROOT)],
                                           cwd=DOCUMENT_ROOT / "HerikaServer", env=env, stdout=output, stderr=output,
                                           start_new_session=True)
        deadline = time.monotonic() + 6
        while time.monotonic() < deadline:
            if "Development Server" in self.log.read_text():
                return
            time.sleep(0.05)
        raise RuntimeError("Disposable PHP server did not start")

    def pg_ctl(self, *args):
        run("runuser", "-u", "postgres", "--", PG / "pg_ctl", "-D", self.database,
            *args, stdout=subprocess.DEVNULL)

    def set_session(self, enabled, token):
        session = json.dumps(dict(status="ready", profile_id=1, character_id=CHARACTER, token=token))
        self.sql(f"""
            INSERT INTO public.core_player (id,value) VALUES ('playthrough_id','{CHARACTER}')
            ON CONFLICT (id) DO UPDATE SET value=excluded.value;
            INSERT INTO chim_meta.settings (key,value)
            VALUES ('PLAYTHROUGH_AUTO_SWITCH','{json.dumps(enabled)}'), ('PLAYTHROUGH_SESSION','{session}')
            ON CONFLICT (key) DO UPDATE SET value=excluded.value;
        """)

    def interaction(self, enabled):
        path = self.site / "conf/chim_interaction/state.json"
        path.parent.mkdir(exist_ok=True)
        path.write_text(json.dumps({"enabled": enabled, "generation": 0}))

    def entries(self):
        return (self.trace / "entries").read_text().splitlines()

    def send(self, gamets=900, token=TOKEN, marker="synthetic_marker", *, stamp=None, event=EVENT):
        if stamp is None:
            (self.trace / "entries").write_text("")
            self.stamp += 1
            stamp = self.stamp
        data = base64.b64encode(f"{event}|{stamp}|{gamets}|{marker}".encode()).decode()
        headers = {} if token is None else {"X-CHIM-Playthrough": token}
        request = Request(f"http://127.0.0.1:8081/HerikaServer/comm.php?DATA={data}", headers=headers)
        try:
            response = urlopen(request, timeout=25)
        except HTTPError as error:
            response = error
        with response:
            return response.code, response.read().strip()

    def history(self):
        return int(self.sql(f"SELECT count(*) FROM public.eventlog WHERE ts = {self.stamp};"))

    def matching_handler_claims_marker(self):
        self.interaction(True)
        result = self.send()
        assert result == (200, CLOSE), result
        assert self.entries() == ["intake", "receipt"] and self.history() == 0, self.entries()
        print("PASS matching_handler_claims_marker: one receipt before MAIN, no history or connector", flush=True)

    def stock_unhandled_marker_behavior(self):
        disabled = self.trace / "disabled"
        for state in ("absent", "disabled", "outdated"):
            self.handler.unlink(missing_ok=True)
            disabled.unlink(missing_ok=True)
            if state == "disabled":
                self.handler.write_text(HANDLER)
                disabled.touch()
            elif state == "outdated":
                self.handler.write_text(HANDLER.replace(EVENT, "awww_scene"))
            for interaction in (False, True):
                self.interaction(interaction)
                status, body = self.send()
                entries = self.entries()
                assert status == 200 and "intake" not in entries and "main" in entries, (state, status, entries, body[:80])
                print(f"STOCK {state} interaction={interaction} history={self.history()} "
                      f"connector={entries.count('connector')} close={body.endswith(CLOSE)}", flush=True)
        self.handler.write_text(HANDLER)
        self.interaction(True)

    def retired_generation_cannot_write(self):
        for token, ticks in ((None, [900, 901]), (OLD_TOKEN, [900, 901, 0, -1])):
            for gamets in ticks:
                status, _ = self.send(gamets, token)
                assert status == 409, (token is None, gamets, status)
                assert self.entries() == [] and self.history() == 0
        for token, ticks in ((None, [0, -1, "abc"]), (TOKEN, [4, 0, "abc"])):
            for gamets in ticks:
                assert self.send(gamets, token) == (200, CLOSE), (token is None, gamets)
                assert self.entries() == ["intake"] and self.history() == 0
        self.set_session(False, TOKEN)
        assert self.send() == (200, CLOSE)
        assert self.entries() == ["intake"] and self.history() == 0
        self.set_session(True, TOKEN)
        print("PASS retired_generation_cannot_write: checked both core and intake rejection", flush=True)

    def switch(self):
        return run("php", self.trace / "switch.php", self.site, text=True, capture_output=True).stdout.strip()

    def lease_blocks_restore(self):
        with ThreadPoolExecutor(max_workers=1) as executor:
            response = executor.submit(self.send, marker="hold")
            try:
                deadline = time.monotonic() + 6
                while "holding" not in self.entries() and time.monotonic() < deadline:
                    time.sleep(0.02)
                assert "holding" in self.entries(), self.entries()
                assert self.switch() == "busy"
            finally:
                (self.trace / "release").touch()
            assert response.result() == (200, CLOSE)
        assert self.entries() == ["intake", "holding", "receipt"] and self.history() == 0
        assert self.switch() == "acquired"
        self.set_session(True, OLD_TOKEN)
        assert self.send(901, TOKEN)[0] == 409
        assert self.entries() == [] and self.history() == 0
        print("PASS lease_blocks_restore: core excluded the switch until the request drained", flush=True)

    def candidate(self, extension):
        for path in extension.iterdir():
            target = self.handler.parent / path.name
            if path.is_dir():
                shutil.copytree(path, target)
            else:
                shutil.copy2(path, target)
        self.set_session(True, TOKEN)
        self.interaction(True)
        self.sql("""
            INSERT INTO public.core_npc_master (npc_name, refid, md5, profile_id, plugin_extended_data)
            SELECT 'Estrus Fixture', '000A2C94', md5('Estrus Fixture'), id, '{"awww_bridge":{"scenes":7}}'
            FROM public.core_profiles ORDER BY id LIMIT 1;
        """)
        assert self.sql("SELECT count(*) FROM public.core_npc_master WHERE npc_name='Estrus Fixture'") == "1"

        def packet(kind, seq, number=1, **facts):
            return json.dumps({"v": 1, "kind": kind, "encounter_id": f"71-{number}", "seq": seq,
                               "name": "Estrus Fixture", "formid": 0xA2C94} | facts, separators=(",", ":"))

        def state():
            return json.loads(self.sql("""
                SELECT COALESCE(plugin_extended_data->'awww_estrus', 'null'::jsonb)
                FROM public.core_npc_master WHERE npc_name='Estrus Fixture'
            """))

        def history():
            return self.sql("SELECT count(*) FROM public.eventlog WHERE type='infoaction' AND people='|Estrus Fixture|'")

        start = packet("start", 1, set="tentacle01")
        assert self.send(marker=start) == (200, CLOSE)
        assert state() is None and self.history() == 0
        self.sql("""
            INSERT INTO public.general_settings (id,value)
            VALUES ('awww_bridge_estrus_enabled','true')
            ON CONFLICT (id) DO UPDATE SET value=EXCLUDED.value
        """)
        for token, ticks, status in (
            (None, 900, 409), (OLD_TOKEN, 900, 409), (OLD_TOKEN, 901, 409),
            (OLD_TOKEN, 0, 409), (OLD_TOKEN, -1, 409), (None, 0, 200),
            (None, -1, 200), (None, "abc", 200), (TOKEN, 4, 200),
            (TOKEN, 0, 200), (TOKEN, "abc", 200)
        ):
            assert self.send(ticks, token, start)[0] == status, (ticks, status)
            assert state() is None and self.history() == 0 and self.entries() == []
        self.set_session(False, TOKEN)
        assert self.send(marker=start) == (200, CLOSE) and state() is None
        self.set_session(True, TOKEN)
        assert self.send(marker=packet("start", 1, set="tentacle01", formid=0xA2C95)) == (200, CLOSE)
        assert state() is None
        assert self.send(marker=start) == (200, CLOSE) and state()["active"]["seq"] == 1
        assert self.send(marker=packet("sample", 2, scene="estrus_tentacle01_s41", count=0)) == (200, CLOSE)
        assert state()["active"]["count"] == 0 and state()["active"]["stage"] == "s41"
        active = self.prompt("Estrus Fixture", TOKEN)
        assert "Sanguine's curses or Apocrypha's horrors" in active and "forcing relentless vaginal penetration on you" in active
        assert "hoisted high in midair in an upright posture" in active
        assert "S41" not in active and "S4" not in active and "You are fighting not to climax." in active and "Estrus plague" not in active
        for replacement in ("000B2C94", "FF001749"):
            self.sql(f"UPDATE public.core_npc_master SET refid='{replacement}' WHERE npc_name='Estrus Fixture'")
            assert self.prompt("Estrus Fixture", TOKEN) == ""
        self.sql("UPDATE public.core_npc_master SET refid='0x000a2c94' WHERE npc_name='Estrus Fixture'")
        assert self.prompt("Estrus Fixture", TOKEN) == active
        self.sql("UPDATE public.core_npc_master SET refid='000A2C94' WHERE npc_name='Estrus Fixture'")
        assert self.prompt("The Narrator", TOKEN) == ""
        assert self.prompt("Different NPC", TOKEN) == ""

        close = packet("end", 4, escape_started=True, count=2)
        self.reject_duplicate_names(close)
        assert self.prompt("Estrus Fixture", TOKEN) == active
        self.race(close, close)
        assert state()["active"] is None and state()["completed"]["count"] == 2
        assert history() == "1"
        assert self.send(marker=close) == (200, CLOSE) and history() == "1"
        self.set_session(True, OLD_TOKEN)
        assert self.send(901, TOKEN, close)[0] == 409
        aftermath = self.prompt("Estrus Fixture", OLD_TOKEN)
        assert "Sanguine's curses or Apocrypha's horrors" in aftermath and "The encounter has ended." in aftermath
        assert "It forced you to climax repeatedly (at least 2 times)." in aftermath
        assert "You tried to break free, though how the encounter ended is uncertain." in aftermath
        for replacement in ("000B2C94", "FF001749"):
            self.sql(f"UPDATE public.core_npc_master SET refid='{replacement}' WHERE npc_name='Estrus Fixture'")
            assert self.prompt("Estrus Fixture", OLD_TOKEN) == ""
        self.sql("UPDATE public.core_npc_master SET refid='000A2C94' WHERE npc_name='Estrus Fixture'")
        assert self.prompt("Estrus Fixture", OLD_TOKEN) == aftermath
        assert self.prompt("Estrus Fixture", TOKEN) == ""
        self.set_session(True, TOKEN)

        assert self.send(marker=packet("start", 1, 2, set="tentacle01")) == (200, CLOSE)
        self.race(packet("sample", 2, 2, scene="estrus_tentacle01_s5", count=1),
                  packet("end", 3, 2, escape_started=False, count=1))
        assert state()["active"] is None and history() == "2"
        assert self.sql("""
            SELECT plugin_extended_data->'awww_bridge'->>'scenes'
            FROM public.core_npc_master WHERE npc_name='Estrus Fixture'
        """) == "7"

        assert self.send(marker=packet("start", 1, 3, set="tentacle01")) == (200, CLOSE)
        self.sql("""
            ALTER TABLE public.eventlog ADD CONSTRAINT awww_estrus_history_failure
            CHECK (people <> '|Estrus Fixture|' OR ts < 1000000000000) NOT VALID
        """)
        failed = packet("end", 2, 3, escape_started=False)
        assert self.send(marker=failed) == (200, CLOSE)
        assert state()["completed"]["history_claimed"] and history() == "2"
        self.sql("ALTER TABLE public.eventlog DROP CONSTRAINT awww_estrus_history_failure")
        assert self.send(marker=failed) == (200, CLOSE) and history() == "2"

        machine = packet("start", 1, 4, set="machine02")
        assert self.send(marker=machine) == (200, CLOSE)
        machine_active = self.prompt("Estrus Fixture", TOKEN)
        assert "Dwemer mechanical contraption" in machine_active and "The encounter is still happening." in machine_active
        assert "Sanguine's curses" not in machine_active and "pressure plate" not in machine_active and "The encounter has ended." not in machine_active
        assert self.send(marker=packet("end", 2, 4, scene="estrus_machine02_s66", count=1)) == (200, CLOSE)
        assert state()["completed"]["escape_started"] is None
        machine_history = self.sql("""
            SELECT data FROM public.eventlog WHERE type='infoaction' AND people='|Estrus Fixture|'
            ORDER BY rowid DESC LIMIT 1
        """)
        assert "encounter with a Dwemer contraption ended" in machine_history and "overwhelming climax phase" in machine_history
        assert "They were held seated high off the floor with their legs stretched forward and spread wide apart." in machine_history
        assert "It forced them to climax." in machine_history
        assert "S66" not in machine_history and "S6" not in machine_history and "pressure plate" not in machine_history
        machine_done = self.prompt("Estrus Fixture", TOKEN)
        assert "Dwemer mechanical contraption" in machine_done and "The encounter has ended." in machine_done
        assert "Sanguine's curses" not in machine_done and "pressure plate" not in machine_done
        for prompt in (active, aftermath, machine_active, machine_done):
            assert not re.search(r"shout|greybeards|silent ruin|blackreach|chaurus eggs|birth", prompt, re.I)
        self.compare_and_set()
        self.settings()
        self.legacy_fixtures()
        self.ordinary_load_estrus()
        self.ordinary_load_without_settings()
        self.dynamic_companions()
        self.sharmat_outcries()
        print("PASS candidate: real comm.php, scoped prompts and history, races, CAS outcomes, and settings", flush=True)

    def reject_duplicate_names(self, close):
        snapshot = """
            SELECT jsonb_agg(jsonb_build_array(id, refid, profile_id, plugin_extended_data) ORDER BY id)
            FROM public.core_npc_master WHERE npc_name='Estrus Fixture'
        """
        self.sql("ALTER TABLE public.core_npc_master DROP CONSTRAINT npc_master_npc_name_key")
        try:
            self.sql("""
                INSERT INTO public.core_npc_master (npc_name, refid, md5)
                VALUES ('Estrus Fixture', '000A2C95', md5('Estrus Fixture duplicate'))
            """)
            for managed in (False, True):
                if managed:
                    self.sql("""
                        UPDATE public.core_npc_master
                        SET profile_id = (SELECT profile_id FROM public.core_npc_master
                                          WHERE npc_name='Estrus Fixture' AND refid='000A2C94')
                        WHERE npc_name='Estrus Fixture' AND md5=md5('Estrus Fixture duplicate')
                    """)
                before = self.sql(snapshot)
                rendered = self.prompt("Estrus Fixture", TOKEN)
                response = self.send(marker=close)
                untouched = self.sql(snapshot) == before
                writes = self.history()
                assert not rendered and response == (200, CLOSE) and untouched and writes == 0, (
                    f"duplicate name with managed={managed}: prompt={bool(rendered)}, "
                    f"response={response[0]}, memory_untouched={untouched}, history={writes}"
                )
        finally:
            self.sql("""
                DELETE FROM public.core_npc_master
                WHERE npc_name='Estrus Fixture' AND md5=md5('Estrus Fixture duplicate');
                ALTER TABLE public.core_npc_master ADD CONSTRAINT npc_master_npc_name_key UNIQUE (npc_name);
            """)
        print("PASS duplicate_names: intake and prompt refused managed and unmanaged duplicates", flush=True)

    def compare_and_set(self):
        program = self.trace / "cas.php"
        program.write_text(r"""<?php
require '/var/www/html/HerikaServer/lib/postgresql.class.php';
require '/var/www/html/HerikaServer/ext/awww_bridge/lib/estrus.php';
$db = new sql();
$npc = awwwEstrusNpc($db, 'Estrus Fixture');
echo awwwEstrusCommit($db, $npc, ['cas_fixture' => true]), PHP_EOL;
echo awwwEstrusCommit($db, $npc, ['cas_fixture' => true]), PHP_EOL;
$npc = awwwEstrusNpc($db, 'Estrus Fixture');
echo awwwEstrusCommit($db, $npc, ['fail_fixture' => true]) ?? 'unconfirmed', PHP_EOL;
""")
        self.sql("""
            ALTER TABLE public.core_npc_master ADD CONSTRAINT awww_estrus_write_failure
            CHECK (plugin_extended_data->'awww_estrus'->>'fail_fixture' IS DISTINCT FROM 'true')
        """)
        result = run("php", program, text=True, capture_output=True)
        assert result.stdout.splitlines() == ["applied", "conflict", "unconfirmed"], result.stdout

    def settings(self):
        opener = build_opener(HTTPCookieProcessor(CookieJar()))
        url = "http://127.0.0.1:8081/HerikaServer/ext/awww_bridge/index.php"
        with opener.open(url, timeout=15) as response:
            html = response.read()
            for name in (b"enabled", b"mention_kisses", b"estrus_enabled", b"reaction_chance", b"reaction_cooldown_seconds", b"csrf"):
                assert b'name="' + name + b'"' in html
            csrf = re.search(rb'name="csrf" value="([a-f0-9]{64})"', html)[1].decode()

        def submit(action, **fields):
            form = urlencode({"csrf": csrf, "action": action} | fields).encode()
            try:
                response = opener.open(url, form, timeout=15)
            except HTTPError as error:
                response = error
            with response:
                return response.status

        assert submit("save", mention_kisses="on") == 200
        values = dict(estrus_enabled="on", active_seconds="90", aftermath_seconds="600",
                      reaction_chance="100", reaction_cooldown_seconds="25")
        assert submit("save_estrus", **values) == 200
        for invalid in (dict(active_seconds="0"), dict(reaction_chance="101"), dict(reaction_cooldown_seconds="0")):
            assert submit("save_estrus", **(values | invalid)) == 400
        assert self.sql("""
            SELECT string_agg(id || '=' || value, ',' ORDER BY id)
            FROM public.general_settings WHERE id LIKE 'awww_bridge_%'
        """) == ("awww_bridge_enabled=false,awww_bridge_estrus_active_seconds=90,"
                  "awww_bridge_estrus_aftermath_seconds=600,awww_bridge_estrus_enabled=true,"
                  "awww_bridge_estrus_reaction_chance=100,awww_bridge_estrus_reaction_cooldown_seconds=25,"
                  "awww_bridge_mention_kisses=true")
        assert submit("delete_estrus_memory") == 200
        assert self.sql("""
            SELECT plugin_extended_data->'awww_bridge'->>'scenes'
            FROM public.core_npc_master WHERE npc_name='Estrus Fixture'
                AND NOT jsonb_exists(plugin_extended_data, 'awww_estrus')
        """) == "7"

    def legacy_fixtures(self):
        self.set_session(False, TOKEN)
        self.sql("""
            UPDATE public.general_settings SET value='true' WHERE id='awww_bridge_enabled';
            CREATE ROLE postgres SUPERUSER LOGIN;
        """)
        suite = Path(__file__).resolve().parent
        env = dict(os.environ, PGHOST="127.0.0.1")
        run("python3", suite / "http_smoke.py", env=env)
        database = f"chim_awww_test_{int(time.time())}_{os.getpid()}"
        self.sql(f"CREATE DATABASE {database} TEMPLATE dwemer")
        try:
            self.sql("DELETE FROM public.general_settings WHERE id LIKE 'awww_bridge_%'", database=database)
            run("php", suite / "settings_page.php", env=dict(env, AWWW_FIXTURE_DB=database))
        finally:
            self.sql(f"DROP DATABASE {database}")

    def ordinary_load_without_settings(self):
        self.sql("ALTER SCHEMA chim_meta RENAME TO awww_fixture_meta")
        try:
            self.ordinary_load_estrus(settings_present=False)
            assert self.sql("SELECT to_regclass('chim_meta.settings') IS NULL") == "t"
        finally:
            if self.sql("SELECT to_regnamespace('chim_meta') IS NULL") == "t":
                self.sql("ALTER SCHEMA awww_fixture_meta RENAME TO chim_meta")

    def ordinary_load_estrus(self, *, settings_present=True):
        if settings_present:
            self.set_session(False, TOKEN)
        actor = "Ordinary Load Fixture" if settings_present else "Ordinary Load Without Settings Fixture"

        def init():
            assert self.send(1200, "legacy", "3.5.1", event="init")[0] == 200
            assert self.sql("SELECT ts FROM public.eventlog WHERE type='init' ORDER BY rowid DESC LIMIT 1") == str(self.stamp)
            if not settings_present:
                assert self.sql("SELECT to_regclass('chim_meta.settings') IS NULL") == "t", "fixture recreated settings"

        def packet(kind, seq, **facts):
            return json.dumps({"v": 1, "kind": kind, "encounter_id": "72-1", "seq": seq,
                               "name": actor, "formid": 0x13483} | facts, separators=(",", ":"))

        def state():
            value = self.sql(f"""
                SELECT coalesce(plugin_extended_data->'awww_estrus', 'null'::jsonb)
                FROM public.core_npc_master WHERE npc_name='{actor}'
            """)
            return json.loads(value or "null")

        def history():
            return int(self.sql(f"""
                SELECT count(*) FROM public.eventlog WHERE type='infoaction' AND people='|{actor}|'
            """))

        def ensure_actor():
            self.sql(f"""
                INSERT INTO public.core_npc_master (npc_name, refid, md5, profile_id)
                SELECT '{actor}', '00013483', md5('{actor}'), id
                FROM public.core_profiles ORDER BY id LIMIT 1 ON CONFLICT (npc_name) DO NOTHING
            """)

        init()
        ensure_actor()
        start = packet("start", 1, set="tentacle01")
        assert self.send(1201, None, start) == (200, CLOSE) and state() is None
        assert self.send(1201, TOKEN, start) == (200, CLOSE) and state() is None
        assert self.send(1201, "legacy", start) == (200, CLOSE)
        active = state()
        assert active is not None, "the accepted ordinary start must record Estrus state"
        assert active["active"]["seq"] == 1 and active["actor_ref"] == "00013483"
        sample = packet("sample", 2, scene="estrus_tentacle01_s41", count=0)
        assert self.send(1202, "legacy", sample) == (200, CLOSE)
        assert "hoisted high in midair" in self.prompt(actor, "legacy")
        close = packet("end", 3)
        assert self.send(1203, "legacy", close) == (200, CLOSE)
        old_stamp = self.stamp
        assert state()["active"] is None and history() == 1
        assert "The encounter has ended" in self.prompt(actor, "legacy")
        assert self.send(1203, "legacy", close, stamp=old_stamp) == (200, CLOSE) and history() == 1

        init()
        ensure_actor()
        assert self.prompt(actor, "legacy") == ""
        assert self.send(1201, "legacy", start) == (200, CLOSE) and state()["active"]["seq"] == 1
        before = history()
        assert self.send(1203, "legacy", close, stamp=old_stamp) == (200, CLOSE)
        assert state()["active"]["seq"] == 1 and history() == before
        settings = "with settings" if settings_present else "without chim_meta.settings"
        print(f"PASS ordinary_load_estrus {settings}: scoped context, one close, and stale packet rejection", flush=True)

    def dynamic_companions(self):
        self.set_session(False, TOKEN)

        def init():
            assert self.send(1300, "legacy", "3.5.1", event="init")[0] == 200
            assert self.sql("SELECT ts FROM public.eventlog WHERE type='init' ORDER BY rowid DESC LIMIT 1") == str(self.stamp)

        def packet(kind, actor, ref, mark, **facts):
            return json.dumps(dict(v=2, kind=kind, name=actor, formid=int(ref, 16) - 2**32,
                                   encounter_id=mark) | facts, separators=(",", ":"))

        def state(actor):
            return json.loads(self.sql(f"""
                SELECT COALESCE(plugin_extended_data->'awww_estrus', 'null'::jsonb)
                FROM public.core_npc_master WHERE npc_name='{actor}'
            """))

        def dialogue(actor, respond=None, *, expect_challenge=True):
            self.stamp += 1
            data = base64.b64encode(f"inputtext_s|{self.stamp}|1305|Prisoner: What happened?".encode()).decode()
            query = f"DATA={data}&profile={md5(actor.encode()).hexdigest()}&awww_fixture_prompt=1"
            request = Request(f"http://127.0.0.1:8081/HerikaServer/stream.php?{query}",
                              headers={"X-CHIM-Playthrough": "legacy"})
            with urlopen(request, timeout=40) as response:
                proof_line = re.escape(actor.encode()) + rb"\|command\|ExtCmdAwwwEstrusListener_Proof@([a-f0-9]{32})\r\n"
                challenge = None
                while line := response.readline():
                    if match := re.fullmatch(proof_line, line):
                        assert expect_challenge and challenge is None
                        challenge = match[1].decode()
                        if respond is not None:
                            assert self.send(1305, "legacy", respond(challenge), event=EVENT.upper()) == (200, CLOSE)
                    elif line.startswith(b"AWWW_PROMPT="):
                        assert bool(challenge) == expect_challenge, (actor, line)
                        return json.loads(line.removeprefix(b"AWWW_PROMPT=")), challenge
                raise AssertionError(f"CHIM did not render the fixture prompt for {actor}")

        init()
        actors = (
            ("Alder FF Fixture", "FF001749", "73-1", "tentacle01", "You are bound tightly"),
            ("Birch FF Fixture", "FF012345", "73-2", "machine02", "Dwemer mechanical contraption"),
        )
        for actor, ref, mark, set_name, expected in actors:
            self.sql(f"""
                INSERT INTO public.core_npc_master (npc_name, refid, md5, profile_id)
                SELECT '{actor}', '{ref}', md5('{actor}'), id
                FROM public.core_profiles ORDER BY id LIMIT 1
            """)
            assert self.send(1301, "legacy", packet("start", actor, ref, mark, v=1, seq=1, set=set_name)) == (200, CLOSE)
            assert state(actor) is None
            assert self.send(1301, "legacy", packet("Start", actor, ref, mark, seq=1, set=set_name.title()),
                             event=EVENT.upper()) == (200, CLOSE)
            assert state(actor)["actor_ref"] == ref
            scene = f"Estrus_{set_name.title()}_S2"
            assert self.send(1302, "legacy", packet("Sample", actor, ref, mark, seq=2, scene=scene)) == (200, CLOSE)
            def prove(challenge):
                return packet("Proof", actor, ref, mark, challenge=challenge.upper())

            def close_and_prove(challenge):
                assert self.send(1303, "legacy", packet("End", actor, ref, mark, seq=3)) == (200, CLOSE)
                return prove(challenge)

            output, _ = dialogue(actor, prove)
            assert expected in output and "The encounter is still happening." in output, output
            output, _ = dialogue(actor, close_and_prove)
            assert "The encounter has ended." in output and "The encounter is still happening." not in output
            assert state(actor)["active"] is None and state(actor)["completed"]["id"] == mark
            assert self.sql(f"SELECT count(*) FROM public.eventlog WHERE type='infoaction' AND people='|{actor}|'") == "0"

        actor, ref, mark, _, _ = actors[0]
        correct = lambda c: packet("proof", actor, ref, mark, challenge=c)
        verified, used_challenge = dialogue(actor, correct)
        assert "The encounter has ended." in verified and "Dwemer mechanical contraption" not in verified
        wrong = lambda c: packet("proof", actor, ref, "73-3", challenge=c)
        assert dialogue(actor, wrong)[0] == "", "same name and full FF ID with another mark"
        assert dialogue(actor, lambda _: correct(used_challenge))[0] == "", "replayed answer"
        assert dialogue(actor)[0] == "", "missing answer"
        init()
        assert dialogue(actor, expect_challenge=False) == ("", None), "ordinary load retired FF aftermath"

        print("PASS dynamic companions: real CHIM dialogue and passive proof for two FF actors, replacement, replay, and reload",
              flush=True)

    def sharmat_outcries(self):
        sharmat = self.site / "ext/aiagent_nsfw"
        sharmat.mkdir()
        # A cooldown exit in the earlier plugin prevents Awww! from seeing the native event.
        (sharmat / "preprocessing.php").write_text("""<?php
        global $gameRequest;
        if (file_exists(getenv('AWWW_TRACE') . '/cooldown') &&
            in_array($gameRequest[0], ['ext_nsfw_orgasm','ext_nsfw_npc_orgasm'], true)) {
            $gameRequest[0] = "nsfw_blocked_cooldown";
            file_put_contents(getenv('AWWW_TRACE') . '/rewritten', "yes");
            // ShARMAT 3.1.1 terminates here, before Awww! preprocessing.
            exit();
        }
        """)
        (sharmat / "prerequest.php").write_text("""<?php
        if (in_array($gameRequest[0] ?? '', ['ext_nsfw_orgasm', 'ext_nsfw_npc_orgasm'], true)) {
            $GLOBALS['AWWW_FIXTURE_SHARMAT_FALLBACK'] = true;
        }
        function _getNsfwSetting($key, $default) {
            return $key === 'NSFW_SCENE_SPEAK_ON_ORGASM' && file_exists(getenv('AWWW_TRACE') . '/mute-outcry')
                ? false : $default;
        }
        """)
        actor = "Estrus Cry Fixture"
        scene = "Estrus_Tentacle02_S43"
        self.set_session(False, TOKEN)
        assert self.send(1400, "legacy", "3.5.1", event="init")[0] == 200
        # CHIM seeds these at startup. Do not time a cold PostgreSQL plan for
        # the spawn catalog against the five-second speech delivery deadline.
        self.sql("ANALYZE public.quest_assets, public.quest_asset_packs, "
                 "public.quest_asset_groups, public.quest_asset_group_members")
        self.sql("""
            INSERT INTO public.general_settings (id,value)
            VALUES ('awww_bridge_estrus_enabled','true')
            ON CONFLICT (id) DO UPDATE SET value=EXCLUDED.value
        """)
        self.sql(f"""
            INSERT INTO public.core_npc_master (npc_name, refid, md5, profile_id)
            SELECT '{actor}', '00077BC1', md5('{actor}'), id
            FROM public.core_profiles ORDER BY id LIMIT 1
        """)

        def sample(kind, seq, **facts):
            payload = json.dumps(dict(v=1, kind=kind, name=actor, formid=0x77BC1,
                                      encounter_id="74-1", seq=seq) | facts, separators=(",", ":"))
            assert self.send(1401, "legacy", payload) == (200, CLOSE)

        def quick_frame(frames, name):
            prefix = f"{name}|ScriptQueue|"
            assert len(frames) == 1 and frames[0].startswith(prefix), frames
            fields = frames[0][len(prefix):].split("/")
            assert len(fields) == 8 and fields[2] == fields[3] == "" and fields[6] == "explicit_disable_rechat" and fields[7], frames
            assert fields[4] in ("", fields[0]) and "Hawke" not in fields[0], frames
            return fields[0]

        def trigger(scene_id=scene, event="ext_nsfw_npc_orgasm", *, name=actor, stamp=None, answer=None, offer=None, veto=False):
            if stamp is None:
                self.stamp += 1
                stamp = self.stamp
            payload = offer or (f"{name}^^{scene_id}^" if event == "ext_nsfw_npc_orgasm"
                       else f"{name}/{scene_id}/0/")
            data = base64.b64encode(
                f"{event}|{stamp}|1401|(Context location: A ruin) Hawke:{payload}".encode()
            ).decode()
            query = f"DATA={data}&profile={md5(name.encode()).hexdigest()}&awww_fixture_prompt=1&awww_fixture_cry=1"
            request = Request(f"http://127.0.0.1:8081/HerikaServer/stream.php?{query}",
                              headers={"X-CHIM-Playthrough": "legacy"})
            proof_line = re.escape(name.encode()) + rb"\|command\|ExtCmdAwwwEstrusListener_Proof@([a-f0-9]{32})\r\n"
            receipt = self.trace / ("cry-" + md5(name.encode()).hexdigest() + "-" + str(stamp))
            receipt.unlink(missing_ok=True)
            frames = []
            with urlopen(request, timeout=40) as response:
                assert response.code == 200
                while line := response.readline():
                    if match := re.fullmatch(proof_line, line):
                        assert answer is not None, "unexpected actor proof request"
                        assert self.send(1401, "legacy", answer(match[1].decode())) == (200, CLOSE)
                    elif line.startswith(name.encode() + b"|rolecommand|RefreshNPCVoice@"):
                        # The stock voice refresh is sent before the plugin owns speech delivery.
                        continue
                    elif line.startswith(b"AWWW_CRY="):
                        return json.loads(line.removeprefix(b"AWWW_CRY="))
                    elif line.strip() and line.strip() != CLOSE:
                        frames.append(line.strip().decode())
            if not receipt.exists():
                assert frames == [], frames
                return None
            result = json.loads(receipt.read_text())
            sound = result["speech"]
            assert "personality" in result["cue"], result
            assert "rings out" not in result["data"]
            assert result["history_clean"], "old dialogue leaked into outcry prompt"
            assert sound and len(sound.split()) <= 14, sound
            assert result["audio"] == [[sound, sound, sound]], "one matching TTS, subtitle and history entry"
            if veto:
                assert not frames, frames
            else:
                assert quick_frame(frames, name) == sound
            return result

        def offer_cry(seq, count, phase=scene, *, mark="74-1", form=0x77BC1, name=actor, **kwargs):
            body = f"awww_suggestion@{mark}@{form}@{seq}@{count}@{phase}@cry@{name}"
            return trigger(event=EVENT, name=name, offer=body, **kwargs)

        sample("start", 1, set="Tentacle02")
        sample("sample", 2, scene=scene, count=1)
        assert self.sql(f"""
            SELECT plugin_extended_data->'awww_estrus'->'active'->>'count'
            FROM public.core_npc_master WHERE npc_name='{actor}'
        """) == "1", "fixture must enable Awww! and store the verified count"
        first_stamp = self.stamp + 1
        cooldown = self.trace / "cooldown"
        cooldown.touch()
        assert trigger() is None and trigger(event="ext_nsfw_orgasm") is None
        assert offer_cry(2, 1, form=0x77BC2) is None
        assert offer_cry(2, 1, mark="74-99") is None
        assert offer_cry(3, 1) is None and offer_cry(2, 0) is None
        assert offer_cry(2, 1, "Estrus_Machine01_S43") is None
        result = offer_cry(2, 1)
        cooldown.unlink()
        assert (self.trace / "rewritten").is_file(), "must exercise real preprocessing order"
        assert result and result["event"] == "ext_awww_estrus_cry" and not result["sharmat_fallback"], result
        assert result["actor"] == actor and "tentacles" in result["cue"]
        assert "no addressee" in result["cue"] and "Hawke" not in result["cue"] + result["data"]
        assert result["listener"] == "" and result["speech"], "clear even a model-supplied player listener"
        assert offer_cry(2, 1) is None
        assert trigger() is None, "duplicate ShARMAT callback must not generate a second outcry"
        delayed_duplicate = first_stamp + 33_000_000
        self.stamp += 2_000_000_000
        sample("sample", 3, scene=scene, count=2)
        assert trigger(stamp=first_stamp) is None, "a replay of the first callback cannot claim the next count"
        assert trigger(stamp=delayed_duplicate) is None, "a delayed legacy callback belongs to the closer previous count"
        assert trigger("Estrus_Machine01_S43") is None, "a cue requires the verified encounter set"
        muted = self.trace / "mute-outcry"
        muted.touch()
        try:
            assert offer_cry(3, 2) is None, "independent offers must honor the speech switch"
            assert trigger() is None, "ShARMAT's Respond to Orgasms setting still applies"
        finally:
            muted.unlink()
        assert trigger(event="ext_nsfw_orgasm")["event"] == "ext_awww_estrus_cry"
        assert offer_cry(3, 2) is None, "native and offer must share the claim"
        cooldown.touch()
        assert trigger("Ordinary_OStim_Scene") is None, "ordinary cooldown was bypassed"
        cooldown.unlink()
        ordinary = trigger("Ordinary_OStim_Scene")
        assert ordinary and ordinary["event"] == "ext_nsfw_npc_orgasm" and ordinary["sharmat_fallback"]
        assert ordinary["listener"] == "Hawke", "ordinary model listener passes through"
        ff = "Estrus Dynamic Outcry"
        self.sql(f'''
            INSERT INTO public.core_npc_master (npc_name, refid, md5, profile_id)
            SELECT '{ff}', 'FF007123', md5('{ff}'), id
            FROM public.core_profiles ORDER BY id LIMIT 1
        ''')
        machine = "Estrus_Machine01_S43"

        def ff_packet(kind, mark="75-1", **facts):
            return json.dumps(dict(v=2, kind=kind, name=ff, formid=-16748253,
                                   encounter_id=mark) | facts, separators=(",", ":"))

        assert self.send(1401, "legacy", ff_packet("start", seq=1, set="Machine01")) == (200, CLOSE)
        assert self.send(1401, "legacy", ff_packet("sample", seq=2, scene=machine, count=1)) == (200, CLOSE)
        assert trigger(machine, name=ff, answer=lambda token: ff_packet("proof", "75-2", challenge=token)) is None
        verified = trigger(machine, name=ff, answer=lambda token: ff_packet("proof", challenge=token))
        assert verified and verified["actor"] == ff and "Dwemer contraption" in verified["cue"], verified
        assert "no addressee" in verified["cue"] and "Hawke" not in verified["cue"] + verified["data"]
        assert trigger(machine, name=ff) is None, "an already claimed count needs no new actor proof"
        # Exercise both directions of contention without contacting a model.
        def stage(seq, scene_id, count=0, *, mark="74-2", speaker=actor, form=0x77BC1, answer=None, mode="entry"):
            self.stamp += 1
            body = f"awww_suggestion@{mark}@{form}@{seq}@{count}@{scene_id}@{mode}@{speaker}"
            data = base64.b64encode(f"{EVENT}|{self.stamp}|1401|(Context location: A ruin) Hawke:{body}".encode()).decode()
            # main.php base64-decodes the raw query substring, including any percent escapes.
            query = f"DATA={data}&profile={md5(speaker.encode()).hexdigest()}&awww_fixture_prompt=1&awww_fixture_cry=1"
            request = Request(f"http://127.0.0.1:8081/HerikaServer/stream.php?{query}",
                              headers={"X-CHIM-Playthrough": "legacy"})
            with urlopen(request, timeout=20) as response:
                lines = []
                for line in response:
                    if b"|command|ExtCmdAwwwEstrusListener_Proof@" in line:
                        assert answer is not None
                        assert self.send(1401, "legacy", answer(line.strip().split(b"@")[-1].decode())) == (200, CLOSE)
                    elif line.strip() and line.strip() != CLOSE:
                        lines.append(line.strip().decode())
                return lines

        def observe(kind, seq, **facts):
            payload = json.dumps(dict(v=3, kind=kind, name=actor, formid=0x77BC1,
                                      encounter_id="74-2", seq=seq) | facts, separators=(",", ":"))
            assert self.send(1401, "legacy", payload) == (200, CLOSE)

        def wait_for(path):
            until = time.monotonic() + 8
            while not path.exists() and time.monotonic() < until:
                time.sleep(.02)
            assert path.exists(), "expected synthetic generation to start"

        expected_line = "No! The whole floor is shaking and the gears are still turning!/fear////1/explicit_disable_rechat/abc"
        cue = self.trace / "stage-cue"
        observe("start", 1, set="Tentacle02")
        observe("sample", 2, scene=scene, count=0)
        assert stage(2, scene, form=0x77BC2) == [] and not cue.exists()
        assert stage(2, scene, mark="74-1") == [] and not cue.exists()
        # A stage offered during unrelated dialogue cannot queue behind it.
        locker = """$sem=sem_get(abs(crc32('MAIN'))); if (!sem_acquire($sem, true)) exit(1);
                     echo "held\\n"; fflush(STDOUT); fgets(STDIN); sem_release($sem);"""
        with subprocess.Popen(["php", "-r", locker], stdin=subprocess.PIPE, stdout=subprocess.PIPE) as owner:
            try:
                assert owner.stdout.readline().strip() == b"held"
                assert stage(2, scene) == [] and not cue.exists(), "busy MAIN must skip the reaction"
            finally:
                owner.stdin.close()
        assert owner.returncode == 0
        self.sql("UPDATE general_settings SET value='0' WHERE id='awww_bridge_estrus_reaction_chance'")
        assert stage(2, scene) == [] and not cue.exists(), "operator can disable spontaneous speech"
        self.sql("UPDATE general_settings SET value='100' WHERE id='awww_bridge_estrus_reaction_chance'")
        assert stage(2, scene) == [f"{actor}|ScriptQueue|{expected_line}"]
        request, data, responder, forced_limit = json.loads(cue.read_text())
        assert forced_limit is None, "the JSON envelope and reasoning need each connector's own output budget"
        assert responder == actor and "tentacles" in request and "no addressee" in request
        assert "Hawke" not in request + data and "suggestion@" not in request + data
        assert "defiance" in request and "refrains" in request
        assert self.sql(f"""SELECT jsonb_array_length(plugin_extended_data->'awww_estrus'->'active'->'recent_reactions')
                         FROM public.core_npc_master WHERE npc_name='{actor}'""") == "1"
        cue.unlink()
        assert stage(2, scene) == []
        observe("sample", 3, scene="Estrus_Tentacle02_S46", count=0)
        assert stage(3, "Estrus_Tentacle02_S46") == []
        observe("sample", 4, scene="Estrus_Tentacle02_S5", count=0)
        assert stage(4, "Estrus_Tentacle02_S5") == [] and not cue.exists(), "cooldown survives a new stage"

        # Advance the private clock for the previous reaction, leaving the current phase fresh.
        self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
            jsonb_set(plugin_extended_data, '{{awww_estrus,active,reaction_at}}', '1')
            WHERE npc_name='{actor}'""")
        repeat = self.trace / "repeat-stage"
        repeat.touch()
        try:
            assert stage(4, "Estrus_Tentacle02_S5") == [] and cue.exists(), "the previous phrase cannot play again"
            assert "alarm" in cue.read_text()
        finally:
            repeat.unlink()
        cue.unlink()
        self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
            jsonb_set(plugin_extended_data, '{{awww_estrus,active,reaction_at}}', '1')
            WHERE npc_name='{actor}'""")
        stage6 = "Estrus_Tentacle02_S6"
        observe("sample", 5, scene=stage6, count=0)
        hold = self.trace / "hold-stage"
        hold.touch()
        with ThreadPoolExecutor(max_workers=2) as executor:
            pending = executor.submit(stage, 5, stage6)
            try:
                wait_for(cue)
                observe("sample", 6, scene=stage6, count=1)
                cry = executor.submit(trigger, stage6)
                result = cry.result(timeout=5)
                assert not pending.done(), "the cry must not wait for the optional provider"
            finally:
                hold.unlink(missing_ok=True)
            assert pending.result() == [], "late reaction dropped at final wire boundary"
            assert result and result["event"] == "ext_awww_estrus_cry" and result["listener"] == ""
        assert stage(6, stage6, count=1, mode="retry") == [], "a fresh count keeps priority"
        self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
            jsonb_set(plugin_extended_data, '{{awww_estrus,active,count_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-10)) WHERE npc_name='{actor}'""")
        assert stage(6, stage6, count=1, mode="retry") == [
            f"{actor}|ScriptQueue|A moment to breathe!/fear////1/explicit_disable_rechat/abc"], "count interruption gets a new thought"
        assert stage(6, stage6, count=1, mode="retry") == []
        observe("end", 7, scene=stage6, count=1)
        assert trigger(stage6) is None and stage(5, stage6) == []
        assert self.sql(f"""SELECT plugin_extended_data->'awww_estrus'->'completed'->>'cry_count'
                            FROM public.core_npc_master WHERE npc_name='{actor}'""") == "1"
        assert self.sql(f"""SELECT plugin_extended_data->'awww_estrus'->'completed' ? 'recent_reactions'
                            FROM public.core_npc_master WHERE npc_name='{actor}'""") == "f"
        cue.unlink()
        assert self.send(1401, "legacy", ff_packet("start", "75-2", seq=1, set="Machine01")) == (200, CLOSE)
        assert self.send(1401, "legacy", ff_packet("sample", "75-2", seq=2, scene=machine, count=0)) == (200, CLOSE)
        ff_turn = dict(mark="75-2", speaker=ff, form=-16748253)
        assert stage(2, machine, **ff_turn, answer=lambda token: ff_packet("proof", challenge=token)) == []
        assert not cue.exists()
        assert stage(2, machine, **ff_turn, answer=lambda token: ff_packet("proof", "75-2", challenge=token)) == [
            f"{ff}|ScriptQueue|{expected_line}"]
        assert "Dwemer" in cue.read_text()
        cue.unlink()
        # A hold is tied to elapsed time in the normalized phase, independent of variations.
        self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
            jsonb_set(jsonb_set(plugin_extended_data, '{{awww_estrus,active,phase_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-85)), '{{awww_estrus,active,reaction_at}}', '1')
            WHERE npc_name='{ff}'""")
        new_pose = "Estrus_Machine01_S46"
        assert self.send(1401, "legacy", ff_packet("sample", "75-2", seq=3, scene=new_pose, count=0)) == (200, CLOSE)
        assert stage(3, new_pose, **ff_turn) == [] and not cue.exists()
        assert quick_frame(stage(3, new_pose, mode="hold", **ff_turn,
                     answer=lambda token: ff_packet("proof", "75-2", challenge=token)), ff) == "I can still think!"
        assert "relentless assault has dragged on" in cue.read_text() and "relentless thrusting" in cue.read_text()
        assert stage(3, new_pose, mode="hold", **ff_turn) == []
        # An accepted native callback can arrive without its matching count packet.
        # Even once that request times out, an interrupted stage must remain cancelled.
        cue.unlink()
        observe2 = dict(v=3, name=actor, formid=0x77BC1, encounter_id="74-3")
        for packet in (dict(kind="start", seq=1, set="Tentacle02"), dict(kind="sample", seq=2, scene=scene, count=0)):
            assert self.send(1401, "legacy", json.dumps(observe2 | packet)) == (200, CLOSE)
        hold.touch()
        with ThreadPoolExecutor(max_workers=1) as executor:
            stale = executor.submit(stage, 2, scene, mark="74-3")
            try:
                wait_for(cue)
                assert trigger() is None, "never invent a count from an unconfirmed callback"
            finally:
                hold.unlink(missing_ok=True)
            assert stale.result() == [], "expired callback still cancels the older in-flight stage"
        assert self.send(1401, "legacy", json.dumps(observe2 | dict(kind="sample", seq=3, scene=scene, count=1))) == (200, CLOSE)
        assert trigger()["event"] == "ext_awww_estrus_cry", "the callback-only cancellation spent no cry"
        # The observed 22 s response had crossed from S3 to S4 at 8 s.
        cue.unlink()
        early = dict(observe2, encounter_id="74-4")
        one, two = "Estrus_Tentacle02_S3", "Estrus_Tentacle02_S43"
        def early_packet(**facts):
            assert self.send(1401, "legacy", json.dumps(early | facts)) == (200, CLOSE)
        early_packet(kind="start", seq=1, set="Tentacle02")
        early_packet(kind="sample", seq=2, scene=one, count=0)
        hold.touch()
        with ThreadPoolExecutor(max_workers=1) as executor:
            delayed = executor.submit(stage, 2, one, mark="74-4")
            try:
                wait_for(cue)
                early_packet(kind="sample", seq=3, scene=two, count=0)
                self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
                    jsonb_set(jsonb_set(plugin_extended_data, '{{awww_estrus,active,phase_at}}',
                        to_jsonb(floor(extract(epoch from now()))::bigint-14)), '{{awww_estrus,active,reaction_at}}',
                        to_jsonb(floor(extract(epoch from now()))::bigint-22)) WHERE npc_name='{actor}'""")
            finally:
                hold.unlink(missing_ok=True)
            speech = delayed.result()
            assert len(speech) == 1 and "/fear////1/explicit_disable_rechat/" in speech[0], speech
        cue.unlink()
        # If a normal turn has started, the optional line must yield again at delivery.
        early = dict(early, encounter_id="74-5")
        early_packet(kind="start", seq=1, set="Tentacle02")
        early_packet(kind="sample", seq=2, scene=one, count=0)
        hold.touch()
        with ThreadPoolExecutor(max_workers=1) as executor:
            delayed = executor.submit(stage, 2, one, mark="74-5")
            try:
                wait_for(cue)
                with subprocess.Popen(["php", "-r", locker], stdin=subprocess.PIPE, stdout=subprocess.PIPE) as owner:
                    try:
                        assert owner.stdout.readline().strip() == b"held", "generation must yield MAIN"
                        hold.unlink(missing_ok=True)
                        assert delayed.result(timeout=4) == [], "late optional speech cannot interrupt a normal turn"
                    finally:
                        owner.stdin.close()
            finally:
                hold.unlink(missing_ok=True)
        # A real delivery veto returns one opportunity. It never replays the stale words.
        assert stage(2, one, mode="retry", mark="74-5") == [
            f"{actor}|ScriptQueue|A moment to breathe!/fear////1/explicit_disable_rechat/abc"]
        assert stage(2, one, mode="retry", mark="74-5") == []
        # Both routes race during an ordinary turn. Keep MAIN occupied until
        # End and the last voice frame, with the first TTS call briefly paused.
        early_packet(kind="sample", seq=3, scene=scene, count=1)
        pause = self.trace / "pause-cry-voice"
        with ThreadPoolExecutor(max_workers=2) as executor:
            with subprocess.Popen(["php", "-r", locker], stdin=subprocess.PIPE, stdout=subprocess.PIPE) as owner:
                try:
                    assert owner.stdout.readline().strip() == b"held"
                    before = self.entries().count("main")
                    pause.touch()
                    self.stamp += 2
                    queued = executor.submit(trigger, stamp=self.stamp - 1)
                    wait_for(self.trace / ("cry-" + md5(actor.encode()).hexdigest() + "-" + str(self.stamp-1)))
                    rival = executor.submit(offer_cry, 3, 1, mark="74-5", stamp=self.stamp)
                    early_packet(kind="end", seq=4, scene=scene, count=1)
                    pause.unlink()
                    after_close = queued.result(timeout=5)
                    assert rival.result(timeout=5) is None and after_close and after_close["listener"] == ""
                    assert owner.poll() is None and self.entries().count("main") == before
                finally:
                    pause.unlink(missing_ok=True)
                    owner.stdin.close()
        assert trigger() is None
        print("PASS stages yield, cry delivers through End while ordinary dialogue still owns MAIN", flush=True)
        # Replay the observed 18-count encounter. Native callbacks during the
        # real cooldown suppressed pairs 2,4,6,8,9,12,13,15,16. The companion
        # had 18 counts, with the 17th sample 1.786 s behind its first callback.
        early = dict(observe2, encounter_id="74-6")
        early_packet(kind="start", seq=1, set="ETC09")
        offsets = [58.606,82.249,103.672,121.062,148.137,165.499,282.131,292.515,303.327,
                   314.099,406.398,415.584,426.010,436.604,447.404,457.913,480.196,638.989]
        origin = self.stamp
        sounds = []
        sixth = 'Estrus_ETC09_S64'
        for count, offset in enumerate(offsets, 1):
            phase = 'Estrus_ETC09_S43' if count < 6 else sixth
            self.stamp = origin + round(offset * 1e9)
            if count in (2, 4, 6, 8, 9, 12, 13, 15, 16):
                cooldown.touch()
            else:
                cooldown.unlink(missing_ok=True)
            def emit_count():
                early_packet(kind="sample", seq=count+1, scene=phase, count=count)
            if count == 17:
                with ThreadPoolExecutor(max_workers=1) as pool:
                    before = pool.submit(trigger, phase, stamp=self.stamp - 1_786_000_000)
                    time.sleep(1.786)
                    assert not before.done(), "the early callback must still be waiting outside MAIN"
                    emit_count()
                    receipt = before.result(timeout=5)
            else:
                emit_count()
                receipt = trigger(phase)
                if cooldown.exists():
                    assert receipt is None
                    receipt = offer_cry(count+1, count, phase, mark="74-6")
            assert receipt and receipt["event"] == "ext_awww_estrus_cry", count
            sounds.append(receipt["speech"])
            cooldown.touch()
            assert trigger(phase) is None, f"duplicate callback spent count {count} twice"
        cooldown.unlink()
        assert len(set(sounds)) >= 16
        state = f"SELECT plugin_extended_data->'awww_estrus'->'active' FROM core_npc_master WHERE npc_name='{actor}'"
        assert json.loads(self.sql(state))['cry_claims'] == list(range(1,19))
        assert stage(19, sixth, 18, mark="74-6", mode="hold") == []
        def advance_hold():
            self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
                jsonb_set(jsonb_set(jsonb_set(jsonb_set(plugin_extended_data, '{{awww_estrus,active,phase_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-400)), '{{awww_estrus,active,count_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-15)), '{{awww_estrus,active,reaction_at}}', '1'),
                '{{awww_estrus,active,reactions,s6_hold}}', '1') WHERE npc_name='{actor}'""")
        advance_hold()
        thought = quick_frame(stage(19, sixth, 18, mark="74-6", mode="hold"), actor)
        assert len(thought.split()) >= 3
        assert stage(19, sixth, 18, mark="74-6", mode="hold") == []
        advance_hold()
        fresh = "Estrus_ETC09_S62"
        early_packet(kind="sample", seq=20, scene=fresh, count=18)
        assert quick_frame(stage(20, fresh, 18, mark="74-6", mode="hold"), actor) != thought
        early_packet(kind="end", seq=21, scene=fresh, count=18)
        assert stage(20, fresh, 18, mark="74-6", mode="hold") == []
        print("PASS 18 distinct confirmed counts with paired callbacks, a delayed sample, two late S6 gaps and closed-state refusal", flush=True)
        # Replay the 20 observed timestamps, including 12 counts where both native
        # callbacks exited. Alternate the proposal and native winner on the others.
        early = dict(early, encounter_id="74-7")
        early_packet(kind="start", seq=1, set="Tentacle02")
        offsets = [4.014,43.342,56.561,88.860,101.842,114.265,127.479,140.696,155.183,168.640,
                   181.996,196.487,208.599,222.343,237.466,249.055,265.579,276.916,290.088,303.303]
        origin = self.stamp
        for count, offset in enumerate(offsets, 1):
            self.stamp = origin + round(offset * 1e9)
            early_packet(kind="sample", seq=count+1, scene=scene, count=count)
            blocked = count not in (1, 2, 4, 7, 10, 12, 15, 18)
            if blocked:
                cooldown.touch()
            else:
                cooldown.unlink(missing_ok=True)
            def proposal():
                return offer_cry(count+1, count, scene, mark="74-7")
            def native():
                return trigger(scene)
            first, second = (native, proposal) if count % 2 else (proposal, native)
            results = [first(), second(), trigger(scene, event="ext_nsfw_orgasm")]
            assert sum(r is not None for r in results) == 1, (count, results)
            assert not blocked or results[0 if count % 2 else 1] is None
        cooldown.unlink()
        replay = json.loads(self.sql(state))
        assert replay['cry_claims'] == list(range(1,21)), replay
        assert "bell" not in json.dumps(replay).lower() and 1 <= len(replay["recent_cries"]) <= 8
        print("PASS 20/20 verified counts, 12 blocked pairs, one voice per count and varied speech", flush=True)
        # Rikke timing replay with accelerated gaps. Keep the actual PHP waits,
        # voice semaphore, two CHIM routes, count evidence and final stream.
        early = dict(early, encounter_id="74-8")
        early_packet(kind="start", seq=1, set="Tentacle01")
        order = self.trace / 'voice-order'
        order.write_text("")
        origin = self.stamp
        times = [8.708,37.681,59.071,81.758,103.073,125.245,146.251,167.652,188.646,209.974,233.474,257.188]
        gaps = {2: 52, 4: 93, 7: 154, 9: 195, 11: 247}
        comments = []
        started = time.monotonic()
        for n, second in enumerate(times, 1):
            phase = "Estrus_Tentacle01_S43" if n < 6 else "Estrus_Tentacle01_S61"
            self.stamp = origin + round(second * 1e9)
            early_packet(kind="sample", seq=2*n, scene=phase, count=n)
            before = self.entries().count("model_cry")
            line = offer_cry(2*n, n, phase, mark="74-8")
            assert line and line["event"] == "ext_awww_estrus_cry" and self.entries().count("model_cry") == before + 1
            if n not in gaps:
                continue
            self.stamp = origin + gaps[n]*10**9
            early_packet(kind="sample", seq=2*n+1, scene=phase, count=n)
            # Advance the relevant wall-clock facts rather than sleeping for four minutes.
            assert gaps[n] - second > 5 and (not comments or gaps[n] - comments[-1] >= 30)
            age = gaps[n] - int(second)
            self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
                jsonb_set(jsonb_set(jsonb_set(jsonb_set(plugin_extended_data, '{{awww_estrus,active,phase_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-40)), '{{awww_estrus,active,count_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-{age})), '{{awww_estrus,active,reaction_at}}', '1'),
                '{{awww_estrus,active,reactions,s{4 if n < 6 else 6}_hold}}', '1') WHERE npc_name='{actor}'""")
            before_stage = self.entries().count("model_stage")
            frames = stage(2*n+1, phase, n, mark="74-8", mode="hold")
            assert len(quick_frame(frames, actor).split()) > 2 and self.entries().count("model_stage") == before_stage + 1
            comments.append(gaps[n])
        assert list(map(int, order.read_text().split())) == list(range(1,13))
        assert json.loads(self.sql(state))["cry_claims"] == list(range(1,13))
        assert comments == list(gaps.values())
        print("PASS 12 ordered organic cries and 5 eligible organic long-stage comments at 100% with accelerated Rikke gaps, "
              f"offline voice in {time.monotonic()-started:.1f}s", flush=True)

        # Reverse arrival and slow voice. A second passive count must not make
        # the first exact offer unverifiable or let the later one speak first.
        early = dict(early, encounter_id="74-9")
        early_packet(kind="start", seq=1, set="Tentacle02")
        order.write_text("")
        self.stamp += 4_000_000_000
        early_packet(kind="sample", seq=2, scene=scene, count=1)
        first_stamp = self.stamp + 1
        self.stamp += 1_000_000_000
        early_packet(kind="sample", seq=3, scene=scene, count=2)
        pause.touch()
        with ThreadPoolExecutor(max_workers=3) as executor:
            try:
                second = executor.submit(offer_cry, 3, 2, mark="74-9", stamp=self.stamp+1)
                time.sleep(.25)
                first = executor.submit(offer_cry, 2, 1, mark="74-9", stamp=first_stamp)
                wait_for(self.trace / ("cry-" + md5(actor.encode()).hexdigest() + "-" + str(first_stamp)))
                self.stamp += 1_000_000_000
                early_packet(kind="sample", seq=4, scene=scene, count=3)
                third = executor.submit(offer_cry, 4, 3, mark="74-9")
                # Keep the gate occupied beyond the missing-callback grace.
                time.sleep(4.1)
                assert not any(job.done() for job in (first, second, third)) and not order.read_text()
            finally:
                pause.unlink(missing_ok=True)
            assert all(job.result(timeout=6) for job in (first, second, third))
        assert order.read_text().split() == ['1','2','3']
        assert json.loads(self.sql(state))['cry_claims'] == [1,2,3]
        print("PASS reversed callbacks and paused voice delivered 1, 2, 3 once each", flush=True)
        # Stop a quick stage line while TTS runs. Only the new cry may enter
        # CHIM history, even though returnLines continues after the output filter.
        self.stamp += 10_000_000_000
        early_packet(kind="sample", seq=5, scene=scene, count=3)
        advance_hold()
        pause_stage = self.trace / "pause-hold-voice"
        pause_stage.touch()
        rejected = self.stamp+1
        with ThreadPoolExecutor(max_workers=1) as executor:
            try:
                pending = executor.submit(stage, 5, scene, 3, mark="74-9", mode="hold")
                wait_for(self.trace / ("hold-" + md5(actor.encode()).hexdigest() + "-" + str(rejected)))
                self.stamp += 10_000_000_000
                early_packet(kind="sample", seq=6, scene=scene, count=4)
                accepted = self.stamp + 1
                assert offer_cry(6, 4, mark="74-9", stamp=accepted)
            finally:
                pause_stage.unlink(missing_ok=True)
            assert pending.result(timeout=5) == []
        def spoken_rows(stamp):
            return self.sql(f"""SELECT type FROM public.eventlog WHERE type IN ('prechat','chat')
                AND ts IN ({stamp+1},{stamp+2}) ORDER BY ts""").splitlines()
        assert spoken_rows(rejected) == [], "a canceled line entered NPC history"
        assert spoken_rows(accepted) == ["prechat", "chat"], ("accepted history", spoken_rows(accepted))
        print("PASS slow quick hold canceled at delivery, history contains only the accepted cry", flush=True)
        # An absent earlier callback expires after the grace. A waiting
        # earlier callback was exercised above with the same 4-second delay.
        early = dict(early, encounter_id="74-10")
        early_packet(kind="start", seq=1, set="Tentacle02")
        early_packet(kind="sample", seq=2, scene=scene, count=1)
        self.stamp += 1_000_000_000
        early_packet(kind="sample", seq=3, scene=scene, count=2)
        started = time.monotonic()
        assert offer_cry(3, 2, mark="74-10")
        assert time.monotonic()-started < 8 and json.loads(self.sql(state))['cry_claims'] == [2]

        # Re-read both mute switches after synthesis. A change to 0% must
        # cancel the pending comment without a second probability roll.
        self.stamp += 10_000_000_000
        advance_hold()
        pause_stage.touch()
        rejected = self.stamp + 1
        with ThreadPoolExecutor(max_workers=1) as executor:
            try:
                pending = executor.submit(stage, 3, scene, 2, mark="74-10", mode="hold")
                wait_for(self.trace / ("hold-" + md5(actor.encode()).hexdigest() + "-" + str(rejected)))
                self.sql("UPDATE general_settings SET value='0' WHERE id='awww_bridge_estrus_reaction_chance'")
            finally:
                pause_stage.unlink(missing_ok=True)
            assert pending.result(timeout=5) == [] and not spoken_rows(rejected)
        self.stamp += 10_000_000_000
        early_packet(kind="sample", seq=4, scene=scene, count=3)
        pause.touch()
        rejected = self.stamp + 1
        with ThreadPoolExecutor(max_workers=1) as executor:
            try:
                pending = executor.submit(offer_cry, 4, 3, mark="74-10", stamp=rejected, veto=True)
                wait_for(self.trace / ("cry-" + md5(actor.encode()).hexdigest() + "-" + str(rejected)))
                muted.touch()
                pause.unlink()
                assert pending.result(timeout=5) and not spoken_rows(rejected)
            finally:
                pause.unlink(missing_ok=True)
                muted.unlink(missing_ok=True)
        print("PASS absent predecessor bounded, both late mute switches suppress speech and history", flush=True)
        # A stalled TTS request may keep running in PHP, but its expired
        # ticket must not reserve either the next voice or a quiet hold.
        self.sql("UPDATE general_settings SET value='100' WHERE id='awww_bridge_estrus_reaction_chance'")
        early = dict(early, encounter_id="74-11")
        self.stamp += 10_000_000_000
        early_packet(kind="start", seq=1, set="Tentacle02")
        early_packet(kind="sample", seq=2, scene=scene, count=1)
        self.sql(f"""UPDATE public.core_npc_master SET plugin_extended_data =
            jsonb_set(plugin_extended_data, '{{awww_estrus,active,phase_at}}',
                to_jsonb(floor(extract(epoch from now()))::bigint-40)) WHERE npc_name='{actor}'""")
        stall = self.trace / "stall"
        stall.touch()
        rejected = self.stamp+1
        with ThreadPoolExecutor(max_workers=1) as executor:
            try:
                stuck = executor.submit(offer_cry, 2, 1, mark="74-11", stamp=rejected, veto=True)
                wait_for(self.trace / ("cry-" + md5(actor.encode()).hexdigest() + "-" + str(rejected)))
                assert not json.loads(self.sql(state)).get("recent_cries"), "unheard cry must not pollute recent_cries before wire delivery"
                started = time.monotonic()
                time.sleep(6.1)
                assert stage(2, scene, 1, mark="74-11", mode="hold") == [], "fresh voice still has priority"
                time.sleep(max(0, 16.1 - (time.monotonic() - started)))
                self.stamp += 16_100_000_000
                early_packet(kind="sample", seq=3, scene=scene, count=1)
                assert quick_frame(stage(3, scene, 1, mark="74-11", mode="hold"), actor)
                self.stamp += 4_000_000_000
                early_packet(kind="sample", seq=4, scene=scene, count=2)
                assert offer_cry(4, 2, mark="74-11") and not stuck.done()
            finally:
                stall.unlink(missing_ok=True)
            assert stuck.result(timeout=5) and not spoken_rows(rejected)
            assert len(json.loads(self.sql(state)).get("recent_cries", [])) == 1, "only the delivered cry may enter recent_cries"
        print("PASS provider stall beyond 15s yielded to a hold and the next cry with no stale frame or history", flush=True)
        # A model can ignore cancellation for longer than the whole next
        # opportunity. Keep only the still-current generation exclusive.
        for interrupted, mark in [(True, "74-12"), (False, "74-13")]:
            self.stamp += 10_000_000_000
            early = dict(early, encounter_id=mark)
            early_packet(kind="start", seq=1, set="Tentacle02")
            early_packet(kind="sample", seq=2, scene=scene, count=1)
            assert offer_cry(2, 1, mark=mark)
            self.sql(f"""UPDATE core_npc_master SET plugin_extended_data =
                jsonb_set(plugin_extended_data, '{{awww_estrus,active,count_at}}',
                    to_jsonb(floor(extract(epoch from now()))::bigint-9)) WHERE npc_name='{actor}'""")
            def stage_age(age):
                self.sql(f"""UPDATE core_npc_master SET plugin_extended_data =
                    jsonb_set(jsonb_set(jsonb_set(plugin_extended_data, '{{awww_estrus,active,phase_at}}',
                    to_jsonb(floor(extract(epoch from now()))::bigint-45)), '{{awww_estrus,active,reaction_at}}',
                    to_jsonb(floor(extract(epoch from now()))::bigint-{age})), '{{awww_estrus,active,count_at}}',
                    to_jsonb(floor(extract(epoch from now()))::bigint-10)) WHERE npc_name='{actor}'""")
            cue.unlink(missing_ok=True)
            hold.touch()
            with ThreadPoolExecutor(max_workers=1) as executor:
                try:
                    previous = executor.submit(stage, 2, scene, 1, mark=mark)
                    wait_for(cue)
                    stage_age(26)
                    assert stage(2, scene, 1, mark=mark, mode="hold") == [], "current generation still owns its turn"
                    current_count = 2 if interrupted else 1
                    self.stamp += 10_000_000_000
                    early_packet(kind="sample", seq=3, scene=scene, count=current_count)
                    if interrupted:
                        assert offer_cry(3, 2, mark=mark)
                    stage_age(26 if interrupted else 36)
                    assert quick_frame(stage(3, scene, current_count, mark=mark, mode="hold"), actor)
                    replacement = json.loads(self.sql(state))["reaction_id"]
                    assert not previous.done()
                finally:
                    hold.unlink(missing_ok=True)
                assert previous.result(timeout=4) == []
            after = json.loads(self.sql(state))
            assert after["reaction_id"] == replacement and "deferred" not in after
        print("PASS canceled and expired model calls yielded a fresh hold while live speech stayed exclusive", flush=True)
        # A verified cry keeps priority even with spontaneous frequency set to zero.
        self.sql("UPDATE general_settings SET value='0' WHERE id='awww_bridge_estrus_reaction_chance'")
        assert self.send(1401, "legacy", ff_packet("sample", "75-2", seq=4, scene=new_pose, count=1)) == (200, CLOSE)
        def dynamic_offer(mark):
            return offer_cry(4, 1, new_pose, mark="75-2", form=-16748253, name=ff,
                             answer=lambda token: ff_packet("proof", mark, challenge=token))
        assert dynamic_offer("75-1") is None, "wrong actor proof must not spend a count"
        outcry = dynamic_offer("75-2")
        assert trigger(new_pose, name=ff) is None, "no native echo after the independent FF claim"
        assert outcry and outcry["event"] == "ext_awww_estrus_cry" and outcry["listener"] == ""
        print("PASS busy MAIN dropped the stage, long hold fired once, 0% preserved the FF cry", flush=True)
        print("PASS reactions: unaddressed single frame, actor proof, cooldown, late suppression, priority cry once", flush=True)
        print("PASS ShARMAT compatibility: verified speaker, unaddressed cue, replay and mute checks, ordinary OStim", flush=True)

    def race(self, *payloads):
        first_stamp = self.stamp + 1
        self.stamp += len(payloads)
        with ThreadPoolExecutor(max_workers=len(payloads)) as executor:
            responses = [
                executor.submit(self.send, marker=payload, stamp=first_stamp + index)
                for index, payload in enumerate(payloads)
            ]
            assert [response.result() for response in responses] == [(200, CLOSE)] * len(payloads)

    def prompt(self, name, token):
        program = self.trace / "prompt.php"
        program.write_text(r"""<?php
require '/var/www/html/HerikaServer/lib/postgresql.class.php';
require '/var/www/html/HerikaServer/lib/settings.php';
require '/var/www/html/HerikaServer/lib/prompt_injections.php';
$GLOBALS['db'] = new sql();
$GLOBALS['HERIKA_NAME'] = $argv[1];
$_SERVER['HTTP_X_CHIM_PLAYTHROUGH'] = $argv[2];
require '/var/www/html/HerikaServer/ext/awww_bridge/context_pre.php';
echo chimRenderPromptInjections('character_bottom', [
    'herika_name' => $argv[1],
    'game_request' => ['inputtext_s', $argv[3], '1203', 'Player: What happened?'],
]);
""")
        return run("php", program, name, token, str(self.stamp + 1), text=True, capture_output=True).stdout.strip()

    def stop(self):
        try:
            if self.server is not None and self.server.poll() is None:
                os.killpg(self.server.pid, signal.SIGTERM)
                self.server.wait(timeout=10)
            # A PHP worker can release its working directory just after the parent exits.
            deadline = time.monotonic() + 2
            while self.bound:
                try:
                    run("umount", DOCUMENT_ROOT / "HerikaServer", stderr=subprocess.PIPE,
                        text=True, env=dict(os.environ, LC_ALL="C"))
                    self.bound = False
                except subprocess.CalledProcessError as error:
                    if "target is busy" not in error.stderr or time.monotonic() >= deadline:
                        raise
                    time.sleep(.05)
        finally:
            if (self.database / "postmaster.pid").exists():
                self.pg_ctl("-m", "fast", "-w", "stop")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path, help=f"Extracted public CHIM source for {REV}")
    parser.add_argument("--extension", type=Path, help="Candidate server source to test after the fixture")
    args = parser.parse_args()
    if os.environ.get("WSL_DISTRO_NAME") != "DwemerAI4Skyrim3-test2" or os.geteuid() != 0:
        raise SystemExit("Run this probe as root in the disposable CHIM test2 distro")
    if os.readlink("/proc/self/ns/mnt") == os.readlink("/proc/1/ns/mnt"):
        raise SystemExit("Run in a private mount namespace")
    interfaces = run("ip", "-o", "link", "show", capture_output=True, text=True).stdout.splitlines()
    if len(interfaces) != 1 or not interfaces[0].startswith("1: lo:"):
        raise SystemExit("Run inside unshare --net with only loopback enabled")
    if args.source.name != f"HerikaServer-{REV}" or (args.source / "conf/conf.php").exists():
        raise SystemExit("Use the pinned public source tree without local CHIM configuration")
    with tempfile.TemporaryDirectory(prefix="awww-estrus-transport-") as folder:
        probe = Probe(Path(folder), args.source)
        try:
            probe.start()
            probe.matching_handler_claims_marker()
            probe.stock_unhandled_marker_behavior()
            probe.retired_generation_cannot_write()
            probe.lease_blocks_restore()
            if args.extension:
                probe.candidate(args.extension)
        except BaseException:
            if probe.log.exists():
                print("\n".join(probe.log.read_text(errors="replace").splitlines()[-20:]))
            raise
        finally:
            probe.stop()


if __name__ == "__main__":
    main()
