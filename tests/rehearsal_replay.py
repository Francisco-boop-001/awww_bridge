"""Deterministic native stand-ins exercise the compiled quest. This does not simulate Papyrus scheduling or navmesh."""
import json
from pathlib import Path
import sys
import unittest

from listener_replay import Replay, listener

PATH = Path(sys.argv.pop(1)) if len(sys.argv) > 1 and not sys.argv[1].startswith("-") else None
FIELDS, TYPES, CODE = listener(PATH, "AwwwChim4EstrusRehearsal")


def signed(number):
    return ((number + 0x80000000) & 0xffffffff) - 0x80000000


class Drill(Replay):
    def __init__(self):
        self.fields, self.types, self.code = FIELDS.copy(), TYPES, CODE
        self.captured = self.menu = self.speaking = False
        self.clock, self.scene, self.thread, self.held = 10.0, False, -1, False
        self.person, self.where, self.point, self.distance, self.sight = 0x13483, 0x1000, 0x2354, 920.0, True
        self.prompt, self.sent, self.steps, self.receipts, self.actions, self.notes = [], [], [], [], [], []
        self.valid, self.complete, self.enabled = True, True, True
        self.methods = {
            "getparentcell": lambda who: self.where,
            "getdistance": lambda who, other: self.distance if other == self.point else 120.0,
            "getdisplayname": lambda who: "Arch" if who == self.point else "Linn",
            "haslos": lambda who, other: self.sight,
        }
        self.native = {
            "getplayer": lambda: 20, "getalias": lambda slot: 12,
            "getformfromfile": lambda number, name: self if number == 0x80c else number,
            "getformex": lambda value: value, "fieldbusy": lambda: self.scene, "canoperate": lambda: True,
            "getthreadid": lambda who: self.thread, "getav": lambda stat: int(self.held),
            "getcurrentscene": lambda: None, "gethostilesnearplayer": lambda r: 0, "is3dloaded": lambda: True,
            "getsleepstate": lambda: 0, "getsitstate": lambda: 0, "ispluginenabled": lambda *a: self.enabled,
            "logicaland": lambda a, b: signed(a & b), "getbaseobject": lambda: 11, "abs": abs,
            "getlength": len, "find": lambda text, item, start: text.find(item, start),
            "getnthchar": lambda text, index: text[index], "randomint": lambda lo, hi: 13,
            "getcurrentrealtime": lambda: self.clock,
            "registerformodevent": lambda *a: None, "registerforsingleupdate": lambda t: None,
            "unregisterforupdate": lambda: None, "notification": self.notes.append,
            "registerinteractaction": lambda owner, key, label, flags, item, *a: self.actions.append((key, flags, item)) or 1,
            "isinteractactionpending": lambda *a: self.valid,
            "completeinteractaction": lambda *a: self.steps.append(a) is None and self.complete,
            "completerequest": lambda *a: self.receipts.append(a) is None,
            "confirm": lambda *a: self.prompt.append(a) is None,
            "getargstring": lambda data, key: json.loads(data).get(key, ""),
            "getargint": lambda data, key, fallback: json.loads(data).get(key, fallback),
            "callroute": lambda plugin, method, path, query, packet, token:
                self.sent.append((path, json.loads(packet), token)) is None,
        }
        for name in ["isdead", "ischild", "isincombat", "isdisabled", "isonmount", "isbleedingout",
                     "islocked", "isanimationbusy", "ismouthbusy", "isunconscious"]:
            self.native[name] = lambda *a: False
        self.native["isinputcaptured"] = lambda: self.captured
        self.native["isinmenumode"] = lambda: self.menu
        self.native["ismouthbusy"] = lambda who: self.speaking
        for axis in "xyz":
            self.native["getposition" + axis] = lambda: 12.0
        self.call("OnInit")

    def propose(self, actor=None):
        raw = json.dumps(dict(choice="offer", drill_ref=str(self.person), drill_guide=str(self.person),
                              drill_spot="0", drill_key="a"*32))
        self.call("OnChimAction", "id", "Rendezvous", actor or self.person, None, 0.0, raw)

    def accept(self, result=1):
        self.call("OnConfirmed", "", self.prompt[-1][2], float(result), None)

    def answer(self, state, **extra):
        body = json.dumps(dict(accepted=1, state=state, **extra))
        wire = json.dumps(dict(token=self.sent[-1][2], plugin_id="awww-estrus", http_status=200, route_status=200, body=body))
        self.call("OnRouteAnswered", "", wire, 200.0, None)

    def interact(self, obj=None, op="drill_mark"):
        self.call("OnChimInteractAction", "request", 1, "awww_estrus:" + op, obj or self.point, None, 0.0)

    def offered(self):
        self.propose()
        self.accept()
        self.answer("mark", key="a"*32)

    def walk(self):
        self.offered()
        self.interact()
        self.answer("confirm", walk="b"*32)
        self.accept()

    def permit(self, target=None):
        return self.call("CanWalk", self.person, target or self.point, "b"*32)


