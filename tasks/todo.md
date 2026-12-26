# Combined Awww! and Estrus actor identity

- [x] Pin the verified Estrus dev.14 baseline and bring forward the ordinary Awww! memory v2 repair.
- [x] Reproduce ordinary FF refusal and add tests for enrollment, actor replacement, proof replay, and save scope.
- [x] Implement actor-owned identity, explicit enrollment, and gated touch and Estrus state.
- [x] Verify the combined source, compile the game scripts, and build the matched packages.
- [x] Resolve the Astra adversarial review findings and obtain the final verdict.
- [ ] Owner gameplay check for Skyrim identity persistence, replacement and paired save branches.

## Review

- GPT-6.2 Astra at high effort cleared the fifth source review for the supported single-active-encounter flow. Resolved wrong-row pairing, wrong-actor outcry, stale browser history and back-to-back callbacks.
- The 310 PHP checks, 30 PostgreSQL checks on the extracted server package, ESP and archive suites, PHP lint and all three Papyrus source contracts passed. Caprica compiled all three scripts with the existing custom event warnings.
- The full archive carries the matched game and server payload. SHA-256 `b83a49387693bd8221f26176dc82edeb69b7f8954937aff4675446755b7cb8f5`.
- The user will check live Skyrim scheduling, cold-restart marker persistence and exact FF reference reuse in gameplay. All automated work ran in isolation.

# Estrus encounter and outcry repair

- [x] Pin the verified dev.15 baseline and correlate the installed dev.14 logs.
- [x] Confirm the stale ESL reference in CHIM profile history during Aylin's encounters.
- [x] Reproduce mismatched-reference intake and a cry held behind dialogue in focused tests.
- [x] Preserve confirmed encounters through reference refresh and verify the speaker at delivery.
- [x] Keep a verified cry on CHIM's queued request after scene close and reject reloads or replacement actors.
- [x] Re-run focused runtime fixtures, review and build matching archives.

## Estrus repair review

- During both live Aylin encounters, CHIM still cached the earlier light-plugin slot. The live packets used a different full reference. The old strict comparison rejected the start and subsequent updates.
- The bridge records the full live reference and requires a matching current-load encounter proof for a remapped prompt or cry. The cached CHIM row and stock name-scoped history remain outside that remapped write.
- The verified count travels with its original request through CHIM’s MAIN wait. The wait emits empty HTTP frames. Delivery checks scope, responder and each count independently, including when End arrives or another verified count ran first.
- The isolated tests passed 310 PHP checks, 50 PostgreSQL checks against extracted package files, all three Papyrus source contracts, and three ESP/archive checks. Caprica compiled three scripts. A private HTTP test on the installed CHIM semaphore implementation verified a 12-second wait with a seven-second idle deadline and a disconnected client.
- An independent read-only source review cleared the supported single-current-encounter flow. A new encounter or a load change retires its pending cry. Skyrim playback needs a game test.

# Spontaneous Estrus reactions in Awww! dev.17

- [x] Pin the dev.16 baseline and add failing tests for settings, stage eligibility, routing and cry collisions.
- [x] Implement bounded reaction opportunities in the existing listener and the Awww! server extension.
- [x] Test priority, suppressed output, speaker identity, configuration, passive intake and the original cry on the isolated server.
- [x] Compile, build the paired packages, inspect the extracted candidate and record the review.

The implementation plan is in [docs/superpowers/plans/2026-12-06-awww-stage-reactions.md](../docs/superpowers/plans/2026-12-06-awww-stage-reactions.md).

## Stage reaction review

