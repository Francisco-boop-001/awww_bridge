import hashlib
import json
import re
import subprocess
import sys
import unittest
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "awww-estrus"
GAME = ROOT / "artifacts/game/Data"
OUTPUT = ROOT / "artifacts/release/beta.3"


class Release(unittest.TestCase):
    def test_bounded_combination(self):
        manifest = json.loads((PLUGIN / "plugin.json").read_text("utf-8"))
        self.assertEqual(manifest["id"], "awww-estrus")
        self.assertEqual(manifest["version"], "1.0.0-beta.3")
        self.assertEqual(manifest["load_script"], "AwwwChim4EstrusLoader")
        self.assertIn("AwwwChim4Estrus.esp", manifest["requires"]["game_files"])
        self.assertEqual(manifest["ingame_page"], "ingame/index.html")
        loader = manifest["load_script"]
        game_files = ["AwwwChim4Estrus.esp", "SEQ/AwwwChim4Estrus.seq",
                      "Scripts/AwwwChim4EstrusListener.pex", f"Scripts/{loader}.pex",
                      "Scripts/AwwwChim4EstrusField.pex","Scripts/AwwwChim4EstrusPromises.pex","Scripts/AwwwChim4EstrusRehearsal.pex"]
        name = "Awww-Estrus-CHIM4-1.0.0-beta.3-MO2.zip"
        archive = OUTPUT / name
        digests = []
        for _ in range(2):
            subprocess.run([sys.executable, str(ROOT / "scripts/build-package.py")], check=True, cwd=ROOT)
            digests.append(hashlib.sha256(archive.read_bytes()).hexdigest())
        self.assertEqual(digests[0], digests[1])
        self.assertEqual((OUTPUT / "SHA256SUMS.txt").read_text("ascii").strip(), f"{digests[0]}  {name}")
        files = {p: GAME / p for p in game_files}
        for path in PLUGIN.rglob("*"):
            if path.is_file():
                files["CHIM/Plugins/awww-estrus/" + path.relative_to(PLUGIN).as_posix()] = path
        with zipfile.ZipFile(archive) as mod:
            names = mod.namelist()
            self.assertEqual(set(names), set(files))
            self.assertEqual(len(names), len(set(n.lower() for n in names)))
            self.assertIsNone(mod.testzip())
            for entry, original in files.items():
                content = mod.read(entry)
                self.assertEqual(content, original.read_bytes())
                self.assertNotRegex(entry, r"(?i)awww-bridge|CHIM_API\.pex|AwwwCHIMBridge|AwwwChim4Bridge|\.dwpkg|^Data/|\\|\.\.")
                self.assertFalse(re.search(rb"(?i)[A-Z]:[\\/](Users|ActorwrightExchange|SkyrimSafeWorkspace|EldergleamNext)[\\/]", content),
                                 f"Unexpected local path in {entry}")
        print(f"PASS: {len(files)} verified runtime files; SHA256 {digests[0]}")


if __name__ == "__main__":
    unittest.main()
