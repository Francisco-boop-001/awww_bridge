# Awww! · Estrus 1.0.0-beta.3 for CHIM 4

**CHIM 4 prerelease.** For the Legacy bridge, use [main](https://github.com/Francisco-boop-001/awww_bridge/tree/main) and its [stable installer](https://github.com/Francisco-boop-001/awww_bridge/releases/latest).

Standalone build `1.0.0-beta.3` targets CHIM `4.0.0-beta.1`. This independent Awww! component listens for a verified Estrus encounter involving one registered, living adult NPC at a time. It gives that character private context for direct conversation and asks CHIM for short spontaneous lines. Ordinary Awww! touches belong to the companion component `awww-bridge`.

**[The second time through · start here](docs/second-time-through.md)**. Ask a companion to try a fallback lookout, test a sightline twice and let a second companion learn the tactic. During an incident the player can signal watch or space. Witnesses remember only their own observations. On a return visit the companion can warn about the area. A private conversation can lead to a separate, optional check-in the next day.

[Get the beta.3 MO2 archive](https://github.com/Francisco-boop-001/awww_bridge/releases/download/awww-estrus-v1.0.0-beta.3/Awww-Estrus-CHIM4-1.0.0-beta.3-MO2.zip) · [See the Actions page](docs/images/actions-1040.png) · [Offline verification and review](docs/beta3-review.md)

## Use only in a fresh beta setup

[CHIM v4.0.0-beta.1](https://github.com/Dwemer-Dynamics/CHIM/releases/tag/v4.0.0-beta.1) requires a new game and an empty CHIM database. Keep your Legacy profile, saves and server separate. Use the release's supported Skyrim 1.6.1170 game and SKSE dependencies, OStim and Estrus OStim Edition. The expected files include `OStim.esp` and `EstrusOStim.esp`. The listener checks OStim SKSE version 0x07030053 or later, following dev.27. Use only one voice owner. Never run the Legacy AwwwCHIMBridge, AIAgent or another Estrus speaker alongside this test.

1. Install the MO2 archive as one mod, with `AwwwChim4Estrus.esp` at its root. The earlier combined Awww! beta archive includes an older Estrus. For this build use the standalone Estrus ZIP, alone or beside the separate ordinary Awww! bridge. Enable only one Estrus bridge.
2. Enable its ESP in the beta profile. CHIM syncs the loose folder at `CHIM/Plugins/awww-estrus`. Check that CHIM shows this plugin as enabled. There is no separate Legacy server package or console global.
3. Open **Plugins → Awww! · Estrus**. The settings are also available in Server Plugins. Cries and stage remarks default on. Remarks default to a 60% chance, a 25-second cooldown and a separate 30-minute recall window for direct questions. The window ends on load. The refresh button requests one current report and leaves unsaved edits alone.
4. A spoken line can take time. **Delivered** counts a matching success from the game's turn result. This can mean completed voice or text. **Waiting** includes unserved opportunities. A skipped, interrupted, expired or generated line cannot increment Delivered on its own. A disconnected page shows unavailable. The panel never requests a model turn.

## What the character knows

An active character gets the cause, current physical predicament, verified pose when available and observed count. The cause is framed in-world. Tentacle attacks are part of a plague across Skyrim. Dwemer machinery is triggered by a pressure plate. A creature, a bed ambush and the ooze are distinct. The character receives no explanation involving a shout or named instigator. Earlier encounters and an unrelated NPC's state stay out of the current prompt.

OStim's per-actor counter supplies the evidence. A climax pose on its own proves no increase. The speaker receives directions for a short in-character utterance into the air, with words and no addressee. CHIM's beta short-turn system still records the player as the default technical listener. It cannot guarantee head tracking, a null listener, model wording or playback. No player command, full dialogue turn, generic aggression, scripted audio or interrupt is sent.

Use a one-to-one conversation to ask about private events. The companion can choose a practical next step or keep quiet. A group line cannot use this private context.

When the matching OStim thread ends, the listener stops offering lines immediately. The character can remember that it ended even if Estrus gives no further information. A later verified escape can correct that account until the original recall window expires. The actor can be addressed during that window. The end result itself never requests speech. Reducing recall shortens existing access. Switching it off withdraws even a pending private section when the settings event is received. Increasing the setting never extends a shortened grant.

Each eligible change gets a chance to prompt a remark. Pose changes within a phase refresh the context. An unchanged long phase can lead to one delivered assessment. The bridge waits for a result before considering a repeat. A new count can displace an unclaimed remark. Claimed speech gets to finish. A known busy refusal can retry within the original deadline. The bridge never deliberately replays an ambiguous delivery. If the first sample already has a positive count, only the latest count gets a reaction. During the scene, one increase can add at most eight new cries. When cries and a remark are both waiting, the oldest cry normally goes first. After one delivered cry, a remark waiting at least five seconds can take a turn if the next cry has more than a full CHIM speaking gap left. CHIM decides when it can speak. Its default shared gap is 30 seconds with up to three spontaneous lines per ten minutes. Other NPCs use the same allowance. More frequent remarks in this panel cannot override that limit. Expiration may leave some moments silent.

## First single-companion test

This is a future gameplay procedure. Only isolated tests were used to build the candidate.

1. In a disposable beta setup, register one eligible adult companion with CHIM. Verify ordinary dialogue and voice once. Use a placed actor before trying a dynamic FF actor. Stand nearby. Set the remark chance to 100% and keep cries on. Save a clean baseline in this beta profile.
2. Start one Tentacle01 encounter. Wait for a verified scene. Ask the character what is happening. Check for the in-world cause and the current situation. Confirm that a different character cannot report the same private facts from this plugin. Compare two distinct poses before and after the stage changes.
3. Watch for the native game-bound POST `pulse` and its accepted step. An offered ticket should lead to one short `plugin.awww-estrus.cry` or `.stage` request from that actor. A busy skip can produce another ticket. Match the turn UUID to `CHIM_PluginTurnResult` and the subsequent pulse carrying that result. Check the panel after a successful and a skipped line. Never count server generation as proof of playback.
4. If a second count occurs during a line, check its order when the floor clears. Start a normal conversation during a later opportunity. Confirm it is never cut off and late stage commentary does not resume from a stale pose. Listen for accidental names, attribution, repeating phrases or automatic conversational replies.
5. End once normally and once by escape in separate attempts. Ask what happened after release. Verify only the recent account is available. For an OStim-first stop, match the accepted mode 4 pulse with the delayed POST `outcome` for the same actor and run. Keep the player dialogue closed until the tagged stop, then ask once before and once after the result if the delay allows. The answer can gain the escape detail. Delivered must stay unchanged unless a previously admitted line finishes. Turn recall off and ask again. Start another encounter to confirm the actor is free to bind again.
6. Save and reload after release, then separately reload the earlier clean baseline. The current-load ledger, pending turns and proof tokens must no longer authorize a line or prompt on either load. A post-load encounter must work without a console reset. Test FF readback separately. A mismatched actor marker or absent proof must yield ordinary dialogue. Test on disposable data only.

## Boundaries and proof

An FF actor can recall only the latest encounter during the same load. Each direct conversation requires a new proof of the actor instance and request chain. The relay needs a numeric address or asynchronous DNS support. A missing or slow reply leaves private context out of that turn. No cross-save identity claim is made. Department receives a neutral summary for the selected placed actor. Without a selection, it gets one anonymous party total. The shared view omits raw dialogue and unproved dynamic identities. Server-generated event history and any long-term memory CHIM writes itself are outside this private ledger.

See [beta.3 review and checks](docs/beta3-review.md), [the earlier beta.2 review](docs/beta2-review.md), [gameplay proposals](docs/gameplay-opportunities.md), [source trace and protocol](docs/research.md) and [earlier test evidence](docs/verification.md).

## Building from source

Use the exact [CHIM_API.psc](https://github.com/Dwemer-Dynamics/CHIM/blob/1e383fb08b04a4d407d379f0a9a3d286f72ba746/client/docs/plugins/CHIM_API.psc) from CHIM 4.0.0-beta.1 as a local compile import at `game/compile-imports/CHIM_API.psc`. It is excluded from the source tree and installer. Run `./scripts/compile-game.ps1 -Compiler <Caprica.exe> -Imports <Skyrim-and-SKSE-import-directory>` with the matching Papyrus flags file beside Caprica. Then run `python -B tests/package_test.py` to build and verify the ZIP in `artifacts/release/beta.3`. CHIM hashes the native files byte for byte. Preserve their line endings.
