"""A real compiled listener paired with Gateway::pulse by AdapterTest. Engine calls are fixtures."""
import json
from listener_replay import Replay

r = Replay()
r.native["isinputcaptured"] = lambda: True
r.fields["nextStep"] = 0
r.count = 1
r.fields["confirmedCount"] = 1
r.call("SubmitPulse", 0)


def exchange(index):
    path, body, token = r.requests[index]
    assert path == "pulse"
    print(json.dumps(body), flush=True)
    packet = input()
    data = dict(plugin_id="awww-estrus", token=token, route_status=200, http_status=200, body=packet)
    r.call("OnRouteAnswered", "", json.dumps(data), 200.0, None)


exchange(0)
assert not r.turns
exchange(1)
assert r.fields["runActive"] and not r.turns
r.native["isinputcaptured"] = lambda: False
r.clock += 1.1
r.call("OnUpdate")
exchange(2)
assert len(r.turns) == 1 and r.turns[0][1] == "plugin.awww-estrus.cry"
r.stop()
exchange(3)
print(json.dumps({"turns": len(r.turns), "active": r.fields["runActive"]}), flush=True)
