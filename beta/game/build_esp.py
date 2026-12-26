"""Build the standalone Awww CHIM 4 game plugin and stage its compiled script."""

from argparse import ArgumentParser
from pathlib import Path
from struct import pack


PLUGIN_NAME = "AwwwChim4Bridge.esp"
SCRIPT_NAME = "AwwwChim4Bridge"
QUEST_FORM_ID = 0x01000800
MARKER_FORM_IDS = range(0x01000801, 0x01000821)
FORM_VERSION = 44
PEX_MAGIC = b"\xfa\x57\xc0\xde"


def field(tag: bytes, data: bytes = b"") -> bytes:
    return pack("<4sH", tag, len(data)) + data


def record(tag: bytes, data: bytes = b"", *, flags: int = 0, form_id: int = 0) -> bytes:
    return pack("<4sIIIIHH", tag, len(data), flags, form_id, 0, FORM_VERSION, 0) + data


def group(tag: bytes, child_records: bytes) -> bytes:
    return pack("<4sI4sIHHHH", b"GRUP", 24 + len(child_records), tag, 0, 0, 0, 0, 0) + child_records


def direct_quest_vmad() -> bytes:
    script_name = SCRIPT_NAME.encode("ascii")
    return b"".join(
        (
            pack("<HHHH", 5, 2, 1, len(script_name)),
            script_name,
            pack("<BH", 0, 0),
            pack("<BHHH", 2, 0, 0, 0),
        )
    )


def plugin_bytes() -> bytes:
    header_fields = b"".join(
        (
            field(b"HEDR", pack("<fII", 1.70, 35, 0x821)),
            field(b"CNAM", b"CHIM-Awww-beta1\0"),
            field(b"MAST", b"Skyrim.esm\0"),
            field(b"DATA", bytes(8)),
        )
    )
    quest_fields = b"".join(
        (
            field(b"EDID", b"AwwwChim4BridgeQuest\0"),
            field(b"VMAD", direct_quest_vmad()),
            field(b"DNAM", pack("<HBBII", 0x0101, 50, 0, 0, 0)),
            field(b"NEXT"),
            field(b"ANAM", pack("<I", 0)),
        )
    )
    quest = record(b"QUST", quest_fields, form_id=QUEST_FORM_ID)
    factions = b"".join(
        record(
            b"FACT",
            field(b"EDID", f"AwwwChim4ActorMarker{index}\0".encode("ascii"))
            + field(b"DATA", pack("<I", 1))
            + field(b"CRVA", bytes(20))
            + field(b"VENV", bytes(12)),
            form_id=form_id,
        )
        for index, form_id in enumerate(MARKER_FORM_IDS)
    )
    return (
        record(b"TES4", header_fields, flags=0x200)
        + group(b"QUST", quest)
        + group(b"FACT", factions)
    )


def sequence_bytes() -> bytes:
    return pack("<I", QUEST_FORM_ID)


def build_data(data_dir: Path, pex_path: Path) -> tuple[Path, Path, Path]:
    data_dir = Path(data_dir)
    pex_bytes = Path(pex_path).read_bytes()
    if len(pex_bytes) < len(PEX_MAGIC) or pex_bytes[:4] != PEX_MAGIC:
        raise ValueError(f"Not a Skyrim PEX file: {pex_path}")

    scripts_dir = data_dir / "Scripts"
    seq_dir = data_dir / "Seq"
    scripts_dir.mkdir(parents=True, exist_ok=True)
    seq_dir.mkdir(parents=True, exist_ok=True)

    esp_path = data_dir / PLUGIN_NAME
    seq_path = seq_dir / "AwwwChim4Bridge.seq"
    staged_pex_path = scripts_dir / f"{SCRIPT_NAME}.pex"
    esp_path.write_bytes(plugin_bytes())
    seq_path.write_bytes(sequence_bytes())
    staged_pex_path.write_bytes(pex_bytes)
    return esp_path, seq_path, staged_pex_path


def main() -> None:
    parser = ArgumentParser(description=__doc__)
    parser.add_argument("--out", type=Path, required=True, help="Data directory for the staged game files")
    parser.add_argument("--pex", type=Path, required=True, help="Compiled AwwwChim4Bridge.pex to stage verbatim")
    args = parser.parse_args()
    for output in build_data(args.out, args.pex):
        print(output)


if __name__ == "__main__":
    main()
