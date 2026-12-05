# In-game checklist

## Combined Awww! and Estrus candidate 0.1.0-dev.16

Use the complete archive in a disposable MO2 profile and connect CHIM to its disposable server. Check that the Plugin Manager reports `awww_bridge` version `0.1.0-dev.16`. Enable Estrus in the Plugin Page and set the Skyrim global `AwwwEstrusSendEnabled` to exactly `1.0` for the Estrus steps.

1. Choose two CHIM-managed FF actors. For each, compare the console's full reference with the exact name and stored reference in CHIM. Outside an encounter, run `cqf AwwwActorIdentityQuest Prepare FFxxxxxx` with their full reference. Confirm that actor in the Awww! Plugin Page. Save after pairing.
2. Pat the first actor, let the scene end, and look up that exact profile on the Plugin Page. Check for one new Awww! history entry. Give the same actor a directed CHIM turn and check for the touch memory. The second actor must receive neither the entry nor the prompt memory.
3. Trigger a known Estrus set on the first actor. Check for their active context on a directed turn, then check their completed encounter after it ends. Check that those facts do not appear for the other actor. With ShARMAT's original outcry setting enabled, verify the outcry belongs to the actor in the encounter. Record the actual actor, full reference and game observation for every case.
4. Save a paired CHIM checkpoint after completion. Exit Skyrim completely, restart it, load that checkpoint and direct a CHIM turn to the marked actor. Check that both the recent Awww! memory and completed Estrus aftermath are eligible. Reload the paired checkpoint from before the events and confirm the memories disappear. An ordinary CHIM load starts a fresh memory window.
5. If Skyrim recycles both the exact name and full FF reference for a replacement, try a pat and a directed turn before enrolling it. The replacement must receive neither previous memory nor authority to add to the old pairing. If you cannot reproduce exact ID reuse, record that case as pending.
6. Repeat the stable reference check below with Sigrid and one modded actor. Set `AwwwEstrusSendEnabled` back to `0.0` once the Estrus run ends.

## History-only candidate

Use a disposable Skyrim save and a disposable mod-manager profile with its own INI settings. In that profile's `Skyrim.ini`, enable Papyrus logging and trace output before launching the game.

```ini
[Papyrus]
bEnableLogging=1
bEnableTrace=1
```

Use the newest `Papyrus.0.log` in the Skyrim Special Edition `Logs/Script` folder under `My Games`. Send only the portions that cover the checks. The bridge emits a trace after submitting a scene, so use the quest check below to verify startup.

1. Stop the gaming server and start only the approved CHIM test clone. Point the Skyrim CHIM client at the clone before enabling the archive. Confirm that the client shows the test server. CHIM sends the bundled plugin to the connected server when a save loads.
2. Enable the candidate, load the disposable save, and open the clone's Plugin Manager. Check for the matching awww_bridge version for your candidate and verify the actual extension files before the scene checks. A version already present on the clone does not establish automatic upload. To verify upload in a separate run, use a disposable clone with neither the extension nor a ledger record for this package, then verify the extracted files and installer receipt after loading the save. Keep CHIM interaction off for these history checks to avoid unrelated model requests. Open the Skyrim console and run `sqv AwwwCHIMBridgeQuest`. Record whether the quest is running and the player alias points to the player (`00000014`). If the quest or alias is missing, capture the console output and relevant Papyrus load errors before attempting a scene.
3. Pick a vanilla NPC and a modded NPC that CHIM already manages. The clone's recorded baselines were Sigrid (`00013483`) and Bruce Wayne (`FE83FDAE`). Use the IDs from the active save when testing. [Clone reference-ID evidence](checks/C3-npc-lookup.md) For each, record the exact CHIM profile name and its stored `refid`, then select the placed actor in the Skyrim console and record its full reference ID. Pat for about ten seconds and leave. Check that the Awww! event line reports the same reference as the console. Save the event line, the corresponding `[AwwwCHIMBridge]` Papyrus trace if present, and the clone's history outcome. An exact name and ID match should yield one narrated entry and no Awww! reply. A stored ID mismatch should yield no history entry.
4. Pat the same follower again within 90 seconds. Save the two event times and the second history entry. Both accepted scenes can be recorded in the history-only version.
5. Try a nose boop only, leave without touching, and try a hug-only scene. Save the Awww! event lines and whether history appeared for each.
6. Try a dog or horse, a brawl ending or refused brawl, a sleeping NPC in a bed, and a lap scene where the NPC falls asleep. Save the event summary, bridge trace if present, and history outcome for each.
7. Try a humanoid NPC that CHIM does not manage. Then try two actors with the same display name and a renamed actor. Record the exact actor touched, the full reference ID in each event and whose history received it. Only an exact match to the stored name and complete reference ID can be accepted.
8. Save and reload during and just after a scene on the disposable save. Save the Papyrus log and observe whether a scene is recorded a second time.
9. On the clone only, remove awww_bridge while leaving the game bridge enabled. Try a short pat and record what appears in history. Restore the same server package before further ordinary tests. The package ledger can still report the version as installed after removal, so check the actual extension files before relying on automatic upload. This setup can expose raw event text.
10. In the disposable profile, load once with Awww! disabled and once with CHIM disabled. Save the Papyrus log after each load. Re-enable dependencies only in the disposable test profile when finished.
11. Return the CHIM client to its previous server when the game tests are over. Stop the test clone before starting the gaming server.

Keep the results labeled as in-game observations. A Papyrus logMessage return value alone does not establish that CHIM stored the event.


## Estrus reference refresh and busy dialogue

1. On an ordinary save, choose a CHIM-managed placed companion whose plugin moved in the load order. Compare CHIM’s cached reference with the current eight-digit Skyrim reference. Start an encounter while CHIM still has the older reference.
2. Confirm the bridge saves Start, the count increase, and End with the full in-game reference. The companion’s direct dialogue should use the encounter only after the live mark verifies. An ordinary reload retires that marked encounter.
3. Start a normal CHIM dialogue turn long enough to cover an eligible outcry. Confirm the passive count arrived while the turn was busy. After CHIM finishes the earlier turn, look for one short outcry with an empty listener. If the encounter ended while waiting, the cue should describe it as over.
