"""Probe compiled Skyrim PEX branches with deterministic stand-ins for native calls.
Covers the alias and attached quest handlers. Unknown instructions fail. No real game or VM scheduling.
"""
from pathlib import Path
from struct import unpack
import json
import unittest


def listener(path=None, script="AwwwChim4EstrusListener"):
    path = Path(path) if path else Path(__file__).resolve().parents[1] / f"artifacts/game/Data/Scripts/{script}.pex"
    with path.open("rb") as stream:
        read = stream.read
        u8 = lambda: read(1)[0]
        u16 = lambda: unpack(">H", read(2))[0]
        string = lambda: read(u16()).decode()
        assert read(4) == bytes.fromhex("FA57C0DE")
        read(12)
        assert string() == script + ".psc"
        assert string() == string() == ""
        names = [string() for _ in range(u16())]
        name = lambda: names[u16()]
        if u8():
            read(8)
            for _ in range(u16()):
                read(7)
                read(2 * u16())
        read(3 * u16())
        assert u16() == 1
        assert name() == script
        read(14)
        def value():
            kind = u8()
            if kind == 1:
                return (name(),)
            return [lambda: None, None, name, lambda: unpack(">i", read(4))[0],
                    lambda: unpack(">f", read(4))[0], lambda: bool(u8())][kind]()
        fields, types, functions = {}, {}, {}
        for _ in range(u16()):
            key, typ = name(), name()
            read(4)
            types[key], fields[key] = typ, value()
        assert u16() == 0 and u16() == 1 and name() == ""
        for _ in range(u16()):
            fn = name()
            read(9)
            args = {name(): name() for _ in range(u16())}
            temps = {name(): name() for _ in range(u16())}
            code = []
            for _ in range(u16()):
                op = u8()
                nargs = (0,3,3,3,3,3,3,3,3,3,2,2,2,2,2,3,3,3,3,3,1,2,2,3,2,3,1,3,3,3,2,2,3,3,4,4)[op]
                operands = [value() for _ in range(nargs)]
                if 23 <= op <= 25:
                    operands.extend(value() for _ in range(value()))
                code.append((op, operands))
            functions[fn.lower()] = (args, temps, code)
        assert read(1) == b""
        return fields, types, functions


FIELDS, TYPES, CODE = listener()


