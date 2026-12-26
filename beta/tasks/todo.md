# Awww! audit fixes

- [x] Pin Awww! 0.2.0-beta.1 and CHIM 4.0.0-beta.1 in an independent local checkout.
- [x] Add red tests for saved membership, delete acknowledgement, content conflicts, FF proof contention and journal rendering.
- [x] Make Skyrim's co-saved scene witness govern receipts and private recall across loads and equal ticks.
- [x] Fix receipt replay validation, FF proof publication and cleanup, recap wording, and journal selection and errors.
- [x] Compile the bridge and prove the exact standalone and combined ZIPs with offline native fixtures.
- [x] Resolve Astra 6.3/max's independent review and verify the final package bytes and hashes.

## Scope

Target CHIM 4.0.0-beta.1. Keep Awww! history and memory only. Preserve the frozen Estrus archive byte for byte in the combined build. Use independently initialized synthetic databases and approved compiler inputs.

## Review

- The exact extracted combined ZIP passed the pinned PHP host (6 tests, 54 assertions) and a fresh PostgreSQL 17.11/pgvector fixture (7 tests, 1,651 assertions). The PostgreSQL server stopped cleanly after the test.
- The PostgreSQL cases covered same-tick saves, a journal buried behind 258 later rows, replay after the old key window, a deleted or mismatched receipt, legacy rows, actor relinking, two distinct FF references, native retargeting, and a forced receipt-index write failure.
- Caprica compiled the Papyrus bridge with the three expected SKSE ModEvent declarations. The game and archive contracts (18 tests), report and FF fixtures, and journal render and race tests passed.
- The independent Astra 6.3/max review cleared the exact combined SHA-256 d275adb01d1336b8feff4b42dc7bb9e02ce7e038307abe903605c5a6ccfde566 for isolated beta testing. The reproducible ZIP has 20 Awww! files and the 16 frozen Estrus files. Windows-casefold archive paths are disjoint.
- Skyrim's saved quest state, interrupted stacks during reload, FF actor replacement, and callback timing in the game remain in-game checks. Use the checklist in docs/install.md. The live game and server were outside the scope of the test.
