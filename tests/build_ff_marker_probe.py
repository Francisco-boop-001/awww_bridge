"""Build a manual FF actor marker probe for a disposable Skyrim save."""
import argparse
from pathlib import Path
from struct import pack
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "game" / "plugin"))
from build_esp import field, record  # Reuse the bridge's Skyrim record encoding.


def probe_bytes():
    header = (
        field(b"HEDR", pack("<fII", 1.70, 2, 0x801))
        + field(b"CNAM", b"CHIM-Awww-dev\0")
        + field(b"MAST", b"Skyrim.esm\0")
        + field(b"DATA", bytes(8))
    )
    faction = record(
        b"FACT",
        field(b"EDID", b"AwwwFFMarkerProbeFaction\0")
        + field(b"DATA", pack("<I", 1))  # Hidden From NPC
        + field(b"CRVA", bytes(20))
        + field(b"VENV", bytes(12)),
        form_id=0x01000800,
    )
    group = pack("<4sI4sIHHHH", b"GRUP", 24 + len(faction), b"FACT", 0, 0, 0, 0, 0)
    return record(b"TES4", header, flags=0x200) + group + faction


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    output = parser.parse_args().output
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_bytes(probe_bytes())


if __name__ == "__main__":
    main()
