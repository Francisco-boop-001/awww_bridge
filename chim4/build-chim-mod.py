"""Write the CHIM mod folder: the one-quest AwwwBridgeChim.esp, its start-game sequence, the script and the plugin."""

import argparse
from pathlib import Path
from shutil import copy2, copytree, rmtree
from struct import pack
import sys

HERE = Path(__file__).resolve().parent
# Reuse the CHIM (Legacy) ESP writer's record helpers.
sys.path.insert(0, str(HERE.parent / "game" / "plugin"))
from build_esp import field, group, record  # noqa: E402

QUEST_FORM_ID = 0x01000800
SCRIPT = b"AwwwBridgeChim"
PLUGIN_ID = "awww-bridge"


def plugin_bytes():
    header = b"".join((
        field(b"HEDR", pack("<fII", 1.70, 2, 0x801)),
        field(b"CNAM", b"CHIM-Awww\0"),
        field(b"MAST", b"Skyrim.esm\0"),
        field(b"DATA", bytes(8)),
    ))
    # One quest script, no properties, no stage fragments and no aliases.
    vmad = pack("<HHHH", 5, 2, 1, len(SCRIPT)) + SCRIPT + pack("<BH", 0, 0) + pack("<BHHH", 2, 0, 0, 0)
    quest = record(
        b"QUST",
        field(b"EDID", b"AwwwBridgeChimQuest\0")
        + field(b"VMAD", vmad)
        + field(b"DNAM", pack("<HBBII", 0x0101, 50, 0, 0, 0))
        + field(b"NEXT")
        + field(b"ANAM", pack("<I", 0)),
        form_id=QUEST_FORM_ID,
    )
    return record(b"TES4", header, flags=0x200) + group(b"QUST", quest)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--out", type=Path, required=True, help="the mod folder to write, such as an MO2 mods folder")
    parser.add_argument("--pex", type=Path, required=True, help="AwwwBridgeChim.pex compiled from Scripts/Source")
    args = parser.parse_args()
    if args.pex.name != "AwwwBridgeChim.pex" or not args.pex.is_file():
        parser.exit(1, "Expected the compiled AwwwBridgeChim.pex\n")

    out = args.out
    (out / "Seq").mkdir(parents=True, exist_ok=True)
    (out / "Scripts" / "Source").mkdir(parents=True, exist_ok=True)
    (out / "AwwwBridgeChim.esp").write_bytes(plugin_bytes())
    (out / "Seq" / "AwwwBridgeChim.seq").write_bytes(pack("<I", QUEST_FORM_ID))
    copy2(args.pex, out / "Scripts" / "AwwwBridgeChim.pex")
    copy2(HERE / "Scripts" / "Source" / "AwwwBridgeChim.psc", out / "Scripts" / "Source" / "AwwwBridgeChim.psc")
    target = out / "CHIM" / "Plugins" / PLUGIN_ID
    if target.exists():
        rmtree(target)
    copytree(HERE / "CHIM" / "Plugins" / PLUGIN_ID, target)
    print(out)


if __name__ == "__main__":
    main()
