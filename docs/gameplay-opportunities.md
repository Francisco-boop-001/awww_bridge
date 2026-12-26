# The second time through

**Implementation update** · See the [beta.3 play guide](second-time-through.md) and the [review](beta3-review.md) for what shipped in the local candidate. The sections below describe the original proposal against beta.2. Its examples illustrate possible play, including alternatives the prototype deliberately leaves open. Names are fictional. No sample line is forced into a character's dialogue.

## The scene worth building first

A scout named Linn is caught in a Dwemer trap. A companion at the arch can see her. A second companion is downstairs. The archer is already talking. Nothing cuts him off. You use **Interact → Signal that you’re keeping watch** on Linn. The bridge requests no new bark. When you actually stay at the arch, she sees you hold the approach. If you cross the next loading door instead, she saw the signal and nothing more.

After release, she gets to choose the subject. In earshot of the party she asks, “Was that click before the second step, or after it?” In private she might add, “I saw you at the arch. That helped.” If you left, she can ask where you went. She has no basis to accuse you of leaving her on purpose. The downstairs companion knows nothing. If nobody could see the plate, nobody knows where it is.

The next time you pass that arch, Linn warns the rear guard with the signal you agreed on. If a real plate reference was never identified, the warning concerns the **room**, with room for doubt. If you stopped her from sharing the story, the party hears only a practical warning. If you turned recall off or reloaded before that return, there is no callback by default. A player who comes back alone can still make the same mistake.

That is the target. A choice in one scene should alter what happens at the next doorway, including who says nothing. The shortest path to it uses a game-side signal, a private reply and one grounded return cue. Each can work on its own.

## What changes the design

- **Speech is scarce.** The pinned defaults for `dialogue.unprompted.min_gap_seconds` and `dialogue.unprompted.max_per_10_minutes` are 30 seconds and three admissions respectively. CHIM checks other occupants of the floor as well. If a remark enters at second 0 and a cry arrives at 5, its 15-second window ends at 20. The first possible new admission under that gap is 30. A retry cannot create the missing ten seconds. Do not talk over another plugin or silently change global settings.
- **There are three different facts.** A target was trapped, someone saw something and someone chose to share it. Keep three records. Arriving after release does not retroactively make a witness. A successful line receipt can include text-only delivery. Use neither generated text nor a recorded dialogue event as proof of what another character heard.
- **Two clocks matter.** The existing direct recall window uses wall time. A later-day consequence needs game time, a save-aware record and a separate opt-in. The party tab is an aggregate. It is never a store of witness names, feelings or private dialogue.
- **The upstream mods control the encounter.** A signal can change an NPC's choices. An interaction does not disarm a trap or free an actor until a supported game operation and its result have both been proved. No automatic teleport, animation replacement, shouts in character knowledge or invented attribution to Hawke.

## Priorities

| Order | Player-visible change | Minimum new surface | Useful even with voice unavailable | Principal risk |
|---|---|---|---|---|
| 1 | Give a signal, then see whether the companion noticed what you did | Interact action, game-only observation route, current direct context | Yes | Acknowledging an action the player never completed |
| 2 | Remember the *same* danger on the return route | Location and a game-side anchor, same-load record | Yes | Mistaking a scene family for the actual trap |
| 3 | Different party members know different things | Time-bounded observation, scoped prompt sections | Yes | Silently broadcasting private state |
| 4 | Let the character choose quiet, practical help or a later check-in | Bounded decision or a scoped extra response field | Yes | A model inventing facts or consent |
| 5 | Make scarce voice opportunities count | Declared pacing, confirmed delivery, contextual direction | Partly | Colliding with another dialogue or repeating an attempt |
| 6 | A promise, a destination or a sealed message two days later | Opt-in timeline data, task, delivery adapter | Yes | A permanent world change on the wrong timeline |

### 1. Keep watch, give space, or agree on a signal

Use one small action first. Register `awww_estrus:keep_watch` on an owned form, restricted to a living actor with no selected item. The plugin ID uses a hyphen. The Interact namespace requires an underscore. The existing listener is a reference alias. Give the handler to a real form such as the owned quest and forward to the alias. Register on initialization, after load and on `CHIM_InteractActionsReady`. A second registration by the same handler is an update.

