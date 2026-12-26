"""Build the standalone Awww! CHIM 4 mod and an optional two-owner bundle."""

import argparse
import hashlib
import io
import json
import stat
from pathlib import Path, PurePosixPath
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

BETA = Path(__file__).resolve().parents[1]
AWWW = "awww-bridge"
ESTRUS = "awww-estrus"
AWWW_ESP = "AwwwChim4Bridge.esp"
ESTRUS_ESP = "AwwwChim4Estrus.esp"
PLUGIN_FILES = {".json", ".php", ".html", ".css", ".js", ".md", ".sql", ".txt"}
MAX_FILE_SIZE = 16 * 1024 * 1024
MAX_PLUGIN_SIZE = 64 * 1024 * 1024
MAX_PLUGIN_FILES = 5_000
MAX_MOD_SIZE = MAX_PLUGIN_SIZE + 16 * MAX_FILE_SIZE


def file_map(root: Path):
    if not root.is_dir() or root.is_symlink():
        raise ValueError(f"Expected a real directory: {root}")
    result = {}
    for path in sorted(root.rglob("*")):
        if path.is_symlink():
            raise ValueError(f"Symbolic links are not mod files: {path.name}")
        if path.is_file():
            if path.stat().st_size > MAX_FILE_SIZE:
                raise ValueError(f"File exceeds the package limit: {path.name}")
            result[path.relative_to(root).as_posix()] = path.read_bytes()
    return result


def safe_names(files):
    if sum(map(len, files.values())) > 2 * MAX_MOD_SIZE:
        raise ValueError("Uncompressed package is too large")
    folded = set()
    for name in files:
        parts = name.split("/")
        if any(
            not part or part in {".", ".."} or part.endswith((" ", "."))
            for part in parts
        ) or "\\" in name or ":" in name or "\0" in name:
            raise ValueError(f"Unsafe archive path: {name!r}")
        key = name.casefold()
        if key in folded:
            raise ValueError(f"Case-insensitive path collision: {name}")
        folded.add(key)


def read_manifest(files, plugin):
    base = f"CHIM/Plugins/{plugin}/"
    payload = files[base + "plugin.json"]
    if len(payload) > 64 * 1024:
        raise ValueError("Native manifest exceeds its size limit")
    manifest = json.loads(payload)
    version = manifest.get("version")
    if manifest.get("id") != plugin or not isinstance(version, str) or not version:
        raise ValueError(f"Expected the {plugin} native manifest")
    if not all(character.isascii() and (character.isalnum() or character in ".-+") for character in version):
        raise ValueError("Unsafe version")
    return manifest


def check_mod(files, plugin, esp):
    safe_names(files)
    manifest = read_manifest(files, plugin)
    base = f"CHIM/Plugins/{plugin}/"
    native = {name.removeprefix(base): data for name, data in files.items() if name.startswith(base)}
    if len(native) > MAX_PLUGIN_FILES or sum(map(len, native.values())) > MAX_PLUGIN_SIZE:
        raise ValueError(f"{plugin} exceeds CHIM's upload limits")
    if any(len(name.encode("utf-8")) > 240 or any(part.startswith(".") for part in name.split("/")) for name in native):
        raise ValueError(f"{plugin} has paths the client cannot upload")
    stem = PurePosixPath(esp).stem
    loader = manifest.get("load_script")
    if not isinstance(loader, str) or not loader.startswith(stem) or any(
        not (character.isascii() and (character.isalnum() or character == "_")) for character in loader
    ):
        raise ValueError(f"{plugin} does not declare its own Papyrus load script")
    folded = {name.casefold(): data for name, data in files.items()}
    seq = f"seq/{stem.casefold()}.seq"
    bridge = f"scripts/{loader.casefold()}.pex"
    expected = {esp.casefold(), seq, bridge}
    if expected - folded.keys():
        raise ValueError(f"Missing runtime files: {', '.join(sorted(expected - folded.keys()))}")
    if folded[esp.casefold()][:4] != b"TES4" or not folded[seq] or len(folded[seq]) % 4:
        raise ValueError(f"Invalid ESP or SEQ for {plugin}")
    for name, data in files.items():
        lower = name.casefold()
        if lower in {esp.casefold(), seq} or ("/" not in name and PurePosixPath(name).suffix.lower() in {".md", ".txt"}):
            continue
        if lower.startswith(f"scripts/{stem.casefold()}") and PurePosixPath(name).suffix.lower() == ".pex":
            if len(PurePosixPath(name).parts) != 2 or data[:4] != b"\xfa\x57\xc0\xde":
                raise ValueError(f"Invalid Skyrim bytecode: {name}")
            continue
        if name.startswith(base) and PurePosixPath(name).suffix.lower() in PLUGIN_FILES:
            continue
        raise ValueError(f"Unexpected file for {plugin}: {name}")
    return manifest["version"]


