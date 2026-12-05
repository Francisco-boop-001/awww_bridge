# C3. NPC lookup and the duplicate-name fixture

**Outcome on 2026-11-21. PostgreSQL rejects duplicate stored names.**

The dev.2 repair requires the full runtime reference ID and rejects missing or invalid stored IDs. Before the repair, a same-display-name test with a different full reference but the same suffix changed both history and memory. The new check requires the CHIM profile to hold the current runtime reference. The two-actor case remains an in-game check.

- Source inspection, HerikaServer revision 468584f7bfc34c2eaf76e6188efaf3294f4fd63c. The schema places a unique constraint on core_npc_master.npc_name at lib/core/database_schema/core_npc_master.sql lines 125–129. NpcMaster::getByName uses exact equality and returns one row at lib/core/npc_master.class.php lines 526–536. A changed-case name without an exact row is rejected. NPC reference IDs are stored in refid.
- Read-only database catalog evidence, DwemerAI4Skyrim3-test2. PostgreSQL reported npc_master_npc_name_key as UNIQUE (npc_name) and reported a deterministic default collation.
- Real database fixture, disposable database. The test failed as expected when run on the cloned table definition before copying the unique constraint. After applying the same constraint from the clone's catalog, the test verified SQLSTATE 23505 under npc_master_npc_name_key and one surviving row. The two inserts used different IDs and hashes. The test transaction rolled back and the disposable database was removed.
- The same-display-name two-actor case and renamed actor case remain in the in-game acceptance. The database fixture establishes stored-name uniqueness.

## Stored reference IDs from real profiles

On 2026-11-21, a read-only PostgreSQL transaction on `DwemerAI4Skyrim3-test2` compared `core_npc_master.refid` with the newest retained `addnpc` or `addbgnpc` record containing a complete reference ID for each name.

| NPC | Source | Stored reference ID | Retained registration ID |
| --- | --- | --- | --- |
| Sigrid | Vanilla | `00013483` | `00013483` |
| Bruce Wayne | `Bruce Wayne Follower.esp` in CHIM's profile metadata | `FE83FDAE` | `FE83FDAE` |

Both values are complete eight-digit runtime reference IDs. Sigrid's value also matches the previously recorded Awww! producer event. Bruce Wayne's value is a light-plugin reference and includes the load-order index. These records establish the stored format and the match to saved registration data. The current Skyrim save still needs to supply the placed actor's reference for comparison.

Only PostgreSQL was started for the query. The clone and gaming server were stopped at the end, and the gaming disk timestamp matched its baseline.