- The published dev.16 source at 0db8444 was the clean baseline. The new behavior failed before implementation in PHP, the Papyrus and archive contracts, and the isolated HTTP fixture.
- The new listener keeps passive intake independent, offers an eligible speaker once per normalized phase and allows one repeat in a sustained phase. The default is 60% per opportunity and 25 seconds between accepted reactions within one encounter. The settings form supports 0% without affecting outcries.
- A busy MAIN discarded the optional line. A cry during simulated synthesis waited, displaced the stale line and survived encounter close exactly once. A timed-out callback with no count cancelled the pending line without claiming an outcry. A subsequent verified count still produced its cry. The FF hold and zero-frequency cases passed.
- The independent review identified timeout cancellation, stale phase re-entry and stale settings after save. Each had a failing regression and passed after correction. Output is limited to one short, unaddressed speech frame with explicit rechat suppression.
- The extracted dev.17 package passed 338 PHP checks, 50 isolated PostgreSQL checks and the pinned HTTP suite including 31 settings checks. All three Papyrus source contracts and three Python ESP/archive tests passed. Caprica compiled all three scripts with expected custom-event warnings. The ESP did not change. The catalog, embedded and standalone payloads matched.
- Gameplay, model wording and audible playback remain untested. A provider call already running can delay a cry. A line already handed to Skyrim cannot be withdrawn. No live installation or publication was performed.

# Restore timely stage reactions in dev.18

- [x] Trace connector 94 and the stages that produced no playable response. Keep the live setup read-only.
- [x] Reproduce the short connector budget, delayed stages, held phase and rejected speech in failing tests.
- [x] Adjust Awww! generation and delivery while preserving actor, encounter, load, outcry and rechat protections.
- [x] Exercise the isolated CHIM collision fixtures, verify the archives and review the changes.


## Dev.18 review

- A 64-token override on stage prompts cut off a structured response before the message field. A second HTTP 200 stream contained a provider error. CHIM records its category and drops that frame before debug logging, so its upstream detail is unknown. In a disconnected comparison the pinned driver built 64 for both dev.17 test requests and the configured 4096 and 3000 for dev.18. Replay of the truncated, provider-error and complete cases returned the expected parser statuses.
- The actor and count checks still apply at delivery. A line may trail one forward step for ten seconds within its twenty-second lifetime. A recent sample can keep the single hold offer eligible through a pause. The cry prompt and claim path are unchanged.
- Passed 350 PHP checks, 50 PostgreSQL checks, 31 settings checks, all three Papyrus contracts and three ESP and packaging tests. The extracted server passed the network-isolated CHIM probe. A cry finished during a pending reaction, a normal turn suppressed a late line, and a cry waiting on an unrelated turn survived close exactly once.
- All 17 server files match across the web archive, standalone package and source. Game runtime files match dev.17. The live setup was read-only. No real model, voice, installation or gameplay test was run for this candidate.

# Awww! dev.19 — dialogue variation and one short cry

- [x] Confirm dev.18 and the CHIM hook order, including what reaches speech synthesis and the game.
- [x] Reproduce repeated language, a multi-part cry and missing stage direction with failing tests.
- [x] Vary stage and hold directions, avoid recent wording locally and enforce a single brief unaddressed cry.
- [x] Preserve identity checks, cooldown, lock order, outcry priority, and the game-side payload. Build and test extracted dev.19.
- [x] Review independently, address confirmed issues, rerun verification and record the remaining runtime checks.

## Dev.19 review

- Reproduced missing phase direction, repeated speech and an oversized multipart cry. Added stage and hold directions, limited repeat detection to the last three accepted lines per encounter, and enforced one brief unaddressed sound for an eligible confirmed cry.
- Independent adversarial review found three defects. Fixed pronunciation and raw dialogue leaking past the cry transform, duplicate audio under changed subtitles, and a late cry or expired reaction during the final database update. The reviewer independently rechecked the fixes and package, then cleared the test-only changes as well.
- Passed 391 PHP checks, 56 PostgreSQL checks, 31 settings checks, three ESP and package tests, all three Papyrus contracts, and the focused and full isolated CHIM transport runs with the extracted package. The focused run uncovered a cold stock NPC catalog query and a transient worker teardown race. Collecting statistics in the disposable fixture reduced that query from 7324 ms to 0.961 ms. Kept the original five-second delivery deadline and verified cleanup failure paths.
- Reviewed server package SHA-256 7d1feffddf775efe63d943809dfd1e689603b39b471d51a9a389ed7ab0731386. All 18 server files match the package and catalog. The five game runtime files match dev.18.
- A last-moment cancellation can leave a suppressed line among the three recent fingerprints until displaced or the encounter ends. Eight sounds can cycle. Tests used synthetic speech with a populated database. Live cold-start latency, model wording, voice playback and gameplay remain unverified. No installation or publication.

