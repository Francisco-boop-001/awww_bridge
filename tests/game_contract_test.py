from hashlib import sha256
from pathlib import Path
from struct import pack, unpack, unpack_from
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
QUEST_FORM_ID = 0x01000800
MARKER_FORM_IDS = tuple(range(0x01000801, 0x0100080B))


def fields(payload):
    offset = 0
    while offset < len(payload):
        if offset + 6 > len(payload):
            raise ValueError("Truncated subrecord header")
        kind, size = unpack_from("<4sH", payload, offset)
        offset += 6
        end = offset + size
        if end > len(payload):
            raise ValueError(f"Truncated subrecord {kind!r}")
        yield kind, payload[offset:end]
        offset = end


def records(payload):
    offset = 0
    while offset < len(payload):
        if offset + 24 > len(payload):
            raise ValueError("Truncated record header")
        kind, size, flags, form_id = unpack_from("<4sIII", payload, offset)
        end = offset + 24 + size
        if end > len(payload):
            raise ValueError(f"Truncated record {kind!r}")
        yield kind, flags, form_id, payload[offset + 24:end]
        offset = end


def groups(payload, start):
    offset = start
    while offset < len(payload):
        kind, size, label, group_type = unpack_from("<4sI4sI", payload, offset)
        if kind != b"GRUP" or size < 24 or offset + size > len(payload):
            raise ValueError("Invalid group")
        yield label, group_type, payload[offset + 24:offset + size]
        offset += size


