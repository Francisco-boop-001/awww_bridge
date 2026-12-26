# Awww! Journal 0.2.0-beta.2 for CHIM 4 beta.1

Install one ZIP in your CHIM 4.0.0-beta.1 test profile beside Awww!. Choose the combined ZIP to use Estrus too. Replace both the Awww! game script and its CHIM server plugin together. For a move from CHIM Legacy or an earlier CHIM beta, follow CHIM's new-save and empty-database requirements. [CHIM 4 beta.1 release](https://github.com/Dwemer-Dynamics/CHIM/releases/tag/v4.0.0-beta.1)

## Updating the bridge

Skyrim now saves a witness of the recent Awww! scene keys in the plugin quest. The Awww! journal and private recall use that witness across loads. A native timeline receipt can remain stored without belonging to the current Skyrim save. The bridge keeps earlier records and excludes receipts without a witness from the Awww! journal and prompts. This includes entries made before this repair. Actor markers and the ESP and SEQ identifiers stay compatible with the previous bridge build.

Awww! keeps a witness for the most recent 112 submitted scene keys. Wait until Skyrim finishes loading. If **Awww! Journal** is waiting for Skyrim, give the startup retries a few seconds and select **Show journal** again. If CHIM was disconnected during those retries, finish one qualifying touch or reload after reconnecting, then refresh the journal. The Department service keeps its version 1 overview. An integration pinned to the previous exact plugin version can update its optional dependency to `0.2.0-beta.2`.

## In-game checks

1. Enable **Awww! Journal** in CHIM's Server Plugins and open it from the game. Complete an Awww! scene with a CHIM-managed NPC. Refresh the journal and verify the actor and scene.
2. Save after that scene. Perform a different touch with the same NPC before any new CHIM conversation. Refresh the journal to see both scenes, then reload the earlier save. The first scene should remain and the second should disappear. Direct a text or voice turn to the same NPC with Rechat off and check that private recall uses the surviving scene.
3. Repeat with a registered spawned `FF` actor. Save after the qualifying scene and reload. If you can reproduce a replacement at the same runtime reference in a test profile, verify that the saved original instance is the one that can recall the scene.
4. Check a Narrator turn and a direct turn to a different actor. Keep the original actor's touch details scoped to that actor. Switch the in-game journal selector while a read is pending and verify that the old response never fills the new selection.
5. The combined ZIP also installs the independent Estrus plugin. Enable and configure it separately in CHIM.

For the startup timing check, save during those first few seconds and reload it after a later touch. Compare the journal with the scenes present at the moment of that save.

The bridge compilation and offline receipts, rewind and UI cases were verified in isolated fixtures. Skyrim save persistence and actual callback timing remain in-game checks.
