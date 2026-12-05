# C4. Game time and save restore

**Source outcome.** Use 10,000,000 timestamp units per game day at the inspected client revision. Keep the older-timestamp guard and test save reload in Skyrim.

- Client source, revision 5ca1bc361d1e11a3c58067599b494b1101c2c77b. Misc.cpp GetGameTimeStamp multiplies the calendar's game time by 10,000,000. The game-load branch accepts a backward timestamp and resets its continuity counters. Papyrus.cpp forwards this value in the game-time field.
- Clone server source, revision 468584f7bfc34c2eaf76e6188efaf3294f4fd63c. lib/playthrough_policy.php line 7 puts the NPC table and its history in the per-playthrough data set. NpcMaster includes plugin_extended_data in save snapshots and restore selection at lib/core/npc_master.class.php lines 1484–1503 and 1549–1559.
- The source supports the seven-day prompt window and the reset rule. A live save reload or playthrough change has not been exercised for this bridge.

Client source: https://github.com/Dwemer-Dynamics/CHIM/blob/5ca1bc361d1e11a3c58067599b494b1101c2c77b/Plugin/Misc.cpp