class GameContractTest(unittest.TestCase):
    def build(self, folder):
        out = Path(folder)
        result = subprocess.run(
            [sys.executable, str(ROOT / "scripts" / "build-game.py"), "--out", str(out)],
            capture_output=True, text=True, cwd=ROOT,
        )
        self.assertEqual(result.returncode, 0, result.stderr)
        return out

    def test_plugin_and_seq_are_deterministic_and_use_one_player_alias(self):
        with tempfile.TemporaryDirectory(dir=ROOT / "artifacts") as temp:
            first = self.build(Path(temp) / "first")
            second = self.build(Path(temp) / "second")
            esp = (first / "AwwwChim4Estrus.esp").read_bytes()
            other = (second / "AwwwChim4Estrus.esp").read_bytes()
            seq = (first / "SEQ" / "AwwwChim4Estrus.seq").read_bytes()
            other_seq = (second / "SEQ" / "AwwwChim4Estrus.seq").read_bytes()

        self.assertEqual(sha256(esp).digest(), sha256(other).digest())
        self.assertEqual(sha256(seq).digest(), sha256(other_seq).digest())
        tag, header_size, flags = unpack_from("<4sII", esp)
        self.assertEqual(tag, b"TES4")
        self.assertEqual(flags & 0x200, 0x200)
        header = dict(fields(esp[24:24 + header_size]))
        self.assertEqual(header[b"MAST"], b"Skyrim.esm\0")
        self.assertEqual(unpack("<fII", header[b"HEDR"])[1:], (16, 0x80E))

        top_groups = list(groups(esp, 24 + header_size))
        self.assertEqual([label for label, _, _ in top_groups], [b"QUST", b"FACT"])
        self.assertTrue(all(group_type == 0 for _, group_type, _ in top_groups))
        quest_records = list(records(top_groups[0][2]))
        self.assertEqual([(kind, form_id) for kind, _, form_id, _ in quest_records], [(b"QUST", i) for i in [QUEST_FORM_ID, 0x0100080B, 0x0100080C, 0x0100080D]])
        for (_, _, _, record), script in zip(quest_records[1:], (b"AwwwChim4EstrusField",b"AwwwChim4EstrusRehearsal",b"AwwwChim4EstrusPromises"), strict=True):
            data = dict(fields(record))
            self.assertEqual(unpack_from("<H", data[b"DNAM"])[0] & 1, 1)
            self.assertEqual(data[b"VMAD"], pack("<HHHH", 5, 2, 1, len(script))+script+bytes(3)+pack("<BHHH",2,0,0,0))
        quest = dict(fields(quest_records[0][3]))
        self.assertEqual(quest[b"EDID"], b"AwwwChim4EstrusQuest\0")
        self.assertEqual([value for kind, value in fields(quest_records[0][3]) if kind == b"ALID"], [b"Player\0"])
        self.assertEqual([value for kind, value in fields(quest_records[0][3]) if kind == b"ALFR"], [b"\x14\0\0\0"])
        vmad = quest[b"VMAD"]
        self.assertEqual(unpack_from("<HHH", vmad), (5, 2, 0))
        self.assertEqual(unpack_from("<BHHH", vmad, 6), (2, 0, 0, 1))
        self.assertEqual(unpack_from("<HhI", vmad, 13), (0, 0, QUEST_FORM_ID))
        self.assertEqual(unpack_from("<HHH", vmad, 21), (5, 2, 1))
        name_size = unpack_from("<H", vmad, 27)[0]
        self.assertEqual(vmad[29:29 + name_size], b"AwwwChim4EstrusListener")

        marker_records = list(records(top_groups[1][2]))
        self.assertEqual([(kind, form_id) for kind, _, form_id, _ in marker_records], [
            (b"FACT", marker_id) for marker_id in MARKER_FORM_IDS
        ])
        for index, (_, _, _, data) in enumerate(marker_records):
            marker = dict(fields(data))
            self.assertEqual(marker[b"EDID"], f"AwwwChim4EstrusActorMark{index:02d}\0".encode("ascii"))
            self.assertEqual(marker[b"DATA"], b"\x01\0\0\0")
        self.assertEqual(seq, pack("<4I", QUEST_FORM_ID, 0x0100080B, 0x0100080C, 0x0100080D))

    def test_source_owns_only_private_estrus_protocol_and_exact_actor_proof(self):
        scripts = ROOT / "game" / "Source" / "Scripts"
        listener = (scripts / "AwwwChim4EstrusListener.psc").read_text(encoding="utf-8")
        loader = (scripts / "AwwwChim4EstrusLoader.psc").read_text(encoding="utf-8")
        folded = listener.lower()
        loader_folded = loader.lower()

        for event in (
            "Estrus_Started", "Estrus_Ended", "ostim_thread_scenechanged",
            "ostim_actor_orgasm", "ostim_thread_end", "CHIM_RouteAnswered",
            "CHIM_PluginTurnResult", "CHIM_Plugin_awww_estrus_proof",
        ):
            self.assertIn(event.lower(), folded)
        for required in (
            'CallRoute("awww-estrus", "POST", "pulse"',
            'CallRoute("awww-estrus", "POST", "proof"',
            "CHIM_API.RequestTurn(",
            "Game.GetFormEx(",
            "who.IsChild()",
            "OActor.GetTimesClimaxed(targetActor)",
            "OThread.GetActors(",
            "ReadActorMark(",
            "lastCompletedActor",
            "lastCompletedRun",
        ):
            self.assertIn(required.lower(), folded)
        self.assertIn('Function OnChimGameLoaded() Global'.lower(), loader_folded)
        self.assertIn('CHIM_API.IsPluginEnabled("awww-estrus", "")'.lower(), loader_folded)
        self.assertIn("AwwwChim4Estrus.esp".lower(), loader_folded)
        self.assertNotIn("getdisplayname", folded)
        self.assertNotIn("sendcontextevent", folded)
        self.assertNotIn("setactorstate", folded)
        self.assertNotIn("comm.php", folded)

    def test_compiled_artifact_tree_contains_only_the_estrus_payload(self):
        data = ROOT / "artifacts" / "game" / "Data"
        self.assertTrue(data.is_dir(), "run scripts/compile-game.ps1 after build-game.py")
        relative = sorted(path.relative_to(data).as_posix() for path in data.rglob("*") if path.is_file())
        self.assertEqual(relative, [
            "AwwwChim4Estrus.esp",
            "SEQ/AwwwChim4Estrus.seq",
            "Scripts/AwwwChim4EstrusField.pex",
            "Scripts/AwwwChim4EstrusListener.pex",
            "Scripts/AwwwChim4EstrusLoader.pex",
            "Scripts/AwwwChim4EstrusPromises.pex",
            "Scripts/AwwwChim4EstrusRehearsal.pex",
        ])
        for path in (data / "Scripts").glob("*.pex"):
            bytecode = path.read_bytes()
            self.assertEqual(bytecode[:4], bytes.fromhex("FA57C0DE"))
            self.assertEqual(bytecode[6:8], b"\0\1")
            offset = 16
            header = []
            for _ in range(3):
                size = int.from_bytes(bytecode[offset:offset + 2], "big")
                offset += 2
                header.append(bytecode[offset:offset + size])
                offset += size
            self.assertEqual(header, [f"{path.stem}.psc".encode("ascii"), b"", b""])
            self.assertGreater(len(bytecode[offset:]), 0)
            lowered = bytecode.lower()
            self.assertNotIn(b"k:\\", lowered)
            self.assertNotIn(b"c:\\users\\", lowered)

    def test_compile_script_uses_offline_imports_and_never_game_data(self):
        script = (ROOT / "scripts" / "compile-game.ps1").read_text(encoding="utf-8").lower()
        self.assertIn("caprica", script)
        self.assertIn("--canonicalize", script)
        self.assertIn("psc_deps", script)
        self.assertIn('game\\compile-imports', script)
        self.assertIn('artifacts\\game', script)
        self.assertIn('join-path $dataroot "scripts"', script)
        self.assertNotIn(r"program files (x86)\\steam", script)
        self.assertNotIn(r"skyrim special edition\\data", script)



    def test_pex_header_canonicalization_removes_path_and_machine_identity(self):
        def field(value):
            return len(value).to_bytes(2, "big") + value

        header = b"\xfa\x57\xc0\xde\x03\x02\x00\x01" + bytes(8)
        bytecode = (
            header + field(b"K:\\private\\AwwwChim4EstrusListener.psc")
            + field(b"local-user") + field(b"local-host") + b"\x00\x01real-body"
        )
        with tempfile.TemporaryDirectory() as folder:
            scripts = Path(folder) / "Scripts"
            scripts.mkdir()
            pex = scripts / "AwwwChim4EstrusListener.pex"
            pex.write_bytes(bytecode)
            result = subprocess.run(
                [sys.executable, str(ROOT / "scripts" / "build-game.py"), "--canonicalize", str(scripts)],
                capture_output=True, text=True, cwd=ROOT,
            )
            self.assertEqual(result.returncode, 0, result.stderr)
            normalized = pex.read_bytes()

        self.assertEqual(normalized[:16], header)
        offset = 16
        fields_read = []
        for _ in range(3):
            size = int.from_bytes(normalized[offset:offset + 2], "big")
            offset += 2
            fields_read.append(normalized[offset:offset + size])
            offset += size
        self.assertEqual(fields_read, [b"AwwwChim4EstrusListener.psc", b"", b""])
        self.assertEqual(normalized[offset:], b"\x00\x01real-body")
        self.assertNotIn(b"K:\\\\private", normalized)
        self.assertNotIn(b"local-user", normalized)
        self.assertNotIn(b"local-host", normalized)
    def test_lifecycle_failures_are_bounded_and_terminal_dispatch_is_immutable(self):
        source = (ROOT / "game" / "Source" / "Scripts" / "AwwwChim4EstrusListener.psc").read_text(encoding="utf-8")

        def body(name, marker="Function"):
            start = source.index(f"{marker} {name}(")
            end = source.index("EndFunction" if marker == "Function" else "EndEvent", start)
            return source[start:end]

        attempt = body("AttemptPendingPulse")
        retry = body("SchedulePulseRetry")
        route = body("OnRouteAnswered", "Event")
        update = body("OnUpdate", "Event")
        terminal = body("BeginTerminal")
        ended = body("OnThreadEnded", "Event")
        queued = body("StartQueuedEncounter")

        self.assertIn("SchedulePulseRetry()", attempt)
        self.assertIn("retryAttempt >= 5", retry)
        self.assertIn("DropRun()", retry)
        self.assertIn("SchedulePulseRetry()", route)
        self.assertIn("reinitAttempts < 20", update)
        self.assertIn("!threadEndedSeen", update)
        self.assertIn("CanOperate()", queued)
        self.assertIn("hasQueuedActor = False", queued)
        self.assertIn("!terminalCommitted", terminal)
        self.assertNotIn("ScheduleAt(closeDue)", ended)
        self.assertIn("BeginTerminal(4)", ended)
        self.assertIn("ReadActorMark", ended)
        self.assertIn('CallRoute("awww-estrus", "POST", "outcome"', source)
        self.assertIn("ReadActorMark", body("SendOutcome"))
        self.assertIn("loadNonce", body("SendOutcome"))
        self.assertIn("Game.GetFormEx", body("SendOutcome"))
        self.assertIn("terminalAck", body("OnEstrusEnded", "Event"))
        self.assertIn("SendOutcome", route)
        self.assertNotIn("OActor.GetTimesClimaxed", ended)

    def test_deferred_claim_and_spoken_result_preserve_ticket_and_instance_rules(self):
        source = (ROOT / "game" / "Source" / "Scripts" / "AwwwChim4EstrusListener.psc").read_text(encoding="utf-8")

        def body(name, marker="Function"):
            start = source.index(f"{marker} {name}(")
            end = source.index("EndFunction" if marker == "Function" else "EndEvent", start)
            return source[start:end]

        handle = body("HandleTicket")
        turn = body("TurnEvidenceIsFresh")
        result = body("OnPluginTurnResult", "Event")
        ended = body("OnThreadEnded", "Event")
        sample = body("SampleThread")
        snapshot = body("TicketSnapshotIsFresh")
        submit = body("SubmitPulse")

        self.assertLess(handle.index("If turnOutstanding || receiptQueued"), handle.index("kind != \"cry\""))
        self.assertIn("StoreDeferred(ticket, kind", handle)
        self.assertNotIn("CheckDeferredAfterFreshPulse", source)
        self.assertNotIn("RequestTicketTurn", body("OnRouteAnswered", "Event"))
        self.assertIn("bindDue = 0.0", ended)
        self.assertIn("pollDue = 0.0", ended)
        self.assertIn("threadEndedSeen", sample)
        self.assertIn("threadEndedSeen", snapshot)
        self.assertIn("terminalMode == 3 && closeDue > 0.0", submit)
        self.assertNotIn("OThread.GetScene", turn)
        self.assertNotIn("OActor.GetTimesClimaxed", turn)
        self.assertIn("ReadActorMark", turn)
        self.assertIn("Game.GetFormEx", turn)
        self.assertIn("result == 1 && !TurnEvidenceIsFresh()", result)
        self.assertIn("reason = \"stale\"", result)
if __name__ == "__main__":
    unittest.main()