1. At selection, verify the step is still pending and the target is exactly the active adult actor. Require the same load, marker, run, viable distance, 3D and a fresh game observation. If the actor cannot perceive the signal, report a failed or uncertain attempt. Never infer a successful exchange from a click.
2. Complete the Interact step once. Its meaning is **the signal was given**. The native deadline is 15 real seconds. A separate optional confirmation can wait 30 seconds, so finish any required consent choice before opening a step. Do not wait for model output inside it.
3. Observe what happened separately. For a first prototype, use two samples three seconds apart to distinguish staying within sight from a fleeting visit. Make that threshold tunable during testing. Losing sight is unknown. Only positive observation can establish that the player remained. Credit for fending off a threat needs separate combat evidence.
4. Use the next private conversation to reflect one concrete fact. A watchful companion may care about the exit. A proud one may prefer you move away. A frightened one might ask for quiet. Offer **Give space** next, with equal weight and no hidden reward for choosing a talkative response.

**Counterexample to test.** Select Linn, change cells, reload and complete the old step while a second actor has her display name. No success, no memory, no line. A companion that was never caught cannot be addressed through this action. A repeated step must produce one result at most.

### 2. A place that becomes familiar

On the first trusted observation, record the encounter family, location evidence and level of certainty. A machinery scene supports the pressure-plate framing. It supplies no trap reference or coordinates. A tentacle encounter supports the local plague story. It does not reveal who caused it. A bed scene does not identify a property owner.

| Evidence actually available | What the companion may do on return | What stays unknown |
|---|---|---|
| Validated family only | Mention a general precaution if directly asked | Which room, tile or object is dangerous |
| Same cell and a verified position captured near the start | Slow the conversation down with a warning about this part of the room | Exact trap, current state or safe route |
| Independently verified persistent plate reference | Point out that specific plate when it is loaded and visible | Whether it is armed, until the game reports it |
| Verified changed or disabled mechanism | Revise the warning and credit only an observed intervention | Whether other traps are safe |

Require a real leave and re-entry, check the same interior or worldspace and reject a merely similar Dwemer room. Snapshot before any scene repositioning if a provider offers an authentic trigger. Otherwise use a lower precision tier. Use one warning per visit, spend it on a displayed cue or confirmed delivery, and clear it on expiration. A return can be entirely silent. A small in-game reminder leaves the speech channel available. The party may learn a route hazard only after a deliberate decision to share.

### 3. Witnesses who can disagree honestly

Capture a short list of candidates from party or nearby context. These are hints from the most recent event. Ask the game which adult references were loaded, in range, in the same space and able to see a visible event at that moment. Record a per-observer fact and its time. Being in the party, having a line of sight now or standing next to the player is insufficient by itself.

| Observer | May know | Must remain private |
|---|---|---|
| Linn | Her observed predicament, the result when proved, the signal she could see | Anything behind a closed door |
| Scout at arch | The visible restraint and that the mechanism stopped, if both were observed | Felt sensations, counter, unobserved outcome and intent |
| Companion behind wall | A noise if supported by independent audible evidence | Speaker, source and blame |
| Late arrival | The current visible condition | How the encounter began |
| Absent follower | A voluntarily shared warning, if one was actually communicated | All previous private details |

At the arch, one witness could say “I saw the brass arms fold back.” Downstairs, another could honestly say “I heard the gate. Was that it?” If there is no independently observed sound, omit even that second line. Only the subject can correct a mistaken interpretation. Treat a correction as a new attributed statement. A rumor never overwrites what the game proved.

Start with private per-observer sections and a refusal-first fallback. The broader actor-state API is suitable only for a deliberately public fact like “Keeping watch by the gate.” Use a short positive TTL and clear it on removal or load. It reaches nearby prompts and has no per-witness privacy guarantee.

## Rehearse a rendezvous · the blind reviewer’s strongest idea

