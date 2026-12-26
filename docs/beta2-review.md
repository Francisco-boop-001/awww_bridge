# Beta.2 review · Awww! Estrus for CHIM 4

Historical local build 1.0.0-beta.2 · [Verification](verification.md) · [Future gameplay](gameplay-opportunities.md)

## Decision

The two-second cutoff no longer governs a **verified OStim stop**. The game can release the participant and stop offering speech before it knows whether that character escaped. A later result can change the private account once without creating a second line or extending the deadline. Real Skyrim timing is still unmeasured.

The blind reviewer was Astra 6.3 at maximum reasoning effort in a new context. It received the production paths and the pinned client/server source without a description of the change, a suspected defect list or the earlier discussion. It performed independent source analysis. Two supplemental helper starts stopped at a platform restriction and supplied no evidence. The implementation side independently tested the material findings. The reviewer re-read the fixes and cleared the final rollover objection. After its policy check I tightened the equality boundary to retain a full extra second of nominal headroom and removed a contradictory outcome from recall.

## One example, in real seconds

| Time | Input | Result |
|---|---|---|
| 0 | Tagged thread, matching actor and one active observation | Active context. One eligible opportunity at a time. |
| 10 | Exact thread-end metadata and roster, with no Estrus result yet | Mode 4 commits a neutral stop. No new tickets. The listener leaves the active run after outstanding work settles. |
| 12 | No further callback | No decision is made from elapsed time. The old code could abandon the encounter here. |
| 130 | Same actor, marker, load and run report an escape | The game-only outcome route can add the fact once. The next eligible private answer may mention it. |
| 131 | Conflicting result or duplicate delivery | A conflict fails. Duplicate matching input has no additional effect. A matching line receipt counts once. |
| 1811 | A 30-minute grant starting at second 10 has passed | No context. A late result cannot renew it. |

The table illustrates the rule. Tests exercise those orderings with synthetic clocks, callbacks and host data. They are not a recorded game session.

## Findings and fixes

| Finding | Final rule | Source and regression evidence |
|---|---|---|
| Tagged stop classified as abandonment | Stop live speech immediately. If the result arrives first, capture a still-owned final count. If it arrives later, reconcile separately after acknowledgement. | [Listener](../game/Source/Scripts/AwwwChim4EstrusListener.psc) 391–579 and 768 onward, [Gateway](../awww-estrus/src/Gateway.php) 137, [Encounter](../awww-estrus/src/Encounter.php) 147, 311 and 401. Both callback orders, nested callbacks, delayed outcome and duplicate receipt. |
| Duplicate initialization erased the current run | A later native load signal leaves the already initialized alias intact. A real player load clears local authority. | Listener 93 and ResetForLoad. Compiled replay checks both paths. |
| Poll-only changes rejected their own tickets | Take one validated observation per heartbeat. An empty, unstable, negative or decreasing sample cannot renew the previous fact. | Listener 534 and OnUpdate. Replay checks changed and unchanged heartbeat, missing scene and decreasing count. |
| A newer count or pose invalidated a still-useful opportunity | Refresh the snapshot before rejecting an older ticket on the same verified run. The server keeps the earlier count or same-phase remark when eligible. A changed phase removes the obsolete remark. | Listener 893, Encounter 401. [Compiled traces](../tests/listener_replay.py) and [domain cases](../tests/domain-encounter.php) check both halves. |
| A bare actor callback could end a newer encounter | A live tagged thread needs corroboration. Unresolved old results leave the same actor's later outcome unknown until the load changes. A marked stop still provides a neutral account. | Listener 231 and 428. Three successive captures and slot eviction. |
| Remembering resolution in a 12-entry ring lost legitimate results | The top rank of the private five-digit run marker uses bit 3 to indicate a resolved result. The numeric run retains all 31 bits. Rewriting the marker clears the flag. The load nonce never accepts this flag. | Listener 1270–1356. Fourteen sequential runs with resolved and missing first results. Round trips at 1, 127, 128, 268435455, 268435456 and 2147483647. Invalid high rank 16 is refused. |
| FF proof could authorize the wrong lifecycle or pose | The response reveals whether the actor is active. For active state it reports the exact scene and count. A contrary observation invalidates a challenge and any unconsumed grant. | Listener 1100, Gateway 111–116, 242–336. [Adapter](../tests/AdapterTest.php) covers changes before the challenge, at proof and before section use. The [host fixture](../tests/host/host_proof.php) also rejects wrong lifecycle, pose and count. |
| Turning recall off left an earlier prompt grant alive | Apply the current limit at request and consumption. The settings event also shortens existing grants and revokes in-flight sections under the same write lock. Neutral counts retain their own original deadline. | Gateway 46, Encounter 161–187. The host test saves a setting between an issued grant and section consumption. |
| Comment scheduling could consume the last viable cry slot | Protect the oldest cry. A remark waiting at least five seconds may pass after a delivered cry only with more than one full configured host gap left on that cry. A full queue preserves earlier counts. Known busy retries use one, two then four seconds at most, bounded by remaining life when positive. | Encounter 574 and 728–771, Gateway 125–129. Cases include 10- and 30-second gaps, exact equality, overflow and repeated busy signals. |
| The panel overstated playback | Delivered means the game reported successful voice **or text** output. Expiry means no confirmed delivery. The Department projection uses the same wording. | Pinned `CompanionComment.cpp` 335–337 and 1606–1611, `SpeakerManager.cpp` 1950–1961. [Browser test](../tests/panel.cjs) and Department assertions. |
| A release animation could decide the outcome on its own | An escape pose in a neutral or contradictory ended account describes an attempt. A confirmed escape remains decisive. | [Voice](../awww-estrus/src/Voice.php) and two opposing domain fixtures. |

## Remaining limits and next gameplay evidence

- A real loss of association without a trusted thread stop is a different event. The listener still has a short debounce for an uncertain loss or reversed teardown. A committed abandonment grants no recall. An actor-only event carries no original run ID. The bridge deliberately loses the verdict where attribution is unsafe.
- A load, expired grant, replaced instance, missing marker or evicted entry can prevent enrichment. The client keeps 12 slots for stopped runs and makes at most three outcome submissions. FF recall covers only the latest eligible run on that load. A marked placed actor may retain a recent record during another character's run.
- CHIM's default shared gap is 30 seconds. A cry opportunity lasts 15. Player dialogue, other NPCs and the shared cap can still prevent a line. Already admitted speech may finish after a phase changes. No global interruption or host policy override is used. The game result does not tell the bridge who heard sound.
- Direct grants open before prompt construction and expire after three seconds. The independent FF challenge has a 280 ms budget. Slow preparation may omit a section. Placed-actor context relies on accepted pulses and the existing 45-second active freshness bound. A delayed terminal packet can cause a short stale interval. Measure these intervals separately.
- CHIM supplies the turn UUID only with the game result. A very late callback with the same speaker and event type as a replacement turn remains a runtime case to instrument. The server checks the admitted UUID. A missing acknowledgement cannot prove speech.
- The ordinary CHIM event log, private thoughts and long-term memory are separate systems. The plugin does not promise deletion of records written by other systems.

Run the [single-companion procedure](../README.md#first-single-companion-test) in a separate beta profile. Capture a tagged stop and the subsequent route result, compare the delivered total with actual subtitle and audio output, then repeat across load and one FF actor. No existing profile should be used for this check.
