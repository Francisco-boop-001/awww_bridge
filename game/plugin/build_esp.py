"""Write the one-quest Skyrim plugin and its start-game sequence."""

import argparse
from pathlib import Path
from struct import pack

QUEST_FORM_ID = 0x01000800
PLAYER_FORM_ID = 0x14
FORM_VERSION = 44
SCRIPT_NAME = b"AwwwCHIMBridge"


def field(tag, data=b""):
    return pack("<4sH", tag, len(data)) + data


def record(tag, data, *, flags=0, form_id=0):
    return pack("<4sIIIIHH", tag, len(data), flags, form_id, 0, FORM_VERSION, 0) + data


def quest_script():
    return b"".join((
        pack("<HHH", 5, 2, 0),                # VMAD version, object format, quest scripts
        pack("<BHHH", 2, 0, 0, 1),           # Bind version, stages, filename length, aliases
        pack("<HhI", 0, 0, QUEST_FORM_ID),    # Object format 2, alias 0 of this quest
        pack("<HHH", 5, 2, 1),               # Alias VMAD version, format, script count
        pack("<H", len(SCRIPT_NAME)),
        SCRIPT_NAME,
        pack("<BH", 0, 0),                  # Local script, zero properties
    ))


def plugin_bytes():
    header_fields = b"".join((
        field(b"HEDR", pack("<fII", 1.70, 2, 0x801)),
        field(b"CNAM", b"CHIM-Awww-dev\0"),
        field(b"MAST", b"Skyrim.esm\0"),
        field(b"DATA", bytes(8)),
    ))

    quest_fields = b"".join((
        field(b"EDID", b"AwwwCHIMBridgeQuest\0"),
        field(b"VMAD", quest_script()),
        field(b"DNAM", pack("<HBBII", 0x0101, 50, 0, 0, 0)),
        field(b"NEXT"),
        field(b"ANAM", pack("<I", 1)),
        field(b"ALST", pack("<I", 0)),
        field(b"ALID", b"Player\0"),
        field(b"FNAM", pack("<I", 0x0200)),   # Allow a player reference reserved by another quest
        field(b"ALFR", pack("<I", PLAYER_FORM_ID)),
        field(b"VTCK", pack("<I", 0)),
        field(b"ALED"),
    ))

    quest = record(b"QUST", quest_fields, form_id=QUEST_FORM_ID)
    group = pack("<4sI4sIHHHH", b"GRUP", 24 + len(quest), b"QUST", 0, 0, 0, 0, 0)
    return record(b"TES4", header_fields, flags=0x200) + group + quest


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out", type=Path, required=True)
    output = parser.parse_args().out
    seq = output / "Seq"
    seq.mkdir(parents=True, exist_ok=True)
    (output / "AwwwCHIMBridge.esp").write_bytes(plugin_bytes())
    (seq / "AwwwCHIMBridge.seq").write_bytes(pack("<I", QUEST_FORM_ID))


if __name__ == "__main__":
    main()