# Awww! dev.20 — independent cries and sustained reactions

- [x] Reproduce the cooldown, early signal, long phase, brief voice and interruption cases with focused fixtures.
- [x] Bind confirmed counts independently of ShARMAT's generic cooldown. Keep mute, duplicate, identity and ordinary-scene protections.
- [x] Give each actor brief varied cries and offer fresh situational speech in sustained phases. Defer interrupted opportunities only while still relevant.
- [x] Compile and package the existing bridge, verify the extracted build and replay the recorded timing offline.
- [x] Request independent adversarial review. Fix confirmed defects, rerun checks, repeat review and record limits.

## Dev.20 review

- Verified each confirmed count independently of the generic cooldown. The offline replay of 18 counts with paired callbacks delivered one speech frame per count, including the sample delayed by 1.786 seconds. Two late stage 6 opportunities succeeded in quiet gaps.
- Preserved short, unaddressed actor-specific cries. Stage comments require words. An interrupted opportunity may be offered once again in the same phase for up to 45 seconds. Old dialogue is discarded.
- The adversarial reviews caught stale retries, sound-only comments, a late veto during the final write, rerolls after filtered output, and misattribution of rapid or replayed callbacks. Added regressions and fixed each confirmed case. The final independent review cleared this package, including both orders of dialogue lock acquisition and the 64-entry claim limit.
- Passed 418 PHP checks, lint on the 17 packaged PHP files, 63 private PostgreSQL checks, 31 settings checks, all three Papyrus contracts, three ESP and package tests and the full network-isolated pinned CHIM transport run. All 18 server files match the package.
- Caprica compiled the scripts with its usual event warnings. Only the listener runtime changed. Champollion still cannot reconstruct StartEncounter at high level. Disassembly verified that routine is identical to dev.19 and only the five intended routines changed.
- No live installation or publication. Synthetic speech cannot verify actual provider latency or audible playback. More accepted cries can use more model and voice calls. Comments still depend on quiet gaps.

| Archive | SHA-256 |
| --- | --- |
| `AwwwCHIMBridge-0.1.0-dev.20-game-only.zip` | `cbc8169a1388fc466caca5c76ecca5fb368e23737f094684c43ca450edca350d` |
| `AwwwCHIMBridge-0.1.0-dev.20.zip` | `9c6842c6dcb850f5e8522533f92187a0a42f1d982c7f01cd8d8187ff8273ad61` |
| `awww_bridge-0.1.0-dev.20.dwpkg` | `24ea8a9f9b805ea02617701c23508a3d50fc2c1bdf7c780035a04eb5aebfae99` |

## Awww! spoken outcries after dev.20

- [x] Compare stage and outcry prompts and reproduce the loss of valid short words through the real transformer and speech frame.
- [x] Allow one short spoken exclamation from restrained to startled. Keep the verified cause, no addressee, one line and rechat suppression.
- [x] Verify the real CHIM transport offline, check both active and queued reactions and record limits.

### Spoken outcry review

- The original filter replaced all four short spoken examples. The revised cue requests the character's own words, from restrained to startled. The transformer keeps a single unaddressed exclamation of up to eight words. Unusable text still has a short vocal fallback.
- The full offline CHIM probe passed with immediate and delayed spoken lines. The final name check distinguishes a player's first name from letters inside other words. Rechecked the speech path after that change with the isolated CHIM fixture, including one speech frame per verified count and no automatic rechat.
- Passed 441 PHP checks, 17 file lint checks, 63 PostgreSQL checks, 31 settings checks, three ESP and packaging tests and three Papyrus contracts. Standalone checks needed the usual CHIM initialization and settings rows plus a valid private socket path. No live server, model or voice provider was used. No release or installation.

## Awww! dev.22 — independent cries, timely comments and varied speech

