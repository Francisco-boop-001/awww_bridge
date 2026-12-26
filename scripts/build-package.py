"""Build just the independently installable Estrus component, ready to merge into Awww!."""
from hashlib import sha256
from pathlib import Path
import json
import zipfile

ROOT = Path(__file__).resolve().parents[1]
GAME = ROOT / "artifacts/game/Data"
PLUGIN = ROOT / "awww-estrus"
OUT = ROOT / "artifacts/release/beta.3"
GAME_PAYLOAD = {
    "AwwwChim4Estrus.esp", "SEQ/AwwwChim4Estrus.seq",
    "Scripts/AwwwChim4EstrusField.pex", "Scripts/AwwwChim4EstrusRehearsal.pex", "Scripts/AwwwChim4EstrusPromises.pex",
    "Scripts/AwwwChim4EstrusListener.pex", "Scripts/AwwwChim4EstrusLoader.pex",
}


def payload():
    meta = json.loads((PLUGIN / "plugin.json").read_text("utf-8"))
    if meta["id"] != PLUGIN.name or meta["version"] != "1.0.0-beta.3":
        raise ValueError("Wrong candidate or version")
    game = {f.relative_to(GAME).as_posix(): f for f in GAME.rglob("*") if f.is_file()}
    if set(game) != GAME_PAYLOAD:
        raise ValueError("Compile the exact seven game files first")
    server = {"plugin.json", "ingame/index.html", "ingame/panel.css", "ingame/panel.js",
              "src/Plugin.php", "src/Storage.php", "src/Gateway.php", "src/Department.php",
              "src/Encounter.php", "src/Scene.php", "src/Voice.php", "src/ProofPush.php",
              "assets/rehearsal.json", "src/Rehearsal.php", "src/RehearsalWalk.php", "src/Promises.php", "src/Field.php"}
    actual = {f.relative_to(PLUGIN).as_posix() for f in PLUGIN.rglob("*") if f.is_file()}
    if actual != server:
        raise ValueError(f"Review server file list, difference: {actual ^ server}")
    files = game | {"CHIM/Plugins/awww-estrus/" + f: PLUGIN/f for f in server}
    for file in files.values():
        if file.resolve() != file or not file.stat().st_size:
            raise ValueError(f"Invalid payload file: {file.name}")
        if file.suffix.lower() == ".pex":
            source = file.with_suffix(".psc").name.encode("ascii")
            clean = len(source).to_bytes(2, "big") + source + b"\0\0\0\0"
            code = file.read_bytes()
            if code[:4] != b"\xfa\x57\xc0\xde" or not code[16:].startswith(clean):
                raise ValueError(f"Run the sanitized game build before packaging {file.name}")
    return files


def main():
    files = payload()
    OUT.mkdir(parents=True, exist_ok=True)
    archive = OUT / "Awww-Estrus-CHIM4-1.0.0-beta.3-MO2.zip"
    if OUT.resolve() != OUT or archive.is_symlink() or (OUT / "SHA256SUMS.txt").is_symlink():
        raise ValueError("Release paths may not redirect writes")
    with zipfile.ZipFile(archive, "w") as mod:
        for name, file in sorted(files.items()):
            item = zipfile.ZipInfo(name, date_time=(2026, 1, 1, 0, 0, 0))
            item.external_attr = 0o100644 << 16
            item.create_system = 3
            mod.writestr(item, file.read_bytes(), compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    digest = sha256(archive.read_bytes()).hexdigest()
    (OUT / "SHA256SUMS.txt").write_text(f"{digest}  {archive.name}\n", encoding="ascii", newline="\n")
    print(archive, digest)


if __name__ == "__main__":
    main()