Build the encounter around a plan the party made **before** anything went wrong. Give it a payoff on an expedition where nothing goes wrong at all.

Linn proposes a fallback spot. You choose a lantern by the stairs. During a calm rehearsal she walks to it and says, “From here all I can see is the pillar.” The walk succeeded. The plan failed. You try the arch instead. On a later excursion she sees you leave, as agreed, to get the lookout. A third person saw you disappear and may have doubts. You can explain the plan or keep her confidence. On a safe return trip, she volunteers to show a new recruit why the arch works. The recruit only learns the tactic. She never has to disclose the incident.

**Why it works as a system.** One position can be navigable and still be a terrible lookout. Players can discover the difference by moving an actual character, observing sight and changing the plan. Two parties can prefer different routes through the same place. Rehearsal works before any encounter and without a stream of extra dialogue.

### A playable first slice

| Beat | What the game can prove | What that permits |
|---|---|---|
| Offer | A verified companion in ordinary conversation proposed a plan | Display it, allow decline or a counteroffer |
| Consent | Both participants accepted this named exercise | Allow a marker to be chosen for this run |
| Mark | Player selected a specific loaded environmental reference | Remember a candidate meeting point, nothing about its safety |
| Walk | An owned plan attempted one approach | Show pending, reached or a precise reason it failed |
| Check | The actor reached the point and could still see the chosen person on consecutive observations | Classify the point as useful for this rehearsal |
| Test again | A later independent traversal reproduces or contradicts it | Strengthen or withdraw the recommendation |
| Teach | A second willing actor demonstrates the same tactic successfully | Credit that actor with learning it |

**1. Get an actual proposal.** Use an ordinary-turn `ActionProvider` for a small vocabulary like offer, practice, revise or withdraw. Reserve action arguments for visible choices. Bind the speaker, offer, load and expiry using independently checked server data. Recheck them in the game. A raw actor name cannot select who agreed. The generic popup may name only the action. Use a distinct informed prompt for movement, identify the companion and destination, and allow either to refuse. An action line can play even if the action fails. Phrase it as a proposal until confirmed.

**2. Take a real landmark.** Add a second chooser action for a non-actor reference with target flag 4, no item. Verify plugin-local actor and target forms, same space, loaded references and a safe idle state. Store the actual picked reference. A second lantern with the same base or display name must not pass. Avoid moving doors, transient objects and unverified FF landmarks in the prototype. Let the step capture only the candidate. Interact can also start from a free-text composition. It is never sufficient by itself to authorize movement. Its completion can generate a public action record or another NPC reaction. Keep the label neutral and do not launch an additional plugin turn.

**3. Walk once, outside the incident.** Use an owned, validated automation with typed form arguments, one actor variable and one `approach` step that aborts on failure. Give it an explicit owner. Refuse an active scene, held player order, competing actor plan, combat, missing reference or a different cell. Do not use `ReleaseActor` to clear the obstruction. It can discard an existing order. Never move an OStim-controlled actor during capture. Do not use a teleport fallback. Remember only the returned script ID, authorizing scope, actor, marker and expected operation.

**4. Judge the result honestly.** The native approach range is 4,096 game units, with arrival within 300. Arrival behind a column can still count as a successful approach. Verify sight and actual presence separately at the point of use. A deferred completion can belong to an abandoned timeline. A late, missing or contradictory result ends as unknown. A path request already handed to the engine may continue briefly after logical cancellation. Give the player the ability to abandon the exercise and never queue a substitute order just to cancel it.

**5. Let a good plan wear out.** Keep one observation per genuine departure and return. Standing beside the lantern for a minute proves nothing extra. Distinguish observed, reported, inferred and unknown. After a gate moves, a torch is removed or a different companion takes the role, ask for another rehearsal. Let a successful return without an incident be the occasion for a lesson. A Director exchange between willing actors could introduce it, but only the learner's later independent demonstration counts.

### Source path and the limits that matter