- [x] Trace the actual ShARMAT exit and CHIM ordering. Reproduce missed counts, late speech and repeated wording.
- [x] Route verified outcries independently inside Awww! with one claim per count, respecting identity, mute, close and ordinary scenes.
- [x] Accommodate the observed stage delay without reviving obsolete lines. Keep cry priority.
- [x] Preserve spoken words while preventing repeated cry wording from feeding the next response.
- [x] Build dev.22, verify the offline artifacts and run the CHIM transport, identity and packaging checks.
- [x] Obtain an independent adversarial review, fix and retest confirmed findings, repeat to clearance and document limits.

### Review

- Reproduced the missing cooldown route, the rejected 22-second line 14 seconds into S4 and the repeated wording on dev.21. The early-exit fixture, exact count proposal and the guarded delivery path now pass. The 20-count replay had one unaddressed frame per count, including 12 blocked pairs. The separate 18-count replay passed. The busy-dialogue race let one of the two requests speak after close.
- The first independent review found the shared sequence race, stale speech after an identity or load change and short echoes. The second found a later packet could carry the first confirmed count. Fixed and tested both orders of a pose change and End. The third review cleared the rebuilt ZIP with no remaining objections.
- Passed 450 PHP checks, 17 PHP file lints, 77 private PostgreSQL checks, 31 settings checks, three ESP and packaging tests and three Papyrus contracts. A separate packaged voice test retained only the first repeated image in 16 runs of eight related lines. The pinned HTTP replay used the same server package as the final build. Its model and voice outputs were simulated.
- Caprica compiled the three scripts with the existing event warnings. The only game runtime change is the listener. Champollion's high-level decompiler still stopped in StartEncounter. Disassembly confirmed the compiled sample, close, three-second limit, sequence receipt and eligible-actor offer. The server archive, catalog and all 18 files matched the checkout. Full ZIP SHA-256 is 4366b16b7a424c78a655e08744442db2862686965ce8af8474faaa92952dd00c. Server package SHA-256 is 38c1e89f2491b7d4e63fb4abd2dcea78797354cc379d9ea163f949ee8cd60be3.
- This is a local build. No publication, installation or live test. Update the MO2 listener and CHIM plugin together. Verify actual scheduling, provider latency and audible playback in a disposable game session.

## dev.23 ordered cries and stage opportunities

- [x] Reproduce the delayed and out-of-order cries and missed stage opportunities offline using the Rikke timings.
- [x] Bound cry delivery, enforce order, and protect eligible stage comments without delaying cries. Keep actor, encounter, settings and audience checks.
- [x] Build dev.23, verify the extracted extension and unchanged game files, then resolve independent adversarial findings and retest.

### Review

- The dev.22 ledger allowed a lower count after a higher one. Ordinary dialogue contention and long generations also kept the signal busy across the gaps. The updated bridge uses verified count tickets, short voiced lines and a 15-second delivery deadline. Rapid sustained holds use local English wording. Entries and quieter holds retain the model.
- The first adversarial pass found a real reverse-order race after 3 seconds, canceled lines entering history, and integration risks around profile generation, mute changes, animations and provider stalls. Reproduced the 4.1-second loss and the expired provider blocking a hold. Added fresh delivery checks and bounded the time that a voice can block other work.
- The second pass found canceled model calls still blocked fresh comments. Reproduced it, replaced the lifetime semaphore with a ticket for the current reaction, and tested replacement while the old request remained blocked. The third pass cleared the package with no objections.
- The final extracted package passed the full private HTTP probe including 12 ordered cries and five selected eligible comments at 100%, plus the 18- and 20-count replays. Passed 475 PHP checks, 18 PHP file lints, 80 private actor checks, 31 settings checks, three Papyrus contracts and three Python package and ESP tests. All 19 server files matched the checkout and all five Skyrim binaries matched the published dev.22 game ZIP.
- Server package SHA-256 b013ac4d72282795f2dcf86e600afcbcb9ad2348ee43a2529717f514f9b06269. The local candidate has not been published or installed. The live game and server were untouched. Actual voice timing and playback require a game test.

# Remove canned Estrus cries and holds; restore organic LLM path

