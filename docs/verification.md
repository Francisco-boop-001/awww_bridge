# Historical verification of Awww! · Estrus 1.0.0-beta.2

This is a local candidate for the pinned [CHIM v4.0.0-beta.1 release](https://github.com/Dwemer-Dynamics/CHIM/releases/tag/v4.0.0-beta.1). Build checks ran on Windows with an isolated game payload, PHP 8.4.29, the matching CHIM server source, a private synthetic PostgreSQL cluster and a headless Chromium browser. The host comparison matched 152 files against the tagged source byte for byte. The offline CHIM_API import also matches the pinned API text. The clean dev.27 checkout at 60bf604e88cc345a5ec109c4055c1af83b9fb707 supplied reference behavior only.

## Checked standalone payload

Local standalone 1.0.0-beta.2 · 40,921 bytes

- Archive SHA-256 `b08849225cce8719ad66875e8cce8349f879566f1e70df3573adfb20b9363c0d`
- Native CHIM folder hash `343ed035fb3d7dd64d1f5647662d055492591d282820edb2df2ca0b0dab9a11e`
- PHP lint passed for 12 files. The native adapter suite passed 18 tests and 245 assertions. All 14 synthetic PostgreSQL groups passed, including actual config defaults and an isolated custom gap.
- The 7 Python record and contract checks, 22 compiled callback tests and archive check passed. CHIM accepted the same 12-file plugin from source and after extraction with zero warnings. The two ZIP builds used identical compiled inputs. A fresh Papyrus compilation can change its timestamp.
- The earlier standalone build remains unchanged at `81c4719d86434fee14740f86651641b5bcd03769cc546dc8e2da23264b68af6c`. The earlier combined installer still uses that build. Its archive reader accepts beta.2 as a standalone component.
- [Review, fixes and remaining gameplay checks](beta2-review.md) · [Proposed gameplay](gameplay-opportunities.md)

## What was exercised

- **Scenes.** `tests/legacy-parity.php` compares generated IDs with the actual dev.27 scene parser. Of 5,070 IDs, both accept the same 247. All 194 variants with specific pose descriptions agree in active and past tense. These are parser comparisons. They do not establish which animations are installed.
- **Timing and delivery.** `tests/domain-encounter.php` uses synthetic time. It covers the first positive count, multiple new counts, a remark waiting when a cry arises, admission, interrupted or mismatched results, busy and stale offers, repeated requests, scene changes, release, expiry, settings changes and missing callbacks. It checks that delayed generation cannot replace a newer confirmed speaking style.
- **Host.** `tests/AdapterTest.php` uses CHIM's PluginTestCase, actual registry, payload types and a synthetic game boundary. It exercises optional service discovery by a consumer declaring the provider, an absent provider and refusal of an undeclared caller. It verifies direct prompt targeting, scope, deadline handling and the bounded deferral of new offers after a refusal.
- **Database.** `tests/host/run_host_proof.ps1` creates a fresh PostgreSQL instance bound to loopback. It verifies its own identity, runs `tests/host/host_proof.php`, writes a JSON result and stops that instance. The fixture uses CHIM's native PluginHost, HostContext, byRid, saveStore, plugin database and GameBridge. A simulated endpoint receives the actual mod-event envelope and returns a wrong reference, wrong run, correct proof and attempted replay. The check exercises the signed FF actor without sending an RPC to a game. A separate check withholds an unproved prompt. Deferred text stays unconfirmed until a matching synthetic game receipt arrives. A retry with reordered keys leaves the count at one. A session change blocks the previous ledger. A synthetic Department consumer calls the actual optional service. The native party resolver reads a game event with two members. The unselected view returns only totals, and a selected ID can return one neutral record.
- **Panel.** `tests/panel.cjs` loads the actual tagged plugin_bridge.js in a sandboxed frame with a simulated in-game parent. It checks five controls, changed-only saves, refusal, defaults and disconnected status at 1040 × 620, 680 × 465 and 390 × 844. The local captures used sample counts.
- **Game payload.** Caprica compiles the loader and player alias in strict Skyrim mode using offline imports. The record test parses the light ESP, the one-alias quest, ten owned marker factions and the four-byte sequence. The two PEX headers contain only the source basename and two empty identity fields. The compiler flag alone left machine data in the header. The builder rewrites those three fields. A synthetic header test verifies that the bytecode body is unchanged. The packager refuses files with unclean headers.
- **Archive.** `tests/package_test.py` assembles the same validated input twice and compares all bytes with the original sources and game outputs. The archive has 16 runtime files, including 12 native CHIM files. The CHIM pack command returns the same folder hash on source and extracted files. The Awww! owner's read-only archive parser accepts the result. Neither an ordinary touch handler nor a second copy of CHIM is bundled.

## Evidence and review

The private PostgreSQL result recorded fourteen passed groups. All clusters created for this fixture were stopped. The run used zero real game or model calls. The browser captures and PostgreSQL evidence are local artifacts excluded from the mod.

- A previously unclaimed negative receipt could cause an immediate replay. Negative outcomes now retire only that offer or a matching admitted UUID. A follow-on offer waits for a later poll. A second test covers a cry followed by an already queued remark.
- The server now retires an unanswered admission after the same 90 seconds as the game listener. A stale result cannot mark a later line as played. The waiting counter includes all fresh queued opportunities. Setting the chance to zero also removes waiting remarks.
- The pinned game RPC client accepts a configured DNS name. A synchronous DNS lookup could consume a hook's time budget. The adapter accepts trusted hostnames when libcurl has asynchronous DNS, plus IPv4 and IPv6 literals. This was exercised in the client constructor without opening a network connection.
- After a confirmed escape, the prompt places the last verified observation in the past and ends with the release. It omits a conflicting normal ending. The cry asks for original spoken words ranging from restrained to startled. Delivery direction is separate from the host's technical listener. No claim is made about the words a real model will produce.
- A verified OStim end closes live speech and starts neutral recall. A later matching result can refine that recall while its original grant remains valid. The outcome never starts a line. The isolated host test exercises the route, conflicting inputs, replay, prompt consumption and opt-out while a grant is pending. The browser and Department report delivered lines, which can include text-only completion.
- The previous timing defect and the follow-up findings have dedicated regressions. `tests/listener_replay.py` reads the compiled PEX and executes the branches used by these traces with deterministic native stand-ins. It covers callback orders, missed final samples, overlapping turns, actor reuse, load reset, marker boundaries and delayed acknowledgements. This limited interpreter cannot reproduce real Papyrus scheduling, faction persistence or the game engine.

## Reproducing the checks

Use the pinned CHIM source and its offline PHP vendor tree for host tests. The native test runner supplies the host autoloader. The PostgreSQL runner creates a new fixture within this project's ignored artifacts folder on each run. It never uses an existing CHIM database. For the browser check, set `CHIM_TEST_BROWSER` to an installed Chromium headless shell and make the local Playwright module available to Node.

```powershell
# Run from the isolated beta project. Pass local paths to the compiler, imports and dependency trees.
& $php tests/domain-encounter.php
& $php tests/legacy-parity.php $legacy
& $php "$server/vendor/bin/phpunit" --no-configuration --do-not-record-test-run-history tests/AdapterTest.php
& ./tests/host/run_host_proof.ps1 -PgBin $pgBin -Runtime $phpDirectory -Source $server
node tests/panel.cjs $tag
& ./scripts/compile-game.ps1 -Compiler $caprica -Imports $pscDeps
python -B tests/game_contract_test.py
python -B tests/listener_replay.py
python -B tests/package_test.py
& $php "$server/bin/plugins.php" pack ./awww-estrus
```

## Remaining gameplay gate

No live server, provider, save, mod manager, installed mod, game instance or WSL distribution was accessed. The database harness models the required schema subset. It does not run a full CHIM installation. The private game-event envelope was checked with a simulated return path. Real OStim event ordering, native relay latency, Skyrim VM scheduling, scene registration and the audibility and timing of spoken lines remain open. Follow the [one-companion procedure](../README.md#first-single-companion-test) in a disposable beta profile before relying on gameplay behavior.
