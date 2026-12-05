# Test-clone acceptance, history-only v1

Tested on DwemerAI4Skyrim3-test2 on 2026-11-21, using HerikaServer 468584f7bfc34c2eaf76e6188efaf3294f4fd63c. The candidate package was version 0.1.0-dev.1 with SHA-256 66282faf5316e4bae128fb1c8cd5455304e0e6799425c3625ba21670e9d4d082.

| Check | Result and kind of proof | Limit |
| --- | --- | --- |
| Package install and update | Real CHIM HTTP package installer. The unpublished 0.1.0-dev.0 fixture installed, then the candidate update completed. The updated extension contained the ten allowlisted files and the candidate manifest. | Skyrim's automatic upload and MO2 install remain untested. |
| Accepted scene | Installed-hook integration with real PostgreSQL. An isolated schema-only database received exactly one narrated history row for the touched NPC and the player and one scoped memory update per accepted event. A request-shaped input also produced history only even with a stale reply flag. | The fixture simulates the client wire data and invokes the installed preprocessing hook. The installed Skyrim client has not sent a real bridge event. |
| Repeat, disabled, malformed, exception, and wrong actor ID | Installed-hook integration with real PostgreSQL. Repeated and disabled events added no rows. A malformed or wrong-reference event and a forced exception added no history. Raw payloads never appeared in the fixture history or response. | A concurrent duplicate delivery was not exercised. |
| HTTP ingress | Real CHIM HTTP request on the clone. A malformed passive request closed with X-CUSTOM-CLOSE and the bridge logged bad_payload. It did not echo the payload. | Accepted-event persistence was checked on the isolated database above. |
| Memory and prompt | Installed-hook integration with real PostgreSQL. Aged memory reached the correct NPC prompt. Memory was absent with recording off, when missing, when fresh, and when ahead of the request. An older timestamp reset the stored counter, and malformed stored memory was replaced. | Actual Skyrim save restore remains pending. |
| Uninstall and data | Real CHIM Plugin Manager removal and real PostgreSQL. Removal deleted the extension files while the isolated NPC memory and package ledger entry remained. The settings fixture separately confirmed that its delete button clears only the Awww! namespace. The exact candidate was then reinstalled and left staged on the stopped clone for the in-game test. | The retained ledger can report the same version as current after removal. Check for actual extension files before troubleshooting an automatic reinstall. |
| Sibling state and replies | Installed-hook integration with real PostgreSQL. The seeded Mind Poisoning, Private Conversation, and Sworn & Scorned namespaces were unchanged. No directive or player-speech row was emitted. | A running Private Conversation scene was not recreated. The approved history-only candidate has no reply route. |

The installed-hook suite passed 48 checks. The core adapter passed 24, the settings page passed 13, and the PHP fixture suite passed 105. No model request was made. The clone was stopped after testing, and the gaming distro disk timestamp matched its baseline.

## dev.2 audit retest

The rebuilt game ZIP SHA-256 is `b2a7bed7b3dc04d8252cdcfd63fe3ebacdb4b63f52ccc8df0dc10343913db6ae`. Its embedded server package SHA-256 is `8b15a7f46f8b7bf9f6822f9eadce76c88f027b919cc675d4f37982d74c7eaf6f`. CHIM installed the update from dev.1 to dev.2, and every extracted server file matched the archive. Two builds from the same inputs matched. The ZIP keeps the PEX bytecode and strips the compiler's build path, user and machine fields. Both earlier reply-capable PEX files were rejected.

The real passive HTTP endpoint closed all three synthetic requests. Only the full-ID match wrote one narrated event and one memory. The other requests used a same-name, different reference and malformed text. The real settings page bootstrapped over HTTP and displayed both switches and a CSRF token. The synthetic NPC and event rows were removed.

Core preprocesses incoming HTTP data before the bridge sees it, including Unicode scrubbing. The PHP parser tests validate text at the hook boundary. The stored scene clock detects a reload by a backwards timestamp. A late request can look like a reload because the request provides no save-generation marker.

The two-actor case, bridge startup, Papyrus event receipt, save restores and automatic upload still need Skyrim. The side-by-side test uses sibling memory namespaces with seeded data. It does not start a Private Conversation scene.

## dev.3 final candidate

The game ZIP SHA-256 is `3ae544f124dc26b798ee36a9cb166572b347dfe8642b7ddd4d80b1e861229ca8`. The embedded server package SHA-256 is `74e79489d15243190d4aaac1079dc5c2bee44021f1b4d13c020f6ee8f3071b2d`. Both were reproduced byte for byte.

A forced NPC lookup failure reproduced raw wire text in CHIM's SQL stack on PHP 8.2.35. Dev.3 marks the request arguments as sensitive. The memory-write fault fixture now distinguishes the raw wire summary from JSON for the stored memory and checks that history is retained.

- The final package passed 117 PHP fixture checks, PHP syntax checks and 72 installed-hook PostgreSQL checks. The installed hooks verified the Narrator alias guard, one history and memory increment per concurrent duplicate, and both increments for distinct overlapping scenes. A rejected memory write left history intact. Both forced SQL failures kept the raw scene out of diagnostics.
- The core adapter passed 24 checks and the settings page passed 16 on identical adapter and settings source in the dev.2 retest. The database rejected the duplicate stored NPC name. The real dev.3 settings GET loaded successfully, and the real dev.3 passive HTTP accepted only the exact matching synthetic NPC.
- The clone installed dev.3 from dev.2, verified each extracted byte, removed the plugin through Plugin Manager, and reinstalled the exact package. The ledger retained the version after removal. The fixture databases and synthetic HTTP rows were removed. The clone was stopped and the gaming disk timestamp matched its baseline. No model request was made.
