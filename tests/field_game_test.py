"""Exercise compiled AwwwChim4EstrusField branches, replacing engine natives with fixtures."""
import json
from pathlib import Path
import sys
import unittest

from listener_replay import Replay, listener


ROOT = Path(__file__).resolve().parents[1]
SCRIPT = "AwwwChim4EstrusField"
PEX = ROOT / f"artifacts/game/Data/Scripts/{SCRIPT}.pex"
if __name__ == "__main__" and sys.argv[1:2] == ["--pex"]:
    PEX = Path(sys.argv[2])
    del sys.argv[1:3]

PLAYER, SUBJECT, SCOUT, OTHER, CHILD = 0x14, -3692, 0x123, 0x124, 0x125
ROOM, OUTSIDE = -33000000, 0x202
GRANT = "b72a00452f30c991"


class Field(Replay):
    def __init__(self, compiled):
        defaults, self.types, self.code = compiled
        primitives = {"int": 0, "float": 0.0, "bool": False, "string": ""}
        self.fields = {name: value if value is not None else primitives.get(self.types[name].lower())
                       for name, value in defaults.items()}
        self.clock, self.epoch = 100.0, 0
        self.cells = {a: ROOM for a in (PLAYER, SUBJECT, SCOUT, OTHER, CHILD)}
        self.x = {PLAYER: 110.0, SUBJECT: 10.0, SCOUT: 20.0, OTHER: 30.0, CHILD: 40.0}
        self.cannot_see = {(OTHER, SUBJECT)}
        self.children, self.absent = {CHILD}, set()
        self.aliases, self.menu = {}, False
        self.active, self.marked, self.enabled, self.busy = True, True, True, False
        self.granted, self.pending, self.complete = True, True, True
        self.requests, self.steps, self.registrations, self.questions = [], [], [], []
        self.events = {}
        self.after_wait = lambda: None
        self.methods = {
            "getparentcell": self.cells.get,
            "getpositionx": self.x.get,
            "getpositiony": lambda who: 55.0,
            "getpositionz": lambda who: 10.0,
            "getdistance": lambda a, b: abs(self.x[a] - self.x[b]),
            "haslos": lambda a, b: (a, b) not in self.cannot_see,
            "is3dloaded": lambda a: a in self.cells and a not in self.absent,
            "ischild": lambda a: a in self.children,
            "isinterior": lambda cell: cell == ROOM,
        }
        self.native = {
            "registerformodevent": self.events.__setitem__,
            "unregisterformodevent": lambda event: self.events.pop(event, None),
            "registerforsingleupdate": lambda seconds: None,
            "unregisterforupdate": lambda: None,
            "registerinteractaction": self.register,
            "isinteractactionpending": lambda handler, req, step: handler is self and self.pending,
            "completeinteractaction": self.finish,
            "confirm": lambda who, text, token: self.questions.append((who, text, token)) is None,
            "getformfromfile": lambda ref, name: ref if name == "AwwwChim4Estrus.esp" else None,
            "getalias": lambda n: "listener" if n == 0 else None,
            "fieldowns": lambda who, run: self.active and self.marked and (who, run) == (SUBJECT, 7),
            "fieldmarked": lambda who, run: self.marked and (who, run) == (SUBJECT, 7),
            "fieldbusy": lambda: self.busy,
            "getformex": lambda ref: self.aliases.get(ref, ref),
            "getplayer": lambda: PLAYER,
            "getcurrentrealtime": lambda: self.clock,
            "randomint": self.next_epoch,
            "wait": self.wait, "waitmenumode": self.wait,
            "find": lambda s, part, start=0: s.find(part, start),
            "getlength": len, "getnthchar": lambda s, i: s[i],
            "ispluginenabled": lambda plugin, version: self.enabled,
            "isinputcaptured": lambda: self.menu,
            "isinmenumode": lambda: self.menu,
            "isdead": lambda: False, "isdisabled": lambda: False,
            "issneaking": lambda: False, "isdetectedby": lambda observer: True,
            "isindialoguewithplayer": lambda: False, "getdialoguetarget": lambda: None,
            "ismouthbusy": lambda who: False, "islocked": lambda who: False,
            "isanimationbusy": lambda who: False, "getpluginsettingint": lambda *args: 30,
            "isunconscious": lambda: False, "getsleepstate": lambda: 0,
            "isbleedingout": lambda: False, "isincombat": lambda: False,
            "getactorvalue": lambda key: 0.0,
            "getargstring": lambda data, key: json.loads(data).get(key, ""),
            "getargint": lambda data, key, default: json.loads(data).get(key, default),
            "getargbool": lambda data, key, default: json.loads(data).get(key, default),
            "callroute": self.route,
        }
        self.call("OnInit")

    def next_epoch(self, low, high):
        self.epoch += 1
        return self.epoch

    def register(self, handler, action, label, flags, item, *bounds):
        self.registrations.append((handler is self, action, flags, item, label))
        return 1

    def finish(self, handler, req, step, status, detail):
        self.steps.append((req, step, status, detail))
        self.pending = False
        return self.complete

    def route(self, plugin, method, path, query, data, token):
        assert (plugin, method, path, query) == ("awww-estrus", "POST", "field", "")
        body = json.loads(data)
        assert body["ref"] == SUBJECT and body["run"] == 7
        self.requests.append((body, token))
        return self.granted

    def wait(self, delay):
        self.clock += delay
        self.after_wait()

    def answer(self, op, ok=1, **extra):
        token = next(t for data, t in reversed(self.requests) if data["op"] == op)
        data = dict(plugin_id="awww-estrus", token=token, route_status=200, http_status=200,
                    body=json.dumps(dict(ok=ok, **extra)))
        self.call(self.events["CHIM_RouteAnswered"], "", json.dumps(data), 200.0, None)

    def start(self, seconds=3):
        self.call("Observe", SUBJECT, 7)
        self.answer("begin", seconds=seconds, w0=SCOUT, w1=OTHER, w2=CHILD,
                    w3=SUBJECT, w4=-1234, w5=SCOUT)

    def stop(self):
        self.active = False
        self.call("Stopped", SUBJECT, 7)

    def signal(self, action="keep_watch", who=SUBJECT, item=None):
        self.call("OnChimInteractAction", "request", 5, "awww_estrus:" + action, who, item, 0.0)

    def tick(self, cell=None):
        if cell is not None:
            self.cells.update({PLAYER: cell, SUBJECT: cell})
        self.clock += 2
        self.call("OnUpdate")

    def visit(self):
        self.tick(OUTSIDE)
        self.answer("left")
        self.tick(ROOM)
        self.answer("return", grant=GRANT)

    def choose(self, answer):
        actor, _, token = self.questions[-1]
        self.call(self.events["CHIM_Confirmed"], "", token, float(answer), actor)

    def ops(self, *selected):
        return [data["op"] for data, _ in self.requests if data["op"] in selected or not selected]

    def observers(self, op):
        return [data["observer"] for data, _ in self.requests if data["op"] == op]


class FieldGameTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.compiled = listener(PEX, SCRIPT)

    def make(self):
        return Field(self.compiled)

    def test_page_signals_are_load_run_and_sight_bound(self):
        for cause in ("ok", "wrong", "held", "blind", "reload", "different"):
            r = self.make()
            r.start()
            r.menu = True
            def release():
                if cause == "held": return
                r.menu = False
                if cause == "reload": r.call("ResetForLoad")
                if cause == "blind": r.cannot_see.add((SUBJECT, PLAYER))
            r.after_wait = release
            r.native["notification"] = lambda msg: None
            data = json.dumps(dict(op="keep_watch", run=8 if cause == "wrong" else 7, ref=OTHER if cause == "different" else SUBJECT))
            r.call(r.events["CHIM_Plugin_awww_estrus_control"], "", data, 0.0, None)
            self.assertEqual(r.ops("watch","stayed"), ["watch","stayed"] if cause == "ok" else [], cause)
            self.assertFalse(r.steps)

    def test_menu_shortcut_requires_a_steady_target_and_the_same_load(self):
        for case in ("ok","moving","reload","busy"):
            r = self.make()
            pending = []
            aim = [SCOUT]
            r.native["notification"] = lambda msg: None
            r.native["getcurrentcrosshairref"] = lambda: aim[0]
            r.methods["requestoption"] = lambda owner, op, target: pending.append((owner,op,target)) is None
            def change_target():
                if case == "moving": aim[0] = OTHER if aim[0] == SCOUT else SCOUT
                if case == "reload": r.call("ResetForLoad")
            r.after_wait = change_target
            r.menu = case == "busy"
            r.call(r.events["CHIM_Plugin_awww_estrus_control"], "", '{"op":"agreement"}', 0.0, None)
            self.assertEqual(pending, [(0x80D,"awww_estrus:agreement",SCOUT)] if case=="ok" else [], case)

    def test_owned_living_no_item_actions_register_on_init_load_and_ready(self):
        r = self.make()
        r.call("ResetForLoad")
        r.call(r.events["CHIM_InteractActionsReady"], "", "", 0.0, None)
        self.assertEqual(len(r.registrations), 6)
        for owned, action, flags, item, text in r.registrations:
            self.assertTrue(owned)
            self.assertIn(action, {"awww_estrus:keep_watch", "awww_estrus:give_space"})
            self.assertEqual((flags, item), (1, 2))
            self.assertNotIn("estrus", text.lower())

    def test_signal_and_positive_followup_are_different_facts(self):
        for action, move, expect in (("keep_watch", 110, ["watch", "stayed"]),
                                     ("give_space", 510, ["space", "distance"]),
                                     ("give_space", 110, ["space"]),
                                     ("keep_watch", 1400, ["watch"])):
            with self.subTest(action=action, move=move):
                r = self.make()
                r.start(seconds=4)
                r.after_wait = lambda: r.x.update({PLAYER: move})
                r.signal(action)
                r.signal(action)
                self.assertEqual([step[2] for step in r.steps], ["succeeded"])
                self.assertEqual(r.ops("watch", "stayed", "space", "distance"), expect)
                self.assertEqual(r.clock, 104.0)

    def test_plan_step_closes_immediately_but_both_samples_wait_for_free_controls(self):
        for control in ("isinputcaptured", "isinmenumode"):
            with self.subTest(control=control):
                r = self.make()
                r.start(seconds=3)
                r.native[control] = lambda: r.clock < 106.0
                samples = []
                send = r.native["callroute"]

                def log(*args):
                    samples.append((json.loads(args[4])["op"], r.clock))
                    return send(*args)

                def close():
                    self.assertEqual([step[2] for step in r.steps], ["succeeded"])
                    if r.clock <= 106.0:
                        self.assertEqual(samples, [])

                r.native["callroute"] = log
                r.after_wait = close
                r.signal()
                self.assertEqual(samples, [("watch", 106.0), ("stayed", 109.0)])

    def test_menu_movement_cannot_count_as_giving_space(self):
        r = self.make()
        r.start()
        r.native["isinputcaptured"] = lambda: r.clock < 101.0
        r.after_wait = lambda: r.x.update({PLAYER: 360.0})
        r.signal("give_space")
        self.assertEqual(r.ops("space", "distance"), ["space"])

    def test_initial_capture_timeout_releases_the_unobserved_choice(self):
        r = self.make()
        r.start()
        r.menu = True
        r.signal()
        self.assertEqual(r.ops("watch", "stayed"), [])
        self.assertEqual(len(r.steps), 1)
        self.assertAlmostEqual(r.clock, 115.0)
        r.menu = False
        r.pending = True
        r.call("OnChimInteractAction", "new", 1, "awww_estrus:give_space", SUBJECT, None, 0.0)
        self.assertEqual(r.ops("watch", "space"), ["space"])

    def test_control_wait_is_cancelled_on_load_stop_identity_cell_or_sight_change(self):
        for change in (lambda r: r.call("ResetForLoad"), lambda r: r.stop(),
                       lambda r: setattr(r, "marked", False), lambda r: r.aliases.update({SUBJECT: OTHER}),
                       lambda r: r.cells.update({PLAYER: OUTSIDE, SUBJECT: OUTSIDE}),
                       lambda r: r.cannot_see.add((SUBJECT, PLAYER)), lambda r: r.absent.add(SUBJECT)):
            r = self.make()
            r.start()
            r.native["isinputcaptured"] = lambda: r.clock < 101.0
            r.after_wait = lambda: change(r)
            r.signal()
            self.assertEqual(r.ops("watch", "stayed"), [])
            self.assertEqual(len(r.steps), 1)

    def test_recaptured_controls_invalidate_the_interval(self):
        for control in ("isinputcaptured", "isinmenumode"):
            for at in (101.0, 103.0):
                r = self.make()
                r.start()
                r.native[control] = lambda: at <= r.clock <= at + 0.5
                r.signal()
                self.assertEqual(r.ops("watch", "stayed"), ["watch"])

    def test_warning_checks_input_again_after_gathering_witnesses(self):
        for control in ("isinputcaptured", "isinmenumode"):
            r = self.make()
            r.start()
            r.stop()
            r.tick(OUTSIDE)
            r.answer("left")
            r.tick(ROOM)

            def captured(observer, visible):
                if observer == SCOUT:
                    r.native[control] = lambda: True
                return True

            r.methods["haslos"] = captured
            r.answer("return", grant=GRANT)
            self.assertEqual(r.questions, [])
            self.assertEqual(r.ops("displayed", "share"), [])

    def test_interrupted_sample_never_reports_abandonment_or_success(self):
        for change in (lambda r: r.cannot_see.add((SUBJECT, PLAYER)),
                       lambda r: r.cells.update({PLAYER: OUTSIDE}),
                       lambda r: setattr(r, "marked", False),
                       lambda r: r.stop(), lambda r: r.call("ResetForLoad")):
            r = self.make()
            r.start()
            r.after_wait = lambda: change(r)
            r.signal()
            self.assertEqual(r.ops("watch", "stayed", "distance"), ["watch"])

    def test_reject_stale_or_ineligible_step_and_lost_completion(self):
        for change in (lambda r: setattr(r, "pending", False), lambda r: setattr(r, "complete", False),
                       lambda r: r.aliases.update({SUBJECT: OTHER}), lambda r: r.children.add(SUBJECT),
                       lambda r: r.absent.add(SUBJECT), lambda r: r.cells.update({PLAYER: OUTSIDE}),
                       lambda r: r.cannot_see.add((SUBJECT, PLAYER)), lambda r: setattr(r, "marked", False),
                       lambda r: r.call("ResetForLoad"), lambda r: setattr(r, "enabled", False)):
            r = self.make()
            r.start()
            change(r)
            r.signal()
            self.assertEqual(r.ops("watch", "stayed"), [])
        for target, item in ((OTHER, None), (SUBJECT, 0x1234)):
            r = self.make()
            r.start()
            r.signal(who=target, item=item)
            self.assertEqual(r.ops("watch", "stayed"), [])

    def test_only_positive_per_observer_sight_at_each_event(self):
        r = self.make()
        r.start()
        self.assertEqual(r.observers("seen"), [SCOUT])
        r.call("Observe", SUBJECT, 7)
        self.assertEqual(r.observers("seen"), [SCOUT])
        r.cannot_see.clear()
        r.call("Observe", SUBJECT, 7)
        self.assertEqual(r.observers("seen"), [SCOUT, OTHER])
        r.cannot_see.add((SCOUT, SUBJECT))
        r.stop()
        r.stop()
        self.assertEqual(r.observers("saw_stop"), [OTHER])
        r = self.make()
        r.start()
        r.cannot_see.clear()
        r.stop()
        self.assertEqual(r.observers("saw_stop"), [SCOUT])

    def test_no_witness_for_missing_actor_visibility_or_wrong_cell(self):
        for change in (lambda r: r.absent.add(SCOUT), lambda r: r.x.update({SCOUT: 1500}),
                       lambda r: r.cells.update({SCOUT: OUTSIDE}), lambda r: r.children.add(SCOUT),
                       lambda r: r.aliases.update({SCOUT: OTHER}),
                       lambda r: r.methods.update(isunconscious=lambda a: a == SCOUT)):
            r = self.make()
            change(r)
            r.start()
            self.assertEqual(r.observers("seen"), [])

    def test_room_requires_joint_exit_and_return_to_same_vicinity(self):
        r = self.make()
        r.start()
        self.assertEqual(r.requests[0][0]["cell"], ROOM)
        r.stop()
        r.tick()
        r.cells[PLAYER] = OUTSIDE
        r.tick()
        r.tick(ROOM)
        self.assertEqual(r.ops("left", "return"), [])
        r.tick(OUTSIDE)
        r.answer("left")
        r.x[PLAYER] += 3000
        r.x[SUBJECT] += 3000
        r.tick(ROOM)
        self.assertEqual(r.ops("left", "return"), ["left"])
        r.x.update({PLAYER: 110.0, SUBJECT: 10.0})
        r.tick()
        r.tick()
        self.assertEqual(r.ops("left", "return"), ["left", "return"])
        r.answer("return", grant=GRANT)
        self.assertEqual(len(r.questions), 1)
        self.assertEqual(r.ops("displayed", "share"), [])

    def test_explicit_ack_only_to_current_witness_once(self):
        r = self.make()
        r.start()
        r.stop()
        r.cannot_see.clear()
        r.visit()
        r.choose(1)
        r.choose(1)
        r.tick()
        self.assertEqual(r.ops("displayed", "share"), ["displayed", "share"])
        self.assertEqual(r.observers("share"), [SCOUT])
        for data, token in r.requests:
            if data["op"] in ("displayed", "share"):
                self.assertEqual((data["cell"], data["grant"]), (ROOM, GRANT))

    def test_cancel_timeout_and_unavailable_ui_never_credit_current_visit(self):
        for answer in (0, -1):
            r = self.make()
            r.start()
            r.stop()
            r.visit()
            r.choose(answer)
            r.tick()
            self.assertEqual(r.ops("return", "displayed", "share"), ["return"])
            r.visit()
            self.assertEqual(len(r.questions), 2)

    def test_grant_and_final_approval_recheck_presence_and_scope(self):
        for change in (lambda r: setattr(r, "marked", False), lambda r: r.cells.update({PLAYER: OUTSIDE}),
                       lambda r: setattr(r, "busy", True), lambda r: setattr(r, "enabled", False),
                       lambda r: setattr(r, "clock", 300.0), lambda r: r.call("ResetForLoad")):
            r = self.make()
            r.start()
            r.stop()
            r.visit()
            change(r)
            r.choose(1)
            self.assertEqual(r.ops("displayed", "share"), [])
        r = self.make()
        r.start()
        r.stop()
        r.visit()
        r.cannot_see.add((SCOUT, PLAYER))
        r.choose(1)
        self.assertEqual(r.ops("displayed", "share"), ["displayed"])

    def test_client_never_creates_an_anchor_from_exterior_or_refused_departure(self):
        r = self.make()
        r.cells.update({PLAYER: OUTSIDE, SUBJECT: OUTSIDE})
        r.start()
        self.assertEqual(r.requests[0][0]["cell"], 0)
        r.stop()
        r.tick(ROOM)
        r.tick(OUTSIDE)
        self.assertEqual(r.ops("left", "return"), [])
        r = self.make()
        r.start()
        r.stop()
        r.tick(OUTSIDE)
        r.answer("left", ok=0)
        r.tick(ROOM)
        r.tick(OUTSIDE)
        self.assertEqual(r.ops("left", "return"), ["left"])

    def test_no_duplicate_or_late_grants_after_load_or_actor_change(self):
        for change in (lambda r: r.call("ResetForLoad"), lambda r: setattr(r, "marked", False),
                       lambda r: setattr(r, "menu", True), lambda r: r.cells.update({PLAYER: OUTSIDE})):
            r = self.make()
            r.start()
            r.stop()
            r.tick(OUTSIDE)
            r.answer("left")
            r.tick(ROOM)
            change(r)
            r.answer("return", grant=GRANT)
            self.assertEqual(r.questions, [])

    def test_last_pending_check_cannot_credit_a_signal_after_sight_is_lost(self):
        r = self.make()
        r.start()
        ownership = r.native["fieldowns"]
        checks = []

        def shifted(who, run):
            checks.append(run)
            if len(checks) == 2:
                r.cannot_see.add((SUBJECT, PLAYER))
            return ownership(who, run)

        r.native["fieldowns"] = shifted
        r.signal()
        self.assertEqual(r.ops("watch", "stayed"), [])
        self.assertNotIn("succeeded", [s[2] for s in r.steps])

    def test_no_credit_for_repositioning_subject_or_undetected_player(self):
        r = self.make()
        r.start()
        r.after_wait = lambda: r.x.update({SUBJECT: -300.0})
        r.signal("give_space")
        self.assertEqual(r.ops("space", "distance"), ["space"])
        r = self.make()
        r.start()
        r.methods["issneaking"] = lambda actor: actor == PLAYER
        r.methods["isdetectedby"] = lambda who, by: False
        r.signal()
        self.assertEqual(r.ops("watch", "stayed"), [])

    def test_disconnected_departure_cannot_flood_delayed_outcomes(self):
        r = self.make()
        r.start()
        r.stop()
        r.granted = False
        for _ in range(12):
            r.tick(OUTSIDE)
        self.assertEqual(r.ops("left", "return"), ["left"])

    def test_no_warning_while_occupied_or_when_recall_is_disabled(self):
        for change in (lambda r: r.native.update(ismouthbusy=lambda a: True),
                       lambda r: r.native.update(islocked=lambda a: True),
                       lambda r: r.native.update(isindialoguewithplayer=lambda: True),
                       lambda r: r.native.update(getpluginsettingint=lambda *a: 0),
                       lambda r: setattr(r, "busy", True)):
            r = self.make()
            r.start()
            r.stop()
            r.tick(OUTSIDE)
            r.answer("left")
            r.tick(ROOM)
            change(r)
            r.answer("return", grant=GRANT)
            self.assertEqual(r.questions, [])

    def test_wrong_sender_wrong_grant_or_late_acceptance_is_inert(self):
        r = self.make()
        r.start()
        r.stop()
        r.tick(OUTSIDE)
        r.answer("left")
        r.tick(ROOM)
        r.answer("return", grant='xxxx"xxx' * 2)
        self.assertEqual(r.questions, [])
        r = self.make()
        r.start()
        r.stop()
        r.visit()
        r.call(r.events["CHIM_Confirmed"], "", r.questions[0][2], 1.0, OTHER)
        r.call(r.events["CHIM_Confirmed"], "", "field-wrong-token", 1.0, SUBJECT)
        r.clock += 31
        r.choose(1)
        self.assertEqual(r.ops("displayed", "share"), [])

    def test_share_requires_both_invitation_and_acceptance_sight(self):
        r = self.make()
        r.start()
        r.stop()
        r.cannot_see.add((SCOUT, PLAYER))
        r.visit()
        self.assertIn("private", r.questions[0][1].lower())
        r.cannot_see.clear()
        r.choose(1)
        self.assertEqual(r.ops("displayed", "share"), ["displayed"])

    def test_late_stop_checks_are_not_current_observations(self):
        r = self.make()
        r.start()
        original = r.methods["haslos"]

        def slow(observer, visible):
            r.clock += 3
            return original(observer, visible)

        r.methods["haslos"] = slow
        r.stop()
        self.assertEqual(r.ops("saw_stop"), [])

    def test_no_actor_state_broadcast_turn_or_dialogue_interruption(self):
        for _, _, code in self.compiled[2].values():
            for op, params in code:
                if op in (23, 25):
                    name = params[0 if op == 23 else 1][0].lower()
                    self.assertNotIn(name, ("setactorstate", "sendcontextevent", "requestturn",
                                           "setlocked", "setmouthbusy", "beginoverride", "releaseactor",
                                           "getdisplayname", "say", "interruptcast", "moveto"))

    def test_ff_return_with_compiled_listener_pending_voice_and_delayed_result(self):
        # The alias and quest execute their actual PEX callbacks. Only the game
        # and CHIM natives are simulated. Keep the load marker across resolution.
        alias = Replay()
        alias.fields, alias.types, alias.code = listener(PEX.with_name("AwwwChim4EstrusListener.pex"))
        alias.call("ResetForLoad")
        alias.actor = SUBJECT
        alias.fields.update(initialized=True, dependenciesReady=True, activeRun=7, runCounter=7, loadNonce=33,
                            runActive=True, targetActor=SUBJECT, targetThread=5, latestScene=alias.scene,
                            confirmedCount=0, nextStep=1, pollDue=99.0)
        del alias.native["readactormark"]
        self.assertTrue(alias.call("WriteActorMark", SUBJECT, 33, 7))
        r = self.make()
        alias.methods["observe"] = lambda owner, actor, run: r.call("Observe", actor, run)
        alias.methods["stopped"] = lambda owner, actor, run: r.call("Stopped", actor, run)
        for name in ("fieldmarked", "fieldowns", "fieldbusy"):
            r.native[name] = lambda *args, method=name: alias.call(method, *args)
        alias.call("SubmitPulse", 0)
        alias.answer(ticket="a" * 32)
        r.answer("begin", seconds=3, w0=SCOUT)
        self.assertEqual(len(alias.turns), 1)
        alias.call("OnThreadEnded", "", "awww_estrus_33_7", 5.0, None)
        alias.answer()
        r.tick(OUTSIDE)
        alias.call("OnEstrusEnded", SUBJECT, True)
        self.assertEqual(alias.requests[-1][:2], ("outcome", {"run": 7, "ref": SUBJECT, "mode": 2}))
        # Both forms hear CHIM_RouteAnswered. Only the owner may claim the answer.
        outcome_token = alias.requests[-1][2]
        body = dict(plugin_id="awww-estrus", route_status=200, http_status=200, body='{"ok":1}')
        r.call(r.events["CHIM_RouteAnswered"], "", json.dumps(dict(body, token=outcome_token)), 200.0, None)
        alias.call("OnRouteAnswered", "", json.dumps(dict(body, token=r.requests[-1][1])), 200.0, None)
        self.assertIn(outcome_token, alias.fields["outcomeTokens"])
        r.answer("left")
        r.tick(ROOM)
        self.assertEqual(r.ops(), ["begin", "seen", "saw_stop", "left"])
        alias.answer()
        turn = dict(plugin_id="awww-estrus", event=alias.fields["turnEvent"], turn_id="t7")
        alias.call("OnPluginTurnResult", "", json.dumps(turn), 1.0, SUBJECT)
        self.assertEqual(alias.requests[-1][1]["result"], 1)
        alias.answer()
        self.assertFalse(alias.call("FieldBusy"))
        self.assertTrue(alias.call("FieldMarked", SUBJECT, 7))
        self.assertTrue(alias.call("OutcomeWasResolved", SUBJECT))
        r.tick()
        r.answer("return", grant=GRANT)
        r.choose(1)
        self.assertEqual(r.ops("displayed", "share"), ["displayed", "share"])
        self.assertEqual(len(alias.turns), 1)
        self.assertFalse(alias.fields["turnOutstanding"])


if __name__ == "__main__":
    unittest.main()
