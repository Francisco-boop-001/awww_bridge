"""Replay the promise quest bytecode with deterministic substitutes for the game and CHIM."""
from pathlib import Path
import json
import sys
import unittest
from listener_replay import Replay, listener

PATH = Path(sys.argv.pop(1)) if len(sys.argv) > 1 and not sys.argv[1].startswith("-") else None
FIELDS, TYPES, CODE = listener(PATH, "AwwwChim4EstrusPromises")


class Quest(Replay):
    def __init__(self):
        self.code, self.fields, self.types = CODE, FIELDS.copy(), TYPES
        self.fields["epoch"] = 0  # VM default for the uninitialized Int.
        self.clock, self.days = 15.0, 1.0
        self.captured, self.menu = False, False
        self.cell, self.person, self.door = 0x5167, 0x13483, 0x8891
        self.enabled, self.eligible, self.pending, self.busy, self.sight = True, True, True, False, True
        self.audience = [20, self.person]
        self.prompts, self.receipts, self.sent, self.messages, self.actions = [], [], [], [], []
        self.methods = {
            "getparentcell": lambda ref: self.cell, "getnumrefs": lambda ref, kind: 1 if kind == 29 else len(self.audience),
            "getnthref": lambda ref, i, kind: self.door if kind == 29 else self.audience[i],
            "getactorvalue": lambda ref, key: 0, "getdistance": lambda ref, other: 65,
            "haslos": lambda ref, other: self.sight,
        }
        self.native = {
            "getplayer": lambda: 20, "getalias": lambda i: 7, "fieldbusy": lambda: self.busy,
            "getformfromfile": lambda ref, plugin: ref, "getformex": lambda ref: ref, "getdisplayname": lambda: "Linn",
            "getname": lambda: "Smithy", "randomint": lambda a,b: 13, "getcurrentgametime": lambda: self.days, "floor": int, "getcurrentrealtime": lambda: self.clock,
            "ispluginenabled": lambda *a: True, "getpluginsettingbool": lambda *a: self.enabled, "is3dloaded": lambda: True,
            "isanimationbusy": lambda who: False, "isdead": lambda: False, "isdisabled": lambda: False, "ischild": lambda: False, "isincombat": lambda: False,
            "getcurrentscene": lambda: None, "isinterior": lambda: True, "isattached": lambda: True,
            "isbleedingout": lambda: False, "isunconscious": lambda: False, "getsleepstate": lambda: 0,
            "getthreadid": lambda a: -1, "ismouthbusy": lambda a: False, "islocked": lambda a: False,
            "gethostilesnearplayer": lambda r: 0, "getmodname": lambda idx: "Skyrim.esm", "rightshift": lambda a,b: a >> b,
            "logicaland": lambda a,b: a & b, "getbaseobject": lambda: 10, "gettype": lambda: 29, "getlength": len,
            "find": lambda s,q,start: s.find(q,start), "getnthchar": lambda s,i: s[i], "substring": lambda s,i,n: s[i:i+n],
            "registerformodevent": lambda *a: None, "registerforsingleupdate": lambda *a: None, "unregisterforupdate": lambda: None,
            "registerinteractaction": lambda handler, action,*a: self.actions.append(action) or 1,
            "unregisterinteractaction": lambda *a: True, "isinteractactionpending": lambda *a: self.pending,
            "completeinteractaction": lambda *a: self.receipts.append(a) or self.eligible,
            "getargstring": lambda data,key: json.loads(data).get(key,""), "getargint": lambda data,key,n: json.loads(data).get(key,n),
            "confirm": lambda who,prompt,token: self.prompts.append((who,prompt,token)) is None,
            "notification": self.messages.append, "messagebox": self.messages.append,
            "callroute": lambda plugin,method,path,query,body,token: self.sent.append((path,json.loads(body),token)) is None,
            "wait": lambda secs: setattr(self,"clock",self.clock + secs),
            "isinputcaptured": lambda: self.captured, "isinmenumode": lambda: self.menu,
            "waitmenumode": lambda secs: setattr(self,"clock",self.clock + secs),
        }
        self.call("OnInit")

    def select(self, op="agreement"):
        self.call("OnChimInteractAction", "request", 1, "awww_estrus:"+op, self.person, None, 0.0)

    def answer(self, status="ask", topic="door", n=-1):
        answer = dict(status=status, topic=topic, ticket="c"*32, task="none", minute=1440)
        packet = dict(token=self.sent[n][2], plugin_id="awww-estrus", http_status=200, route_status=200, body=json.dumps(answer))
        self.call("OnRouteAnswered", "", json.dumps(packet), 200.0, None)

    def confirm(self, value=1.0, sender=None):
        self.call("OnConfirmed", "", self.prompts[-1][2], value, self.person if sender is None else sender)