| Step | Pinned implementation | Consequence for the prototype |
|---|---|---|
| Action proposal | `server/managers/PluginManager/HostRegistrar.php` 224–244, 323–349 and `PluginHost.php` 805–866, `server/api/v1/dialogue/request.php` 7482–7495, `client/src/features/plugins/PluginActions.cpp` 124–189 | Arguments can take precedence over same-named outcome data. Use distinct trusted fields. Bind actor and timeline yourself. No target lookup by name. |
| Chooser | `client/src/features/interact/InteractActions.cpp` 415–495 and 632–732, `InteractRun.cpp` 622–643, `server/managers/InteractManager/InteractDelivery.php` 102–140 and 156–193 | A handler's reported success can advance a step with unknown engine effect. Verify the physical observation separately and avoid duplicate narration. |
| Automation | `server/managers/PluginManager/Api/Core/Automations.php` 188–216, `server/managers/NpcPlanManager/NpcScriptLibrary.php` 193–242, `NpcScriptValidator.php` 246–313 and 732–768 | Use an owned script, typed forms and a validated variable actor. Verify capacity and actor exclusivity before dispatch. |
| Action in the world | `NpcScriptInterpreter.php` 356–381, `NpcPlanRunner.php` 526–563, `client/src/features/schedule/NpcPlanRpc.cpp` 229–277 and 504–543, `NpcPlanRpc.h` 1–38 and 62–68 | Bind operation ID. Require measured arrival, independent sight and an unoccupied actor. Do not infer guarding, facing or safety. |
| Observe once | `NpcScriptInterpreter.php` 164–175, `server/managers/PluginManager/CoreEvents.php` 192–206, `Api/Payload/NpcPlanFinishedEvent.php` 29–35 | Check the plan ID, status, origin and current game scope. An optional character ID may be absent. The completion is deferred. |

### 4. The right to change the subject

Give each companion a short, changeable preference for this encounter. A practical response can ask for a route check. A quiet one can defer details. An inquisitive one can compare the noise with the nearest mechanism. A loyal friend can ask about a missing party member. Let the NPC's profile shape the language. Choose from options the game can actually support.

Start without a second model call. Offer only the grounded options in the existing direct context. A later prototype could use one optional `content.asks` decision after release with a small allowlist such as `quiet`, `check_exit`, `talk_later`. An absent service, stale answer, ambiguous actor, lost load, rate limit or unsuitable location defaults to quiet. A model's choice is a preference. It cannot establish a sighting, grant permission to publish private details, consume inventory or start travel.

An alternative is a field on an already requested reply. `dialogue.response.schema` supplies optional text fields, and `dialogue.reply.checked` can modify only requested extra fields. The schema payload itself lacks an actor ID. Require a proven request-local scope before adding instructions. A streamed line may already have reached the player by the time checked fields arrive. Keep unknown choices inert. Never rewrite unrelated speakers.

### 5. Make a rare line land

Change the question from “Which stage name do I say?” to “What has changed since I last got a chance to speak?” Keep the last confirmed observation and a compact record of the last delivered **purpose**. No transcript archive is needed.

| Change | Possible purpose | If the floor is occupied |
|---|---|---|
| A new mechanism becomes visible | Notice a danger without naming an unseen culprit | Save one visible clue for the next direct question |
| An escape window opens | Let the actor focus on an attempt, only with a real event | No invented countdown or prompt to the player |
| A long phase repeats | Change from surprise to assessment or deliberate quiet | Drop a second equivalent remark |
| A confirmed count increases | Preserve the existing short unaddressed response | Keep original order and deadline, never force playback |
| A previous attempt is known to have failed | Reassess the situation if an observable fact changed | No automatic repetition |
| The encounter ends | Close current opportunities | Mention the ending when the character is actually asked |

Read the effective global gap and cap through `core()->config()->get()`. A truthful panel could say “CHIM allows three spontaneous lines in ten minutes. Your companion may answer a direct question sooner.” It cannot promise “next line in 7s” without knowing all other speakers and the floor. Use the game and server results for distinct diagnostics. Separate offered, accepted, handed off, delivered, skipped, expired and unknown. If a line was delivered as text, leave the acoustic state unknown. Retain the beta.2 guarantee that a completed scene cannot wake its queue.

