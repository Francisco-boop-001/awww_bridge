# Awww! to CHIM

## Cry repeat-history fixes in 0.1.0-dev.27

**Coming from dev.22–dev.26, update only the Awww! server plugin.** Keep your current Skyrim bridge. Use one copy of the bridge. No change to ShARMAT or CHIM core is required.

- Added `by` and all breath spellings (`ahh`, `aaah`, `aahh`, `haah`, `oohh`, `uh`, `uhh`, `nngh`, `hnn`, `hhn`, `nnh`, `hnh`, `mmh`, `gah`, `gaah`, `gaaah`) to the cry repeat filler list so breath variants no longer count as content words.
- Required at least 3 non-filler content words before flagging a 4-word contiguous run repeat, and switched cry content-overlap checks to strict majority (`2 * shared > max(...)`) while keeping `>=` for stage reactions.
- Recorded `recent_cries` only when a cry is accepted at wire delivery so timed-out or unheard cries cannot poison later counts.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#cry-repeat-history-fixes-in-010-dev27).

## Filter fixes for organic Estrus speech in 0.1.0-dev.26

**Coming from dev.22, dev.23, dev.24, or dev.25, update only the Awww! server plugin.** Keep your current Skyrim bridge. Use one copy of the bridge. No change to ShARMAT or CHIM core is required.

- Fixed false-positive repeat fallbacks by keeping contractions and possessives whole in word fingerprints and comparing overlap against `max(...)` instead of `min(...)`, adding `i'm` and `it's` to filler words.
- Stopped counting mid-sentence ellipses (`... `) as sentence breaks in stage and hold reactions.
- Raised the cry word ceiling from 8 to 14 words and updated cry and reaction cues to override CHIM's global reply-length rule while keeping cries in one unbroken breath.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#filter-fixes-in-010-dev26).

## Visceral Estrus stage reactions in 0.1.0-dev.25

**Coming from dev.22, dev.23, or dev.24, update only the Awww! server plugin.** Keep your current Skyrim bridge. Use one copy of the bridge. No change to ShARMAT or CHIM core is required.

- Replaced tame stage and sustained-hold acting directions, reaction cue framing, and `prerequest.php` event labels with visceral wording that matches what is physically happening.
- Stage and hold cues now include cumulative climax count progression (`forced you to climax once` / `N times`) alongside the updated hold and deferred retry framing.
- Added `climax cry` alongside `cry of ecstasy` in the cry anti-prompt-leak filter so parroted prompt narration falls back to a varied vocalization.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#visceral-stage-reactions-in-010-dev25).

## Organic Estrus speech in 0.1.0-dev.24

**Coming from dev.22 or dev.23, update only the Awww! server plugin.** Keep your current Skyrim bridge. If you use an older listener, install the matching game files as well. Use one copy of the bridge. No change to ShARMAT or CHIM core is required.

- Removed all canned cry and sustained-hold replies. Both verified cries and sustained-stage holds now go through the character model.
- Cries receive active phase and pose context, climax count progression, visceral acting directions, and slimmed prompt context without forcing a low token cap.
- Brief organic exclamations (up to eight words, allowing one internal exclamation or cut-off dash) and brief vocalizations pass through unaddressed. Repeated or malformed output falls back to a brief varied vocalization instead of canned English lines.
- All dev.23 lock-freedom, count ordering, 15-second delivery deadline, stall expiry, `AVOID_TTS_CACHE`, mute controls, and canceled history suppression remain in place.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#organic-speech-in-010-dev24).

## Estrus speech in 0.1.0-dev.23

**Coming from dev.22, update only the Awww! server plugin.** Keep your current Skyrim bridge. If you use an older listener, install the matching game files as well. Use one copy of the bridge. No change to ShARMAT or CHIM core is required.

- The Skyrim listener offers speech for each observed positive increase in the OStim count. This works even when ShARMAT ends both native requests during its cooldown. Awww! verifies the speaker, encounter, count and load. Both routes share one claim per count. The ShARMAT speech setting still mutes cries.
- Cries use CHIM's NPC voice without waiting for the ordinary dialogue lock or a dialogue model. They use short English exclamations varied by speaker, encounter and count, with checks against the previous eight. Each has an empty listener and automatic rechat disabled.
- Verified cries take turns. An earlier observed count has a short grace period if callbacks arrive backwards. A late callback cannot play behind a newer claim. The server discards a cry older than 15 seconds from its original sample, including at the final speech frame. This also applies if the voice service is slow.
- Stage entries and quieter holds use the character model. During the 30 seconds after a count, eligible sustained-stage comments use short English thoughts for that phase and CHIM's NPC voice. They still yield to a new cry or a conversation.
- A pending comment has up to 35 seconds to finish. A first attempt can trail one normal forward step by at most 20 seconds. A new count, escape, skipped stage, end or changed identity cancels stale speech.
- Stage comments use words. After 30 seconds, sustained stages 4 and 6 can get another opportunity in a quiet gap, at most once per 30 seconds. The short sets wait for a gap in stage 6. Stage 8 stays quiet. A fresh observation is required. A pose change within one phase does not restart its timer.
- If a dialogue turn or cry interrupts a comment, the bridge can retry once from current facts during that same phase. A new phase or the end of the encounter discards the retry. No old dialogue is queued. A cry has priority. Closely spaced events can still leave no gap for a comment.

In CHIM open the Awww! plugin page. Under **Record Estrus encounters**, set **Spontaneous reaction chance** (0–100%, default 60%) and **Time between spontaneous reactions** (1–86400 seconds, default 25). Click **Save Estrus settings**. A chance of 0% silences optional comments. Recording and cries retain their own settings.