class Replay:
    def __init__(self):
        self.clock = 100.0
        self.scene = "Estrus_Tentacle01_S41"
        self.count = 0
        self.actor = 0x13483
        self.mark = 1
        self.marks = {}
        self.requests = []
        self.turns = []
        self.fields = FIELDS.copy()
        self.events = []
        self.methods = {
            'resetforload': lambda owner: self.events.append(('reset', owner)),
            'interruptpractice': lambda owner: self.events.append(('interrupt', owner)),
            'observe': lambda owner, actor, run: self.events.append(('observe', owner, actor, run)),
            'stopped': lambda owner, actor, run: self.events.append(('stopped', owner, actor, run)),
        }
        self.native = {
            "isinputcaptured": lambda: False, "ismouthbusy": lambda who: False,
            "islocked": lambda who: False, "gethostilesnearplayer": lambda *args: 0,
            "canoperate": lambda: True, "iseligibleactor": lambda who: who is not None,
            "ownsthread": lambda: True, "readactormark": lambda actor, nonce: self.mark,
            "matchesset": lambda scene: scene.lower().startswith("estrus_tentacle01_"),
            "getformex": lambda ref: ref,
            "getformfromfile": lambda number, plugin: number,
            "isinfaction": lambda faction: (self.actor, faction) in self.marks,
            "removefromfaction": lambda faction: self.marks.pop((self.actor, faction), None),
            "addtofaction": lambda faction: self.marks.setdefault((self.actor, faction), 0),
            "getfactionrank": lambda faction: self.marks.get((self.actor, faction), -2),
            "setfactionrank": lambda faction, rank: self.marks.__setitem__((self.actor, faction), rank),
            "is3dloaded": lambda: True, "getmetadata": lambda data: [data],
            "getactors": lambda data: [self.actor], "getscene": lambda thread: self.scene,
            "gettimesclimaxed": lambda who: self.count, "getcurrentrealtime": lambda: self.clock,
            "registerforsingleupdate": lambda delay: None,
            "getargstring": lambda data, key: json.loads(data).get(key, ""),
            "getargint": lambda data, key, default: json.loads(data).get(key, default),
            "callroute": lambda plugin, method, path, query, body, token:
                self.requests.append((path, json.loads(body), token)) is None,
            "requestturn": lambda *args: self.turns.append(args) is None,
            "wait": lambda delay: None, "safewiretoken": lambda token: True,
            "safereason": lambda reason: True,
        }
        self.call("ResetForLoad")
        self.fields.update(initialized=True, dependenciesReady=True, activeRun=1, runCounter=1, loadNonce=33,
            runActive=True, targetActor=self.actor, targetThread=5, latestScene=self.scene,
            confirmedCount=0, nextStep=1, pollDue=99.0)

    def call(self, name, *params):
        key = name.lower()
        if key in self.native:
            return self.native[key](*params)
        args, temps, code = getattr(self, 'code', CODE)[key]
        env = dict.fromkeys(temps) | dict(zip(args, params, strict=True)) | {"self": self}
        def resolve(arg):
            if not isinstance(arg, tuple):
                return arg
            var = arg[0]
            return env[var] if var in env else self.fields[var]
        i = 0
        for _ in range(3000):
            if i == len(code):
                return None
            op, p = code[i]
            i += 1
            if op == 26:
                return resolve(p[0])
            if 20 <= op <= 22:
                if op == 20 or bool(resolve(p[0])) == (op == 21):
                    i += p[-1] - 1
                continue
            if op in (23, 25):
                dest = p[2][0]
                target = p[0 if op == 23 else 1][0]
                # Synthetic actors are represented by their signed form numbers.
                if op == 23 and target.lower() in getattr(self, 'methods', {}) and resolve(p[1]) is not self:
                    result = self.methods[target.lower()](resolve(p[1]), *map(resolve, p[3:]))
                elif op == 23 and target.lower() == "getformid":
                    result = resolve(p[1])
                else:
                    result = self.call(target, *map(resolve, p[3:]))
            elif op == 33:
                array, index, elem = map(resolve, p)
                array[index] = elem
                continue
            else:
                if op == 34:
                    p = [p[1], p[0], *p[2:]]
                dest = p[0][0]
                a, b, c = (list(map(resolve, p[1:])) + [None, None])[:3]
                if op == 14:
                    kind = (args | temps).get(dest, getattr(self, 'types', TYPES).get(dest, "")).lower()
                    result = {"int": int, "float": float, "string": str, "bool": bool}.get(kind, lambda v: v)(a)
                elif op == 34:
                    result = a.index(b, c) if b in a[c:] else -1
                elif op == 30:
                    kind = (args | temps).get(dest, getattr(self, 'types', TYPES).get(dest, "")).lower()
                    result = [{"int[]": 0, "string[]": ""}.get(kind)] * a
                elif op == 15 and isinstance(a, str) and isinstance(b, str):
                    result = a.lower() == b.lower()
                else:
                    result = {1: lambda: a+b, 2: lambda: a+b, 3: lambda: a-b, 4: lambda: a-b,
                        5: lambda: a*b, 6: lambda: a*b, 7: lambda: int(a/b), 8: lambda: a/b, 9: lambda: a%b, 10: lambda: not a, 11: lambda: -a, 13: lambda: a,
                        15: lambda: a==b, 16: lambda: a<b, 17: lambda: a<=b, 18: lambda: a>b,
                        19: lambda: a>=b, 27: lambda: str(a)+str(b), 31: lambda: len(a), 32: lambda: a[b]}[op]()
            (self.fields if dest in self.fields else env)[dest] = result
        raise AssertionError(f"Unbounded callback {name}")

    def answer(self, index=-1, status=200, ticket=""):
        path, packet, token = self.requests[index]
        body = dict(accepted=1, step=packet.get("step", 0), kind="cry", ticket=ticket, wait=5)
        data = dict(plugin_id="awww-estrus", token=token, route_status=status, http_status=status, body=json.dumps(body))
        self.call("OnRouteAnswered", "", json.dumps(data), float(status), None)

    def stop(self):
        self.call("OnThreadEnded", "", "awww_estrus_33_1", 5.0, None)


