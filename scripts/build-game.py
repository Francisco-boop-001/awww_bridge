"""Write the disjoint Estrus quest plugin, SEQ, and canonicalize Papyrus bytecode."""

import argparse
from pathlib import Path, PurePosixPath
from struct import pack
from io import BytesIO


QUEST_FORM_ID = 0x01000800
MARKER_FORM_IDS = range(0x01000801, 0x0100080B)
HANDLERS = {
    0x0100080B: b"AwwwChim4EstrusField",
    0x0100080C: b"AwwwChim4EstrusRehearsal",
    0x0100080D: b"AwwwChim4EstrusPromises",
}
PLAYER_FORM_ID = 0x14
FORM_VERSION = 44
ALIAS_SCRIPT = b"AwwwChim4EstrusListener"
PEX_MAGIC = b"\xfa\x57\xc0\xde"
SKYRIM_PEX_GAME = b"\0\1"


def field(tag, data=b""):
    return pack("<4sH", tag, len(data)) + data


def record(tag, data, *, flags=0, form_id=0):
    return pack("<4sIIIIHH", tag, len(data), flags, form_id, 0, FORM_VERSION, 0) + data


def group(tag, children):
    return pack("<4sI4sIHHHH", b"GRUP", 24 + len(children), tag, 0, 0, 0, 0, 0) + children


def quest_script():
    return b"".join((
        pack("<HHH", 5, 2, 0),
        pack("<BHHH", 2, 0, 0, 1),
        pack("<HhI", 0, 0, QUEST_FORM_ID),
        pack("<HHH", 5, 2, 1),
        pack("<H", len(ALIAS_SCRIPT)) + ALIAS_SCRIPT + pack("<BH", 0, 0),
    ))


def handler_quest(form_id, script):
    # Separate real forms own their chooser registrations and SKSE event callbacks.
    vmad = (pack("<HHHH", 5, 2, 1, len(script)) + script + pack("<BH", 0, 0)
            + pack("<BHHH", 2, 0, 0, 0))
    return record(b"QUST", b"".join((
        field(b"EDID", script + b"Quest\0"),
        field(b"VMAD", vmad),
        field(b"DNAM", pack("<HBBII", 0x0101, 50, 0, 0, 0)),
        field(b"NEXT"),
        field(b"ANAM", pack("<I", 0)),
    )), form_id=form_id)


def plugin_bytes():
    header_fields = b"".join((
        field(b"HEDR", pack("<fII", 1.70, 3 + len(MARKER_FORM_IDS) + len(HANDLERS), 0x80E)),
        field(b"CNAM", b"CHIM 4 Awww Estrus\0"),
        field(b"MAST", b"Skyrim.esm\0"),
        field(b"DATA", bytes(8)),
    ))
    quest_fields = b"".join((
        field(b"EDID", b"AwwwChim4EstrusQuest\0"),
        field(b"VMAD", quest_script()),
        field(b"DNAM", pack("<HBBII", 0x0101, 50, 0, 0, 0)),
        field(b"NEXT"),
        field(b"ANAM", pack("<I", 1)),
        field(b"ALST", pack("<I", 0)),
        field(b"ALID", b"Player\0"),
        field(b"FNAM", pack("<I", 0x0200)),
        field(b"ALFR", pack("<I", PLAYER_FORM_ID)),
        field(b"VTCK", pack("<I", 0)),
        field(b"ALED"),
    ))
    quest = record(b"QUST", quest_fields, form_id=QUEST_FORM_ID)
    markers = b"".join(
        record(
            b"FACT",
            field(b"EDID", f"AwwwChim4EstrusActorMark{index:02d}\0".encode("ascii"))
            + field(b"DATA", pack("<I", 1))
            + field(b"CRVA", bytes(20))
            + field(b"VENV", bytes(12)),
            form_id=form_id,
        )
        for index, form_id in enumerate(MARKER_FORM_IDS)
    )
    return (
        record(b"TES4", header_fields, flags=0x200)
        + group(b"QUST", quest + b"".join(handler_quest(i, script) for i, script in HANDLERS.items()))
        + group(b"FACT", markers)
    )


def build(output):
    output.mkdir(parents=True, exist_ok=True)
    seq = output / "SEQ"
    seq.mkdir(parents=True, exist_ok=True)
    (output / "AwwwChim4Estrus.esp").write_bytes(plugin_bytes())
    (seq / "AwwwChim4Estrus.seq").write_bytes(pack("<4I", QUEST_FORM_ID, *HANDLERS))


def canonical_pex(data, name):
    """Keep the PEX body and replace source, user, and machine header fields."""
    if len(data) < 16 or data[:4] != PEX_MAGIC or data[6:8] != SKYRIM_PEX_GAME:
        raise ValueError(f"Expected Skyrim bytecode: {name}")
    source = BytesIO(data[16:])
    header_fields = []
    for _ in range(3):
        size_bytes = source.read(2)
        if len(size_bytes) != 2:
            raise ValueError(f"Truncated bytecode header: {name}")
        size = int.from_bytes(size_bytes, "big")
        value = source.read(size)
        if len(value) != size:
            raise ValueError(f"Truncated bytecode header: {name}")
        header_fields.append(value)
    expected = PurePosixPath(name).with_suffix(".psc").name.encode("ascii")
    source_name = header_fields[0].replace(b"\\", b"/").rsplit(b"/", 1)[-1]
    if source_name.lower() != expected.lower():
        raise ValueError(f"Unmatched Papyrus source: {name}")
    body = source.read()
    if not body:
        raise ValueError(f"Missing bytecode body: {name}")
    return data[:16] + len(expected).to_bytes(2, "big") + expected + bytes(4) + body


def canonicalize(directory):
    if not directory.is_dir():
        raise ValueError(f"Papyrus output directory is missing: {directory}")
    files = sorted(directory.rglob("*.pex"))
    if not files:
        raise ValueError(f"No Papyrus bytecode found: {directory}")
    for path in files:
        name = PurePosixPath(path.relative_to(directory).as_posix())
        path.write_bytes(canonical_pex(path.read_bytes(), str(name)))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out", type=Path)
    parser.add_argument("--canonicalize", type=Path)
    args = parser.parse_args()
    if args.out is not None and args.canonicalize is not None:
        parser.error("choose --out or --canonicalize")
    if args.canonicalize is not None:
        canonicalize(args.canonicalize)
    elif args.out is not None:
        build(args.out)
    else:
        parser.error("one of --out or --canonicalize is required")


if __name__ == "__main__":
    main()
