import json
from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "beta" / "game" / "Source" / "Scripts" / "AwwwChim4Bridge.psc"


def source_function(source: str, name: str) -> str:
    pattern = re.compile(
        rf"(?ims)^\s*(?:(?:String|Bool|Int|Float)\s+)?(?:Event|Function)\s+{re.escape(name)}\s*\([^\r\n]*\).*?^\s*End(?:Event|Function)\s*$"
    )
    match = pattern.search(source)
    if not match:
        raise AssertionError(f"Papyrus function/event {name} is missing")
    return match.group(0)


class AwwwChim4GameContractTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = SCRIPT.read_text(encoding="utf-8") if SCRIPT.exists() else ""

    def test_load_hook_registers_once_per_load(self):
        body = source_function(self.source, "OnChimGameLoaded")
        for event_name, handler in (
            ("Awww_SceneEnded", "OnAwwwSceneEnded"),
            ("CHIM_Plugin_awww_bridge_prove_actor", "OnProveActor"),
            ("CHIM_RouteAnswered", "OnRouteAnswered"),
        ):
            self.assertIn(f'UnregisterForModEvent("{event_name}")', body)
            self.assertIn(f'RegisterForModEvent("{event_name}", "{handler}")', body)
        self.assertIn("ResetForLoad()", body)
        self.assertLess(body.index("ResetForLoad()"), body.index("SKSE.GetPluginVersion"))

    def test_scene_event_keeps_legacy_actor_and_report_filters(self):
        body = source_function(self.source, "OnAwwwSceneEnded")
        for requirement in (
            'eventName != "Awww_SceneEnded"',
            'Game.IsPluginInstalled("Awww.esp")',
            'StringUtil.Find(strArg, "v=1;") != 0',
            "CleanBytes(strArg, 400)",
            "numArg >= 0.0 && numArg <= 3600.0",
            "IsEligibleNpc(who)",
            "originGeneration = loadGeneration",
            "CanRecordScenes()",
        ):
            self.assertIn(requirement, body)
        eligibility = source_function(self.source, "IsEligibleNpc")
        for requirement in ("who == Game.GetPlayer()", "who.IsDead()", "!who.Is3DLoaded()", 'Game.GetFormFromFile(0x00013794, "Skyrim.esm") as Keyword'):
            self.assertIn(requirement, eligibility)
        self.assertNotIn("GetDisplayName", body)
        self.assertIn("Int formId = who.GetFormID()", body)
        self.assertIn("String eventKey = NewEventKey()", body)
        self.assertIn('\\"form_id\\":', body)
        self.assertIn('\\"seconds\\":', body)
        self.assertIn('\\"report\\":\\"', body)
        self.assertIn('\\"event_key\\":\\"', body)
        self.assertIn('\\"marker\\":\\"', body)
        self.assertLess(body.index("CanRecordScenes()"), body.index("EnsureActorMarker("))
        self.assertLess(body.rindex("originGeneration != loadGeneration"), body.index("SubmitTouch("))

    def test_record_setting_is_a_no_write_gate(self):
        body = source_function(self.source, "CanRecordScenes")
        self.assertIn('CHIM_API.IsPluginEnabled("awww-bridge", "")', body)
        self.assertIn('CHIM_API.GetPluginSettingBool("awww-bridge", "record_scenes", True)', body)

    def test_touch_admission_has_one_same_key_retry_after_revalidation(self):
        body = source_function(self.source, "SubmitTouch")
        route_call = 'CHIM_API.CallRoute("awww-bridge", "POST", "touch", "", body, token)'
        self.assertEqual(body.count(route_call), 2)
        self.assertIn('String token = "touch-" + eventKey', body)
        self.assertGreaterEqual(body.count("CanRetryTouch(who, formId, marker, originGeneration)"), 2)
        checks = source_function(self.source, "CanRetryTouch")
        for requirement in (
            "originGeneration != loadGeneration",
            "CanRecordScenes()",
            "Game.GetFormEx(formId) as Actor",
            "verified != who",
            "ReadActorMarker(who) != marker",
        ):
            self.assertIn(requirement, checks)
        self.assertNotIn("RegisterForSingleUpdate", body)

    def test_saved_scene_witness_is_restored_and_its_route_fits_chim(self):
        queue = source_function(self.source, "QueueSaveWitness")
        self.assertIn(' + savedSceneKeys + ', queue)
        self.assertLess(queue.index('String body'), queue.index('CHIM_API.CallRoute'))
        self.assertIn("If originGeneration != loadGeneration", queue)
        answered = source_function(self.source, "OnRouteAnswered")
        self.assertIn('originGeneration == loadGeneration && token == timelineToken', answered)
        self.assertIn('CHIM_API.CallRoute("awww-bridge", "POST", "timeline", "", body, token)', self.source)
        self.assertIn("byteCount - 3584, 3584", self.source)
        self.assertIn("If timelineReady || timelineAttempts >= 5", self.source)
        witness = json.dumps({"keys": "a" * 3584}, separators=(",", ":"))
        envelope = {
            "type": "plugins.route",
            "playthrough_id": "0" * 36,
            "session_id": "0" * 36,
            "plugin_id": "awww-bridge",
            "method": "POST",
            "path": "timeline",
            "query": {},
            "body": witness,
            "token": "timeline-" + "a" * 32,
        }
        self.assertLessEqual(len(json.dumps(envelope, separators=(",", ":")).encode("ascii")), 4096)
        self.assertIn('0123456789abcdefABCDEF', source_function(self.source, 'IsHex32'))

    def test_touch_receipt_is_correlated_and_logs_only_fixed_status(self):
        body = source_function(self.source, "OnRouteAnswered")
        for requirement in (
            'CHIM_API.GetArgString(strArg, "plugin_id") != "awww-bridge"',
            'StringUtil.Substring(token, 0, 6) != "touch-"',
            "httpStatus == 0",
            'CHIM_API.GetArgString(body, "status")',
            'CHIM_API.GetArgInt(body, "event_id", 0)',
            'result == "recorded" || result == "duplicate"',
            'Debug.Trace("[AwwwChim4Bridge] touch accepted")',
            'Debug.Trace("[AwwwChim4Bridge] touch refused")',
            'Debug.Trace("[AwwwChim4Bridge] touch unconfirmed")',
        ):
            self.assertIn(requirement, body)
        self.assertNotIn("report", body)
        self.assertNotIn("GetDisplayName", body)
        self.assertNotIn('Debug.Trace(strArg', body)

    def test_proof_gates_on_recall_permission_and_reads_one_existing_marker(self):
        body = source_function(self.source, "OnProveActor")
        self.assertIn('CHIM_API.GetArgInt(strArg, "form_id", 0)', body)
        self.assertIn('CHIM_API.GetArgString(strArg, "challenge")', body)
        self.assertIn("IsDynamicRef(formId)", body)
        self.assertIn("Game.GetFormEx(formId) as Actor", body)
        self.assertEqual(body.count("ReadActorMarker(who)"), 1)
        self.assertEqual(body.count("CanRecallPrompts()"), 2)
        self.assertLess(body.index("CanRecallPrompts()"), body.index("ReadActorMarker(who)"))
        self.assertLess(body.rindex("CanRecallPrompts()"), body.index('CHIM_API.CallRoute("awww-bridge", "POST", "proof"'))
        self.assertIn("Actor verified = Game.GetFormEx(formId) as Actor", body)
        self.assertIn("verified != who", body)
        self.assertIn("originGeneration != loadGeneration", body)
        self.assertIn('\\"form_id\\":', body)
        self.assertIn('\\"challenge\\":\\"', body)
        self.assertIn('\\"marker\\":\\"', body)
        self.assertEqual(body.count('CHIM_API.CallRoute("awww-bridge", "POST", "proof"'), 1)
        self.assertIn('Debug.Trace("[AwwwChim4Bridge] proof refused")', body)
        self.assertNotIn("CanRecordScenes", body)
        self.assertNotIn("EnsureActorMarker", body)
        self.assertNotIn("CreateActorMarker", body)
        self.assertNotIn('\\"name\\":', body)

    def test_recall_setting_gate_is_independent_of_record_setting(self):
        body = source_function(self.source, "CanRecallPrompts")
        self.assertIn('CHIM_API.IsPluginEnabled("awww-bridge", "")', body)
        self.assertIn('CHIM_API.GetPluginSettingBool("awww-bridge", "recall_in_prompts", True)', body)
        self.assertNotIn("record_scenes", body)

    def test_ff_markers_commit_last_and_recheck_generation(self):
        body = source_function(self.source, "CreateActorMarker")
        self.assertIn("While index < 31", body)
        self.assertLess(body.index("While index < 31"), body.index("digits[31]"))
        self.assertIn("who.SetFactionRank(digits[31], lastRank)", body)
        self.assertIn("ReadActorMarker(who) != marker", body)
        self.assertIn("originGeneration != loadGeneration", body)
        self.assertIn("CanRecordScenes()", body)
        self.assertIn('Game.GetFormFromFile(0x00000820, "AwwwChim4Bridge.esp") as Faction', body)
        self.assertIn('Game.GetFormFromFile(0x00000801 + index, "AwwwChim4Bridge.esp") as Faction', body)

    def test_marker_read_precedes_lock_and_one_wait_rechecks_generation(self):
        event = source_function(self.source, "OnAwwwSceneEnded")
        ensure = source_function(self.source, "EnsureActorMarker")
        first_read = ensure.index("ReadActorMarker(who)")
        lock_check = ensure.index("If markerWriteInProgress")
        self.assertLess(first_read, lock_check)
        self.assertLess(ensure.index("markerWriteInProgress = True"), ensure.rindex("ReadActorMarker(who)"))
        self.assertEqual(event.count("Utility.Wait(0.1)"), 1)
        wait_at = event.index("Utility.Wait(0.1)")
        self.assertLess(wait_at, event.index("marker = ReadActorMarker(who)", wait_at))
        self.assertIn("originGeneration != loadGeneration", event[wait_at:])
        self.assertIn("CanRecordScenes()", event[wait_at:])
        self.assertIn('Debug.Trace("[AwwwChim4Bridge] touch refused")', event)

    def test_marker_lock_and_generation_reset_are_bounded(self):
        reset = source_function(self.source, "ResetForLoad")
        self.assertIn("loadGeneration += 1", reset)
        self.assertIn("markerWriteInProgress = False", reset)

    def test_bridge_does_not_use_legacy_ai_or_speech_fallbacks(self):
        for forbidden in (
            "AIAgentFunctions",
            "AwwwActorIdentity",
            "AwwwEstrusListener",
            "RequestTurn(",
            "SendContextEvent(",
            "SetActorState(",
        ):
            self.assertNotIn(forbidden, self.source)


if __name__ == "__main__":
    unittest.main()
