# Awww! to CHIM

## Estrus speech in 0.1.0-dev.21

**Upgrading from dev.20 through CHIM?** Keep the dev.20 Skyrim bridge in MO2. Between encounters, open **Server Plugins**, select **Refresh Plugins**, find **awww_bridge** and choose **Update Live**. Confirm the latest release is **0.1.0-dev.21** before selecting **Update Plugin**.

For a new installation or a bridge older than dev.20, pair the CHIM web installer with the game-only ZIP in MO2. If you use Automatic Game Plugin Sync, use the complete ZIP as your single installation source. Keep a single Awww! bridge enabled. No separate Estrus patch or change to ShARMAT is required.

- Awww! recognizes an original Estrus cry callback even if ShARMAT applied its generic cooldown. The speaker, encounter, OStim count and playthrough checks still apply. There is one claim per confirmed count. ShARMAT's speech switch still mutes cries. Ordinary scenes keep their normal cooldown.
- A verified cry can use the companion's own words, from restrained to startled. Awww! preserves one short exclamation of up to eight words. Lines that fail the speech checks get a brief vocal fallback. The server sends one line without a listener or automatic rechat.
- Stage comments use words. After 30 seconds, sustained stages 4 and 6 can get another opportunity in a quiet gap, at most once per 30 seconds. The short sets wait for a gap in stage 6. Stage 8 stays quiet. A fresh observation is required. A pose change within one phase does not restart its timer.
- If a dialogue turn or cry interrupts a comment, the bridge can retry once from current facts during that same phase. A new phase or the end of the encounter discards the retry. No old dialogue is queued. A cry has priority. Closely spaced events can still leave no gap for a comment.

In CHIM open the Awww! plugin page. Under **Record Estrus encounters**, set **Spontaneous reaction chance** (0–100%, default 60%) and **Time between spontaneous reactions** (1–86400 seconds, default 25). Click **Save Estrus settings**. A chance of 0% silences optional comments. Recording and cries retain their own settings.

Each accepted generation can use a model and voice request. More verified cries can cost more than in dev.19. Awww! checks both subtitles and speech against the last three comments in this encounter. A lost probability roll stays spent. Playback that has already reached Skyrim cannot be recalled.

See [the disposable gameplay check](docs/checks/acceptance-estrus.md#spoken-outcries-in-010-dev21).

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