- [x] Add failing unit tests for removed canned helpers, visceral cry cue/directions, internal exclamation handling, and vocalization-only repeat/invalid fallback.
- [x] Update `server/lib/estrus_voice.php`, `server/lib/estrus_cry.php`, and `server/lib/estrus_reaction.php` to remove canned replies and keep organic cries/holds varied and safe.
- [x] Update `server/prerequest.php`, `server/prompts.php`, `server/context_pre.php`, and `server/context.php` so cries and holds reach the character model with slimmed cry context and fresh delivery gates.
- [x] Update `tests/integration/estrus_transport_probe.py` to exercise organic model generation, `returnLines`, wire filtering, ordering, stall handling, and history suppression.
- [x] Verify with PHP lint, PHP unit tests, Python unit tests, Papyrus contract tests, disposable PostgreSQL integration checks, and the network-isolated CHIM transport probe.
- [x] Confirm zero canned strings remain in `server/` and record review notes.

## Review

- Removed `awwwEstrusQuickCry()` and `awwwEstrusQuickHold()` completely and turned `server/context.php` into a pre-LLM freshness gate (`AVOID_TTS_CACHE = true`) so both cries and sustained holds go through the character model (`call_llm()`). `server/context.php` remains in `SERVER_FILES` so in-place upgrades overwrite `dev.23`.
- Slimmed non-essential prompt bloat (`contextDataFull`, `compactHistoryBlock`, `memoryInjectionCtx`, `PROMPT_NEARBY_SECTIONS`, `OGHMA_HINT`, `rumorsText`, `bookReadingTaskText`) on `ext_awww_estrus_cry` in `context_pre.php` to keep organic LLM cry calls fast and focused without setting `FORCE_MAX_TOKENS`.
- Updated cry cues and acting directions to visceral, raw involuntary-climax prompts with active phase context and climax count progression (`climax #N`), allowed one internal `!`/`?` burst and cut-off dashes (<=8 words), and switched repeat/invalid fallbacks to varied em-dash vocalizations (`Ah—nghh!`). Removed the vocalization skip in `awwwEstrusApproveCry()` so organic/fallback vocalizations are also fingerprinted in `recent_cries`.
- Preserved all `dev.23` lock-freedom, count-ticket ordering, 3s reorder grace, 15s freshness deadline, stall expiry, mute switches, and `PATCH_DONT_STORE_SPEECH_ON_DB` history suppression.
- Verified in `DwemerAI4Skyrim3-test2`: PHP lint passed across all server/test files, `tests/run.php` passed (`OK 512 checks`), Python ESP/package tests passed (3/3), Papyrus contract checks passed (3/3), `unified_actor_pg.php` passed (`OK 80 isolated PostgreSQL actor integration checks`), and the full network-isolated CHIM HTTP transport probe passed including 31 settings checks and 12 ordered organic cries + 5 organic long-stage holds.
- Bumped version to `0.1.0-dev.24` (server-only update; reuses the five `dev.22` Skyrim runtime files). `awww_bridge-0.1.0-dev.24.dwpkg` SHA-256: `a8c201d9b1d74aabd99aae79ddd3b12d5c4e1bbe8a328b46202ab074cede5cf1`. `AwwwCHIMBridge-0.1.0-dev.24.zip` SHA-256: `70aa6169ef0d90b8885465442987d11ae0a60a8ee2749c9fcdd9f2cd4acda421`. `chim-plugin.tar.gz` SHA-256: `c1da9f61ef0d0c894d2cf8175ef78a366fae312a7fbc69d4c45b95d5f09bc51d`. Live LLM tone, connector latency against the 15s deadline, and audible Skyrim playback require an in-game/live-model test.

# Replace tame stage/hold reaction framing and request labels

- [x] Add failing unit tests for visceral stage/hold directions, reaction cue (with climax progression, hold, and deferred phrasing), and `climax cry` prompt-leak filtering.
- [x] Extract `awwwEstrusReactionCue()` and rewrite `awwwEstrusReactionDirection()` + `awwwEstrusCryWords()` in `server/lib/estrus_voice.php`, call `awwwEstrusReactionCue()` from `server/prompts.php`, and update `server/prerequest.php` labels.
- [x] Update `tests/integration/estrus_transport_probe.py` hold-cue assertion.
- [x] Verify with PHP lint, `tests/run.php`, Python unit tests, Papyrus contracts, `unified_actor_pg.php`, and the isolated CHIM HTTP transport probe.
- [x] Record review notes (keep `manifest.json` at `0.1.0-dev.24` until requested).

