from contextlib import contextmanager
import importlib.util
from pathlib import Path
import struct
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]
BUILD_SCRIPT = ROOT / "beta" / "game" / "build_esp.py"
ARTIFACT_ROOT = ROOT / "artifacts" / "awww-beta1-game"
QUEST_FORM_ID = 0x01000800
SCRIPT_NAME = b"AwwwChim4Bridge"
PEX_SAMPLE = b"\xfa\x57\xc0\xde" + b"synthetic pex for staging test"


def load_builder():
    if not BUILD_SCRIPT.exists():
        return None
    spec = importlib.util.spec_from_file_location("awww_chim4_game_builder", BUILD_SCRIPT)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def parse_fields(data: bytes):
    fields = {}
    offset = 0
    while offset < len(data):
        tag, size = struct.unpack_from("<4sH", data, offset)
        offset += 6
        fields[tag] = data[offset : offset + size]
        offset += size
    if offset != len(data):
        raise AssertionError("field parser did not end on a record boundary")
    return fields


def parse_form_record(data: bytes, offset: int):
    tag, size, flags, form_id, _vc, version, _unknown = struct.unpack_from("<4sIIIIHH", data, offset)
    end = offset + 24 + size
    return {
        "tag": tag,
        "flags": flags,
        "form_id": form_id,
        "version": version,
        "fields": parse_fields(data[offset + 24 : end]),
        "end": end,
    }


def parse_plugin(data: bytes):
    header = parse_form_record(data, 0)
    if header["tag"] != b"TES4":
        raise AssertionError("missing TES4 header")
    groups = {}
    offset = header["end"]
    while offset < len(data):
        if data[offset : offset + 4] != b"GRUP":
            raise AssertionError(f"unexpected top-level record at {offset}")
        size = struct.unpack_from("<I", data, offset + 4)[0]
        label = data[offset + 8 : offset + 12]
        child_end = offset + size
        child_offset = offset + 24
        records = []
        while child_offset < child_end:
            record = parse_form_record(data, child_offset)
            records.append(record)
            child_offset = record["end"]
        if child_offset != child_end:
            raise AssertionError(f"group {label!r} has an invalid child boundary")
        groups[label] = records
        offset = child_end
    return header, groups


class AwwwChim4PluginBinaryTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.builder = load_builder()

    @contextmanager
    def built_data(self):
        self.assertIsNotNone(self.builder, "beta/game/build_esp.py is missing")
        ARTIFACT_ROOT.mkdir(parents=True, exist_ok=True)
        with tempfile.TemporaryDirectory(prefix="plugin-test-", dir=ARTIFACT_ROOT) as temporary:
            root = Path(temporary)
            source_pex = root / "source.pex"
            source_pex.write_bytes(PEX_SAMPLE)
            data_dir = root / "Data"
            outputs = self.builder.build_data(data_dir, source_pex)
            yield data_dir, outputs

    def test_plugin_has_one_start_enabled_direct_script_quest_and_32_hidden_marker_factions(self):
        with self.built_data() as (data_dir, outputs):
            esp = data_dir / "AwwwChim4Bridge.esp"
            self.assertEqual(outputs[0], esp)
            header, groups = parse_plugin(esp.read_bytes())
            self.assertEqual(set(groups), {b"QUST", b"FACT"})
            self.assertEqual(len(groups[b"QUST"]), 1)
            self.assertEqual(len(groups[b"FACT"]), 32)
            self.assertEqual(header["fields"][b"HEDR"], struct.pack("<fII", 1.70, 35, 0x821))

            quest = groups[b"QUST"][0]
            self.assertEqual(quest["form_id"], QUEST_FORM_ID)
            fields = quest["fields"]
            self.assertEqual(fields[b"EDID"], b"AwwwChim4BridgeQuest\x00")
            self.assertEqual(fields[b"DNAM"], struct.pack("<HBBII", 0x0101, 50, 0, 0, 0))
            self.assertTrue(struct.unpack_from("<H", fields[b"DNAM"])[0] & 0x0001)
            expected_vmad = (
                struct.pack("<HHHH", 5, 2, 1, len(SCRIPT_NAME))
                + SCRIPT_NAME
                + struct.pack("<BH", 0, 0)
                + struct.pack("<BHHH", 2, 0, 0, 0)
            )
            self.assertEqual(fields[b"VMAD"], expected_vmad)
            self.assertNotIn(b"ALST", fields)
            self.assertNotIn(b"ALID", fields)

            factions = groups[b"FACT"]
            self.assertEqual({item["form_id"] for item in factions}, set(range(0x01000801, 0x01000821)))
            for item in factions:
                self.assertEqual(item["fields"][b"DATA"], struct.pack("<I", 1))
                self.assertEqual(len(item["fields"][b"CRVA"]), 20)
                self.assertEqual(len(item["fields"][b"VENV"]), 12)

    def test_sequence_contains_only_the_native_start_quest(self):
        with self.built_data() as (data_dir, outputs):
            seq = data_dir / "Seq" / "AwwwChim4Bridge.seq"
            self.assertEqual(outputs[1], seq)
            self.assertEqual(seq.read_bytes(), struct.pack("<I", QUEST_FORM_ID))

    def test_data_staging_copies_the_exact_valid_pex_and_no_chim_api_stub(self):
        with self.built_data() as (data_dir, outputs):
            pex = data_dir / "Scripts" / "AwwwChim4Bridge.pex"
            self.assertEqual(outputs[2], pex)
            self.assertEqual(pex.read_bytes(), PEX_SAMPLE)
            self.assertEqual(pex.read_bytes()[:4], b"\xfa\x57\xc0\xde")
            relative_files = {path.relative_to(data_dir).as_posix() for path in data_dir.rglob("*") if path.is_file()}
            self.assertEqual(
                relative_files,
                {"AwwwChim4Bridge.esp", "Seq/AwwwChim4Bridge.seq", "Scripts/AwwwChim4Bridge.pex"},
            )


if __name__ == "__main__":
    unittest.main()
