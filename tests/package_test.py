from hashlib import sha256
from io import BytesIO
from tarfile import open as open_tar
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
VERSION = "0.1.0-dev.25"
SERVER_FILES = {
    "manifest.json", "preprocessing.php", "prerequest.php", "prompts.php", "context_pre.php", "context.php", "index.php",
    "lib/payload.php", "lib/sentence.php", "lib/memory.php", "lib/intake.php",
    "lib/host.php", "lib/core_host.php", "lib/estrus.php", "lib/estrus_proof.php", "lib/estrus_cry.php", "lib/estrus_reaction.php", "lib/estrus_voice.php", "lib/actor_identity.php",
}


def pex_string(value):
    return len(value).to_bytes(2, "big") + value


PEX_HEADER = b"\xfa\x57\xc0\xde\x03\x02\x00\x01" + bytes(8)
PEX_SYMBOLS = (b"AwwwCHIMBridge", b"AIAgentFunctions", b"logMessage")
ESTRUS_SYMBOLS = (
    b"AwwwEstrusListener", b"AIAgentFunctions", b"logMessage", b"ext_passive_awww_estrus",
    b"DispatchExternalCommand", b"getAgentByName", b"requestMessageForEligibleActor", b"isActorTalking",
    b"OfferCry", b"@cry@",
)
IDENTITY_SYMBOLS = (b"AwwwActorIdentity", b"AIAgentFunctions", b"logMessage", b"DispatchExternalCommand", b"getAgentByName", b"awww_scene")
PEX_TAIL = b"\0\0\0\0\0"


def pex_table(symbols):
    return len(symbols).to_bytes(2, "big") + b"".join(map(pex_string, symbols)) + PEX_TAIL


