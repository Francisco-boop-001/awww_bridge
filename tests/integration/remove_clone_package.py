"""Remove only the installed Awww! acceptance package through the clone's Plugin Manager."""

import http.cookiejar
import json
import os
from pathlib import Path
import re
import urllib.parse
import urllib.request

if os.environ.get("WSL_DISTRO_NAME") != "DwemerAI4Skyrim3-test2":
    raise SystemExit("Refusing package removal outside the disposable clone")

root = Path("/var/www/html/HerikaServer")
extension = root / "ext/awww_bridge"
if not extension.is_dir():
    print("Awww! extension is absent")
    raise SystemExit(0)

base = "http://127.0.0.1:8081/HerikaServer"
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
page = f"{base}/ui/server_plugins.php"
with opener.open(page, timeout=60) as response:
    html = response.read().decode("utf-8", errors="replace")
token = re.search(r'name="csrf_token" value="([a-f0-9]{64})"', html)
if token is None:
    raise SystemExit("Plugin Manager did not provide a removal token")
body = urllib.parse.urlencode({"csrf_token": token[1], "delete_plugin": "awww_bridge"}).encode()
with opener.open(urllib.request.Request(page, data=body, method="POST"), timeout=60) as response:
    if response.status != 200 or extension.exists():
        raise SystemExit("Plugin Manager removal did not remove the Awww! extension")
print("Plugin Manager removed the Awww! extension")
with opener.open(f"{base}/ui/api/plugin_packages.php?action=packages", timeout=30) as response:
    ledger = json.load(response)
entry = next((p for p in ledger.get("packages", []) if p.get("name") == "awww_bridge"), {})
reported = entry.get("installed_version") or entry.get("version")
print(f"Awww! ledger version after removal: {reported or 'absent'}")