Speech can still use a paid voice service. Only model-generated comments use a dialogue request. Awww! checks both subtitles and speech against the last three comments in this encounter. A lost probability roll stays spent. Playback that has already reached Skyrim cannot be recalled.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#ordered-speech-in-010-dev23).

## Combined FF actor candidate 0.1.0-dev.16

Install the complete ZIP in a disposable MO2 profile connected to the matching test server. Keep one copy of the bridge enabled. The Estrus send global and server setting start off.

1. Select a loaded CHIM-managed FF actor in Skyrim outside an Estrus encounter and note their full reference in the console.
2. Run `cqf AwwwActorIdentityQuest Prepare FFxxxxxx` with that reference. Open the Awww! Plugin Page, look up the actor's exact CHIM profile name, verify the reference shown, and confirm the pairing.
3. Save Skyrim so it can retain the marker on that actor. A touch and an Estrus encounter use the same pairing. A directed CHIM turn can recall the verified actor's context after re-proving identity. Use the Plugin Page to read the paired actor's FF history.
4. Use CHIM's paired playthrough restore for cross-load recall. Ordinary CHIM loads can recognize the marked actor again and start a new memory window. Active Estrus encounters remain tied to their original load. FF touch recall is available on a verified directed turn as soon as the scene is recorded, for up to seven in-game days.

Use the [combined in-game checklist](docs/in-game-checklist.md#combined-awww-and-estrus-candidate-010-dev16) to verify the marker across a full restart and an actor replacement. Use the recorded name and full reference for every case.

## Earlier Estrus candidate

Awww! 0.1.0-dev.14 adds server-side ShARMAT compatibility for automatic Estrus outcries. The dev.13 Skyrim bridge remains compatible. Use the complete ZIP in a disposable profile and verify its matching server extension on the disposable CHIM endpoint. Both the server setting and the game send global start off. See the [Estrus acceptance checklist](docs/checks/acceptance-estrus.md) before enabling either for the paired Skyrim test.

## Published 0.1.0-alpha.1

I wanted CHIM to remember the head pats. This bridge gives a completed Awww! scene a short history entry and a small memory for the NPC you actually touched. It sends no reply requests and makes no extra model calls.

## Install one copy

Requires **Awww! 2.1**, **CHIM**, and a HerikaServer with **PHP 8.2 or later**. The client native was checked against CHIM **3.5.1** source. Use a disposable save and test server for this alpha.

- **Complete install.** Install [AwwwCHIMBridge-0.1.0-alpha.1.zip](https://github.com/Francisco-boop-001/awww_bridge/releases/download/0.1.0-alpha.1/AwwwCHIMBridge-0.1.0-alpha.1.zip) in your mod manager. It includes the game bridge and the server package CHIM uploads when a save loads. Connect the game to the test server first.
- **CHIM Server Plugins.** Install [AwwwCHIMBridge-0.1.0-alpha.1-game-only.zip](https://github.com/Francisco-boop-001/awww_bridge/releases/download/0.1.0-alpha.1/AwwwCHIMBridge-0.1.0-alpha.1-game-only.zip) in your mod manager. In **Server Plugins**, click **Refresh Plugins**, find **awww_bridge** by **Francisco-boop-001**, and choose **Install Plugin**. The page installs the flat server package. Finish both steps before loading a save.

Use one of those routes. If you enabled a development ZIP, replace it in your mod manager. The **Automatic Game Plugin Sync** status can retain an old version after removal, so verify that the extension files and **Plugin Page** are present before playing. A missing server extension can leave raw scene text in CHIM history. GitHub's auto-generated source archives are for development.

## What to expect

The touched NPC's displayed name and full reference ID must match CHIM's stored profile. If the stored reference is missing or differs, the scene is skipped. The Plugin Page can turn scene recording and kiss wording on or off and can clear current Awww! memory. Restoring a CHIM snapshot can bring that memory back. Open the page through localhost or an authenticated CHIM connection.

To stop new reports, disable the game mod. To remove the server extension, use CHIM's Plugin Manager. Its removal leaves previously recorded history and NPC memory in the database.

## Verification status

The development candidate was compiled and checked on the disposable CHIM clone. The real HTTP route stored one narrated event and one memory for a matching synthetic NPC. The clone's stored reference IDs also matched retained registration records for one vanilla NPC and one modded NPC. The alpha uses the same bridge code.

Skyrim still needs to verify quest startup, Papyrus event receipt, same-name actors, save reloads, and automatic package upload. Use the [in-game checklist](https://github.com/Francisco-boop-001/awww_bridge/blob/0.1.0-alpha.1/docs/in-game-checklist.md) and [clone acceptance record](https://github.com/Francisco-boop-001/awww_bridge/blob/0.1.0-alpha.1/docs/checks/acceptance-clone.md) to keep those results separate from the server checks.

## CHIM version (optional)

The `chim4/` folder holds an optional port for CHIM 4.0.0 Beta. It records Awww! scenes and NPC memory with the same wording. It can also follow Estrus encounters, with outcries and stage reactions (off by default). FF actor pairing is not needed in CHIM. See [its README](chim4/CHIM/Plugins/awww-bridge/README.md).

- **CHIM.** No release ZIP of the CHIM version exists yet, so build it from `chim4/`. Compile `chim4/Scripts/Source/AwwwBridgeChim.psc` and `AwwwEstrusChim.psc`, then run `python chim4/build-chim-mod.py --out <mod folder> --pex <AwwwBridgeChim.pex> <AwwwEstrusChim.pex>`. Install that folder as one mod. CHIM uploads and enables **awww-bridge** on connect. Its settings are in the CHIM menu under **Plugins** and on **Server Plugins**.
- **CHIM (Legacy).** Nothing changes. Use the ZIPs and steps above.
