# Awww! to CHIM (CHIM plugin)

This is the optional CHIM version of the bridge, for CHIM 4.0.0 Beta and later. The CHIM (Legacy) version in `game/` and `server/` is unchanged. Install one of them, never both in one profile.

## What it does

When an Awww! scene ends with an NPC, the touched NPC gets a short history line, such as "Dovah gently patted Sigrid's head for a while and booped Sigrid's nose. Sigrid seemed bashful." The NPC also keeps a small memory. Later prompts can then say how often the player fussed over them and how the last time ended. Scenes send no reply requests and make no extra model calls.

- The wording, mood list and memory line are the CHIM (Legacy) bridge's own. `lib/sentence.php` is a byte copy of `server/lib/sentence.php`.
- A scene cut short, a sleeping NPC or a scene with nothing to tell is not recorded.
- The memory follows saves. Loading an older save brings back the memory that save had.

## Estrus encounters (optional, off by default)

With **Estrus for OStim** and **OStim NG** loaded and **Record Estrus Encounters** on, the bridge follows an NPC caught in an Estrus scene:

- **Prompt.** While the encounter runs, and for 30 minutes after it ends, the caught NPC's prompt describes it: the set, the stage and pose, the climax count and any escape attempt.
- **History.** When the encounter ends, the caught NPC gets one history line, such as "Lydia's encounter with conjured tentacles ended. It forced them to climax." Only the caught NPC sees it (and, as with every CHIM event, the party).
- **Outcries.** Each climax the game counts can get one short cry of up to eight words. The server claims each count once. A cry that names someone or speaks to someone becomes a short alternative or a breath, and a cry that repeats a recent one is replaced.
- **Stage reactions.** A new stage, or a long stage 4 or 6, can get one short comment of up to 18 words, by the reaction chance and with a pause between comments. Stage 8 stays quiet. A comment that CHIM skips or cancels gets its stage window back once, for 45 seconds.
- During the encounter CHIM sends the NPC no talking gestures or idles (`SetAnimationBusy`), so the OStim scene keeps its poses.

The wording, stage rules and timing come from the CHIM (Legacy) bridge 0.1.0-dev.23. `lib/estrus_text.php` holds its functions, copied verbatim from that version's `server/lib/estrus*.php`. Each cry and comment is one short CHIM turn: a model call and a voice line. The cry bank of dev.23 is used when a cry repeats a recent one.

## Settings

Open them on **Server Plugins** or in game from the CHIM menu, **Plugins**.

- **Awww! Scenes**: **Record Awww! Scenes** and **Mention Kisses And Chin Holds** (both on by default).
- **Estrus Encounters**: **Record Estrus Encounters** (off by default), **Speak Outcries** (on), **Spontaneous Reaction Chance (%)** (60, 0 silences comments) and **Time Between Spontaneous Reactions (Seconds)** (25).
- **Events In Prompts**, which CHIM adds for each event type. The **Estrus Update** switch has no effect, because update events are never stored.

The **Awww! Memory** page lists the NPCs that remember a scene in the loaded save. It can clear one NPC's memory or everyone's.

## How the CHIM (Legacy) parts map