**A reason to stay silent.** When input is captured, the player is making a choice or a fight is underway, preserve a chance to ask later instead of filling the air. Consult `IsInputCaptured`, `IsMouthBusy`, `IsLocked` and `GetHostilesNearPlayer` as advisory observations. The last of these describes the player's surroundings. It cannot locate the companion. Never set a global mute or clear somebody else's animation lock. Do not use `say`, `interrupt`, another owner, or a full dialogue turn to evade pacing.

### 6. A promise that can survive until tomorrow

This is a separate opt-in feature for a future build. Leave the current default of same-load private recall intact. Ask what to keep. “Warn me about this room” is a different decision from “Let's speak when we're alone.” A request to forget must remove the plugin's own future cues. Tell the player if an item was separately written to CHIM's general memory. No promises of erasing another system's history.

**Example over three game days**

- On day one, Linn chooses a practical follow-up. The player agrees to ask a smith about a pressure plate. Store only who made the agreement, a neutral topic, the agreed destination if known, the in-game due time and its state. No public record of why she requested it.
- On day two, a visit to a different smithy does not satisfy a named destination. A task completed by the wrong actor does nothing. If the player misses the appointment, she may bring it up once, privately. A location event alone proves neither a conversation nor a repair.
- On day three, if the matching investigation actually succeeds, she can leave a neutral field note about the hazard. A courier request can be queued without being received. Do not allow a second copy, claim the player read it or make a party member quote it without matching evidence. A quiet refusal closes the thread as completely as a successful visit.

Prototype with same-load placed actors first. For persistent facts, use a distinct, versioned, save-aware record. Revalidate the active playthrough, timeline, stable identity and one intended consequence before every write. A restored earlier save must remove a later promise. A later save must retain a completed one once. An incomplete external effect needs reconciliation, not another automatic send. Dynamic FF actors remain same-load until a new opt-in persistent actor pairing has been proved across actual saves, replacement actors and rollbacks.

The pinned task API keeps assignments and cancellations through a rewind, while completion can rewind. An uninstall can leave a task behind. For a reversible experiment, use the plugin's save-aware reminder first. Use a real NPC task only after a separate, explicit agreement to that persistence. Check the task response and keep the returned task identity and revision. Do not commandeer an unrelated task. A `npc.plan.finished` event describes a plan, not the completion of every reminder associated with that actor. `core()->memories()->add()` is an optional, more durable tier with its own enablement, embedding and deletion behavior. A memory does not guarantee later retrieval. Re-enabling a plugin can re-enable its memories. A private thought attaches to the latest eligible line and can fail if there is no such line or a thought is already present. Never attach an unrelated encounter to another line just because the actor matches.

## Engineering map

