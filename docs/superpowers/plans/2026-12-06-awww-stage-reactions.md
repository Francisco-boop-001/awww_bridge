# Awww! stage reactions implementation plan

**Goal**
Give the verified NPC occasional short, unaddressed reactions. Preserve automatic cry delivery and ordinary Awww! history.

**Approved design**
Use the existing Awww! listener and CHIM extension. A meaningful phase change offers a reaction with 60% probability. The cooldown defaults to 25 real seconds. Offer one more chance in a prolonged phase. Operators can set both values in Awww! settings. A cry always takes priority. Skip busy, stale or ambiguous reactions.

**Architecture and constraints**
Use Papyrus and PHP 8.2 on the CHIM 3.5.1 interfaces. Keep passive recording independent. A marked suggestion is a disposable opportunity for a specific encounter, phase and count. Only the server chooses speech. Do not patch CHIM, ShARMAT or Estrus. Verify on fixtures with no external provider or live save.

## Review focus

- A duplicate animation variation must not restart the phase or its timer.
- A late result must not target a replacement actor, a new load or a closed encounter.
- A requested or newly measured cry must defeat an outstanding reaction.
- The final speech frame must carry one short line, an empty listener and explicit rechat suppression.
- Zero frequency and bad form values must preserve recording and the cry route.

## Work

1. [x] In tests/estrus_reaction_test.php cover phase normalization, the 60/61 boundary, rejection of climax phases, recent counts, stale and duplicate opportunities, and listener filtering. Extend tests/integration/estrus_transport_probe.py with a real HTTP overlap and settings writes. Run php tests/run.php and confirm the new behavior fails on dev.16.
2. [x] Implement server/lib/estrus_reaction.php. Match a fresh sample and actor to one offer per phase plus one after 30 seconds. Claim using the existing compare-and-set. Try MAIN once and yield to cries. Integrate preprocessing.php, prerequest.php, prompts.php and index.php. Add a request-only output check. Run the PHP suite.
3. [x] In game/Source/Scripts/AwwwEstrusListener.psc retain passive facts and send low-priority actor requests on phase changes and prolonged holds. Extend game/compile-imports/AIAgentFunctions.psc and tests/bridge_contract.ps1. Test with Caprica and the source contracts.
4. [x] Update server/manifest.json, scripts/build-package.py and archive/version checks for dev.17. Run Python ESP and archive suites. Test the extracted payload with the PostgreSQL actor fixture and pinned HTTP probe under private mount, network and IPC namespaces. Document limits in docs/checks/acceptance-estrus.md and review the final diff.
