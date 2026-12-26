# Awww! Journal for CHIM 4 beta.1

Use a new Skyrim save and a fresh CHIM database as required by the CHIM beta.1 release. In the beta test profile, disable the previous Awww! bridge and install one beta ZIP beside Awww!. Choose the standalone ZIP for touch history or the combined ZIP for touch history and Estrus. CHIM uploads the game's `awww-bridge` server plugin when the client and server connect.

## In Skyrim

1. Load the test save and enable **Awww! Journal** in CHIM's Server Plugins. Open it from CHIM's in-game Plugins window.
2. Complete an Awww! interaction with an NPC CHIM already manages. Refresh the journal and check for one scene matching the exact actor. To check private recall, direct a text or voice turn to that actor with Rechat off.
3. Repeat with a registered spawned `FF` actor. The first qualifying scene records a private marker on that actor. Save after the scene, reload, and direct another turn to the same actor. If the test profile gives a replacement the same runtime reference, verify that only the original saved instance gets its scene history.
4. Test a Narrator turn and a direct turn to a different actor. In both cases the original actor's scene should stay private.
5. Department can show the journal when both plugins are enabled. The combined ZIP installs the independent Estrus plugin, which you enable and configure separately in CHIM.

Open the server's **Awww! Journal** page or its NPC editor tab to inspect stored observations. Awww! records history and contributes actor-specific memory to player-directed turns. Scene recording and recall have independent settings under CHIM's Server Plugins.

[CHIM 4 beta.1 release](https://github.com/Dwemer-Dynamics/CHIM/releases/tag/v4.0.0-beta.1)
