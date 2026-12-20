# Awww! to CHIM

## Spontaneous reactions in 0.1.0-dev.19

With the dev.17 or dev.18 listener installed, update only the server extension to dev.19. The game scripts and ESP are unchanged. Existing Estrus recording switches still apply. No extra ESP, ShARMAT patch or animation files are required.

During a capture, the companion gets a different emotional direction as the situation changes. Sustained stages have their own directions. The bridge skips repeated wording using word fingerprints for up to three accepted stage lines from this actor's current encounter. No dialogue is copied into the next instruction. A skipped line does not get a second roll.

For a verified cry the bridge chooses a short wordless sound from eight variants, ordered by encounter and count. CHIM still supplies the voice. The request allows a single speech frame, with no listener or rechat. Narration and translation cannot replace this sound. No setting is added.

In CHIM open the Awww! plugin page. Under **Record Estrus encounters**, set **Spontaneous reaction chance** (0–100%, default 60%) and **Time between spontaneous reactions** (1–86400 seconds, default 25). Click **Save Estrus settings**. A chance of 0% leaves recording and ShARMAT outcries alone. Accepted reactions use the NPC's normal CHIM voice and may use a model and voice request.

The companion can react to a new phase and gets one extra chance after about 30 seconds in a sustained phase. Changing poses does not restart the timer. After a pause the bridge accepts that extra chance up to two minutes into the phase if the last sample is at most 45 seconds old.

Each connector uses its configured completion budget for stage reactions, including reasoning and the JSON response. Speech is limited to one unaddressed line of up to two short sentences and 18 words. A pending line expires after 20 seconds. During that time it may follow one normal forward step by up to 10 seconds. Climaxes, escapes, endings, a new count or loss of actor verification cancel the earlier line.

Optional generation yields the dialogue lock during model and voice requests. A cry can proceed while the optional request is in flight. The bridge checks for a busy turn and a pending cry again before sending speech. A line already delivered to the client cannot be recalled.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#speech-variation-in-010-dev19).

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
