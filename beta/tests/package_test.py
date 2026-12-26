import importlib.util
import json
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from zipfile import ZipFile

MODULE = Path(__file__).resolve().parents[1] / "tools" / "build_package.py"
spec = importlib.util.spec_from_file_location("beta_package", MODULE)
package = importlib.util.module_from_spec(spec)
spec.loader.exec_module(package)


def mod(plugin, stem):
    loader = stem + "Loader" if plugin == "awww-estrus" else stem
    return {
        f"{stem}.esp": b"TES4",
        f"SEQ/{stem}.seq": b"\0\x08\0\x01",
        f"Scripts/{loader}.pex": b"\xfa\x57\xc0\xde",
        f"CHIM/Plugins/{plugin}/plugin.json": json.dumps({
            "id": plugin, "version": "0.2.0-beta.1", "load_script": loader,
        }).encode(),
    }


class BuildPackageTest(unittest.TestCase):
    def test_reproducible_bundle_preserves_owned_payloads(self):
        awww = mod("awww-bridge", "AwwwChim4Bridge")
        estrus = mod("awww-estrus", "AwwwChim4Estrus")
        bundle = package.combined(awww, estrus)
        self.assertEqual(bundle, awww | estrus)
        with TemporaryDirectory() as temp:
            first = Path(temp) / "first.zip"
            second = Path(temp) / "second.zip"
            self.assertEqual(package.write_zip(first, bundle), package.write_zip(second, bundle))
            self.assertEqual(package.read_mod(first), bundle)

    def test_peer_zip_cannot_supply_other_files_or_shadow_paths(self):
        awww = mod("awww-bridge", "AwwwChim4Bridge")
        estrus = mod("awww-estrus", "AwwwChim4Estrus")
        with self.assertRaisesRegex(ValueError, "Unexpected file"):
            package.combined(awww, estrus | {"Scripts/CHIM_API.pex": b"do not ship"})
        with self.assertRaisesRegex(ValueError, "collision"):
            package.combined(awww | {"Readme.md": b"first"}, estrus | {"README.md": b"second"})
        with TemporaryDirectory() as temp:
            zip_path = Path(temp) / "unsafe.zip"
            with ZipFile(zip_path, "w") as archive:
                archive.writestr("Data/../outside.dat", b"unsafe")
            with self.assertRaisesRegex(ValueError, "Unsafe archive path"):
                package.read_mod(zip_path)

    def test_pex_path_and_compiler_identity_are_removed(self):
        def field(value):
            return len(value).to_bytes(2, "big") + value

        header = b"\xfa\x57\xc0\xde\x03\x02\x00\x01" + bytes(8)
        bytecode = (
            header + field(b"K:\\private\\AwwwChim4Bridge.psc") + field(b"person")
            + field(b"computer") + b"\x00\x01real-body"
        )
        result = package.canonical_pex(bytecode, "Scripts/AwwwChim4Bridge.pex")
        self.assertEqual(result, header + field(b"AwwwChim4Bridge.psc") + bytes(4) + b"\x00\x01real-body")
        with self.assertRaisesRegex(ValueError, "Unmatched Papyrus"):
            package.canonical_pex(bytecode, "Scripts/Other.pex")
