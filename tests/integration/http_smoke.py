"""Exercise real CHIM HTTP ingress with an isolated synthetic NPC and scoped cleanup."""
import base64
import json
import os
from pathlib import Path
import subprocess
import time
import urllib.request
import uuid

if os.environ.get("WSL_DISTRO_NAME") != "DwemerAI4Skyrim3-test2" or os.geteuid() != 0:
    raise SystemExit("Refusing HTTP probe outside the disposable clone as root")

base = "http://127.0.0.1:8081/HerikaServer"
manifest = Path("/var/www/html/HerikaServer/ext/awww_bridge/manifest.json")
expected_manifest = Path(__file__).resolve().parents[2] / "server/manifest.json"
if json.loads(manifest.read_bytes())["version"] != json.loads(expected_manifest.read_bytes())["version"]:
    raise SystemExit("Install the candidate before testing real HTTP ingress")

name = "Awww HTTP Fixture " + uuid.uuid4().hex
stamp = time.time_ns()
parameters = {"name": name, "ts": stamp}
report = ('v=1;end=left;mood=content;rel=fixture;gentle=3;rough=0;kisses=0;french=0;pecks=0;'
          'pokes=0;pinches=0;boops=0;flicks=0;chin=0;lap=0;asleep=0')


def sql(statement):
    command = ["runuser", "-u", "postgres", "--", "psql", "-XqAt", "-d", "dwemer", "-v", "ON_ERROR_STOP=1"]
    for key, value in parameters.items():
        command.extend(("-v", f"{key}={value}"))
    return subprocess.run(command, input=statement, text=True, check=True,
                          capture_output=True, timeout=15).stdout.strip()


def scene(offset, text):
    wire = f"awww_scene|{stamp + offset}|900|{text}".encode()
    data = base64.b64encode(wire).decode()
    request = urllib.request.Request(f"{base}/comm.php?DATA={data}", headers={"X-CHIM-Passive": "1"})
    with urllib.request.urlopen(request, timeout=30) as response:
        if response.status != 200 or response.read().strip() != b"X-CUSTOM-CLOSE":
            raise SystemExit("The passive Awww! request did not close cleanly")


try:
    sql("""
        INSERT INTO public.core_npc_master (npc_name, refid, md5)
        VALUES (:'name', '000A2C94', md5(:'name'));
    """)
    scene(0, '{"v":1}')
    scene(1, json.dumps({"v": 1, "formid": 0x050A2C94, "seconds": 12, "name": name, "raw": report},
                        separators=(",", ":")))
    scene(2, json.dumps({"v": 1, "formid": 0x000A2C94, "seconds": 12, "name": name, "raw": report},
                        separators=(",", ":")))
    event = json.loads(sql("""
        SELECT COALESCE(json_agg(json_build_object('type', type, 'data', data, 'people', people, 'ts', ts)), '[]')
        FROM public.eventlog WHERE ts BETWEEN :'ts'::bigint AND :'ts'::bigint + 2;
    """))
    memory = json.loads(sql("""
        SELECT COALESCE(plugin_extended_data->'awww_bridge', 'null'::jsonb)
        FROM public.core_npc_master WHERE npc_name = :'name';
    """))
    expected = f" gently patted {name}'s head for a while. {name} seemed content."
    if (len(event) != 1 or event[0]["type"] != "infoaction" or event[0]["ts"] != stamp + 2
            or not event[0]["data"].endswith(expected) or name not in event[0]["people"].split("|")
            or memory is None or memory["scenes"] != 1 or memory["last_reply_real"] != 0):
        raise SystemExit("Real HTTP did not store exactly one narrated event and one matching memory")
    with urllib.request.urlopen(f"{base}/ext/awww_bridge/index.php", timeout=30) as response:
        html = response.read()
        controls = (b'name="enabled"', b'name="mention_kisses"', b'name="estrus_enabled"', b'name="csrf"',
                    b'name="reaction_chance"', b'name="reaction_cooldown_seconds"')
        if response.status != 200 or not all(control in html for control in controls):
            raise SystemExit("Real settings GET did not bootstrap and render the form")
finally:
    sql("""
        BEGIN;
        DELETE FROM public.eventlog WHERE ts BETWEEN :'ts'::bigint AND :'ts'::bigint + 2;
        DELETE FROM public.core_npc_master WHERE npc_name = :'name' AND md5 = md5(:'name');
        COMMIT;
    """)
    if sql("""
        SELECT EXISTS (SELECT FROM public.eventlog WHERE ts BETWEEN :'ts'::bigint AND :'ts'::bigint + 2)
            OR EXISTS (SELECT FROM public.core_npc_master WHERE npc_name = :'name');
    """) != "f":
        raise SystemExit("HTTP fixture cleanup failed")

print("PASS: real passive HTTP accepted only the matching reference, closed silently, and recorded one event and memory")
print("PASS: real settings GET bootstrapped; synthetic HTTP rows were removed")