class CompiledRendezvous(unittest.TestCase):
    def test_proposal_and_walk_confirmations_wait_for_controls(self):
        q = Drill()
        q.speaking = True
        q.propose()
        self.assertFalse(q.prompt, 'wait while the proposing companion is speaking')
        q.speaking = False
        q.call("OnUpdate")
        self.assertEqual(len(q.prompt), 1)
        q.accept()
        q.answer("mark", key="a"*32)
        q.captured = True
        q.interact()
        q.answer("confirm", walk="b"*32)
        self.assertEqual(len(q.prompt), 1, 'Interact still owns focus')
        q.captured, q.menu = False, True
        q.clock += 2
        q.call("OnUpdate")
        self.assertEqual(len(q.prompt), 1)
        q.menu = False
        q.call("OnUpdate")
        self.assertEqual(len(q.prompt), 2)
        q.accept()
        self.assertEqual(q.sent[-1][1]["op"], "go")

    def test_closing_after_timeout_reload_or_lost_target_never_authorizes_a_walk(self):
        for edge in ("timeout", "reload", "room", "interrupt", "hold"):
            q = Drill()
            q.offered()
            q.captured = True
            q.interact()
            q.answer("confirm", walk="b"*32)
            if edge == "timeout": q.clock += 33
            if edge == "reload": q.call("ResetForLoad")
            if edge == "room": q.where += 1
            if edge == "interrupt": q.call("InterruptPractice")
            if edge == "hold": q.held = True
            q.captured = False
            q.call("OnUpdate")
            self.assertEqual(len(q.prompt), 1, edge)
            self.assertFalse(q.permit())
            self.assertNotIn("go", [b["op"] for _,b,_ in q.sent])

    def test_player_decisions_and_native_eligibility_gate_every_order(self):
        q = Drill()
        self.assertEqual(q.actions, [("awww_estrus:drill_mark", 4, 2), ("awww_estrus:drill_stop", 1, 2)])
        q.propose(q.person + 1)
        self.assertEqual(q.receipts[-1][1], "skipped")
        q.propose()
        self.assertFalse(q.sent)
        q.accept(0)
        self.assertEqual(q.sent[-1][1]["op"], "decline")
        q.offered()
        q.interact(op="keep_watch")
        self.assertFalse(q.steps)
        q.valid = False
        q.interact()
        self.assertFalse(q.steps)
        q.valid, q.complete = True, False
        q.interact()
        self.assertEqual(q.sent[-1][1]["op"], "accept")
        q.complete = True
        q.interact(-123)
        self.assertEqual(q.steps[-1][3], "skipped")
        q.interact()
        self.assertEqual(q.sent[-1][1]["op"], "mark")
        q.answer("confirm", walk="b"*32)
        self.assertIn("Linn", q.prompt[-1][1])
        self.assertIn("Arch", q.prompt[-1][1])
        self.assertFalse(q.permit())
        q.accept(0)
        self.assertEqual(q.sent[-1][1]["op"], "abort")
        self.assertFalse(q.permit())

    def test_lost_acceptance_mark_and_revision_cancel_only_the_held_keys(self):
        for edge in ("accept", "mark", "revise"):
            q = Drill()
            q.propose()
            q.accept()
            expected = {"a"*32}
            if edge != "accept":
                q.answer("mark", key="a"*32)
                if edge == "mark":
                    q.interact()
                else:
                    raw = json.dumps(dict(choice="revise", drill_ref=str(q.person), drill_guide=str(q.person),
                                          drill_spot="0", drill_key="c"*32))
                    q.call("OnChimAction", "id", "Rendezvous", q.person, None, 0.0, raw)
                    q.accept()
                    expected.add("c"*32)
            q.clock += 9
            q.call("OnUpdate")
            cancellations = [b for _, b, _ in q.sent if b["op"] == "cancel"]
            self.assertEqual(expected, {b["key"] for b in cancellations}, edge)
            self.assertTrue(all(b["ref"] == q.person for b in cancellations))
            self.assertFalse(q.permit())
            self.assertFalse(q.fields["agreement"])

    def test_quick_mark_still_needs_the_right_agreement_and_separate_allow(self):
        q = Drill()
        q.offered()
        q.call("PanelPractice","drill_mark","b"*32,q.point)
        self.assertEqual(q.sent[-1][1]["op"],"accept")
        q.call("PanelPractice","drill_mark","a"*32,q.point)
        self.assertEqual(q.sent[-1][1]["op"],"mark")
        q.answer("confirm",walk="c"*32)
        self.assertFalse(q.permit())
        self.assertIn("Arch",q.prompt[-1][1])
        q.accept()
        self.assertEqual(q.sent[-1][1]["op"],"go")
        q.call("PanelPractice","drill_stop","a"*32,q.person)
        self.assertEqual(q.sent[-1][1]["op"],"cancel")
        self.assertFalse(q.steps)

    def test_orphaned_walk_can_only_be_cancelled_after_connection_recovers(self):
        q = Drill()
        q.propose()
        q.accept()
        q.native["callroute"] = lambda *a: False
        q.clock += 9
        q.call("OnUpdate")
        self.assertFalse(q.fields["agreement"])
        self.assertEqual(q.sent[-1][1]["op"], "accept")
        q.native["callroute"] = lambda plugin, method, path, query, packet, token: q.sent.append((path, json.loads(packet), token)) is None
        for op, key, target in [("drill_mark","a"*32,q.point), ("drill_stop","invalid",q.person),
                                ("drill_stop","a"*32,None)]:
            q.call("PanelPractice",op,key,target)
            self.assertEqual(q.sent[-1][1]["op"], "accept")
        q.call("PanelPractice","drill_stop","a"*32,q.person)
        self.assertEqual(q.sent[-1][1],dict(op="cancel",key="a"*32,ref=q.person))
        self.assertFalse(q.fields["agreement"])
        self.assertFalse(q.permit())
        self.assertNotIn("go", [b["op"] for _,b,_ in q.sent])
        self.assertNotIn("ended",q.notes[-1])
        q.answer("clear")
        self.assertIn("ended",q.notes[-1])

    def test_unrelated_actor_recovery_reports_no_cancellation_and_can_retry(self):
        q = Drill()
        q.call("PanelPractice","drill_stop","a"*32,q.person+1)
        body = json.dumps(dict(accepted=0, state=""))
        wire = json.dumps(dict(token=q.sent[-1][2], plugin_id="awww-estrus", http_status=200, route_status=200, body=body))
        q.call("OnRouteAnswered", "", wire, 200.0, None)
        self.assertIn("Check the selected companion",q.notes[-1])
        self.assertFalse(q.fields["agreement"])
        self.assertFalse(q.permit())
        q.call("PanelPractice","drill_stop","a"*32,q.person)
        q.answer("clear")
        self.assertIn("ended",q.notes[-1])

    def test_authorization_is_fresh_exact_and_single_use(self):
        q = Drill()
        q.walk()
        self.assertEqual(q.sent[-1][1]["op"], "go")
        self.assertFalse(q.permit(q.point + 1))
        for attr, bad in [("held", True), ("thread", 1), ("scene", True), ("enabled", False), ("distance", 90.0),
                          ("distance", 4200.0), ("where", 0x1001), ("clock", 90.0)]:
            old = getattr(q, attr)
            setattr(q, attr, bad)
            self.assertFalse(q.permit(), attr)
            setattr(q, attr, old)
        self.assertTrue(q.permit())
        self.assertFalse(q.permit())
        q.call("InterruptPractice")
        self.assertEqual(q.sent[-1][1]["op"], "abort")
        self.assertFalse(q.permit())
        q.walk()
        q.call("ResetForLoad")
        self.assertFalse(q.permit())

    def test_a_late_receipt_uses_the_two_real_arrival_samples(self):
        q = Drill()
        q.walk()
        self.assertTrue(q.permit())
        q.answer("walking")
        q.distance = 190.0
        q.clock += 1
        q.call("OnUpdate")
        self.assertEqual(q.sent[-1][1]["op"], "poll")
        q.sight = False
        q.clock += 1.1
        q.call("OnUpdate")
        q.distance, q.sight = 610.0, True
        q.answer("inspect")
        sample1 = q.sent[-1][1]
        self.assertEqual((sample1["n"], sample1["near"], sample1["visible"]), (1, 1, 1))
        q.answer("again")
        q.clock += 1.4
        q.call("OnUpdate")
        sample2 = q.sent[-1][1]
        self.assertEqual((sample2["n"], sample2["near"], sample2["visible"]), (2, 1, 0))
        q.answer("blind")
        self.assertIn("revise", q.notes[-1])
        q.interact(q.person, "drill_stop")
        self.assertEqual(q.sent[-1][1]["op"], "cancel")

    def test_an_observed_moved_object_prompts_a_new_agreement(self):
        q = Drill()
        q.walk()
        q.fields.update(phase="confirmed", pending="", walk="")
        q.native["getpositionx"] = lambda: 500.0
        q.call("OnUpdate")
        self.assertEqual(q.sent[-1][1]["op"], "changed")
        q.answer("changed")
        self.assertIn("revise", q.notes[-1])

    def test_both_must_leave_then_return_to_the_identical_object(self):
        q = Drill()
        q.walk()
        q.fields.update(phase="proven", pending="", walk="")
        q.call("OnUpdate")
        self.assertNotEqual(q.sent[-1][1]["op"], "left")
        q.where = 0x1001
        q.call("OnUpdate")
        self.assertEqual(q.sent[-1][1]["op"], "left")
        q.answer("left")
        q.where = 0x1000
        q.call("OnUpdate")
        self.assertEqual(q.sent[-1][1]["op"], "back")
        q.answer("back")
        q.interact(q.point + 1)
        self.assertEqual(q.steps[-1][3], "skipped")
        q.interact()
        self.assertEqual(q.sent[-1][1]["op"], "mark")


if __name__ == "__main__":
    unittest.main()
