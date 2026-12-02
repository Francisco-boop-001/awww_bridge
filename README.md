# Awww! to CHIM

## Local Estrus candidate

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
