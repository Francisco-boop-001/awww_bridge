# The second time through · a play guide

Awww! · Estrus 1.0.0-beta.3 for CHIM 4.0.0-beta.1

[MO2 installer](https://github.com/Francisco-boop-001/awww_bridge/releases/download/awww-estrus-v1.0.0-beta.3/Awww-Estrus-CHIM4-1.0.0-beta.3-MO2.zip) · [Controls](images/actions-1040.png) · [Test evidence](beta3-review.md) · [Original proposal](gameplay-opportunities.md)

Use a fresh CHIM 4 beta profile, a new game and its own empty database. Follow the [setup in the README](../README.md). The older combined Awww! beta.1 installer already contains an earlier Estrus. For this test enable only one copy of the Estrus ESP, scripts and native plugin. Ordinary Awww! touches can run beside it using their separate CHIM 4 package. No change to your Legacy game is needed.

## Try the arch and the pillar first

You can test a route with a single companion on a quiet day, before any incident. Pick a living adult follower with a fixed placed reference, registered with CHIM and present in its party. Check that ordinary conversation works. Find a room with a loading door, a clear line of sight through an arch and a pillar that blocks the view. Use fixed, targetable scenery, furniture or a container at each spot. An empty patch of floor and the exit door cannot be markers.

1. Ask the companion directly, “If we get separated in here, would you try a lookout where you could still see me?” The companion can decline. Wait for the named proposal and allow choosing a point. Spoken agreement by itself cannot start a walk.
2. Face a target beside the pillar. Open **Plugins → Awww! · Estrus → Actions → Mark landmark**. Keep your aim steady as the window closes. Check the companion and landmark in the second question. Allow this one walk. Stand where the pillar would obscure you. Leave the companion room to move, more than 320 and at most 4,096 game units from the marker.
3. A completed walk needs two observations by the landmark. A companion who arrives but cannot keep you in sight can tell you why that spot failed. Ask, “Could we try another spot instead?” If they agree, do the same exercise with an object by the arch where you stay visible. A blocked path, an existing order or a missing observation counts as no proof.
4. Leave the cell together. Wait for your companion to join you, then return together. Mark the **same reference** again and repeat. A changed landmark needs a fresh agreement. A clear second walk permits the companion to propose teaching the route. They can revise or withdraw it instead.
5. With a second willing follower present, ask the first to teach the route. Ask the second to try it. Both must be able to see each other. Approve the demonstration separately and mark the same point. The learner needs their own successful observations. What they learn is the tactic. No private history travels with it.

To end the exercise, look at the participant and choose **End practice**. A step already underway can finish. If the connection dropped and cancellation is unconfirmed, reconnect and choose **End practice** again while looking at the same participant. That recovery can only cancel the matching exercise. If the game asks you to check the selected companion, aim at the original participant and try once more. No player-issued wait order is released. Practice expires after 30 real minutes or on load. Actual pathfinding and navmesh behavior still need a game test.

## Make your actions matter

**Actions** is a direct alternative to CHIM's free-text planner. Apply edited settings first. The menu closes when the game request has been accepted for dispatch. A button cannot certify a sighting, an agreement or arrival.

* **Keep watch** or **Give space**. Face the affected companion at close range while both can see each other. The first observation records the signal. For the second, stay near and visible, or step back visibly by at least 128 units. Leaving the room only establishes that the next observation was unavailable. Adjust **On the road → Second look after** from 1 to 10 seconds. The default is 3. A signal consumes no speech turn.
* **Other viewpoints**. Compare a follower with sight of the event and another behind the wall. Ask each separately. The observer can know about the visible restraint and, separately, seeing it stop. Neither gets the subject's internal experience. The party view gives anonymous counts. Independently generated CHIM history is outside these rules.
* **On the next visit**. Leave the interior together, wait for the companion to join you and return close to the original spot while private recall is still active. Both must be within 512 units. One caution can appear on the return. Allowing the warning can signal caution to earlier witnesses who can still see it. Cancel sends no warning to other people. The exact plate, whether it is armed and a safe path are unknown.
* **Talk privately**. After release, ask the companion what they want. They can change the subject, suggest checking the way out, or prefer a later conversation. Their answer can change. Group turns and automatic replies cannot accept a preference or consume the reminder.

If you prefer **Interact**, target the companion or landmark, select no item and type a short instruction such as “Signal that I am keeping watch”, “Give them space”, “Mark this meeting point for a practice walk” or “Consider a check-in tomorrow”. Close Interact promptly after the step. This beta's planner may choose another action. Use **Actions** for direct selection.

## Try the next day

1. Open **On the road**, enable **Follow-ups tomorrow** and apply. The switch starts off. Have a direct conversation with the released companion during the recall window. They can propose checking the way out or meeting somewhere quiet. If they prefer silence, there is no agreement to record.
2. Indoors, out of danger and close to each other, aim at that companion. Choose **Actions → Consider tomorrow**. Allow records a neutral agreement. Cancel leaves the proposal open. **Decline proposal** followed by Allow closes it. **Withdraw** ends an accepted check-in. Make a disposable save before the agreement and another after it.
3. Wait 24 game hours. Check before 72 have elapsed. The next eligible direct conversation can carry one private reminder. Aim at the companion and choose **Meet now**. For a doorway inspection, return to the agreed interior with a visible door. For a quiet conversation, find a room without other observed living actors. Stay in sight for the second observation. A successful check offers one local field note. It does not prove that you read it or that anyone repaired a trap.
4. Load the earlier save. No later promise should follow you back. Load a save with the promise, confirm that the intended actor alone is eligible, then repeat with a save after completion. An old agreement must never turn into an automatic second note. CHIM needs a fresh game event newer than the save or load, and its clock must agree with Skyrim within 15 game minutes. If asked to refresh, let time advance and create a normal location or dialogue event.
5. **Review a CHIM task** is independent and optional. Allow only if you want a reminder that can enter CHIM prompts and outlast withdrawal, rewind or uninstall. Manage it in CHIM Tasks. **Forget encounters & check-ins** needs two clicks and removes this plugin's private recollections, return cues and check-ins on the current timeline. It leaves live reactions, lookout practice, separate tasks and CHIM's own history intact.

## Listen for what changed

The scene can prompt a first observation, a change of approach, effort, or a single assessment during a prolonged unchanged phase. A delivered purpose is remembered without keeping a transcript. A new confirmed count gets a separate unaddressed cry. A claimed line can finish. A busy turn can retry only while the original opportunity remains current. The shared CHIM gap and cap can still rule out a line.

Compare **Voice & recall** with a matching game result. Admission, handoff and delivery are different. Text-only delivery also counts. No other actor is treated as having heard a line on that evidence alone. See the [transport and save test](../README.md#first-single-companion-test).

## Which companions qualify

Private encounter context and signals can work for a dynamic FF actor with fresh proof for the latest encounter on the current load. A changed marker, late proof or reused reference must withhold the context. Start with placed companions for witnessing, negotiated choices, practice, teaching and next-day check-ins. No pairing by name. General encounter recall defaults to 30 real minutes and expires on load. Check-ins have their own save-aware record and use game time.

These are gameplay checks to perform in a fresh beta test. The offline fixtures exercise control flow and stored results. They cannot establish what Skyrim's actors see, how well they navigate, what they say or what the player hears.
