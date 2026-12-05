"""Write the one-quest Skyrim plugin and its start-game sequence."""

import argparse
from pathlib import Path
from struct import pack

QUEST_FORM_ID = 0x01000800
ESTRUS_SEND_FORM_ID = 0x01000801
ESTRUS_MARKER_FORMS = range(0x01000802, 0x0100080C)
IDENTITY_QUEST_FORM = 0x0100080C
IDENTITY_MARKER_FORMS = range(0x0100080D, 0x0100082D)
PLAYER_FORM_ID = 0x14
FORM_VERSION = 44
ALIAS_SCRIPTS = (b"AwwwCHIMBridge", b"AwwwEstrusListener")


def field(tag, data=b""):
    return pack("<4sH", tag, len(data)) + data


def record(tag, data, *, flags=0, form_id=0):
    return pack("<4sIIIIHH", tag, len(data), flags, form_id, 0, FORM_VERSION, 0) + data


def group(tag, child):
    return pack("<4sI4sIHHHH", b"GRUP", 24 + len(child), tag, 0, 0, 0, 0, 0) + child


def quest_script():
    return b"".join((
        pack("<HHH", 5, 2, 0),                # VMAD version, object format, quest scripts
        pack("<BHHH", 2, 0, 0, 1),           # Bind version, stages, filename length, aliases
        pack("<HhI", 0, 0, QUEST_FORM_ID),    # Object format 2, alias 0 of this quest
        pack("<HHH", 5, 2, len(ALIAS_SCRIPTS)),  # Alias VMAD version, format, script count
        *(pack("<H", len(script)) + script + pack("<BH", 0, 0) for script in ALIAS_SCRIPTS),
    ))


def plugin_bytes():
    header_fields = b"".join((
        field(b"HEDR", pack("<fII", 1.70, 6 + len(ESTRUS_MARKER_FORMS) + len(IDENTITY_MARKER_FORMS), 0x82D)),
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
    script_name = b"AwwwActorIdentity"
    identity_vmad = (
        pack("<HHHH", 5, 2, 1, len(script_name)) + script_name + pack("<BH", 0, 0)
        + pack("<BHHH", 2, 0, 0, 0)
    )
    identity_quest = record(
        b"QUST",
        field(b"EDID", b"AwwwActorIdentityQuest\0")
        + field(b"VMAD", identity_vmad)
        + field(b"DNAM", pack("<HBBII", 0x0101, 50, 0, 0, 0))
        + field(b"NEXT")
        + field(b"ANAM", pack("<I", 0)),
        form_id=IDENTITY_QUEST_FORM,
    )
    send_enabled = record(b"GLOB", b"".join((
        field(b"EDID", b"AwwwEstrusSendEnabled\0"),
        field(b"FNAM", b"f"),
        field(b"FLTV", pack("<f", 0.0)),
    )), form_id=ESTRUS_SEND_FORM_ID)
    marker_names = [
        (f"AwwwEstrusActorMark{index}", form_id)
        for index, form_id in enumerate(ESTRUS_MARKER_FORMS)
    ] + [
        (f"AwwwPersistentActorMark{index}", form_id)
        for index, form_id in enumerate(IDENTITY_MARKER_FORMS)
    ]
    markers = b"".join(
        record(
            b"FACT",
            field(b"EDID", f"{name}\0".encode("ascii"))
            + field(b"DATA", pack("<I", 1))  # Hidden From NPC, no relations or AI roles.
            + field(b"CRVA", bytes(20))
            + field(b"VENV", bytes(12)),
            form_id=form_id,
        )
        for name, form_id in marker_names
    )
    return (
        record(b"TES4", header_fields, flags=0x200)
        + group(b"QUST", quest + identity_quest)
        + group(b"GLOB", send_enabled)
        + group(b"FACT", markers)
    )


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out", type=Path, required=True)
    output = parser.parse_args().out
    seq = output / "Seq"
    seq.mkdir(parents=True, exist_ok=True)
    (output / "AwwwCHIMBridge.esp").write_bytes(plugin_bytes())
    (seq / "AwwwCHIMBridge.seq").write_bytes(pack("<II", QUEST_FORM_ID, IDENTITY_QUEST_FORM))


if __name__ == "__main__":
    main()
