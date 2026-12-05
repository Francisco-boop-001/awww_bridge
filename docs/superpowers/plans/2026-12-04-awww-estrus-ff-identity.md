# Combined Awww! and Estrus actor identity

Goal. One package handles both features for managed stable NPCs and explicitly paired FF actors. An FF replacement cannot read or extend its predecessor’s state.

Baseline. Preserve Estrus dev.14 at `81d98328a4f4db39fd13576ce4c52fe2170bec6d`, its existing quest and encounter FormIDs, and the ordinary Awww! memory v2 repair.

1. The owner deliberately selects an FF actor in Skyrim. A separate marker lives on that actor's own save data. The authenticated Plugin Page confirms a short-lived proposal against the exact CHIM profile, reference and scope. Ordinary gameplay only reads markers.
2. Accept FF writes only when the admitted scope, CHIM's exact actor name and current full reference, and the paired actor ID agree. Keep FF touch history in the bridge's scoped storage. Keep Estrus active state and its outcry on the encounter's original load. In paired mode a verified completed encounter can remain eligible for aftermath after load.
3. A directed CHIM prompt challenges the live resolved actor. Verify the one-use response and recheck the profile and current scope. Reuse the actor proof for Awww! recall and completed Estrus aftermath. An active Estrus scene also proves its current encounter mark, which can require a separate command on the same turn. Legacy scope supports recognition in the current load. It expires recall at reload because it lacks a paired save snapshot.
4. Verify stable actor compatibility, two independent FF actors, missing and wrong IDs, exact-ID replacement, stale/replayed proof, old timestamps, cross-playthrough isolation, and new versus existing CHIM state. Run both server suites and the isolated game build. Cold reload, cell unload, follower recreation and same-ID reuse remain disposable gameplay acceptance cases.