| CHIM (Legacy) | CHIM |
| --- | --- |
| `AwwwCHIMBridge.psc` and `AIAgentFunctions.logMessage(..., "awww_scene")` | `Scripts/Source/AwwwBridgeChim.psc` and `CHIM_API.SendContextEvent("plugin.awww-bridge.scene_ended", ...)` |
| `preprocessing.php` intake and `infoaction` history entry | `game.event.received` filter that writes the event's `text`. The stored event is the history line. |
| NPC plugin data `awww_bridge` | `npcData()`, written in `game.event.recorded` |
| `context_pre.php` `character_bottom` injection | `promptSection('awww_memory')` after the character section |
| `index.php` settings form and memory button | Manifest settings, plus the **Awww! Memory** page |
| Name plus reference ID check, FF actor pairing | Not needed. CHIM resolves the actor that `SendContextEvent` passes to its own character. |
| `AwwwEstrusListener.psc` (player alias, `AIAgentFunctions`) | `Scripts/Source/AwwwEstrusChim.psc`, the quest's second script, started from the load hook |
| `ext_passive_awww_estrus` packets (`logMessage`) | `SendContextEvent` with `estrus_update` (dropped after it moves the state) and `estrus_ended` (the history line) |
| NPC plugin data `awww_estrus`, guarded SQL updates | `npcData()['estrus']`, re-read and retried when a save or load refuses the write. Two overlapping writes are not guarded: the last one wins. |
| `context_pre.php` `awww_bridge_estrus` injection | `promptSection('awww_estrus')` |
| ShARMAT callbacks and `requestMessageForEligibleActor` cry offers | `CHIM_API.RequestTurn(npc, "plugin.awww-bridge.estrus_cry", ...)`, claimed in `plugin.turn.requested` |
| `ext_awww_estrus_reaction` offers, `prompts.php` cue | `RequestTurn(... "estrus_reaction" ...)`, a short turn with the same cue |
| `prompts.php` transformers, output buffer wire, `MAIN` lock | `dialogue.reply.text` for the cry wording; CHIM's own pacing, busy checks and cancellation for the rest |
| Interrupted-reaction retry | `plugin.turn.completed` returns an unspoken comment's window once |
| Load scope (`init` row, playthrough token) | `npcData()` follows saves; `save.loaded` hides state written before the load |
| Actor faction marks, proof challenge, `getAgentByName` | Not needed. CHIM resolves the actor. |

## Not ported

- **ShARMAT integration.** ShARMAT is not part of CHIM. The CHIM (Legacy) bridge answered ShARMAT's own climax callbacks and followed its speech switch (`NSFW_SCENE_SPEAK_ON_ORGASM`). This port watches OStim itself and has its own **Speak Outcries** switch.
- **A cry prompt without chat history.** CHIM (Legacy) emptied the history and memories for a cry. CHIM's short turn keeps its usual prompt; the cue still asks for fresh words.
- **Ready-made cries and hold lines.** Since dev.23, CHIM (Legacy) speaks a cry, and a sustained-hold comment close to a climax, from a fixed bank without a model call. A CHIM turn always asks the model, so this port asks for the words and uses the dev.23 cry bank only for a cry that repeats a recent one.
- **The 15-second cry cut-off at delivery.** CHIM (Legacy) dev.23 also drops a cry that would play more than 15 seconds after its count. This port applies the 15 seconds when it claims the cry. A reply line cannot be dropped later.
- **Dropping a bad comment.** CHIM (Legacy) dropped a stage comment that repeated a recent one or spoke to someone. A CHIM reply line can be rewritten but not dropped, so the comment is kept as written. Cries are still checked and rewritten.
- **FF actor pairing** (`AwwwActorIdentity`, `cqf AwwwActorIdentityQuest Prepare`). CHIM gives the actor its own character id, so this port does not need it.

## Build the mod

No release ZIP of this CHIM version exists yet. Build the mod from the `chim4/` folder:

1. Compile `Scripts/Source/AwwwBridgeChim.psc` and `Scripts/Source/AwwwEstrusChim.psc`. Import `CHIM_API.psc`, which ships with CHIM in `Source\Scripts`, the Skyrim and SKSE script sources, and OStim NG's `OActor`, `OThread` and `OJSON` sources (the compile-only stubs in `game/compile-imports` also work). Do not ship `CHIM_API.pex` or OStim scripts.
2. Write the mod folder:

   ```text
   python chim4/build-chim-mod.py --out "<MO2 folder>\mods\Awww to CHIM" --pex <AwwwBridgeChim.pex> <AwwwEstrusChim.pex>
   ```

   It writes `AwwwBridgeChim.esp` (ESL flagged, one start-game quest with both scripts), `Seq/AwwwBridgeChim.seq`, both `.pex`, the script sources and `CHIM/Plugins/awww-bridge/`.
3. Enable the mod and start Skyrim. CHIM uploads and enables the plugin on connect. It needs `Awww.esp` and `AwwwBridgeChim.esp` loaded. Estrus support also needs `EstrusOStim.esp`, `OStim.esp` and OStim NG 7.3.0.83 or later; without them the listener does nothing.

To check the server half without the game, run `php /opt/chim/bin/plugins.php pack <path>/chim4/CHIM/Plugins/awww-bridge` on the CHIM server.
