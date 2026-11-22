# FF actor marker probe

`AwwwFFMarkerProbe.esp` adds one hidden faction. It has no scripts, quests, existing record overrides, or CHIM connection. The rank is a test value for checking whether Skyrim can keep a marker on an individual actor through save and reload.

## Disposable Skyrim test

1. Enable the ESP in a disposable Skyrim profile and load a save you can discard. Keep CHIM off. Run `help "AwwwFFMarkerProbeFaction" 4 FACT` in the console. Use the full faction ID it returns in place of `<FactionID>`.
2. Save before spawning two temporary actors from the same NPC base. Record both full actor reference IDs and check both with `getfactionrank <FactionID>`. Select only the first actor and run `addfac <FactionID> 37`. The first actor should now report rank 37 and the second should still have no rank.
3. Save, quit Skyrim completely, relaunch, and reload. Check both ranks again. Check once more after leaving the cell and returning. The marked actor should keep rank 37.
4. Reload the save from before the spawn and reproduce it. If the full `FF` reference ID is reused, the replacement should have no rank. If it differs, record that reference reuse remains untested. Also test deletion and reuse on a forward save with sacrificial actors only, plus any reset or recreation actions in the follower mod you want to support.
5. Discard the probe saves. Return to the pre-probe profile and save.

Record the actor reference IDs and both reported ranks at each stage. The ESP structure and reproducible build have been verified. Save persistence and reference reuse still need gameplay evidence.

## Build from source

```powershell
py -3 -m unittest discover -s tests -p esp_test.py
py -3 tests/build_ff_marker_probe.py artifacts/ff-marker-probe/AwwwFFMarkerProbe.esp
```
