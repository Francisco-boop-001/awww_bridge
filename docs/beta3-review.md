# The second time through · beta.3 review

Status and package details appear below. This is an isolated CHIM 4.0.0-beta.1 candidate. The [gameplay guide](second-time-through.md) describes what to try in a disposable beta setup. The pins for the offline review were CHIM `1e383fb08b04a4d407d379f0a9a3d286f72ba746` and the separate unchanged Legacy development line at `60bf604e88cc345a5ec109c4055c1af83b9fb707`.

## What crossed the boundary

| Input | What the bridge can establish | Where to check it |
|---|---|---|
| In-game Actions or Interact | An intention. A native event confined to this plugin or a verified pending planner step starts local checks. | [Field script](../game/Source/Scripts/AwwwChim4EstrusField.psc), [Gateway](../awww-estrus/src/Gateway.php), [panel](../awww-estrus/ingame/panel.js) |
| Game observations | One signal, visible follow-through, witness observations, joint departure and return. Neither cause attribution nor knowledge outside the evidence. | [Field](../awww-estrus/src/Field.php), [compiled replay](../tests/field_game_test.py) |
| Personal dialogue | One admitted player root. Recheck listener, current load and group roster before private context, schema, checked choices or an offered action. | [Storage](../awww-estrus/src/Storage.php), [adapters](../tests/AdapterTest.php) |
| Rendezvous | A voluntary proposal. The second permission authorizes one guarded approach to the marked object. Matching completion and local observations establish the sightline separately. | [Rehearsal](../awww-estrus/src/Rehearsal.php), [automation](../awww-estrus/assets/rehearsal.json), [game replay](../tests/rehearsal_replay.py) |
| Changing scenes | Each new purpose depends on observed state. Only a matching delivery changes the remembered purpose. A deferred completion reports handoff. | [Encounter](../awww-estrus/src/Encounter.php), [voice](../awww-estrus/src/Voice.php), [wire test](../tests/busy_wire.py) |
| Next day | A separate opt-in agreement, one private reminder and one local field note. An optional native task requires additional permission. | [Promises](../awww-estrus/src/Promises.php), [timeline checks](../tests/promises.php), [game replay](../tests/promise_replay.py) |

The design includes example dialogue, a smith, a courier, a Director scene and acoustic speculation. This candidate uses directly observable doorway or quiet-room checks and local notes. It never queues a letter, spends another model turn to make a choice, invents a repair, or tells absent characters what a witness might have heard. It does not modify CHIM's shared speech limits. A missing model can still prevent a conversational proposal.

## Defects reproduced and corrected

* Interact keeps focus while its result is displayed. The quests now wait for controls and revalidate observations. An unseen or cancelled confirmation cannot decline an agreement. The separate **Decline proposal** operation itself needs Allow. Direct buttons avoid planner ambiguity and reuse the same validation.
* CHIM removes group details before the initial dialogue hook. The stored root carries the roster. A targeted single listener can still have the multichat flag, so checking that flag alone would also suppress ordinary direct conversations.
* A stop can re-enter the listener with an escape verdict during witness processing. The outcome slot is reserved before any observation. The verdict is reported once after the matching stop acknowledgement.
* Dropping the acknowledgement of a proposal, landmark or revision previously stranded the rehearsal. Recovery covers both possible agreement keys and cannot cancel another actor's plan. An existing check-in can also resume after a lost terminal pulse becomes stale. Expiry cannot create a new agreement or prove a release.
* PostgreSQL JSONB can reorder character keys. Witness recall now prefers the most recent eligible run. Lookout context appears once in a direct turn. A claimed assessment lasting longer than 30 seconds cannot queue a duplicate for that unchanged phase.
* The compiled listener returns local busy with an empty turn ID before CHIM can assign one. PHP previously rejected the entire pulse. The paired test reproduces the exact body, sends the PHP reply back through compiled callbacks, then verifies a single retry and a retained end account. An empty ID cannot retire a claimed line.
* Losing the acceptance response and the cancellation request together could leave the plan only on the server. **End practice** can now request cancellation again for the participant under the reticle and the exact outstanding key. That operation has no access to walking or marking. The paired acknowledgement must confirm clearance before recovery reports success. A refusal now asks the player to check the selected companion. A lost connection has a different message.

## Verification evidence

Astra 6.3 at maximum effort performed an independent source and archive review without the implementation history. Findings above were checked against the tagged callers and reproduced with focused fixtures. The reviewer cleared the final archive after the corrections. No remaining objections were reported. The reviewer independently replayed the packaged cancellation callback against 2,916 synthetic cases. It also checked 2,908 rejected or mismatched mark replies for regressions.

| Check | Result |
|---|---|
| Native PHP 8.4 and CHIM PluginHost | 25 adapter tests with 352 assertions, 14 rehearsal tests with 270 assertions, 196 promise checks, encounter suite, 18 PHP files linted |
| Legacy parser comparison | 5,070 generated scene IDs, 247 valid variants and 194 poses in both tenses |
| Strict Caprica and game assets | Five PEX files, one ESP and one SEQ. Seven game contract checks and 84 compiled replays covering 30 listener, 29 field, 11 rehearsal and 14 promise cases. |
| [Private PostgreSQL fixture](checks/beta3-host.json) | 22 groups passed. Real registry, actions, plan insertion, delivery hooks, session changes and native task writes. The test supplied plan completion and sight results. No worker executed a walk. |
| Browser | Actual tagged CHIM plugin bridge with a synthetic parent at 1,040 × 620, 680 × 465 and 390 × 844. Three tabs, nine actions, seven settings, confirmation, disabled, refusal and offline paths. |
| Archive | Rebuilt twice from identical compiled inputs. 24 entries verified. CHIM packed the 17 extracted plugin files with the same folder hash as source and zero warnings. The ordinary Awww! archive validator accepted the standalone layout with no path collisions. |

[MO2 ZIP](https://github.com/Francisco-boop-001/awww_bridge/releases/download/awww-estrus-v1.0.0-beta.3/Awww-Estrus-CHIM4-1.0.0-beta.3-MO2.zip) · [SHA256SUMS](https://github.com/Francisco-boop-001/awww_bridge/releases/download/awww-estrus-v1.0.0-beta.3/SHA256SUMS.txt) · [Release checks](checks/beta3-verification.txt)

* ZIP SHA-256 `56df93828e967c06a08a74480ad17ac5c741cc2085f581ebd32222a66c45c826`
* Native folder hash `7557e9261000e9e944579a2c4aca34ee4f4b9f402018b91acd847ea539437ba7`

**Runtime limits**. The tests used synthetic actors, a disposable local database and simulated engine calls. The fixture stored worker wake files inside its own directory and used no external providers. The database process stopped. Its task-owned temporary cluster was removed after verification. Gameplay still has to confirm menu focus and targeting, navigation, sight, concurrent Papyrus timing, audio, the response model's decisions, and persistence across real saves. The earlier two beta archives and the Legacy checkout were verified unchanged. The offline review left the game, server, CHIM core and separate combined installer unchanged.