class PackageTest(unittest.TestCase):
    def test_archive_layout_checksums_and_reproducibility(self):
        (ROOT / "artifacts").mkdir(exist_ok=True)
        with tempfile.TemporaryDirectory(dir=ROOT / "artifacts") as folder:
            root = Path(folder)
            for filename in SERVER_FILES | {"tests/unused.php", "Awww.esp", "Awww.dll", "AIAgentFunctions.psc"}:
                path = root / "server" / filename
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_text("fixture", encoding="utf-8")
            (root / "server/manifest.json").write_text(
                json.dumps({"name": "awww_bridge", "version": VERSION, "schema_version": 2}),
                encoding="utf-8",
            )
            (root / "Seq").mkdir()
            (root / "Seq/AwwwCHIMBridge.seq").write_bytes(b"\0\x08\0\x01")
            (root / "AwwwCHIMBridge.esp").write_bytes(b"TES4 fixture")
            (root / "AwwwCHIMBridge.pex").write_bytes(PEX_HEADER + b"".join(map(pex_string, (b"C:\\Private\\AwwwCHIMBridge.psc", b"private-user", b"private-host"))) + pex_table(PEX_SYMBOLS))
            (root / "README.md").write_text("Awww! bridge fixture", encoding="utf-8")

            estrus = root / "AwwwEstrusListener.pex"
            identity = root / "AwwwActorIdentity.pex"
            identity_header = PEX_HEADER + pex_string(b"AwwwActorIdentity.psc") + bytes(4)
            identity.write_bytes(identity_header + pex_table(IDENTITY_SYMBOLS))
            self.build(root, root / "missing", "AwwwEstrusListener.pex", omit_listener=True)
            self.build(root, root / "wrong-name", "AwwwEstrusListener.pex", listener="AwwwCHIMBridge.pex")
            header = PEX_HEADER + pex_string(b"K:\\Private\\AwwwEstrusListener.psc") + bytes(4)
            estrus.write_bytes(header + pex_table((*ESTRUS_SYMBOLS, b"requestMessageForActor")))
            self.build(root, root / "estrus-reply", "Estrus listener")
            estrus.write_bytes(header + pex_table(ESTRUS_SYMBOLS[:-2]))
            self.build(root, root / "estrus-old", "Estrus listener")
            estrus.write_bytes(header + pex_table(ESTRUS_SYMBOLS))

            self.build(root, root / "identity-missing", "AwwwActorIdentity.pex", omit_identity=True)
            identity = root / "AwwwActorIdentity.pex"
            identity_header = PEX_HEADER + pex_string(b"AwwwActorIdentity.psc") + bytes(4)
            identity.write_bytes(identity_header + pex_table((*IDENTITY_SYMBOLS, b"requestMessage")))
            self.build(root, root / "identity-reply", "passive actor identity")
            identity.write_bytes(identity_header + pex_table(IDENTITY_SYMBOLS))

            first = self.build(root, root / "one")
            second = self.build(root, root / "two")
            pex_path = root / "AwwwCHIMBridge.pex"
            source = pex_path.read_bytes()
            pex_path.write_bytes(source[:-len(pex_table(PEX_SYMBOLS))] + pex_table(
                (*PEX_SYMBOLS, b"rEqUestMessageForEligibleActor")))
            self.build(root, root / "reply", "history-only")
            pex_path.write_bytes(PEX_HEADER + b"\0\xff")
            self.build(root, root / "truncated", "Truncated")

        self.assertEqual(first, second)
        package, archive, companion, catalog = first
        with ZipFile(BytesIO(archive)) as mod:
            inner_path = f"CHIM/server-plugins/awww_bridge/{VERSION}.dwpkg"
            self.assertCountEqual(mod.namelist(), {
                "AwwwCHIMBridge.esp", "Seq/AwwwCHIMBridge.seq", "Scripts/AwwwCHIMBridge.pex",
                "Scripts/AwwwEstrusListener.pex", "Scripts/AwwwActorIdentity.pex", inner_path, "README.txt",
            })
            self.assertEqual(mod.read(inner_path), package)
            self.assertEqual(mod.read("Scripts/AwwwCHIMBridge.pex"),
                             PEX_HEADER + pex_string(b"AwwwCHIMBridge.psc") + bytes(4) + pex_table(PEX_SYMBOLS))
            self.assertEqual(mod.read("Scripts/AwwwEstrusListener.pex"),
                             PEX_HEADER + pex_string(b"AwwwEstrusListener.psc") + bytes(4) + pex_table(ESTRUS_SYMBOLS))
            self.assertEqual(mod.testzip(), None)

        with ZipFile(BytesIO(companion)) as game_only, ZipFile(BytesIO(archive)) as combined:
            paths = set(combined.namelist()) - {inner_path}
            self.assertCountEqual(game_only.namelist(), paths)
            for path in paths:
                self.assertEqual(game_only.read(path), combined.read(path))

        with open_tar(fileobj=BytesIO(catalog), mode="r:gz") as flat, ZipFile(BytesIO(package)) as plugin:
            self.assertCountEqual(flat.getnames(), SERVER_FILES)
            for member in flat.getmembers():
                self.assertTrue(member.isfile())
                self.assertEqual(flat.extractfile(member).read(), plugin.read(f"server/{member.name}"))

        with ZipFile(BytesIO(package)) as plugin:
            server_paths = {f"server/{path}" for path in SERVER_FILES}
            self.assertCountEqual(plugin.namelist(), server_paths | {"manifest.json", "checksums.sha256"})
            manifest = json.loads(plugin.read("manifest.json"))
            self.assertEqual(manifest, {"name": "awww_bridge", "version": VERSION, "schema_version": 4, "server": {}})
            self.assertEqual(json.loads(plugin.read("server/manifest.json"))["version"], VERSION)
            checks = [
                tuple(line.split("  ", 1))
                for line in plugin.read("checksums.sha256").decode("ascii").splitlines()
            ]
            self.assertCountEqual([path for _, path in checks], server_paths | {"manifest.json"})
            for digest, path in checks:
                self.assertEqual(digest, sha256(plugin.read(path)).hexdigest())
            self.assertEqual(plugin.testzip(), None)

    def build(self, root, output, error=None, *, omit_identity=False, omit_listener=False, listener="AwwwEstrusListener.pex"):
        result = subprocess.run(
            [
                sys.executable, str(ROOT / "scripts/build-package.py"),
                "--server-dir", str(root / "server"), "--plugin-dir", str(root),
                "--pex", str(root / "AwwwCHIMBridge.pex"), "--readme", str(root / "README.md"),
                "--out", str(output),
                *([] if omit_listener else ["--estrus-pex", str(root / listener)]),
                *([] if omit_identity else ["--identity-pex", str(root / "AwwwActorIdentity.pex")]),
            ], capture_output=True, text=True, cwd=ROOT,
        )
        if error is not None:
            self.assertNotEqual(result.returncode, 0)
            self.assertIn(error, result.stderr)
            self.assertFalse(output.exists())
            return None
        self.assertEqual(result.returncode, 0, result.stderr)
        return (
            (output / f"awww_bridge-{VERSION}.dwpkg").read_bytes(),
            (output / f"AwwwCHIMBridge-{VERSION}.zip").read_bytes(),
            (output / f"AwwwCHIMBridge-{VERSION}-game-only.zip").read_bytes(),
            (output / "chim-plugin.tar.gz").read_bytes(),
        )