class CompiledCallbacks(unittest.TestCase):
    def test_gameplay_boundaries(self):
        r = Replay()
        self.assertTrue(r.call("FieldBusy"))
        self.assertTrue(r.call("FieldOwns", r.actor, 1))
        self.assertFalse(r.call("FieldOwns", r.actor, 2))
        self.assertFalse(r.call("FieldOwns", r.actor+1, 1))
        r.call("SubmitPulse", 0)
        r.answer()
        self.assertIn(('observe', 0x80B, r.actor, 1), r.events)
        r.stop()
        self.assertEqual(1, r.events.count(('stopped', 0x80B, r.actor, 1)))
        r.answer()
        self.assertFalse(r.call("FieldOwns", r.actor, 1))
        self.assertFalse(r.call("FieldBusy"))
        self.assertTrue(r.call("FieldMarked", r.actor, 1))
        r.mark = 2
        self.assertFalse(r.call("FieldMarked", r.actor, 1))

    def test_game_controls_preserve_a_busy_ticket_for_bounded_retry(self):
        for native in ['isinputcaptured','ismouthbusy','islocked','gethostilesnearplayer']:
            with self.subTest(native=native):
                r = Replay()
                r.native[native] = lambda *args: 1
                r.call("SubmitPulse", 0)
                r.answer(ticket="a"*32)
                self.assertEqual(r.turns, [])
                self.assertEqual(r.requests[-1][1]["reason"], "busy")
                self.assertEqual(r.requests[-1][1]["result"], 0)

    def test_reentrant_escape_is_delivered_once_after_its_stop_ack(self):
        r = Replay()
        r.methods["stopped"] = lambda owner, actor, run: r.call("OnEstrusEnded", actor, True)
        r.stop()
        self.assertEqual([req[1]["mode"] for req in r.requests], [4])
        r.answer()
        self.assertEqual([req[0] for req in r.requests], ["pulse", "outcome"])
        self.assertEqual(r.requests[-1][1], {"run": 1, "ref": r.actor, "mode": 2})

    def test_same_actor_recapture_cannot_clear_an_acknowledged_verdict_before_send(self):
        r = Replay()
        del r.native["readactormark"]
        self.assertTrue(r.call("WriteActorMark", r.actor, 33, 1))
        r.native.update(getthreadid=lambda who: -1, ownsthread=lambda: False)

        def recapture(owner, actor, run):
            r.call("OnEstrusEnded", actor, True)
            r.call("OnEstrusStarted", actor, 1, 1)

        r.methods["stopped"] = recapture
        r.stop()
        r.answer()
        self.assertEqual([(path, body["mode"]) for path, body, _ in r.requests], [("pulse", 4), ("outcome", 2)])
        self.assertEqual(r.call("ReadActorMark", r.actor, 33), 2)
        self.assertFalse(r.fields["ambiguousEnd"])

    def test_verdict_during_field_stop_survives_until_terminal_ack(self):
        for escaped, mode in ((True, 2), (False, 1)):
            r = Replay()
            del r.native["readactormark"]
            self.assertTrue(r.call("WriteActorMark", r.actor, 33, 1))
            r.methods["stopped"] = lambda owner, actor, run: r.call("OnEstrusEnded", actor, escaped)
            r.stop()
            self.assertEqual([(path, body["mode"]) for path, body, _ in r.requests], [("pulse", 4)])
            # Duplicates cannot overwrite the verdict accepted inside Stopped.
            r.call("OnEstrusEnded", r.actor, not escaped)
            r.answer()
            self.assertEqual([req[0] for req in r.requests], ["pulse", "outcome"])
            self.assertEqual(r.requests[1][1], {"run": 1, "ref": r.actor, "mode": mode})
            self.assertTrue(r.call("OutcomeWasResolved", r.actor))
            self.assertEqual(r.call("ReadActorMark", r.actor, 33), 1)
            r.answer()
            r.call("OnEstrusEnded", r.actor, escaped)
            self.assertEqual(len(r.requests), 2)

    def test_only_neutral_eligible_stops_reserve_an_outcome(self):
        for previous, mode in (([False], 1), ([True], 2), ([False, True], 4)):
            r = Replay()
            for escaped in previous:
                r.call("OnEstrusEnded", r.actor, escaped)
            r.methods["stopped"] = lambda owner, actor, run: r.call("OnEstrusEnded", actor, True)
            r.stop()
            self.assertNotIn(r.actor, r.fields["stoppedActors"])
            r.answer()
            self.assertEqual([req[1]["mode"] for req in r.requests], [mode])
        r = Replay()
        r.fields.update(terminalMode=3, terminalCommitted=True)
        r.methods["stopped"] = lambda owner, actor, run: r.call("OnEstrusEnded", actor, True)
        r.stop()
        self.assertNotIn(r.actor, r.fields["stoppedActors"])
        self.assertEqual(r.requests, [])

    def test_overlapping_work_cannot_replace_the_tagged_stop(self):
        for work in ("queued actor", "close timer", "pending abort", "active reply"):
            with self.subTest(work=work):
                r = Replay()
                if work in ("close timer", "pending abort"):
                    r.call("BeginTerminal", 3)
                    r.clock += 3
                    if work == "pending abort":
                        post = r.native["callroute"]
                        r.native["callroute"] = lambda *args: False
                        r.call("OnUpdate")
                        r.native["callroute"] = post
                        r.clock += 2
                elif work == "active reply":
                    r.call("SubmitPulse", 0)
                else:
                    r.native.update(getthreadid=lambda who: -1, writeactormark=lambda *args: True)

                def during_stop(owner, actor, run):
                    if work == "queued actor":
                        r.call("OnEstrusStarted", 0x23483, 1, 1)
                    elif work in ("close timer", "pending abort"):
                        r.call("OnUpdate")
                    else:
                        r.answer(ticket="a" * 32)
                    r.call("OnEstrusEnded", actor, True)

                r.methods["stopped"] = during_stop
                r.stop()
                self.assertEqual([req[1]["mode"] for req in r.requests], [0, 4] if work == "active reply" else [4])
                if work == "active reply":
                    self.assertEqual(r.requests[-1][1]["reason"], "stale")
                r.answer()
                self.assertEqual(r.requests[-1][:2], ("outcome", {"run": 1, "ref": r.actor, "mode": 2}))
                if work == "queued actor":
                    self.assertEqual(r.fields["targetActor"], 0x23483)
                    self.assertEqual(r.fields["activeRun"], 2)

    def test_abandoned_stop_never_posts_a_verdict_without_its_ack(self):
        r = Replay()
        r.methods["stopped"] = lambda *args: r.call("ResetForLoad")
        r.stop()
        self.assertEqual(r.requests, [])
        self.assertNotIn(r.actor, r.fields["stoppedActors"])
        r = Replay()
        r.stop()
        r.answer(status=403)
        r.call("OnEstrusEnded", r.actor, True)
        self.assertEqual([req[0] for req in r.requests], ["pulse"])

    def test_late_after_ack_and_before_ack(self):
        for before in (False, True):
            r = Replay()
            r.stop()
            self.assertEqual(r.requests[0][1]["mode"], 4)
            if not before:
                r.answer()
                self.assertIsNone(r.fields["targetActor"])
            r.clock += 120
            r.call("OnEstrusEnded", r.actor, True)
            if before:
                self.assertEqual(len(r.requests), 1)
                r.answer()
            self.assertEqual(r.requests[1][:2], ("outcome", {"run":1,"ref":r.actor,"mode":2}))
            r.answer()
            r.call("OnEstrusEnded", r.actor, False)
            self.assertEqual(len(r.requests), 2)
            self.assertEqual(r.turns, [])

    def test_old_actor_event_cannot_end_new_owned_thread(self):
        r = Replay()
        r.fields.update(activeRun=2, runCounter=2)
        r.mark = 2
        r.call("OnEstrusEnded", r.actor, True)
        r.clock += 3
        r.call("OnUpdate")
        self.assertEqual(r.fields["terminalMode"], 0)
        self.assertTrue(r.fields["runActive"])

    def test_late_native_initialization_preserves_current_run(self):
        r = Replay()
        r.call("Initialize")
        self.assertEqual((r.fields["activeRun"],r.fields["loadNonce"]), (1,33))

    def test_poll_detects_change_once(self):
        r = Replay()
        r.count = 1
        r.call("OnUpdate")
        self.assertEqual(len(r.requests), 1)
        self.assertFalse(r.fields["pulseDirty"])
        r.answer(ticket="a"*32)
        self.assertEqual(len(r.turns), 1)

    def test_invalid_observation_does_not_refresh_old_evidence(self):
        for scene, count in [("", 0), ("Estrus_Tentacle01_S41", -1)]:
            r = Replay()
            r.scene, r.count = scene, count
            r.call("OnUpdate")
            self.assertEqual(r.requests, [])
            self.assertGreater(r.fields["pollDue"], r.clock)

    def test_result_during_final_scene_validation(self):
        r = Replay()
        def final_scene(scene):
            r.native["matchesset"] = lambda _: True
            r.call("OnEstrusEnded", r.actor, True)
            return True
        r.native["matchesset"] = final_scene
        r.stop()
        r.answer()
        self.assertEqual(r.requests[-1][1]["mode"], 2)

    def test_stop_during_the_estrus_marker_read(self):
        r = Replay()
        def read(actor, nonce):
            r.native["readactormark"] = lambda who, load: r.mark
            r.stop()
            return r.mark
        r.native["readactormark"] = read
        r.call("OnEstrusEnded", r.actor, True)
        r.answer()
        self.assertEqual(r.requests[-1][1]["mode"], 2)

    def test_decreasing_counter_cannot_refresh_context(self):
        r = Replay()
        r.fields["confirmedCount"] = 2
        r.count = 1
        r.call("OnUpdate")
        self.assertEqual(r.requests, [])
        self.assertGreater(r.fields["pollDue"], r.clock)

    def test_loss_without_a_verified_stop_has_no_aftermath(self):
        r = Replay()
        r.native["ownsthread"] = lambda: False
        r.call("OnUpdate")
        r.clock += 3
        r.call("OnUpdate")
        self.assertEqual([request[1]["mode"] for request in r.requests], [3])
        r.answer()
        r.call("OnEstrusEnded", r.actor, True)
        self.assertEqual(len(r.requests), 1)
        self.assertIsNone(r.fields["targetActor"])

    def test_unresolved_recaptures_stay_neutral_even_when_old_slot_is_evicted(self):
        for evict in [False, True]:
            r = Replay()
            r.stop()
            r.answer()
            if evict:
                r.fields["stoppedActors"][1] = 0x23456
                r.fields["stoppedRuns"][1] = 13
                r.fields["runCounter"] = 13
            for _ in range(3):
                r.mark = r.fields["runCounter"] + 1
                def write(who, nonce, number):
                    r.native["readactormark"] = lambda actor, nonce: number
                    return True
                old = r.fields["runCounter"] if not evict or r.mark > 14 else 1
                r.native.update(writeactormark=write, getthreadid=lambda who: 6, readactormark=lambda actor, nonce: old,
                                hasmetadata=lambda *args: True, addmetadata=lambda *args: True, safescene=lambda value: True)
                r.call("OnEstrusStarted", r.actor, 1, 1)
                r.answer()
                r.call("OnEstrusEnded", r.actor, True)
                self.assertTrue(r.fields["runActive"])
                r.call("OnThreadEnded", "", "awww_estrus_33_" + str(r.mark), 6.0, None)
                r.answer()
                r.call("OnEstrusEnded", r.actor, False)
                self.assertEqual(r.requests[-1][1]["mode"], 4)
                self.assertEqual(r.requests[-1][0], "pulse")

    def test_ff_proof_reports_lifecycle_and_live_sample(self):
        r = Replay()
        r.actor = -16771255
        r.fields["targetActor"] = r.actor
        r.native["safenonce"] = lambda nonce: len(nonce) == 32
        challenge = dict(nonce="d"*32, ref=r.actor, run=1)
        def prove():
            r.call("OnActorProof", "", json.dumps(challenge), 0.0, None)
        r.count = 2
        prove()
        self.assertEqual(r.requests[-1][:2], ("proof", challenge | dict(active=1,scene=r.scene,count=2)))
        r.stop()
        prove()
        self.assertEqual(r.requests[-1][:2], ("proof", challenge | dict(active=0,scene="",count=-1)))
        r.answer(1)
        r.call("OnEstrusEnded", r.actor, True)
        r.answer()
        prove()
        self.assertEqual(r.requests[-1][:2], ("proof", challenge | dict(active=0,scene="",count=-1)))
        r.native["getformex"] = lambda ref: None
        prove()
        self.assertEqual(len(r.requests), 5)

    def test_early_verdict_preserves_unsignalled_final_count(self):
        r = Replay()
        r.count = 3
        r.call("OnEstrusEnded", r.actor, False)
        self.assertEqual(r.requests, [])
        r.stop()
        self.assertEqual((r.requests[-1][1]["mode"],r.requests[-1][1]["count"]), (1,3))

    def test_count_advances_while_first_offer_is_in_flight(self):
        for by_event in (False, True):
            r = Replay()
            r.count = 1
            r.call("OnUpdate")
            r.count = 2
            if by_event:
                r.call("OnActorOrgasm","",r.scene,5.0,r.actor)
            r.answer(ticket="a"*32)
            self.assertEqual(len(r.requests), 2)
            self.assertNotIn("reason", r.requests[-1][1])
            self.assertEqual(r.requests[-1][1]["count"], 2)
            self.assertFalse(r.turns)
            r.answer(ticket="a"*32)
            self.assertEqual(len(r.turns), 1)
            self.assertEqual(json.loads(r.turns[0][2])["ticket"], "a"*32)

    def test_resolved_and_missing_results_across_fourteen_actual_runs(self):
        for answer_first in (True, False):
            r = Replay()
            del r.native["readactormark"]
            r.call("ClearRun")
            r.fields["runCounter"] = 0
            r.native.update(getthreadid=lambda who: 5, hasmetadata=lambda *args: True,
                            addmetadata=lambda *args: True, safescene=lambda value: True)
            for number in range(1, 15):
                r.actor = 0x13483 if number in (1, 14) else 0x13483 + number
                r.call("OnEstrusStarted", r.actor, 1, 1)
                r.answer()
                if number > 1 or answer_first:
                    r.call("OnEstrusEnded", r.actor, True)
                r.call("OnThreadEnded", "", "awww_estrus_33_" + str(number), 5.0, None)
                expected = 4 if number in (1,14) and not answer_first else 2
                self.assertEqual((r.requests[-1][1]["run"], r.requests[-1][1]["mode"]), (number,expected))
                r.answer()
                self.assertEqual(r.call("ReadActorMark", r.actor, 33), number)

    def test_resolution_bit_is_independent_of_actor_and_load_numbers(self):
        r = Replay()
        del r.native["readactormark"]
        for number in (1, 127, 128, 268435455, 268435456, 2147483647):
            self.assertTrue(r.call("WriteActorMark", r.actor, 33, number))
            self.assertFalse(r.call("OutcomeWasResolved", r.actor))
            r.call("MarkResolved", r.actor, number)
            r.call("MarkResolved", r.actor, number)
            self.assertTrue(r.call("OutcomeWasResolved", r.actor))
            self.assertEqual(r.call("ReadActorMark", r.actor, 33), number)
            self.assertEqual(r.call("ReadActorMark", r.actor, 34), 0)
        r.marks[r.actor,0x80A] = 16
        self.assertEqual(r.call("ReadActorMark", r.actor, 33), 0)

    def test_estrus_first_and_conflicting_reports(self):
        for results, mode in [([True], 2), ([False], 1), ([True,False], 4)]:
            r = Replay()
            for escaped in results:
                r.call("OnEstrusEnded", r.actor, escaped)
            self.assertEqual(r.requests, [])
            r.stop()
            r.stop()
            self.assertEqual([req[1]["mode"] for req in r.requests], [mode])

    def test_result_while_another_actor_is_sending_a_pulse(self):
        r = Replay()
        r.stop()
        r.answer()
        r.fields.update(activeRun=2, targetActor=0x12345, runActive=True, targetThread=7,
                        latestScene=r.scene, confirmedCount=0)
        r.call("SubmitPulse", 0)
        self.assertEqual(r.requests[-1][1]["ref"], 0x12345)
        pending = r.fields["routeToken"]
        r.call("OnEstrusEnded", r.actor, False)
        self.assertEqual(r.requests[-1][:2], ("outcome", {"run":1,"ref":r.actor,"mode":1}))
        r.answer(status=503)
        self.assertEqual(r.requests[-1][:2], r.requests[-2][:2])
        self.assertNotEqual(r.requests[-1][2], r.requests[-2][2])
        r.answer(-2)
        r.answer()
        self.assertEqual(r.fields["routeToken"], pending)
        self.assertTrue(r.fields["pulseOutstanding"])
        r.answer(1)
        self.assertFalse(r.fields["pulseOutstanding"])
        self.assertEqual(r.fields["activeRun"], 2)

    def test_wrong_tag_reused_marker_and_load_reset(self):
        r = Replay()
        r.call("OnThreadEnded", "", "awww_estrus_33_2", 5.0, None)
        self.assertEqual(r.requests, [])
        r.stop()
        r.answer()
        r.mark = 2
        r.call("OnEstrusEnded", r.actor, True)
        self.assertEqual(len(r.requests), 1)
        r = Replay()
        r.stop()
        r.answer()
        r.call("ResetForLoad")
        r.call("OnEstrusEnded", r.actor, False)
        self.assertEqual(len(r.requests), 1)

    def test_outcome_failure_does_not_wake_a_pulse(self):
        r = Replay()
        r.stop()
        r.answer()
        r.call("OnEstrusEnded", r.actor, True)
        for _ in range(4):
            r.answer(status=503)
        self.assertEqual([req[0] for req in r.requests], ["pulse", "outcome", "outcome", "outcome"])
        self.assertFalse(r.fields["pulseOutstanding"])
        self.assertEqual(r.turns, [])

    def test_stop_during_an_active_request(self):
        r = Replay()
        r.call("OnUpdate")
        r.stop()
        r.call("OnEstrusEnded", r.actor, True)
        r.answer(ticket="a"*32)
        self.assertEqual(r.turns, [])
        self.assertEqual(r.requests[-1][1]["mode"], 4)
        self.assertEqual(r.requests[-1][1]["reason"], "stale")
        r.answer()
        self.assertEqual([req[0] for req in r.requests], ["pulse","pulse","outcome"])

    def test_heartbeat_and_phase_change_each_submit_only_once(self):
        for scene in ["Estrus_Tentacle01_S41", "Estrus_Tentacle01_S61"]:
            r = Replay()
            r.scene = scene
            r.call("OnUpdate")
            self.assertEqual([p[1]["scene"] for p in r.requests], [scene])
            self.assertFalse(r.fields["pulseDirty"])
            r.answer()
            self.assertEqual(len(r.requests), 1)

    def test_newer_scene_asks_server_to_reconcile_phase(self):
        r = Replay()
        r.call("OnUpdate")
        r.scene = "Estrus_Tentacle01_S61"
        r.call("OnThreadSceneChanged", "", r.scene, 5.0, None)
        r.answer(ticket="b"*32)
        self.assertEqual(r.turns, [])
        self.assertNotIn("reason", r.requests[-1][1])
        self.assertEqual(r.requests[-1][1]["scene"], r.scene)


if __name__ == "__main__":
    unittest.main()