## Review

- Replaced all tame stage and sustained-hold acting directions in `awwwEstrusReactionDirection()` with visceral phrasing matching `awwwEstrusPhase()`.
- Extracted pure `awwwEstrusReactionCue(array $offer)` in `server/lib/estrus_voice.php` (called by `server/prompts.php`) with cumulative climax count (`forced you to climax once` / `N times`), visceral register (`raw, visceral, and unfiltered, never polite or mild`), and updated hold/deferred wording.
- Updated `server/prerequest.php` event labels from `'A spontaneous reaction to the current situation.'` to `'A raw reaction during the Estrus encounter.'` and from `'A spontaneous exclamation.'` to `'An involuntary climax cry.'`.
- Added `climax cry` alongside `cry of ecstasy` in `awwwEstrusCryWords()`'s anti-prompt-leak reject regex.
- Verified in `DwemerAI4Skyrim3-test2`: PHP lint passed, `tests/run.php` passed (`OK 521 checks`), Python tests passed (3/3), Papyrus contracts passed (3/3), `unified_actor_pg.php` passed (`OK 80 isolated PostgreSQL actor integration checks`), and the full network-isolated CHIM HTTP transport probe passed (31 settings checks, 12 ordered organic cries, 5 organic long-stage holds in 3.3s).
- Bumped version to `0.1.0-dev.25` (server-only update; reuses the five `dev.22` Skyrim runtime files). `awww_bridge-0.1.0-dev.25.dwpkg` SHA-256: `22f51526e57e880e8a0d92f2b36d517975b7dc419417f4e77ec12d60a65fa0a3`. `AwwwCHIMBridge-0.1.0-dev.25.zip` SHA-256: `23e075751afd4c568040b306dd80e2c8f39affd36ec4be871907a9b6d2cbc2e6`. `chim-plugin.tar.gz` SHA-256: `558322dde7172641cf7bb037ad87eeff281721f1c9df7c5154adc5a363918cce`.

# Fix false-positive cry fallbacks and dropped reactions from live logs

- [x] Add failing regression tests reproducing Twilla's live cries (`78566`–`78573`) and reactions (`78565`, `78568`).
- [x] Keep contractions/possessives whole in `awwwEstrusReactionSignature()`, compare overlap against `max()` in `awwwEstrusRepeated()`, add `i'm it's` to filler words, and raise `awwwEstrusCryWords()` limit to 14 words.
- [x] Ignore ellipses (`... `) when counting sentence breaks in `awwwEstrusReactionText()`.
- [x] Update cry and reaction cues to override CHIM's global 30–70 word rule and keep cries in one unbroken breath; update `estrus_transport_probe.py` word bound.
- [x] Verify with PHP lint, `tests/run.php`, Python unit tests, Papyrus contracts, `unified_actor_pg.php`, and the isolated CHIM HTTP transport probe.
- [x] Record review notes (keep `manifest.json` at `0.1.0-dev.25` until requested).

## Review

- Live `DwemerAI4Skyrim3` log analysis (`78564`–`78573`, Twilla Thistlewink) proved the model generated strong organic lines, not monosyllables:
  - `78566`, `78567`, `78569`, `78570`, `78572` were falsely flagged as repeats of `78564` (`"Oblivion's rafters - ah!"`) because `awwwEstrusReactionSignature()` split apostrophes (`oblivion` + `s`) and `awwwEstrusRepeated()` compared against `min(count($current), count($other))`.
  - `78573` (`"Oblivion take -  ahh! Seven -  seven and I'm still shaking!"`) was 9 words and rejected by the 8-word ceiling.
  - `78565` was falsely flagged as a repeat of `"Cold brass on my knees!"` by the same `min()` check; `78568` (`"Brass... still going... my laces have given up before my spine does."`) was rejected because `... ` matched `/[.!?]+\s+\p{L}/u` as two sentence breaks; `78571` passed the filters and only yielded to the `78572` cry two seconds later.