All paths below are relative to [the pinned CHIM source](https://github.com/Dwemer-Dynamics/CHIM/tree/1e383fb08b04a4d407d379f0a9a3d286f72ba746). `API` means `server/managers/PluginManager/Api/`. The checked-in copy of `CHIM_API.psc` is compared with the tag during verification.

| Capability | Native source to trace | Necessary guard or limit |
|---|---|---|
| Signal via the existing chooser | `client/docs/plugins/game-api.md` 326–331, `client/src/features/interact/InteractActions.cpp` 189–192, 621–629, 695–732, `CHIM_API.psc` 170–189 | Real handler form. Check `IsInteractActionPending` before effects. `CompleteInteractAction` does not repeat all target checks. A late or unknown result cannot count as success. |
| Opt-in choice and decision | `client/docs/plugins/game-api.md` 136–143, 383–395, `server/managers/PluginManager/PluginAsks.php` 4–10, 43–46, 142–149 | `Confirm` handles an explicit player choice. `Ask` can use a model. Separate their tokens, timeouts and authority. Both calls are optional. |
| Visible state and direct context | `CHIM_API.psc` 108–120, `API/Payload/ContextSectionsPayload.php` 83–107, 147–217, `server/managers/PluginManager/ActorStates.php` 194 | Public nearby facts have 1–160 characters. TTL zero can persist across loads. Use positive TTL for public facts. Keep private facts in scoped sections. |
| Candidates and genuine observation | `API/Core/WorldReader.php` 42, 77, `API/Core/CoreService.php` 119, `server/managers/ContextManager/ContextManager.php` 326, 383 | Event and party membership supply candidates. Obtain perception separately. `game.event.recorded` and `dialogue.line.spoken` are deferred. |
| Voice and pacing | `server/api/v1/dialogue/request.php` 2321–2350, 2506–2532, `server/managers/ConfigManager/ConfigManager.php` 188–190, 1468–1477, `API/Core/ConfigAccess.php` 58 | Respect the shared gap, cap and conversation state. Read settings without changing them. Receipt status comes from the game. |
| Delivery and optional diagnostics | `API/Payload/TurnCompletedEvent.php` 4–12, `server/managers/PluginManager/GameBridge.php` 388, `client/src/features/dialogue/CompanionComment.cpp` 335–337, 1606–1611 | `plugin.turn.completed` can report handoff. A successful game result also covers text. Neither establishes a specific observer heard sound. |
| Structured intent | `server/api/v1/dialogue/request.php` 4492, 7015, `API/Payload/ResponseSchemaPayload.php` 31–47, `API/Payload/ReplyCheckedPayload.php` 4–8, 48–51 | Do not assume every short turn has the same response schema as a normal conversation. Keep generated intent distinct from observed facts. |
| Evidence of acts | `server/managers/ActionsManager/ActionReceipt.php` 207, `server/managers/PluginManager/GameBridge.php` 571, `API/GameService.php` 74–101 | `core.action.completed`, plugin actions and Interact completion have different identities. Match the right one. A mod event accepted by transport does not establish success. |
| Plans, notes and persistence | `API/Core/NpcTasks.php` 39–56, `API/PluginContext.php` 63–82, `API/Core/MemoryWriter.php` 47–54, `API/Core/CoreService.php` 370–377, `API/GameService.php` 145–155 | Explicit retention policy, no grant by name, official save/load boundaries, one consequence per operation. |
| Optional public follow-up | `server/managers/PluginManager/CoreEvents.php` 156, 181, 204, `server/managers/PluginManager/HostGameService.php` 135, 285 | Only neutral, intentionally shared material. A diary, plan or memory event is deferred. Director needs configured support and may decline. A letter is a separate effect. |

## How to tell whether the design works

Run each comparison twice with new synthetic actors, then repeat only the most meaningful differences in a separately authorized disposable game. Record the exact evidence channel used for each decision. Keep event text out of the test ledger.

| Pair | Change one thing | Expected difference |
|---|---|---|
| Stay or leave | Same signal, one player stays in view and the other leaves | Both remember the signal. Only the first can confirm continued presence. Neither assigns intent. |
| Arch or pillar | Same final distance, different sight | Both walks can succeed. Only the arch is a useful visible rendezvous. |
| Walk or teleport | Path blocked by closed door | The attempt ends without moving the NPC through an obstruction. |
| Actor with existing orders | Start the same practice after a player-issued wait | Preserve the order. No movement, no automatic retry, no penalty. |
| In room or downstairs | Only one observer has sight | One public observation, zero private facts shared. |
| First or later visit | Stay inside the room, then genuinely leave and return | At most one reminder on the return. No farming progress by standing still. |
| Actor replaced | Keep name and swap the runtime actor | The new actor has no private facts, promises or witness privileges. |
| Text or audio | Deliver the same line by different channels | Both can count as delivered. Only independent acoustic evidence can support a hearing claim. |
| Old save | Rewind after the signal or during the walk | No completion inherited from the abandoned future. |
| Refusal | Withdraw a proposal or cancel the exercise | Ordinary companion dialogue and controls continue. No substitute action. |
| Service outage | Remove the model or the Director | Real observations still govern the exercise. No fabricated success. |
| Quiet expedition | No further encounter occurs | The party can use and refine the route anyway. |

First acceptance target — ask a player to choose between two real spots without showing them a score. If a companion’s rehearsal changes their choice and the later party regrouping demonstrates why, the feature has earned its place.
