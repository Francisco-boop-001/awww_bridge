# Awww! to CHIM (CHIM plugin)

This is the optional CHIM version of the bridge, for CHIM 4.0.0 Beta and later. The CHIM (Legacy) version in `game/` and `server/` is unchanged. Install one of them, never both in one profile.

## What it does

When an Awww! scene ends with an NPC, the touched NPC gets a short history line, such as "Dovah gently patted Sigrid's head for a while and booped Sigrid's nose. Sigrid seemed bashful." The NPC also keeps a small memory. Later prompts can then say how often the player fussed over them and how the last time ended. It sends no reply requests and makes no extra model calls.

- The wording, mood list and memory line are the CHIM (Legacy) bridge's own. `lib/sentence.php` is a byte copy of `server/lib/sentence.php`.
- A scene cut short, a sleeping NPC or a scene with nothing to tell is not recorded.
- The memory follows saves. Loading an older save brings back the memory that save had.

## Settings

Open them on **Server Plugins** or in game from the CHIM menu, **Plugins**.

- **Record Awww! Scenes** (on by default).
- **Mention Kisses And Chin Holds** (on by default).
- **Show "Scene Ended" Events In Prompts**, which CHIM adds for the event type.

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

## Not ported yet

- **Estrus encounters, outcries and stage reactions.** They depend on CHIM (Legacy) internals that CHIM does not have: the ShARMAT callbacks, request type rewriting, the output buffer and `MAIN` lock, and per-request prompt transformers. They also use `AIAgentFunctions` natives such as `requestMessageForEligibleActor` and `isActorTalking`. A CHIM version would need a new design around `event_types`, `CHIM_API.RequestTurn` and `plugin.turn.requested` short turns, plus fresh in-game checks.
- **FF actor pairing** (`AwwwActorIdentity`, `cqf AwwwActorIdentityQuest Prepare`). CHIM gives the touched actor its own character id, so this port does not need it.

## Build the mod

1. Compile `Scripts/Source/AwwwBridgeChim.psc`. Import `CHIM_API.psc`, which ships with CHIM in `Source\Scripts`, and the Skyrim and SKSE script sources. Do not ship `CHIM_API.pex`.
2. Write the mod folder:

   ```text
   python chim4/build-chim-mod.py --out "<MO2 folder>\mods\Awww to CHIM" --pex <path to AwwwBridgeChim.pex>
   ```

   It writes `AwwwBridgeChim.esp` (ESL flagged, one start-game quest), `Seq/AwwwBridgeChim.seq`, `Scripts/AwwwBridgeChim.pex`, the script source and `CHIM/Plugins/awww-bridge/`.
3. Enable the mod and start Skyrim. CHIM uploads and enables the plugin on connect. It needs `Awww.esp` and `AwwwBridgeChim.esp` loaded.

To check the server half without the game, run `php /opt/chim/bin/plugins.php pack <path>/chim4/CHIM/Plugins/awww-bridge` on the CHIM server.