- Fixed all three root causes in `server/lib/estrus_voice.php`, `server/lib/estrus_reaction.php`, and `server/prompts.php`.
- Verified in `DwemerAI4Skyrim3-test2`: PHP lint passed, `tests/run.php` passed (`OK 528 checks`), Python tests passed (3/3), Papyrus contracts passed (3/3), `unified_actor_pg.php` passed (`OK 80 isolated PostgreSQL actor integration checks`), and the full network-isolated CHIM HTTP transport probe passed (31 settings checks, 12 ordered organic cries, 5 organic long-stage holds in 3.4s).
- Bumped version to `0.1.0-dev.26` (server-only update; reuses the five `dev.22` Skyrim runtime files). `awww_bridge-0.1.0-dev.26.dwpkg` SHA-256: `4bbfb9fb1bb33e513824b2636eacc3d61c8d983548b4aac4513fa41ff6b28ae1`. `AwwwCHIMBridge-0.1.0-dev.26.zip` SHA-256: `cff3364687f8ce3a6ed7d0c6ab5db4b66d7e4ae569715caf7c1bf1ad3cb15a10`. `chim-plugin.tar.gz` SHA-256: `75b5d2ed2c0e1ac8110b3ac545f1c920d8bd6678794dac13a187384af68d3daa`.

# Fix remaining cry repeat fallbacks from dev.26 live logs

- [x] Add failing regression tests reproducing live cries `78578` (4-word run with 2 fillers) and `78579` (missing `ahh` breath filler) and asserting unheard vetoed cries do not record `recent_cries`.
- [x] Expand breath fillers in `awwwEstrusRepeated()`, require >= 3 content words for 4-word contiguous run matches, and move `awwwEstrusApproveCry()` to wire delivery (`awwwEstrusCryWire`).
- [x] Verify with PHP lint, `tests/run.php`, Python unit tests, Papyrus contracts, `unified_actor_pg.php`, and the isolated CHIM HTTP transport probe.
- [x] Record review notes (keep `manifest.json` at `0.1.0-dev.26` until requested).

## Review

- Expanded `$common` in `awwwEstrusRepeated()` with `by` and all breath spellings (`ahh`, `aaah`, `aahh`, `haah`, `oohh`, `uh`, `uhh`, `nngh`, `hnn`, `hhn`, `nnh`, `hnh`, `mmh`, `gah`, `gaah`, `gaaah`) so breath variations no longer count as content words.
- Required at least 3 non-filler content words before flagging a 4-word contiguous run repeat, and changed the cry content-overlap threshold to strict majority (`2 * $shared > max(...)`) while keeping `>=` for stage reactions, fixing both `78578`/`78579` and 50% ties on signature openers.
- Moved `awwwEstrusApproveCry()` from `prompts.php` (pre-TTS) into `awwwEstrusCryWire()` (at wire delivery), keeping `awwwEstrusClaimView() !== null` as the pre-TTS gate so unheard/stalled cries never pollute `recent_cries`.
- Verified in `DwemerAI4Skyrim3-test2`: PHP lint passed, `tests/run.php` passed (`OK 530 checks`), Python tests passed (3/3), Papyrus contracts passed (3/3), `unified_actor_pg.php` passed (`OK 80 isolated PostgreSQL actor integration checks`), and the full network-isolated CHIM HTTP transport probe passed (31 settings checks, 12 ordered organic cries, 5 organic long-stage holds in 3.6s, and the new `74-11` unheard-cry `recent_cries` check).
- Bumped version to `0.1.0-dev.27` (server-only update; reuses the five `dev.22` Skyrim runtime files). `awww_bridge-0.1.0-dev.27.dwpkg` SHA-256: `f6e04d8ee8cbaf8f67b3cfc067be3349a7977ee5ad7e2774c62d7ab28e7f4af0`. `AwwwCHIMBridge-0.1.0-dev.27.zip` SHA-256: `0d9e842244c92fd4b38d540ce435e938457a9400d8db941a5a3bce0093e7466f`. `chim-plugin.tar.gz` SHA-256: `5b324307bb7b6640ff300bb9b102ad9d9d975bc487e89db8595dda525a262ed5`.
