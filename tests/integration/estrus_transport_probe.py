"""Probe the pinned CHIM comm.php with a synthetic Estrus marker and a fresh database."""

import argparse
import base64
from concurrent.futures import ThreadPoolExecutor
from http.cookiejar import CookieJar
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
        run("mount", "--bind", self.site, DOCUMENT_ROOT / "HerikaServer")
        self.bound = True
        env = dict(os.environ, AWWW_PROBE="1", AWWW_TRACE=str(self.trace), PHPUNIT_TEST="1", PHP_CLI_SERVER_WORKERS="4")
        with self.log.open("wb") as output:
            self.server = subprocess.Popen(["php", "-d", "display_errors=0", "-S", "127.0.0.1:8081",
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

    def send(self, gamets=900, token=TOKEN, marker="synthetic_marker", *, stamp=None):
        if stamp is None:
            (self.trace / "entries").write_text("")
            self.stamp += 1
            stamp = self.stamp
        data = base64.b64encode(f"{EVENT}|{stamp}|{gamets}|{marker}".encode()).decode()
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
            for name in (b"enabled", b"mention_kisses", b"estrus_enabled", b"csrf"):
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
        assert submit("save_estrus", estrus_enabled="on", active_seconds="90", aftermath_seconds="600") == 200
        assert submit("save_estrus", estrus_enabled="on", active_seconds="0", aftermath_seconds="600") == 400
        assert self.sql("""
            SELECT string_agg(id || '=' || value, ',' ORDER BY id)
            FROM public.general_settings WHERE id LIKE 'awww_bridge_%'
        """) == ("awww_bridge_enabled=false,awww_bridge_estrus_active_seconds=90,"
                  "awww_bridge_estrus_aftermath_seconds=600,awww_bridge_estrus_enabled=true,"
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
echo chimRenderPromptInjections('character_bottom', ['herika_name' => $argv[1]]);
""")
        return run("php", program, name, token, text=True, capture_output=True).stdout.strip()

    def stop(self):
        if self.server is not None and self.server.poll() is None:
            os.killpg(self.server.pid, signal.SIGTERM)
            self.server.wait(timeout=10)
        if self.bound:
            run("umount", DOCUMENT_ROOT / "HerikaServer")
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