class PromiseQuestTests(unittest.TestCase):
    def test_chooser_claim_is_not_consent(self):
        for op in ["agreement","task","cancel_agreement","follow_up"]:
            q = Quest()
            self.assertIn("awww_estrus:"+op, q.actions)
            q.select(op)
            self.assertEqual(len(q.receipts),1)
            self.assertEqual(q.sent[0][:2], ("promises", dict(op=op, ref=q.person, cell=q.cell, source="Skyrim.esm",
                             door=q.door if op == "follow_up" else 0, ticket="", answer=-1)))
            q.answer()
            self.assertEqual(len(q.sent),1)
            self.assertLessEqual(len(q.prompts[0][1]),200)
            if op == "task":
                self.assertIn("uninstall",q.prompts[0][1].lower())
            q.confirm(0.0)  # CHIM can also send 0 when no confirmation window ever opened.
            q.confirm()
            self.assertEqual(len(q.sent),1)
            q.select(op)
            self.assertEqual(len(q.sent),2)
            self.assertEqual(q.sent[-1][1]["answer"],-1)

    def test_confirm_waits_for_both_interact_and_game_menus(self):
        q = Quest()
        q.captured = q.menu = True
        def close(seconds):
            self.assertEqual(q.prompts, [])
            q.clock += seconds
            if q.captured:
                q.captured = False
            else:
                q.menu = False
        q.native["waitmenumode"] = close
        q.select()
        q.answer()
        self.assertFalse(q.captured or q.menu)
        self.assertEqual(len(q.prompts), 1)
        q.confirm()
        self.assertEqual(q.sent[-1][1]["answer"], 1)

    def test_focus_wait_expires_and_does_not_commit_or_reopen(self):
        for mode in ["captured", "menu"]:
            q = Quest()
            setattr(q,mode,True)
            q.select()
            q.answer()
            self.assertEqual(q.prompts, [])
            self.assertGreater(q.clock,15)
            self.assertLessEqual(q.clock,25.5)
            setattr(q,mode,False)
            q.answer()
            self.assertEqual(q.prompts, [])
            self.assertEqual(len(q.sent),1)
            q.select()
            self.assertEqual(len(q.sent),2)

    def test_focus_wait_revalidates_the_original_offer(self):
        for change in ["load","door","sight","cell","busy","disabled","clock","ticket","expired","actor"]:
            q = Quest()
            q.captured = True
            def interrupt(seconds):
                q.clock += seconds
                q.captured = False
                if change == "load":
                    q.call("ResetForLoad")
                elif change == "door":
                    q.door += 1
                elif change == "sight":
                    q.sight = False
                elif change == "cell":
                    q.cell += 1
                elif change == "busy":
                    q.busy = True
                elif change == "disabled":
                    q.enabled = False
                elif change == "clock":
                    q.days += 1
                elif change == "ticket":
                    q.fields["ticket"] = "d"*32
                elif change == "expired":
                    q.clock += 40
                elif change == "actor":
                    q.native["getformex"] = lambda ref: None
            q.native["waitmenumode"] = interrupt
            q.select("follow_up")
            q.answer()
            self.assertEqual(q.prompts, [],change)
            self.assertEqual(len(q.sent),1,change)

    def test_unshown_control_never_refuses_a_proposal(self):
        for queued in [False,True]:
            q = Quest()
            def cannot_open(actor, prompt, token):
                if queued:
                    q.call("OnConfirmed","",token,0.0,actor)
                return queued
            q.native["confirm"] = cannot_open
            q.select("decline_agreement")
            q.answer()
            self.assertEqual(len(q.sent),1)
            self.assertEqual(q.fields["phase"],0)
            q.select()
            self.assertEqual(len(q.sent),2)

    def test_recheck_before_showing_the_prompt(self):
        for field, value in [("menu",True),("days",2.0),("sight",False)]:
            q = Quest()
            def name():
                setattr(q,field,value)
                return "Linn"
            q.native["getdisplayname"] = name
            q.select()
            q.answer()
            self.assertEqual(q.prompts, [],field)

    def test_declining_proposal_requires_positive_confirmation(self):
        for value in [1.0,0.0,-1.0]:
            q = Quest()
            self.assertIn("awww_estrus:decline_agreement",q.actions)
            q.select("decline_agreement")
            q.answer()
            self.assertIn("decline",q.prompts[0][1].lower())
            q.confirm(value)
            self.assertEqual(len(q.sent),2 if value == 1.0 else 1)
            if value == 1.0:
                self.assertEqual(q.sent[-1][1]["op"],"agreement")
                self.assertEqual(q.sent[-1][1]["answer"],0)

    def test_non_interact_entry_still_requires_the_same_consent(self):
        q = Quest()
        self.assertFalse(q.call("RequestOption","foreign:task",q.person))
        q.busy = True
        self.assertFalse(q.call("RequestOption","awww_estrus:task",q.person))
        self.assertEqual(q.sent,[])
        q.busy = False
        self.assertTrue(q.call("RequestOption","awww_estrus:task",q.person))
        self.assertEqual(q.sent[0][1]["answer"],-1)
        self.assertEqual(q.receipts,[])
        q.answer()
        q.confirm()
        self.assertEqual(q.sent[-1][1]["answer"],1)

    def test_rejected_claim_and_ineligible_actor(self):
        for field in ["eligible", "pending", "enabled", "busy", "sight"]:
            q = Quest()
            setattr(q,field,field=="busy")
            q.select()
            self.assertEqual(q.sent, [], field)

    def test_reset_wrong_sender_moved_door_lost_sight_and_new_encounter(self):
        for change in ["load","sender","door","cell","busy","timeout","sight","interleaved_load"]:
            q = Quest()
            q.select("follow_up")
            q.answer()
            if change == "load":
                q.call("ResetForLoad")
            elif change == "door":
                q.door += 1
            elif change == "cell":
                q.cell += 1
            elif change == "busy":
                q.busy = True
            elif change == "timeout":
                q.clock += 46
            elif change == "sight":
                q.sight = False
            elif change == "interleaved_load":
                q.native["wait"] = lambda sec: q.call("ResetForLoad")
            q.confirm(sender=21 if change == "sender" else q.person)
            self.assertEqual(len(q.sent),1,change)

    def test_stale_chim_clock_and_no_note_on_refusal(self):
        q = Quest()
        q.select()
        q.days += 1
        q.answer()
        self.assertEqual(q.prompts, [])
        q = Quest()
        q.select("follow_up")
        q.answer()
        q.confirm(0.0)
        q.answer("door_note")
        self.assertFalse(any("Field note" in line for line in q.messages))

    def test_occupied_room_is_not_a_quiet_meeting(self):
        q = Quest()
        q.select("follow_up")
        q.answer(topic="meeting")
        q.audience.append(1221)
        q.confirm()
        self.assertEqual(len(q.sent),1)

    def test_successful_quiet_meeting_and_settings_revocation(self):
        q = Quest()
        q.select("follow_up")
        q.answer(topic="meeting")
        q.confirm()
        q.answer("meeting_note", topic="meeting")
        self.assertEqual(len(q.messages),1)
        self.assertIn("quiet room",q.messages[0])
        q = Quest()
        q.select("task")
        q.answer()
        q.enabled = False
        q.call("OnSettings","","promises",1.0,None)
        q.confirm()
        self.assertEqual(len(q.sent),1)

    def test_one_note_after_accepted_physical_check_only(self):
        q = Quest()
        q.select("follow_up")
        q.answer()
        q.confirm()
        self.assertEqual(q.sent[-1][1]["answer"],1)
        self.assertEqual(q.sent[-1][1]["ticket"],"c"*32)
        self.assertGreaterEqual(q.clock,17)
        self.assertEqual(q.messages,[])
        q.answer("door_note")
        q.answer("door_note")
        self.assertEqual(len(q.messages),1)
        self.assertIn("door",q.messages[0].lower())


if __name__ == "__main__":
    unittest.main()
