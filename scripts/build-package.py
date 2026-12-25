"""Build a local CHIM package and mod archive from verified inputs."""

import argparse
from gzip import GzipFile
from hashlib import sha256
from io import BytesIO
import json
from pathlib import Path
import re
from tarfile import TarInfo, open as open_tar
from zipfile import ZIP_STORED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
PLUGIN_ID = "awww_bridge"
SERVER_FILES = (
    "manifest.json", "preprocessing.php", "prerequest.php", "prompts.php", "context_pre.php", "context.php", "index.php",
    "lib/payload.php", "lib/sentence.php", "lib/memory.php", "lib/intake.php",
    "lib/host.php", "lib/core_host.php", "lib/estrus.php", "lib/estrus_proof.php", "lib/estrus_cry.php", "lib/estrus_reaction.php", "lib/estrus_voice.php", "lib/actor_identity.php",
)


def archive(entries):
    buffer = BytesIO()
    with ZipFile(buffer, "w", compression=ZIP_STORED) as output:
        for name, data in sorted(entries.items()):
            item = ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            item.create_system = 3
            item.external_attr = 0o100644 << 16
            output.writestr(item, data)
    return buffer.getvalue()


def catalog_archive(entries):
    buffer = BytesIO()
    with GzipFile(filename="", fileobj=buffer, mode="wb", mtime=0) as compressed:
        with open_tar(fileobj=compressed, mode="w") as output:
            for name, data in sorted(entries.items()):
                member = TarInfo(name)
                member.size = len(data)
                output.addfile(member, BytesIO(data))
    return buffer.getvalue()


def read_pex_size(stream):
    field = stream.read(2)
    if len(field) != 2:
        raise ValueError("Truncated Skyrim PEX")
    return int.from_bytes(field, "big")


def read_pex_string(stream):
    size = read_pex_size(stream)
    value = stream.read(size)
    if len(value) != size:
        raise ValueError("Truncated Skyrim PEX string")
    return value


def history_only_pex(path):
    return sanitized_pex(path, "AwwwCHIMBridge", set(), "history-only bridge")


def estrus_pex(path):
    required = {b"ext_passive_awww_estrus", b"dispatchexternalcommand", b"getagentbyname",
                b"requestmessageforeligibleactor", b"isactortalking", b"offercry", b"@cry@"}
    return sanitized_pex(path, "AwwwEstrusListener", required, "Estrus listener")


def identity_pex(path):
    required = {b"dispatchexternalcommand", b"awww_scene", b"getagentbyname"}
    return sanitized_pex(path, "AwwwActorIdentity", required, "passive actor identity")


def sanitized_pex(path, script_name, required, label):
    """Verify Skyrim bytecode symbols and strip the compiler's source path, user and host."""
    filename = script_name + ".pex"
    script = (script_name + ".psc").encode("ascii")
    if path.name != filename or not path.is_file():
        raise ValueError(f"Expected the compiled Skyrim {filename}")
    data = path.read_bytes()
    if len(data) < 16 or data[:4] != b"\xfa\x57\xc0\xde" or data[6:8] != b"\0\1":
        raise ValueError(f"Expected the compiled Skyrim {filename}")
    stream = BytesIO(data)
    stream.seek(16)
    source, _, _ = (read_pex_string(stream) for _ in range(3))
    if source.replace(b"\\", b"/").rsplit(b"/", 1)[-1].lower() != script.lower():
        raise ValueError("Unexpected Skyrim PEX source")
    body_start = stream.tell()
    symbols = {read_pex_string(stream).lower() for _ in range(read_pex_size(stream))}
    required |= {script_name.lower().encode("ascii"), b"aiagentfunctions", b"logmessage"}
    if not required <= symbols or any(
        symbol.startswith(b"requestmessage") or symbol == b"logmessageforactor" for symbol in symbols - required
    ):
        raise ValueError(f"Expected a {label} with only its permitted CHIM natives")
    if not stream.read(1):
        raise ValueError("Truncated Skyrim PEX body")
    return data[:16] + len(script).to_bytes(2, "big") + script + bytes(4) + data[body_start:]


def package(args):
    server = args.server_dir.resolve()
    inner = json.loads((server / "manifest.json").read_bytes())
    version = inner.get("version")
    if (
        inner.get("name") != PLUGIN_ID or inner.get("schema_version") != 2
        or not isinstance(version, str)
        or re.fullmatch(r"[0-9A-Za-z][0-9A-Za-z._+-]{0,63}", version) is None
    ):
        raise ValueError("Invalid Awww! server manifest")

    entries = {}
    for name in SERVER_FILES:
        source = (server / name).resolve()
        if not source.is_relative_to(server):
            raise ValueError(f"Server package input is outside the server directory: {name}")
        entries[name] = source.read_bytes()
    payload = {
        "manifest.json": (json.dumps({
            "name": PLUGIN_ID, "version": version, "schema_version": 4, "server": {},
        }, indent=2) + "\n").encode("utf-8"),
        **{f"server/{name}": data for name, data in entries.items()},
    }
    payload["checksums.sha256"] = "".join(
        f"{sha256(contents).hexdigest()}  {path}\n" for path, contents in sorted(payload.items())
    ).encode("ascii")
    dwpkg = archive(payload)

    game = {
        "AwwwCHIMBridge.esp": (args.plugin_dir / "AwwwCHIMBridge.esp").read_bytes(),
        "Seq/AwwwCHIMBridge.seq": (args.plugin_dir / "Seq/AwwwCHIMBridge.seq").read_bytes(),
        "Scripts/AwwwCHIMBridge.pex": history_only_pex(args.pex),
        "Scripts/AwwwEstrusListener.pex": estrus_pex(args.estrus_pex),
        "Scripts/AwwwActorIdentity.pex": identity_pex(args.identity_pex),
        "README.txt": args.readme.read_bytes(),
    }
    release = {
        f"AwwwCHIMBridge-{version}.zip": archive({
            **game,
            f"CHIM/server-plugins/{PLUGIN_ID}/{version}.dwpkg": dwpkg,
        }),
        f"AwwwCHIMBridge-{version}-game-only.zip": archive(game),
        "chim-plugin.tar.gz": catalog_archive(entries),
    }
    checksums = "".join(f"{sha256(data).hexdigest()}  {name}\n" for name, data in sorted(release.items()))
    args.out.mkdir(parents=True, exist_ok=True)
    for name, data in {
        **release,
        "SHA256SUMS.txt": checksums.encode("ascii"),
        f"{PLUGIN_ID}-{version}.dwpkg": dwpkg,
    }.items():
        path = args.out / name
        path.write_bytes(data)
        print(path)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--server-dir", type=Path, default=ROOT / "server")
    parser.add_argument("--plugin-dir", type=Path, default=ROOT / "artifacts/plugin")
    parser.add_argument("--pex", type=Path, required=True)
    parser.add_argument("--estrus-pex", type=Path, required=True, metavar="AwwwEstrusListener.pex")
    parser.add_argument("--identity-pex", type=Path, required=True, metavar="AwwwActorIdentity.pex")
    parser.add_argument("--readme", type=Path, default=ROOT / "README.md")
    parser.add_argument("--out", type=Path, default=ROOT / "dist")
    args = parser.parse_args()
    try:
        package(args)
    except (OSError, ValueError) as error:
        parser.exit(1, f"{error}\n")


if __name__ == "__main__":
    main()
