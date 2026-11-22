# In-game checklist for the history-only candidate

Use a disposable Skyrim save and a disposable mod-manager profile with its own INI settings. In that profile's `Skyrim.ini`, enable Papyrus logging and trace output before launching the game.

```ini
[Papyrus]
bEnableLogging=1
bEnableTrace=1
```

Use the newest `Papyrus.0.log` in the Skyrim Special Edition `Logs/Script` folder under `My Games`. Send only the portions that cover the checks. The bridge emits a trace after submitting a scene, so use the quest check below to verify startup.

1. Stop the gaming server and start only the approved CHIM test clone. Point the Skyrim CHIM client at the clone before enabling the archive. Confirm that the client shows the test server. CHIM sends the bundled plugin to the connected server when a save loads.
2. Enable the candidate, load the disposable save, and open the clone's Plugin Manager. Check for awww_bridge version 0.1.0-alpha.1 and verify the actual extension files before the scene checks. A version already present on the clone does not establish automatic upload. To verify upload in a separate run, use a disposable clone with neither the extension nor a ledger record for this package, then verify the extracted files and installer receipt after loading the save. Keep CHIM interaction off for these history checks to avoid unrelated model requests. Open the Skyrim console and run `sqv AwwwCHIMBridgeQuest`. Record whether the quest is running and the player alias points to the player (`00000014`). If the quest or alias is missing, capture the console output and relevant Papyrus load errors before attempting a scene.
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