def canonical_pex(data: bytes, name: str) -> bytes:
    """Omit compiler paths and machine/user fields from otherwise unchanged PEX."""
    if len(data) < 16 or data[:4] != b"\xfa\x57\xc0\xde" or data[6:8] != b"\0\1":
        raise ValueError(f"Expected Skyrim bytecode: {name}")
    source = io.BytesIO(data[16:])
    header_fields = []
    for _ in range(3):
        size_bytes = source.read(2)
        size = int.from_bytes(size_bytes, "big")
        field = source.read(size)
        if len(size_bytes) != 2 or len(field) != size:
            raise ValueError(f"Truncated bytecode header: {name}")
        header_fields.append(field)
    expected = PurePosixPath(name).with_suffix(".psc").name.encode("ascii")
    if header_fields[0].replace(b"\\", b"/").rsplit(b"/", 1)[-1].lower() != expected.lower():
        raise ValueError(f"Unmatched Papyrus source: {name}")
    body = source.read()
    if not body:
        raise ValueError(f"Missing bytecode body: {name}")
    return data[:16] + len(expected).to_bytes(2, "big") + expected + b"\0\0\0\0" + body


def read_mod(path: Path):
    with ZipFile(path) as archive:
        entries = [entry for entry in archive.infolist() if not entry.is_dir()]
        if (
            len(entries) > MAX_PLUGIN_FILES + 16
            or any(entry.file_size > MAX_FILE_SIZE for entry in entries)
            or sum(entry.file_size for entry in entries) > MAX_MOD_SIZE
        ):
            raise ValueError("Peer ZIP exceeds the package limits")
        all_under_data = bool(entries) and all(entry.filename.startswith("Data/") for entry in entries)
        content = {}
        for entry in entries:
            name = entry.filename.removeprefix("Data/") if all_under_data else entry.filename
            if name in content or stat.S_ISLNK(entry.external_attr >> 16):
                raise ValueError(f"Duplicate entry or symbolic link: {name}")
            content[name] = archive.read(entry)
        safe_names(content)
        return content


def write_zip(path: Path, files) -> str:
    safe_names(files)
    with ZipFile(path, "w", compresslevel=9) as archive:
        for name, data in sorted(files.items()):
            info = ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            archive.writestr(info, data, compress_type=ZIP_DEFLATED, compresslevel=9)
    with ZipFile(path) as archive:
        if archive.testzip() is not None or any(archive.read(name) != data for name, data in files.items()):
            raise ValueError(f"Failed byte verification: {path.name}")
    return hashlib.sha256(path.read_bytes()).hexdigest()


def combined(awww, estrus):
    check_mod(awww, AWWW, AWWW_ESP)
    check_mod(estrus, ESTRUS, ESTRUS_ESP)
    if awww.keys() & estrus.keys():
        raise ValueError("The standalone archives have an overlapping path")
    files = {**awww, **estrus}
    safe_names(files)
    return files


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--game", type=Path, required=True, help="Staged Data folder with Awww's ESP, SEQ and PEX")
    parser.add_argument("--out", type=Path, required=True, help="Local output folder")
    parser.add_argument("--estrus", type=Path, help="Optional verified awww-estrus Skyrim ZIP")
    args = parser.parse_args()
    try:
        if args.out.is_symlink():
            raise ValueError("Output cannot go through a symbolic link")
        files = file_map(args.game)
        if any(name.startswith("CHIM/") for name in files):
            raise ValueError("The game staging folder must contain only Awww!'s game files")
        for name in list(files):
            if name.endswith(".pex"):
                files[name] = canonical_pex(files[name], name)
        source = BETA / "CHIM" / "Plugins" / AWWW
        files.update({f"CHIM/Plugins/{AWWW}/{name}": data for name, data in file_map(source).items()})
        version = check_mod(files, AWWW, AWWW_ESP)
        readme = BETA / "docs" / "install.md"
        files["Awww-CHIM4-README.md"] = readme.read_bytes()
        releases = {f"AwwwCHIM4Bridge-{version}.zip": files}
        if args.estrus:
            other = read_mod(args.estrus)
            other_version = check_mod(other, ESTRUS, ESTRUS_ESP)
            name = f"Awww-{version}_Estrus-{other_version}_CHIM4.zip"
            releases[name] = combined(files, other)
        args.out.mkdir(parents=True, exist_ok=True)
        hashes = {name: write_zip(args.out / name, payload) for name, payload in releases.items()}
        (args.out / "SHA256SUMS.txt").write_text(
            "".join(f"{digest}  {name}\n" for name, digest in hashes.items()), encoding="ascii"
        )
        for name, digest in hashes.items():
            print(f"{digest}  {args.out / name}")
    except (OSError, ValueError, KeyError) as error:
        parser.exit(1, f"{error}\n")


if __name__ == "__main__":
    main()
