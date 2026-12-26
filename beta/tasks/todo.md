# Awww! CHIM 4 beta.1

- [x] Pin CHIM 4 beta.1 and the legacy dev.27 source. Trace event, identity, save, UI and service hooks.
- [x] Confirm independent Awww!, Estrus and Department ownership and scope the optional service.
- [x] Implement the native Awww! listener, receipt and proof routes, game and server journals, and private actor recall.
- [x] Reproduce and fix unbound journal reads, conflicting retry keys, stale load scope, and canonical reference reuse.
- [x] Verify the result on the pinned host with a fresh isolated PostgreSQL cluster.
- [x] Build, reproduce and verify the standalone and combined installers.
- [x] Complete the adversarial reviews and prepare the Department handoff.

## Review

- Awww! stores neutral native context events with normalized private facts. The native retry index and receipt commit in the same timeline scope. A stable receipt keeps its full runtime FormID and original canonical plugin/local form. FF recall uses a fresh current-load proof of the original actor marker.
- The native service gives Department a bounded recent count when no actor is selected and verified stable receipts for a selected actor.
- The exact extracted installer passed the pinned plugin-host suite with 6 tests and 54 assertions and the real PostgreSQL fixture with 117 assertions. The latter checked actor attribution, duplicate and conflicting keys, neutral text, one-use actor proof, Narrator isolation, and save rewind. The game/package suite passed 17 tests. Scene report, FF proof, PHP lint and both journal UI fixtures passed.
- Two builds produced identical ZIPs. The combined archive contains 18 Awww files and the exact 16 approved Estrus files. The original dev.27 source still resolves to 60bf604e88cc345a5ec109c4055c1af83b9fb707, and its 530 baseline checks passed.
- Astra 6.2/high cleared the compiled game half and the final server integration. The adversarial review of the final receipt, identity, journal and proof paths found no remaining material objections.
- Skyrim acceptance remains open for FF marker persistence, reference reuse, and live callback timing. Use the [in-game checklist](../docs/install.md).
