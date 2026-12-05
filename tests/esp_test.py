from hashlib import sha256
from pathlib import Path
from struct import unpack, unpack_from
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]


def fields(payload):
    offset = 0
    while offset < len(payload):
        kind, size = unpack_from("<4sH", payload, offset)
        offset += 6
        end = offset + size
        if end > len(payload):
            raise ValueError(f"Truncated subrecord {kind!r}")
        yield kind, payload[offset:end]
        offset = end


class EspTest(unittest.TestCase):
    def test_player_alias_quest_and_seq(self):
        (ROOT / "artifacts").mkdir(exist_ok=True)
        with tempfile.TemporaryDirectory(dir=ROOT / "artifacts") as folder:
            first = self.generate(Path(folder) / "first")
            second = self.generate(Path(folder) / "second")

        self.assertEqual(tuple(map(sha256_bytes, first)), tuple(map(sha256_bytes, second)))
        esp, seq = first
        tag, header_size, flags = unpack_from("<4sII", esp)
        self.assertEqual(tag, b"TES4")
        self.assertEqual(flags & 0x200, 0x200)
        group_start = 24 + header_size
        header = list(fields(esp[24:group_start]))
        self.assertEqual([value for kind, value in header if kind == b"MAST"], [b"Skyrim.esm\0"])
        self.assertAlmostEqual(unpack_from("<f", dict(header)[b"HEDR"])[0], 1.70)
        self.assertEqual(dict(header)[b"CNAM"], b"CHIM-Awww-dev\0")
        self.assertEqual(unpack("<fII", dict(header)[b"HEDR"])[1:], (48, 0x82D))

        tag, size, label, group_type = unpack_from("<4sI4sI", esp, group_start)
        self.assertEqual((tag, label, group_type), (b"GRUP", b"QUST", 0))
        glob_group = group_start + size
        quest_start = group_start + 24
        tag, size, _, form_id = unpack_from("<4sIII", esp, quest_start)
        self.assertEqual(tag, b"QUST")
        self.assertEqual(form_id, 0x01000800)
        identity_start = quest_start + 24 + size

        quest = list(fields(esp[quest_start + 24:identity_start]))
        self.assertEqual([value for kind, value in quest if kind == b"ALID"], [b"Player\0"])
        self.assertEqual([value for kind, value in quest if kind == b"ALFR"], [b"\x14\0\0\0"])
        quest = dict(quest)
        self.assertEqual(quest[b"EDID"], b"AwwwCHIMBridgeQuest\0")
        self.assertEqual(unpack("<I", quest[b"ALST"]), (0,))
        quest_flags, priority = unpack_from("<HB", quest[b"DNAM"])
        self.assertEqual(quest_flags & 0x101, 0x101)
        self.assertEqual(priority, 50)

        vmad = quest[b"VMAD"]
        self.assertEqual(unpack_from("<HHH", vmad), (5, 2, 0))
        self.assertEqual(unpack_from("<BHHH", vmad, 6), (2, 0, 0, 1))
        self.assertEqual(unpack_from("<HhI", vmad, 13), (0, 0, form_id))
        self.assertEqual(unpack_from("<HHH", vmad, 21), (5, 2, 2))
        script_start = 27
        for script in (b"AwwwCHIMBridge", b"AwwwEstrusListener"):
            script_size, = unpack_from("<H", vmad, script_start)
            script_end = script_start + 2 + script_size
            self.assertEqual(vmad[script_start + 2:script_end], script)
            self.assertEqual(unpack_from("<BH", vmad, script_end), (0, 0))
            script_start = script_end + 3
        self.assertEqual(script_start, len(vmad))

        tag, size, flags, form_id = unpack_from("<4sIII", esp, identity_start)
        self.assertEqual((tag, flags, form_id), (b"QUST", 0, 0x0100080C))
        self.assertEqual(identity_start + 24 + size, glob_group)
        identity = dict(fields(esp[identity_start + 24:glob_group]))
        self.assertEqual(identity[b"EDID"], b"AwwwActorIdentityQuest\0")
        identity_vmad = identity[b"VMAD"]
        self.assertEqual(unpack_from("<HHHH", identity_vmad), (5, 2, 1, 17))
        self.assertEqual(identity_vmad[8:25], b"AwwwActorIdentity")
        self.assertEqual(unpack("<BHBHHH", identity_vmad[25:]), (0, 0, 2, 0, 0, 0))
        self.assertEqual(unpack_from("<H", identity[b"DNAM"])[0] & 0x101, 0x101)

        tag, size, label, group_type = unpack_from("<4sI4sI", esp, glob_group)
        self.assertEqual((tag, label, group_type), (b"GRUP", b"GLOB", 0))
        faction_group = glob_group + size
        glob_start = glob_group + 24
        tag, size, flags, form_id = unpack_from("<4sIII", esp, glob_start)
        self.assertEqual((tag, flags, form_id), (b"GLOB", 0, 0x01000801))
        self.assertEqual(glob_start + 24 + size, faction_group)
        self.assertEqual(dict(fields(esp[glob_start + 24:faction_group])), {
            b"EDID": b"AwwwEstrusSendEnabled\0",
            b"FNAM": b"f",
            b"FLTV": bytes(4),
        })
        tag, size, label, group_type = unpack_from("<4sI4sI", esp, faction_group)
        self.assertEqual((tag, label, group_type), (b"GRUP", b"FACT", 0))
        self.assertEqual(faction_group + size, len(esp))
        offset = faction_group + 24
        marker_records = [(0x01000802 + i, f"AwwwEstrusActorMark{i}") for i in range(10)]
        marker_records += [(0x0100080D + i, f"AwwwPersistentActorMark{i}") for i in range(32)]
        for marker_id, name in marker_records:
            tag, size, flags, form_id = unpack_from("<4sIII", esp, offset)
            self.assertEqual((tag, flags, form_id), (b"FACT", 0, marker_id))
            end = offset + 24 + size
            self.assertEqual(list(fields(esp[offset + 24:end])), [
                (b"EDID", f"{name}\0".encode("ascii")),
                (b"DATA", b"\x01\0\0\0"),
                (b"CRVA", bytes(20)),
                (b"VENV", bytes(12)),
            ])
            offset = end
        self.assertEqual(offset, len(esp))
        self.assertEqual(unpack("<II", seq), (0x01000800, 0x0100080C))

    def test_ff_marker_probe_contains_only_a_hidden_faction(self):
        (ROOT / "artifacts").mkdir(exist_ok=True)
        with tempfile.TemporaryDirectory(dir=ROOT / "artifacts") as folder:
            path = Path(folder) / "AwwwFFMarkerProbe.esp"
            build = subprocess.run(
                [sys.executable, str(ROOT / "tests/build_ff_marker_probe.py"), str(path)],
                capture_output=True, text=True, cwd=ROOT,
            )
            self.assertEqual(build.returncode, 0, build.stderr)
            esp = path.read_bytes()

        tag, header_size, flags, form_id = unpack_from("<4sIII", esp)
        self.assertEqual((tag, flags, form_id), (b"TES4", 0x200, 0))
        group_start = 24 + header_size
        header = dict(fields(esp[24:group_start]))
        self.assertEqual(set(header), {b"HEDR", b"CNAM", b"MAST", b"DATA"})
        self.assertEqual(header[b"MAST"], b"Skyrim.esm\0")
        self.assertEqual(unpack("<fII", header[b"HEDR"])[1:], (2, 0x801))
        tag, group_size, label, group_type = unpack_from("<4sI4sI", esp, group_start)
        self.assertEqual((tag, label, group_type), (b"GRUP", b"FACT", 0))
        self.assertEqual(group_start + group_size, len(esp))
        faction_start = group_start + 24
        tag, size, flags, form_id = unpack_from("<4sIII", esp, faction_start)
        self.assertEqual((tag, flags, form_id), (b"FACT", 0, 0x01000800))
        self.assertEqual(faction_start + 24 + size, len(esp))
        self.assertEqual(list(fields(esp[faction_start + 24:])), [
            (b"EDID", b"AwwwFFMarkerProbeFaction\0"),
            (b"DATA", b"\x01\0\0\0"),
            (b"CRVA", bytes(20)),
            (b"VENV", bytes(12)),
        ])

    def generate(self, output):
        build = subprocess.run(
            [sys.executable, str(ROOT / "game/plugin/build_esp.py"), "--out", str(output)],
            capture_output=True, text=True, cwd=ROOT,
        )
        self.assertEqual(build.returncode, 0, build.stderr)
        return (
            (output / "AwwwCHIMBridge.esp").read_bytes(),
            (output / "Seq/AwwwCHIMBridge.seq").read_bytes(),
        )


def sha256_bytes(data):
    return sha256(data).digest()
