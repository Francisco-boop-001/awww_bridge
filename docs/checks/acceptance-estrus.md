# Awww! Estrus milestone 1 acceptance

The current build is [0.1.0-dev.27](#cry-repeat-history-fixes-in-010-dev27). Earlier sections record the checks for each build.

The initial candidate was `0.1.0-dev.4`. It adds `AwwwEstrusListener.pex` inside the existing Awww! bridge package. The ESP sets `AwwwEstrusSendEnabled` to `0.0`. The server defaults Estrus recording off. The published alpha.1 assets are prior releases.

## Server evidence

The pinned revision was HerikaServer `3b40f9abfb135e22b4abb578e98ac0270b778760`. The probe ran `/HerikaServer/comm.php` with a private mount, loopback-only network, fresh PostgreSQL cluster and a fake connector in `DwemerAI4Skyrim3-test2`.

- The matching fixture received one synthetic event and closed before `MAIN`. It wrote zero generic history rows and made zero connector calls.
- With the handler absent, disabled or outdated, each synthetic marker reached `MAIN` and produced one generic history row with CHIM interaction on and off. The fixture observed zero connector calls in these six cases.
- Missing or retired headers with positive timestamps returned HTTP 409 while Auto Switch was on. A supplied retired header returned 409 for zero and negative timestamps as well. Missing headers with zero, negative or nonnumeric timestamps reached the fixture, which closed without writing. Valid headers with invalid game timestamps and Auto Switch off also left no memory or history.
- The fixture kept the real core shared lease while the request was in flight. The switch failed to acquire its exclusive lease until the request finished. A subsequent token change rejected the prior token.
- The candidate accepted one exact managed actor. A same-name packet with another reference left no state. The registered `character_bottom` callback exposed facts to the matching NPC, rejected an unrelated name and the Narrator, and preserved completed memory under a renewed token for the same character. Concurrent closes produced one actor-only history row. A concurrent close and sample finished closed. A forced history insert failure preserved the claim and a replay made no second attempt.

- PostgreSQL returned explicit applied and conflict outcomes and no outcome row for a forced SQL failure. The PHP fixture asserted that only a conflict retries, with at most one reread.
- The packaged server files passed the pinned HTTP probe. The original Awww! HTTP smoke and 22 settings integration checks also passed.

## Build evidence

The existing quest, player alias and SEQ remain in the same ESP. The second alias script and default-off float global passed the binary layout test. Caprica compiled both scripts. Its custom mod-event warnings leave event registration and callbacks to the Skyrim check.

The 176 PHP checks, ESP and package suites, and Papyrus source contract checks passed. The full and game-only archives contain identical game files. The embedded server package and flat catalog contain the same server files. The full ZIP SHA-256 is 67bab6d75b5c5e88283a1b4147cad8427065335a8b6480aa9ce146fade860492.

## One-companion Skyrim acceptance

Use a disposable MO2 profile, disposable save, and the paired disposable CHIM endpoint and database. Keep ShARMAT off. Follow the [one-companion design](../superpowers/specs/2026-12-01-awww-chim-estrus-integration-design.md#first-test--one-companion) and [milestone plan](../superpowers/plans/2026-12-01-awww-chim-estrus-milestone-1.md).

1. Check a fresh save and an alpha.1 upgrade. Verify registration and reload reset exactly once. With the send global absent, zero or fractional, check for zero Estrus native sampling and no Estrus HTTP traffic. With optional dependencies absent, verify ordinary Awww! still works.
2. Verify the packaged server handler on the paired endpoint. Enable Estrus on its Plugin Page, then set the game global to exactly `1.0` for this run. Choose a managed companion whose stored name and full reference match. Use a known base set such as Tentacle01.
3. Record the start, a verified scene sample and the directly attributable end. Test an empty startup scene, the first matched scene, a set mismatch and a reused thread slot. Confirm that a queued end cannot close a still-running encounter. Compare the observed count with OStim. Treat a sampled count as a lower bound when final count is unknown.
4. Use an ordinary targeted CHIM turn during the scene and after it. Capture the actual request, selected actor and prompt evidence. Record played audio separately. Verify a single scoped history row, one completed memory and absence from an unrelated NPC prompt.
5. Restore the paired checkpoint from before completion. Confirm the listener resets, old active state disappears and a retired close cannot write. Restore the completed checkpoint under a new token and confirm its aftermath reappears. Restore the pre-encounter checkpoint and confirm the aftermath disappears. Return the send global to `0.0`.

Gameplay, startup and upgrade behavior, native zero-send, paired save restoration and played audio await the disposable Skyrim run. Public/default-on testing also requires the upstream unclaimed passive-event guard.

## Scene descriptions in 0.1.0-dev.5

The server uses the installed Estrus 0.2.5 scene names and OStim action definitions to describe a known encounter set and its last verified phase in the NPC prompt. The 247 inspected stage and variation definitions use the same three OStim actions throughout a mapped phase. Scenes labelled caught, bound, and stripped give the corresponding opening facts. Sustained phases, transitions, the climax animation, the ending, and the break-free animation stay distinct. Observed orgasm count and a confirmed escape-start flag remain independent. Exact animation movement and NPC speech await the Skyrim test.

The Estrus namespace now stores the normalized full actor reference. Memory from dev.4 carries no verified reference and is ignored by the new prompt hook. The dev.5 server passed 186 PHP checks and the pinned HTTP probe against the extracted package. Replacing the reference on the same NPC row with a different stable reference or an FF reference hid both active and completed facts. The Awww! regression, settings, ESP, and archive checks passed. Both Estrus switches default to off.

## In-world accounts in 0.1.0-dev.6

The tentacle prompt identifies the Estrus plague in Skyrim. The machine prompt gives the NPC the account of stepping on a Dwemer pressure plate. These are authored explanations for the verified scene sets, with separate active and completed wording. The account stays within the affected NPC’s knowledge of the encounter. The prompt leaves the machine’s location and unobserved Reforged outcomes unspecified.

The dev.6 server extracted from the package passed the pinned CHIM HTTP fixture. It rendered both accounts during and after encounters, including the transition from a tentacle aftermath to a machine encounter. The 194 PHP checks, 22 settings integration checks, original Awww! smoke test, ESP tests, and archive checks passed. The one-companion Skyrim dialogue run remains open.

## Adversarial review fixes in 0.1.0-dev.7

- The compiled listener uses the actor orgasm event with the actor and thread ID. A late sample preserves the identity needed by the teardown callback.
- OStim’s thread-end event must contain the unique encounter tag and the actor. A matched close retires local state before sending its terminal event. The actor-only Estrus end can prompt a last owned-thread sample and a bounded recovery check without creating history on its own. When no verified escape animation was observed, the new listener omits the escape signal and the server stores it as unknown.
- The current encounter takes precedence over recent aftermath. History describes the verified set and phase using plain language. The pressure-plate account stays in character prompts as in-world context.
- Caprica, the Papyrus contract, ESP and archive checks, all 198 PHP checks, and the exact packaged server probe passed. The probe exercised a second active encounter during aftermath, a verified close with unknown escape, the new readable history, and the base Awww! smoke test.
- In disposable Skyrim, run two consecutive NPC-only encounters for the same companion. Capture a climax near the end of the first, verify one close, and confirm the second binds. Also check manual stop ordering and a recycled OStim thread slot. Skyrim event delivery, one-companion dialogue, and paired save reloads remain open.

## Duplicate-name guard in 0.1.0-dev.8

- The shared NPC lookup counts up to two exact name matches before checking the managed profile. Intake and prompt rendering require exactly one row, followed by the full-reference check.
- The disposable PostgreSQL fixture temporarily removed and restored CHIM's unique-name constraint. Before the fix, an unmanaged duplicate left the original prompt visible and a close changed memory and added history. The dev.8 package refused both managed and unmanaged duplicates. NPC memory and history stayed intact, and the unique actor resumed normal behavior after the fixture restored the constraint.
- Caprica freshly compiled both scripts from the current worktree, including its existing listener and prompt updates. The ESP ships with the send global at 0.0. The full and game-only archives use the same game payload. The standalone .dwpkg matches the embedded server package and contains the same server files as the flat catalog.
- The exact server files extracted from the standalone .dwpkg passed the pinned CHIM probe in DwemerAI4Skyrim3-test2. The original Awww! smoke, 22 settings integration checks, 207 PHP checks, Papyrus contract checks, two ESP checks, and the package test passed.
- Full ZIP SHA-256 e2c129f70ce547434013f64e00dd10c4d3b55a15b299ca9b31ccbb8eed1712fa. Standalone .dwpkg SHA-256 e51d9c7d6721e8fdaba2353815faef137bda9401f2604a5145dcf0f7a64cb8ac.
- The disposable Tentacle01 run remains the Skyrim acceptance check. The candidate defaults to off until the paired test.

## Scene variation descriptions in 0.1.0-dev.9

- The server retains the validated scene variation and describes mapped poses in the affected NPC's prompt and encounter history. Existing records that contain only a phase still render their phase description.
- The exact server payload extracted from the dev.9 .dwpkg passed the pinned comm.php probe in DwemerAI4Skyrim3-test2. The probe verified variation-specific text, actor and playthrough scope, history, and the original Awww! smoke and settings checks.
- All 220 PHP checks, both Papyrus source contracts, both ESP checks, and the archive suite passed. The full and game-only ZIPs carry the same dev.8 game binaries. The standalone .dwpkg matches the one embedded in the full ZIP and the server files in the flat catalog archive.
- Full ZIP SHA-256 bb4370734423e9152921d3fbe3b63f9070c822ef3322143be7eaaa2834acc127. Standalone .dwpkg SHA-256 db09755f3865792b1b62740d33141aab51f9f64ada8ffbc5c764efbb26dfdc03.
- Both Estrus switches default to off. Pose accuracy in Skyrim, one-companion dialogue, and paired save reloads still require the disposable gameplay test.

## Ordinary Skyrim loads in 0.1.0-dev.10

- With Auto Switch off or unset, dev.10 uses CHIM's accepted normal Skyrim load and the native legacy header. Active and aftermath prompt context belong to that load. A later load retires both windows and prevents an older packet from reopening or closing an encounter.
- The disposable probe exercised the stock CHIM init handler, matching actor intake, the registered prompt callback, one actor-scoped history row, and an old close aimed at a fresh encounter. The full pinned probe passed against the worktree. The ordinary-load branch also passed against the exact files extracted from the dev.10 .dwpkg.
- The 232 PHP checks, both Papyrus source contracts, both ESP checks, and the archive suite passed. Game binaries match dev.9 byte for byte.
- Full ZIP SHA-256 8ad2ac173441c63608341c8b46ff1cc97f652de80c305d4695b26df14fef6087. Standalone .dwpkg SHA-256 2abcd43a23b85d7cf261c77435a09ce86cd74fe5d3707c384c62178f10834ca1.
- Gameplay acceptance with an ordinary Skyrim save and FF actor pairing remain open. Both Estrus switches ship off.

## Dynamically spawned companions in 0.1.0-dev.11

Use the matching Awww! game and server packages. Any CHIM-managed companion with a unique managed profile and a matching full FF reference can participate. The game records an encounter mark on the affected actor using hidden factions in the existing Awww! ESP. On a direct dialogue turn, CHIM checks that its current responder carries that mark for the current game load. A missing, mismatched or late answer leaves the Estrus contribution empty. [CHIM command interface](https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/AIAgent/docs/CHIM/custom-plugins.md#L11-L15)

FF encounter facts use the verified active or aftermath prompt in the current load. Stock CHIM routes later playback and reads its ordinary dialogue history by NPC name. A speaker change after prompt assembly can affect playback, and model dialogue can appear in that name-based history. [CHIM playback](https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/SpeakManager.cpp#L1554-L1575) · [HerikaServer history](https://github.com/Dwemer-Dynamics/HerikaServer/blob/3b40f9abfb135e22b4abb578e98ac0270b778760/lib/eventlog_helper.php#L54-L72)

1. With CHIM Auto Switch off, load an ordinary disposable save. Enable the server setting and the game send global. Confirm the test companion is managed and has a matching full FF reference.
2. Run a known set on that companion. Ask them about it during the encounter and after it has ended. Confirm the current scene or aftermath is available on the directed turn. Check that the dialogue request streams one proof command and that the callback returns through the reserved passive handler. Repeat on a second independently spawned FF companion.
3. Reload a save made earlier in the same session. Ask the same companion before starting another encounter. Verify that the old active and aftermath blocks are absent. Start a fresh encounter and verify the new facts appear.
4. In the disposable profile, test a replacement if Skyrim reuses both name and full FF reference. Confirm the replacement receives no old Estrus contribution and can report its own new encounter. Record whether the runtime reused the reference and whether the hidden factions affected normal NPC behavior.

The exact dev.11 server package passed the pinned disposable CHIM check. The fixture used two synthetic FF companions, streamed the command through stream.php and sent responses through comm.php. A close during proof switched the rendered prompt to aftermath. A replacement's different mark, a replayed or missing response, and an ordinary save reload withheld stale context. Both scripts compiled. All 243 PHP checks, the Papyrus source contracts, ESP tests, and archive tests passed. Skyrim runtime verification is pending.

Full ZIP SHA-256 b958d15ef08181c72564daf4474fc41c0c10c8fdecf8b3d1f3ced29297923801. Standalone .dwpkg SHA-256 c631ece1f2b4d70f8a138822ece8d58de1473557f466304f907e715809817e82.

## Ordinary loads without the settings table in 0.1.0-dev.12

Estrus selects SQL that can run when PostgreSQL lacks the optional Playthrough Saves settings table. The ordinary-load read and write both verify the mode. The conditional write also compares the accepted init with the latest init. A failed existence query leaves the scope or write unconfirmed.

The regression hides the optional schema after stock CHIM has applied its database updates. The dev.11 start failed to store state. The dev.12 candidate passed ordinary intake, active context, one history row on close, reload, and stale packet rejection both with and without the metadata. The full pinned transport suite passed against the extracted dev.12 server archive. A separate PostgreSQL check created the settings table with Auto Switch enabled between the existence probe and each SQL statement. Both guards refused the older ordinary request.

The game archives carry the verified dev.11 ESP, SEQ, and Papyrus bytecode. Use the matching dev.12 server package for the ordinary-save test.

## Skyrim packet capitalization in 0.1.0-dev.13

The server accepts the case used by Skyrim for the Estrus transport marker, event kind, set, scene, and proof challenge. It preserves the actor name and verifies the same identity, load, sequence, and payload rules.

The exact packaged server accepted one recorded Skyrim start and two recorded samples through pinned CHIM comm.php. A directed companion turn rendered active context after a simulated Skyrim proof reply. A separate simulated close stored aftermath. The full disposable transport probe passed, including ordinary loads with and without the optional settings schema, two FF actors, replacement, and reload. All 249 PHP checks and the ESP and packaging suites passed. The Skyrim binaries match dev.12 byte for byte. A fresh in-game dialogue test remains open.

## Unaddressed outcries with ShARMAT in 0.1.0-dev.14

Awww! takes over an eligible ShARMAT orgasm request when its OStim scene identifies an Estrus set. It confirms the responding NPC, current encounter, and a fresh observed climax. An FF actor answers the existing actor-mark proof. A single observation can claim one outcry. The cue identifies the creature or mechanism, and CHIM receives the line with an empty listener field. ShARMAT's existing speech setting and cooldown govern its incoming notifications.

1. Use a disposable Skyrim save, dev.13 or dev.14 Awww! Skyrim files, dev.14 on the disposable CHIM server, and ShARMAT Alpha 3.1.9. Enable the existing Estrus settings and ShARMAT's Respond to Orgasms setting.
2. With one managed companion, wait for a verified climax in a known tentacle set. Check for one short cry into the air, with that companion as the speaker and an empty listener. A player who happens to be nearby is an incidental witness. Ask the companion what happened afterward and check that the source is recognizable without revealing the shout.
3. After the configured cooldown, repeat with a machine set. Run a regular OStim scene after its cooldown and check the usual ShARMAT response. Reload the earlier save and check that a late callback yields no outcry from the retired encounter.
4. Listen for the line in Skyrim and check the speaker and head tracking. The stock CHIM client controls speech presentation, including where the NPC looks.

The exact dev.14 server package passed pinned CHIM transport with ShARMAT Alpha 3.1.9, stable and FF actors, its original cooldown, and ordinary OStim routing. The separate fixture cleared a model-supplied player listener and verified duplicate, replay, wrong-set, and muted requests. The independent review exercised callback reordering, a count change during the conditional write, and listener clearing. All 249 PHP checks, both Papyrus contracts, ESP checks, and package checks passed. Model generation and Skyrim audio remain for gameplay verification.

## Spontaneous reactions in 0.1.0-dev.17

The existing Awww! ESP, quest, globals and encounter marks are reused. Replace both packages for this feature. The game needs the CHIM 3.5.1 automatic speaker API. The Awww! Plugin Page sets the reaction chance (default 60%, 0 disables spontaneous speech) and the cooldown (default 25 seconds). These controls do not modify the ShARMAT setting, count or cooldown.

The listener allows a second for phase changes to settle, then offers the current actor, encounter, sequence, pose and count on a separate eligible-actor stream. A sustained S4 or non-climax S6 can offer one further reaction about 30 seconds later. A pose variation does not restart the timer. The server rejects late entries, repetitions, unsupported phases, the set's climax animation, recent or unclaimed counts, mismatched actors and retired loads. It checks the same encounter proof as outcries for dynamic or remapped actors. A failed probability roll uses that opportunity. The cooldown starts when a reaction is accepted within the encounter.

The native request carries an Awww! suggestion marker. [CHIM's client](https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/HTTPManager.cpp#L2710-L2721) skips interruption on this route. Only Awww! promotes a validated offer into speech. The bridge tries the normal dialogue lock once and drops a busy opportunity. A pending outcry signals priority. The final stream check can suppress a stale line even after synthesis starts. [CHIM's speech manager](https://github.com/Dwemer-Dynamics/CHIM/blob/7f5909b8c58171755dab4d25c3c3c6f83378e796/Plugin/SpeakManager.cpp#L3257-L3262) recognizes the explicit rechat suppression field. A line already delivered to the game cannot be recalled. A cry may still wait for an in-flight provider request to finish.

### Disposable gameplay check

1. Use a disposable save and isolated CHIM database. Install the complete ZIP once in MO2, verify the CHIM manifest also reads 0.1.0-dev.17 and load the save. Confirm the existing send global and Record Estrus encounters are enabled. Use one eligible companion. Leave ShARMAT's Respond to Orgasms on.
2. Set the chance to 100% and cooldown to 25 seconds. Save, reload the settings page and check both values. Start one Tentacle02 scene. Let the early phases run without addressing the companion. Check the first eligible line is short, in character, has no audience and leads to no follow-up. Verify a changed pose within a phase never triggers a new entry line.
3. For a sustained phase lasting over 30 seconds, look for at most one extra opportunity. Compare active sequence and count with the passive log. Observe a climax near an optional line. Check there is one cry per accepted notification, no queued stale stage speech and one completed encounter. Confirm listener, audible timing and gaze separately. A skip is expected during another dialogue turn.
4. Set chance to 0% and save. Verify recording and automatic cries still work. Restore 60% and 25 seconds. Repeat with a paired FF actor, then reload a prior save to verify no old reaction resumes. Check an ordinary Awww! touch and a non-Estrus OStim scene for regressions.

### Candidate checksums

- Complete ZIP — `23bf9581df41f5a2090e5c12dd1580083e0149db3dd1434965599d853098fbf1`
- Game-only ZIP — `494479964af42f015120206aecf110f08771c0651d75fef425ab9ffd60eee768`
- CHIM package — `041b649284e058e3705a01d2bd0e343cc2441bfbf00d2ed4befa38ed4c990d25`
- CHIM catalog archive — `5be35f72c53cb141936071291b54887f366c20f90addc440dad58690f5eaccf9`

## Speech variation in 0.1.0-dev.19

This server-only update works with the dev.17 or dev.18 listener. Keep the game and server switches enabled for a disposable test.

1. Start a fresh encounter with a single companion. Set spontaneous reaction chance to 100% and a short cooldown just for the test. Listen for surprise and then frustration as the situation changes. A prolonged stage should sound different from its entry. Repeating a pose is still part of that phase.
2. Verify that a repeated line or recycled refrain stays silent and a fresh idea is eligible on a later opportunity. The wording check uses the last three accepted stage lines within that encounter. A new capture starts fresh. An opportunity spent on a suppressed repeat does not start a new model request.
3. With the ShARMAT setting enabled, check several separately confirmed cries. Expect one short wordless sound each, no added sentence, no listener and no rechat. The set of eight sounds can repeat on a long encounter. An unconfirmed or duplicate callback still stays silent.
4. Repeat during another dialogue turn and during a pending stage response. Check that the cry survives, the optional reaction yields, and ordinary conversation, translation and narration still work afterward. Restore the original chance and cooldown.

Use the [dev.18 timing checks](#stage-reaction-delivery-in-010-dev18) as well. ScriptQueue delivery and speech preparation can be tested offline. Actual voice quality and playback require a game test.

## Stage reaction delivery in 0.1.0-dev.18

Use the dev.17 or dev.18 game listener with server dev.18. This update changes the server only. Follow the [disposable gameplay check](#disposable-gameplay-check) and check these additional cases.

1. With reactions at 100%, confirm the stage request uses the chosen connector's configured completion budget. Check only the numeric limit. For fallback, check the fallback connector's own budget. No plugin override of 64 should apply to the stage request.
2. A single line with two short exclamations is eligible. Check that it is unaddressed and causes no reply. An ordinary transition from S1 to S2 may let a pending reaction finish within 10 seconds of the transition and 20 seconds of acceptance. A 53-second-old reply must stay silent.
3. On a long hold, check a delayed opportunity at 85 seconds after a fresh pose sample. Repeated offers for that hold, stale observations and any offer in a climax phase must stay silent.
4. During a slow reaction, verify the count and cry can complete independently. Check that no old reaction plays over the cry. Repeat with a normal conversation taking the dialogue lock and confirm that the optional response yields.

Use the CHIM clock for elapsed time. A cached catalog version, HTTP 200, and server-side generation alone cannot establish audible playback.

## Speech delivery in 0.1.0-dev.20

Install both dev.20 components between scenes. Keep the previous package and a disposable save. Leave the normal ShARMAT cooldown in place. Note existing settings before changing them.

1. Enable recording in Skyrim and CHIM. On one managed companion, set reaction chance to 100% and the cooldown to 25 seconds. Use a long encounter, including a short-set sixth phase such as ETC09. Check for comments in quiet gaps after 30 seconds and a different thought later in the same phase. A pose change alone must not produce another roll.
2. Compare the OStim count, accepted claims, one unaddressed speech frame per claim and actual playback separately. Include a pair of distinct counts less than 30 seconds apart and duplicate callbacks. Listen for short character-specific vocal reactions without an addressed sentence or rechat. Confirm a second actor has a different voice pattern. An early callback can wait up to 2.5 seconds outside MAIN for its matching sample.
3. Start another turn or cause a verified cry while a comment is pending. Expect priority speech first. A fresh opportunity may follow for up to 45 seconds only if the same actor, encounter and phase are still valid. Finish the encounter, change phase or reload before a retry and verify silence from the prior opportunity.
4. Turn reaction chance to zero and verify a confirmed cry still works. Mute ShARMAT speech and verify counts continue without cries. Check an ordinary OStim scene retains its cooldown. Restore the prior settings.

The offline replay substitutes generation and voice, reuses observed count intervals, and simulates the cooldown rewrite. It cannot establish provider throughput, in-game timing or audible speech.

## Spoken outcries in 0.1.0-dev.21

When upgrading from dev.20 via the web interface, keep the existing game bridge and update the server between encounters. Use a disposable save. Repeat the [dev.20 timing and identity checks](#speech-delivery-in-010-dev20) with the following speech checks.

1. Verify that a short spoken exclamation can reach the voice and subtitle unchanged. Check that the companion speaks into the air and that no automatic reply starts.
2. Let an unrelated dialogue turn hold a verified cry until the scene closes. Check for one brief response with the correct cause and no second line. A repeated callback must stay silent.
3. Compare a regular stage comment and an ordinary OStim interaction. The eight-word limit applies only to the Awww! outcry.

The isolated replay checks the text sent for synthesis, subtitles and history. Actual delivery, voice inflection and timing need a gameplay check.

## Independent outcries in 0.1.0-dev.22

Update the server and game-only ZIP together between sessions. Use the existing ESP and one Awww! installation. The new listener uses the same non-interrupting eligible-actor stream as stage offers. The passive count is still authoritative. An offer alone cannot increment it. Within three seconds, a competing pose or terminal packet may carry the first positive observation. Only the sequence and pose that first recorded the new count can authorize the independent offer.

1. Use a disposable save with one uniquely managed companion. Confirm the server reports dev.22 and MO2 resolves the listener from this version. Enable encounter recording and ShARMAT speech. Check two positive count changes less than 30 seconds apart. Confirm at most one unaddressed voice and subtitle per change even when both native callbacks stop at the ShARMAT cooldown. Check that the new offer can also lose to a native callback without producing an echo.
2. Listen for short spoken reactions with different wording. Confirm a repeated phrase cannot feed the next outcry through chat history. Speak normally afterward and confirm normal conversation history is still present. The bridge keeps word fingerprints for the last eight approved spoken cries in this encounter. Contractions can produce multiple tokens. It makes no extra model call to vary wording.
3. With stage frequency temporarily at 100%, check a first S3 response delivered 22 seconds after acceptance and 14 seconds into S4. The new limits are 35 seconds overall and 20 seconds into one ordinary forward transition. Supersede a pending comment with a count, escape or end and verify silence from that comment. A deferred opportunity stays in its original phase.
4. Hold another dialogue turn, then confirm the verified cry can wait. Repeat at 0% stage frequency and with ShARMAT speech muted. Confirm mute suppresses both routes while recording continues. Check ordinary OStim cooldown, a second actor, and a reload. Verify no stale offers, prompt context or reused speech from the old load. Restore the prior settings.

The transport fixture simulates ShARMAT's early exit and replays 20 count changes, including 12 with both native callbacks blocked. It substitutes the model and voice provider. It cannot prove actual Papyrus scheduling, speech latency or audible playback.

## Ordered speech in 0.1.0-dev.23

This server update reuses the five dev.22 Skyrim runtime files. Apply the server update between encounters. Keep the listener enabled and keep ShARMAT's speech switch on for the positive check.

### Disposable gameplay check

1. Use one known nearby CHIM companion. For a predictable test set spontaneous chance to 100% and cooldown to 25 seconds, noting the original values. Use a normal save load so CHIM records the load boundary.
2. Start Tentacle01 while one ordinary dialogue turn is underway. Capture the passive count samples and the matching AIAgent speech start and finish records. Check for one unaddressed line per fresh increase, in increasing order. Note actual sample-to-playback times separately from the server's 15-second deadline for issuing a frame. A busy voice provider or game queue can still delay playback.
3. Let stages 4 and 6 run for at least 30 seconds each. Look for different short comments in quiet gaps. A comment needs a fresh offer, more than five seconds since a claimed count, idle dialogue, and the configured cooldown. A new count during synthesis should cancel a pending comment. No speech should request a reply.
4. Repeat with spontaneous chance at 0%. Cries should remain eligible. With the ShARMAT switch off, verify no cries. Restore both original settings. Reload after the encounter and confirm no queued speech carries over.

Offline checks use synthetic actors and a substitute voice provider. Only gameplay can establish audible order, timbre and playback latency.

### Offline results for dev.23

The extracted package passed the pinned CHIM HTTP and PostgreSQL probe. At 100% chance the accelerated 12-count replay delivered all 12 in order and five comments in five selected eligible gaps across stages 4 and 6. The simulation advanced the relevant timers and used synthesized input packets. It retained CHIM's speech preparation and final output, with a stand-in for the voice service. The earlier 18- and 20-count replays also passed.

Reversed offers and 4.1 seconds of blocked synthesis delivered 1, 2 and 3 in order. A voice blocked beyond 15 seconds yielded to a fresh comment and the next cry. An expired or interrupted stage request released its opportunity while its provider was still running. No canceled line appeared in the checked prechat or chat rows. Both mute controls applied at final delivery. The separate actor checks included paired and unpaired FF actors and changed load and speaker cases.

The server package SHA-256 is b013ac4d72282795f2dcf86e600afcbcb9ad2348ee43a2529717f514f9b06269. The complete ZIP SHA-256 is 61712636e05f3134a4a7ff46336706beea30540e63147d0d6e7cb0d96d4d2afa.

## Organic speech in 0.1.0-dev.24

This server update removes all canned Estrus cry and sustained-hold replies and routes both through the character model. It reuses the five dev.22 Skyrim runtime files. Update the server plugin between encounters. Keep the listener enabled and keep ShARMAT's speech switch on for the positive check.

### Disposable gameplay check

1. Update only the Awww! server plugin to `0.1.0-dev.24` (keep the dev.22/dev.23 game bridge). Set spontaneous reaction chance to 100% and cooldown to 25 seconds for testing, noting the original values.
2. Start a Tentacle01 or Tentacle02 encounter. Verify each observed count produces a brief, unaddressed, visceral character-voiced cry (not canned phrases like "Oh, mercy!" or "Goodness!"). Note actual sample-to-playback latency against the 15-second server delivery deadline.
3. Let sustained stages 4 and 6 run past 30 seconds and verify organic character-voiced hold thoughts appear in quiet gaps without requesting replies or repeating earlier phrasing.
4. Repeat with spontaneous chance at 0% (cries remain eligible) and with ShARMAT speech muted (no cries). Restore both original settings.

### Offline results for dev.24

All 19 extracted server files matched `server/` byte-for-byte. Verified PHP lint, `tests/run.php` (512 checks), Python ESP and package tests (3/3), Papyrus source contracts (3/3), isolated PostgreSQL actor checks (80 checks), and the full network-isolated CHIM HTTP transport probe against the extracted `chim-plugin.tar.gz` (including 31 settings checks, 12 ordered organic cries, and 5 organic long-stage holds with `FORCE_MAX_TOKENS` unset, `AVOID_TTS_CACHE` enabled, and cry prompt bloat cleared).

The server package SHA-256 is a8c201d9b1d74aabd99aae79ddd3b12d5c4e1bbe8a328b46202ab074cede5cf1. The complete ZIP SHA-256 is 70aa6169ef0d90b8885465442987d11ae0a60a8ee2749c9fcdd9f2cd4acda421. Live model tone, connector latency against the 15-second deadline, and audible Skyrim playback require a gameplay test.

## Visceral stage reactions in 0.1.0-dev.25

This server update replaces tame stage and sustained-hold acting directions, reaction cue framing, and `prerequest.php` event labels with raw, visceral phrasing matching `awwwEstrusPhase()`. It also adds cumulative climax count progression to stage/hold cues and blocks parroting `"climax cry"` alongside `"cry of ecstasy"`. It reuses the five dev.22 Skyrim runtime files.

### Disposable gameplay check

1. Update only the Awww! server plugin to `0.1.0-dev.25` (keep the dev.22–dev.24 game bridge). Set spontaneous reaction chance to 100% and cooldown to 25 seconds for testing, noting the original values.
2. Start a Tentacle01 or Tentacle02 encounter. Check that entry, hold (`s4`/`s6`), and aftermath reactions match the intensity of the physical situation and reflect prior forced climaxes instead of polite or heroic barks.
3. Verify cries remain brief, raw, unaddressed, and free of prompt-leak narration, and restore both original settings afterward.

### Offline results for dev.25

All 19 extracted server files matched `server/` byte-for-byte. Verified PHP lint, `tests/run.php` (521 checks), Python ESP and package tests (3/3), Papyrus source contracts (3/3), isolated PostgreSQL actor checks (80 checks), and the full network-isolated CHIM HTTP transport probe against the extracted `chim-plugin.tar.gz` (including 31 settings checks, 12 ordered organic cries, and 5 organic long-stage holds with the updated visceral hold cue).

The server package SHA-256 is 22f51526e57e880e8a0d92f2b36d517975b7dc419417f4e77ec12d60a65fa0a3. The complete ZIP SHA-256 is 23e075751afd4c568040b306dd80e2c8f39affd36ec4be871907a9b6d2cbc2e6. Live model tone, connector latency against the 15-second deadline, and audible Skyrim playback require a gameplay test.

## Filter fixes in 0.1.0-dev.26

This server update fixes three live-log filter defects that caused organic Estrus cries to fall back to monosyllables and stage/hold reactions to drop silently. It reuses the five dev.22 Skyrim runtime files.

### Disposable gameplay check

1. Update only the Awww! server plugin to `0.1.0-dev.26` (keep the dev.22–dev.25 game bridge).
2. Run a sustained Estrus encounter (e.g. `Machine01` or `Tentacle01`) with a companion whose cries share a character catchphrase or possessive opener (e.g. `"Oblivion's..."`). Verify distinct cries survive intact instead of collapsing to vocal fallbacks, and 9–14 word cries pass through.
3. Confirm breathless stage/hold reactions containing mid-sentence ellipses (`... `) reach playback without being silently dropped.

### Offline results for dev.26

All 19 extracted server files matched `server/` byte-for-byte. Verified PHP lint, `tests/run.php` (528 checks including the live Twilla regressions), Python ESP and package tests (3/3), Papyrus source contracts (3/3), isolated PostgreSQL actor checks (80 checks), and the full network-isolated CHIM HTTP transport probe against the extracted `chim-plugin.tar.gz` (including 31 settings checks, 12 ordered organic cries, and 5 organic long-stage holds).

The server package SHA-256 is 4bbfb9fb1bb33e513824b2636eacc3d61c8d983548b4aac4513fa41ff6b28ae1. The complete ZIP SHA-256 is cff3364687f8ce3a6ed7d0c6ab5db4b66d7e4ae569715caf7c1bf1ad3cb15a10. Live model wording and audible Skyrim playback require a gameplay test.

## Cry repeat-history fixes in 0.1.0-dev.27

This server update fixes the remaining `dev.26` cry repeat false positives (`ahh` breath variant and filler-heavy 4-word contiguous runs), switches cry content overlap to strict majority, and defers `recent_cries` recording until wire delivery so unheard/stalled cries cannot poison later counts. It reuses the five dev.22 Skyrim runtime files.

### Disposable gameplay check

1. Update only the Awww! server plugin to `0.1.0-dev.27` (keep the dev.22–dev.26 game bridge).
2. Run a sustained encounter (`Machine01` or `Tentacle01`) with repeated climaxes. Verify fresh organic cries sharing breath spellings or short filler phrases pass through intact instead of collapsing to vocal fallbacks.
3. Confirm stalled/timed-out cries do not poison subsequent cries' repeat history.

### Offline results for dev.27

All 19 extracted server files matched `server/` byte-for-byte. Verified PHP lint, `tests/run.php` (530 checks including live `78578`/`78579` regressions), Python ESP and package tests (3/3), Papyrus source contracts (3/3), isolated PostgreSQL actor checks (80 checks), and the full network-isolated CHIM HTTP transport probe against the extracted `chim-plugin.tar.gz` (including 31 settings checks, 12 ordered organic cries, 5 organic long-stage holds, and the unheard-cry `recent_cries` check in `74-11`).

The server package SHA-256 is f6e04d8ee8cbaf8f67b3cfc067be3349a7977ee5ad7e2774c62d7ab28e7f4af0. The complete ZIP SHA-256 is 0d9e842244c92fd4b38d540ce435e938457a9400d8db941a5a3bce0093e7466f. Live model wording and audible Skyrim playback require a gameplay test.
