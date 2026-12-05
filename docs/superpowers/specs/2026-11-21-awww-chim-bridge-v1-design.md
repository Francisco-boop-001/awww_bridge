# Awww! → CHIM bridge, v1 design

Date: 2026-11-21. Status: draft for owner review, revision 6 (after five adversarial review rounds).
This document preserves the pre-build design. The owner approved history and memory only after check C2. The dev.3 audit amendments below govern the shipped candidate.

## dev.3 audit amendments

- Intake requires an exact stored NPC name and the full eight-digit reference ID, including the load index. Missing, malformed, zero, and dynamically allocated `FF` IDs are rejected. CHIM must hold the current reference ID. A load-order change can leave CHIM's stored ID stale, and the bridge cannot infer the owning plugin from that value.
- The prompt uses CHIM's canonical NPC and requires the rendered context name to agree. Narrator and roleplay aliases receive no NPC memory.
- A per-NPC PostgreSQL lock serializes intake from the memory read through both writes. An ordinary memory write failure still leaves the history entry. The older-game-time rule remains in effect because delivery supplies no save-generation marker.
- Only documented memory keys survive an update. Invalid scene ends, mood keys and clocks are treated as malformed. If the prompt base alone exceeds 200 characters, omit the line.
- The two available settings save atomically. The memory button clears the current NPC namespace. Restoring older CHIM snapshots can bring it back.
- Packaging strips Caprica's source path, user and machine fields and requires the history-only script symbols.

- Intake marks the request as sensitive on PHP 8.2 or later so CHIM's SQL error stack cannot include the raw scene argument.

## 1. Purpose

When the player finishes an Awww! scene with an NPC that CHIM manages (head pat, poke, boop, kiss
and so on), that NPC should know it happened and may answer in character through CHIM. The NPC
should also remember, lightly, that the player does this.

v1 reacts **after** a scene ends, never during one. NPCs that CHIM does not manage, and animals,
are out of scope.

## 2. What is established, and how

| # | Fact | Evidence tier |
| --- | --- | --- |
| E1 | Awww! 2.1 sends SKSE mod event `Awww_SceneEnded` when a scene ends. `sender` = the touched actor, `numArg` = seconds touched (clamped, never negative), `strArg` = the summary line in E2. | Static disassembly of `Awww.dll` at RVA `0x19BB4C`. Not seen in-game. |
| E2 | Summary line: `v=%d;end=%s;mood=%s;rel=%s;gentle=%d;rough=%d;kisses=%d;french=%d;pecks=%d;pokes=%d;pinches=%d;boops=%d;flicks=%d;chin=%d;lap=%d;asleep=%d`. No field counts hugs, cheek caresses or ear scratches. | Format string in the DLL. |
| E3 | `end` is one of `left`, `enough`, `fight`, `cut`. `mood` falls back to `none`, `rel` to `stranger`. | Disassembly only. Whether `mood` is an English label, a translated label or an internal token is **not** established, nor is the list of `rel` values. |
| E4 | CHIM client `logMessage(msg, type)` is a registered native. | Client `Papyrus.cpp` excerpt at CHIM `5ca1bc36`, line 5562; used by the working Correspondence bridge. |
| E5 | A custom type sent with `logMessage` reaches a server plugin's `preprocessing.php` as `$gameRequest[0]`, with the text alone in `[3]`. | Correspondence project's bridge and `server/preprocessing.php`. |
| E6 | `requestMessageForEligibleActor(msg, type, npc)` looks the target up **by name in the client's own agent list**. It returns `-1` if no such live agent exists, `0` if the client judged the actor ineligible, `1` if queued. One exception to "`0` means nothing was sent": when CHIM interaction is switched off, the client logs the request text itself and still returns `0` (`HTTPManager.cpp` 2891-2893). | Client `Papyrus.cpp` excerpt, lines 2379-2430. |
| E7 | For that call the text on the wire is `type\|ms\|gamets\|(Context location: <location>)<PlayerName>:<msg>`. The player-name prefix is left out only for types `instruction` and `suggestion`. | Same excerpt, lines 2403-2416. |
| E8 | Core turns unknown event types into NPC history unless a plugin stops the request. Core trims the type, so plugins match on a trimmed, lower-cased type. | Correspondence design spec (pinned server `cf5030f1`) and its `preprocessing.php:5`. |
| E9 | The CHIM client installs server packages found at `Data/CHIM/server-plugins/<package>/<version>.dwpkg`. | Client `custom-plugins.md` at `5ca1bc36`. Not verified against the installed client. |

`logMessageForActor` is declared in the client's script file but its registration and wire format
are not in the evidence; this design does not use it. The installed client and server versions
are unconfirmed. Nothing here has been run in Skyrim or against a CHIM server.

## 3. Out of scope for v1

- A new SKSE DLL, and any reaction during a scene.
- Hugs, cheek caresses and ear scratches as stated facts (E2). A scene made only of these that ends
  normally produces nothing; if the NPC had enough or wanted a fight, a neutral sentence is still
  written (7.2 rule 3).
- NPCs that are not CHIM agents, renamed agents whose CHIM name differs from the game name, dogs
  and horses.
- Any change to affinity, relationship rank, Mind Poisoning, Private Conversation, SHARMAT or
  Sworn & Scorned. This plugin reads and writes none of their data and must work with all, some or none of them. A reply it asks for is an ordinary CHIM directive, with the side effects listed in 7.3.
- The `rel` field. It is carried but ignored, because its values are not established.
- An AI action that lets an NPC invite a pat (`Awww.Begin`). Candidate for v2.
- Any change to, or redistribution of, Awww! files.

## 4. Architecture

One mod archive containing two parts:

1. **Game bridge** — one ESL-flagged plugin file and one script. It listens for `Awww_SceneEnded`
   and forwards one message to CHIM. No DLL.
2. **Server plugin** `ext/awww_bridge/`, shipped inside the same archive as a `.dwpkg` under
   `Data/CHIM/server-plugins/awww_bridge/` so the CHIM client installs it (E9).

Flow: scene ends → mod event → bridge sends **one** message of type `awww_scene` → server
`preprocessing.php` validates it → the plugin itself writes one plain sentence into history and
updates the NPC's memory → then either stops the request (no reply) or rewrites it into a core
directive so core produces the NPC's normal reply.

All wording, all settings and all decisions about replying live on the server.

## 5. Game bridge

**Files:** `AwwwCHIMBridge.esp` (one start-enabled quest with a player alias) and
`AwwwCHIMBridge.pex`. A compile-only stub declaring exactly the CHIM natives used is kept in the
project, following the Correspondence `game/compile-imports` pattern. CHIM's own scripts are never
compiled, packaged or replaced.

**Behaviour:**

1. On first start and on every game load, register for `Awww_SceneEnded`.
2. Do nothing unless both `Awww.esp` and `AIAgent.esp` are installed.
3. On the event, drop it silently unless all of these hold:
   - `sender` is a loaded, living `Actor`, not the player, and has the `ActorTypeNPC` keyword;
   - `strArg` starts with `v=1;`, is at most 400 bytes, and contains none of `"`, `\`, `|`
     or control characters;
   - `numArg` is between 0 and 3600;
   - `name` = `sender.GetDisplayName()` is 1–80 bytes with none of `"`, `\`, `|` or control
     characters.

   A control character here means a byte with value 1–31 or 127. Bytes that read as negative or
   above 127 (accented and non-Latin letters) are allowed. Lengths are in bytes, as Papyrus
   counts them; the server pattern in 7.1 is applied byte-wise for the same reason.
4. Build the payload of section 6. `seconds` is `numArg` rounded to a whole number. `formid` is
   `sender.GetFormID()` written as Papyrus prints it (a signed 32-bit decimal).
5. Decide whether a reply may be asked for. All must hold: `strArg` contains `;end=left;` or
   `;end=enough;`; `strArg` ends with `;asleep=0`; `AIAgentFunctions.getChimInteractionState() == 1` (CHIM is on; otherwise the client would log the request text itself and the scene would arrive twice, E6); and
   `AIAgentFunctions.getAgentByName(name) == sender` (this makes sure the name the client will
   route by points at the very actor the event named).
6. If a reply may be asked for, call `requestMessageForEligibleActor(payload, "awww_scene", name)`.
   If the result is `1`, stop.
7. Otherwise (reply not allowed, or the call returned `0` or `-1`), call
   `logMessage(payload, "awww_scene")` once.
8. Nothing is retried, delayed or stored in the save.

The bridge writes no prose. It forwards numbers, Awww!'s own summary line and a name used only for
lookup.

## 6. Message contract (`awww_scene`, version 1)

The payload is exactly this shape, with no spaces and the keys in this order:

```
{"v":1,"formid":666772,"seconds":12,"name":"Lydia","raw":"v=1;end=left;mood=content;rel=follower;gentle=9;rough=0;kisses=0;french=0;pecks=0;pokes=0;pinches=0;boops=1;flicks=0;chin=0;lap=0;asleep=0"}
```

On the `logMessage` path this is the whole of `$gameRequest[3]`. On the request path it is the end
of `$gameRequest[3]`, after a prefix of location and player name that the client adds (E7).

## 7. Server plugin

**Hooks:** `preprocessing.php` (intake) and `context_pre.php` (prompt line). No worker, no custom
table, no model call of its own.

### 7.1 Intake and validation

The plugin acts only when `strtolower(trim($gameRequest[0]))` is `awww_scene`. Every other request
passes through untouched.

For an `awww_scene` request the plugin **fails closed**: every path, including a caught exception,
either hands core a fully server-written request (7.3) or stops the request. The raw payload is
never allowed to continue into core.

Validation is one anchored regular expression applied to `$gameRequest[3]` (at most 4096 bytes).
The matched part must be valid UTF-8; the discarded prefix is not validated or parsed; it is only tested for being empty or starting with one fixed literal (below). It is anchored at the **end** of the string and case-sensitive:

```
\{"v":1,"formid":(-?[0-9]{1,10}),"seconds":([0-9]{1,4}),"name":"([^"\\|\x00-\x1f]{1,80})",
"raw":"v=1;end=(left|enough|fight|cut);mood=([^;="\\|\x00-\x1f]{0,120});rel=([^;="\\|\x00-\x1f]{0,120});
gentle=(N);rough=(N);kisses=(N);french=(N);pecks=(N);pokes=(N);pinches=(N);boops=(N);flicks=(N);
chin=(N);lap=(N);asleep=(N)"\}$
```

(`N` stands for `[0-9]{1,4}`; line breaks are for reading only.) Everything before the match is
discarded. If the text before the match is empty, the message came by `logMessage`; if it
starts with `(Context location:`, it came by the request call and a reply is being asked for;
anything else is rejected.

After the match:

- `seconds` must be 0–3600 and `formid` must fit a signed 32-bit integer;
- `mood` is compared, case-insensitively, with a fixed table of known Awww! mood labels (7.2).
  A mood that is unknown, translated or empty is not an error; it simply adds no mood phrase.
  (A mood or `rel` that breaks the pattern itself, by length or by a forbidden character, rejects
  the scene.);
- `rel` is ignored;
- the NPC is found through core's supported lookup by `name`. It must resolve to exactly one NPC
  that core already knows. Unknown or ambiguous → reject;
- form-ID cross-check: core keeps an NPC's reference ID as 8 hex digits with an optional `0x`.
  `formid` is converted to unsigned 32-bit and then to 8 hex digits. Because the leading digits
  depend on load order, only the plugin-local part is compared, case-insensitively: the last 3
  hex digits when either value starts with `FE`, otherwise the last 6. A mismatch → reject. If
  core's value is empty or not 8 hex digits, the cross-check is skipped.

If the plugin is switched off, the request is stopped and nothing is written.

### 7.2 What the NPC is told

The plugin builds one sentence from fixed parts. Names come **only** from core: the NPC's stored
name and core's player name. The payload `name` is never printed. No pronouns are used.

1. **Nothing at all** (no history, no reply, no memory change) when `end=cut`, or when `asleep`
   is not 0 (see check C5).
2. Otherwise the plugin works out the clauses:
   - Pat clause, only if `gentle + rough > 0`: "<Player> patted <NPC>'s head" — with "gently" when
     gentle ≥ rough, "roughly" otherwise, and "for a moment / for a while / for a long while" for
     seconds under 5 / 5–30 / over 30.
   - Action clauses, one per kind present, in this order, at most three: nose boop (`boops`),
     cheek poke (`pokes`), cheek pinch (`pinches`), forehead flick (`flicks`), held chin (`chin`),
     kiss (`kisses`, `pecks` or `french` above 0 → the single clause "kissed <NPC>"). The kiss and
     chin clauses are left out when `mention_kisses` is off. `french` adds no wording of its own.
   - Lap phrase, only if `lap` > 0: "while <NPC> lay with <NPC>'s head in <Player>'s lap". It is
     attached to the first clause of the sentence, replaces the duration words if that clause is
     the pat clause, and does not count toward the three.
3. **If no pat clause and no action clause remain** (after `mention_kisses` is applied):
   - `end=left` → nothing at all, as in rule 1. This covers scenes left before any touch and
     quiet scenes made only of hugs, caresses or ear scratches.
   - `end=enough` or `end=fight` → the neutral opener "<Player> kept touching <NPC>" is used so
     the NPC's reaction has a stated cause. History and memory are written; no reply is made.
4. The sentence is: first clause (pat clause, else first action clause, else the neutral opener)
   + remaining action clauses + ending.
   - Ending for `end=left`: the mood phrase if the mood is in the table, else nothing.
   - Ending for `end=enough`: "<NPC> had enough and pulled away."
   - Ending for `end=fight`: "<NPC> had enough and looked ready to settle it with fists." This
     states intent only; Awww! may still fail to start the brawl.
5. Fixed wording. Action clauses: "booped <NPC>'s nose", "poked <NPC>'s cheek", "pinched <NPC>'s
   cheek", "flicked <NPC>'s forehead", "held <NPC>'s chin", "kissed <NPC>". The first clause
   starts with "<Player>"; further clauses are joined with ", " and the last with " and "; the
   ending is a sentence of its own.
   Mood table (compared case-insensitively; the key is the lower-case label):
   - "<NPC> seemed <label>." for: startled, puzzled, relieved, wary, annoyed, furious, surprised,
     amused, curious, shy, relaxed, warm, content, happy, dreamy, blissful, bashful, flustered,
     adoring, soft, cozy.
   - "<NPC> was <label>." for: glaring, huffing, fuming, pouting, giggling, smiling, teasing,
     smirking, melting, warming up.
   Every other label adds no phrase. That deliberately includes labels that name an action or are
   exclamations: had enough, wants a fight, about to snap, waiting, wants more, kissing, caught,
   squished, leaning in, hugging, snuggled up, purring, Cuddly, Mmh!, Huh?, Boop!, Ow!, Hey!, and
   the sleep labels (Asleep, Waking up, Drowsy, Stirring, Awake!).
6. The sentence is capped at 300 characters. If it is longer, whole action clauses are dropped
   from the last backwards, then the mood phrase; a clause is never cut in the middle. If it is
   still too long, nothing is written and `accepted_nothing` is recorded.

### 7.3 Writing history, and replying

**History.** For every accepted scene the plugin writes the sentence into the event log itself,
through the core function that records a visible, narrated action with the people present. The
row's audience always includes the touched NPC (by core's stored name) and the player. The event
type used must be one that core and other plugins do not treat as player speech. Which function
and type, and how the audience is passed, is decided by check C1.

The result of the history write is checked. If it fails, memory is left unchanged, no reply is
made, the request is stopped and `internal_error` is recorded.

**Reply.** A reply is produced only when all of these hold: the message came by the request call
(7.1); `replies` is on; `end` is `left` or `enough`; the sentence has a pat or action clause (not
the neutral opener); a scene with only a pat clause lasted at least 2 seconds or ended in `enough`;
this NPC's last Awww! reply was at least 90 real seconds ago; and the memory write of 7.4,
including the new `last_reply_real`, has succeeded.
Then the plugin rewrites the request in place into core's directive type (`instruction` in the
inspected client, to be confirmed by C1). The directive text is fully server-written, contains no
colon and does not repeat the sentence: "React briefly and in character to what <Player> just did
to you". The facts are already in history from the line written just before. This wording is
provisional until C1 shows what shape core expects.

One scene therefore leaves exactly one sentence in history. If core also records the directive
itself as a row of its own, that row is generic and carries no facts.

In every other case the request is stopped after the history and memory writes. What the client
does when a request it expects an answer to is stopped is check C2.

**Known side effects of a reply.** A directive is a normal CHIM request, with core's usual
effects: it may supersede a reply the NPC was still producing, and another plugin whose hook runs
after this one may turn it away (Private Conversation does this for directives during a private
scene). If it is turned away, the history line stays and the 90-second cooldown is still used up.
Hook order and the superseding behaviour are settled by check C1(e).

### 7.4 Memory

Per NPC, in core's NPC plugin data under namespace `awww_bridge`:

```json
{"v":1,"scenes":4,"last_end":"left","last_mood":"content","last_gamets":123456,
 "last_real":1795000000,"last_reply_real":1795000000}
```

- `last_mood` holds the matched mood-table key, or an empty string. Raw game text is never stored.
- `last_gamets` is the game timestamp from `$gameRequest[2]`; `last_real` and `last_reply_real`
  are the server's clock in seconds.
- **Duplicate:** an event whose game timestamp equals the stored `last_gamets` is ignored.
- **Reloaded save:** if the stored `last_gamets` is greater than the incoming game timestamp, the
  memory is from a future that no longer exists; it is reset to empty before this scene is counted.
- **Missing** data means first use. **Malformed** data is not silently treated as first use:
  reason code `bad_memory` is recorded, the sentence is still written to history, no reply is made
  for this scene, and the stored value is replaced by a fresh object that counts this scene.
- The result of the write is checked. A failed write records `memory_write_failed`; the history
  line stays and no reply is made. History and memory are two separate writes and can disagree after a failure; that
  is accepted for v1, and the reload rule above bounds the damage.

### 7.5 Prompt line

In `context_pre.php`, through `chimRegisterPromptInjection('character_bottom', 'awww_bridge_memory', …)`,
only for the NPC about to speak, only when the plugin is on, the NPC has `scenes` ≥ 1, the last
scene is at most 7 game days old **and** more than 10 real minutes old (a fresher scene is already
in history as its own sentence). There is no line when the stored `last_gamets` is later than the
current request's game timestamp (an older save was loaded).

The line is built only from what memory holds, so it names no specific action:
"<Player> has fussed over you playfully (head pats and the like) <once / twice / several times>"
for `scenes` of 1 / 2 / 3 or more, followed by "; last time you had enough of it" when `last_end`
is `enough` or `fight`, or, when `last_end` is `left` and `last_mood` is a mood-table key, by "; last time you seemed
<mood>" for keys in the "seemed" list and "; last time you were <mood>" for keys in the "was"
list, or by nothing. If the line would pass 200 characters the tail is
dropped.

Cost: one NPC lookup and one plugin-data read on every dialogue request for that NPC.

### 7.6 Settings page

A single page linked from the plugin's manifest `config_url`, with three switches and one button:

| Key (`awww_bridge_…`) | Default | Effect |
| --- | --- | --- |
| `enabled` | on | Off: intake stops, no prompt line. |
| `replies` | on | Off: history and memory only. |
| `mention_kisses` | on | Off: kiss and chin clauses are left out. |

The button deletes all stored `awww_bridge` memory. The page stores the switches with core's
general-settings functions, accepts only on/off values, protects changes with a CSRF token, escapes
all output, and relies on whatever access control the deployment's other plugin pages use
(check C8). It shows no dialogue and no NPC history.

### 7.7 Diagnostics

Fixed reason codes only: `accepted_reply`, `accepted_history`, `accepted_nothing`, `duplicate`,
`disabled`, `bad_payload`, `unknown_actor`, `bad_memory`, `memory_write_failed`, `internal_error`.
No names, sentences or payloads in ordinary logs. A logging failure never breaks a game request.

## 8. How this answers the audit prompt

| Audit area | Design answer |
| --- | --- |
| Security and trust | Any script in the game can fake the mod event, and the client adds location and player name in front of the payload. The answer: one end-anchored pattern, the prefix discarded without being parsed, fail-closed handling of the plugin's own type, and every printed name taken from core. The only game text that can influence output is a mood label, and only by matching a fixed table. No SQL, shell, path or URL is built from input. |
| Hook integration | One early hook, normalised type match. For its own type the plugin either stops the request or hands core a server-written directive. Reply eligibility is decided by the CHIM client before sending (E6); the server adds its own switch, contact rule and cooldown. |
| State integrity | One namespaced per-NPC object; malformed is distinct from missing; reload and duplicate rules are explicit; two non-atomic writes are named as an accepted limit. |
| LLM connector | The plugin makes no model call. A reply is core's normal reply to a directive, at most one per NPC per 90 seconds. |
| Performance | Per scene: one lookup, one read, one history write, one memory write. Per dialogue request: one lookup and one read for the prompt line. |
| Packaging | Game files and the server `.dwpkg` travel in one archive. If the server plugin is missing or removed while the game bridge stays, core would store the raw payload as history and may answer it (E8); this is an unsupported state, stated in the README and covered by acceptance item 9. Removing the game files stops new scenes. The server plugin and its stored memory stay on the server until the plugin is removed there, so the prompt line can persist for up to 7 game days; delete the memory from the settings page first. Acceptance item 6 records what removal actually leaves behind. |
| Product behaviour | The player acts, the named NPC is acted on, and the client routes the reply to that same actor (step 5.5). Asleep and cut scenes leave no trace, and neither do scenes with nothing countable that ended normally (7.2 rule 3 covers the ones that ended badly). No effect accumulates beyond a counter. |

## 9. Checks before and during the build

Server checks run on the disposable clone `DwemerAI4Skyrim3-test` only, never on the gaming
distro, and without a paid model call unless the owner agrees.

| ID | Question | If the answer is no |
| --- | --- | --- |
| C0 | In game: does `Awww.log` show "event: Awww_SceneEnded sent …", and does a test script receive the arguments as in E1–E3? What does `mood` look like (label or token, translated or not)? In a translated game, what is the longest `mood` and in what encoding? What is `numArg` for click-only scenes (boop, poke, flick, peck)? Does the event fire for dogs and horses, for a scene left before any touch, and when a brawl is refused? | Stop; section 2 is wrong. For `mood`: adjust the table in 7.2. |
| C1 | At the target server revision: (a) which core function and event type record a visible narrated action, and is that type free of player-speech handling in core and in Mind Poisoning, Private Conversation and Sworn & Scorned; (b) which directive type makes the addressed NPC answer, and what payload shape does it need; (c) does a rewrite of `$gameRequest` in `preprocessing.php` take effect, given that core's mode handling runs earlier; (d) how does the request identify the target actor to the server; (e) what rows does core write for the directive, are they shown in NPC history, does the directive supersede a reply already in progress, and in what order do different plugins' `preprocessing.php` hooks run (in particular: does Private Conversation see this request before or after the rewrite)? | (a) Insert the row directly, mirroring core's own insert with escaped values. (b)/(c) Stop and redesign the reply path; history and memory still ship. (e) If Private Conversation would see the request only before the rewrite, v1 ships with `replies` defaulting to off whenever that plugin's folder is present, and the gap is handed to the Private Conversation project. |
| C2 | Is it harmless for the client when the server stops a request sent with `requestMessageForEligibleActor`? | Stop and redesign; do not work around it in the bridge. |
| C3 | How does core resolve an NPC from a name, does it store a form ID, and what happens with two agents of the same name or a renamed agent? Does `getAgentByName(name) == sender` behave as section 5 assumes? | Reject ambiguous actors; document the limit. |
| C4 | What unit is the game timestamp in `$gameRequest[2]`, and does it go backwards on a save reload? Does NPC plugin data follow save reloads and playthrough switches? | Add the playthrough id to the memory object and reset on change. |
| C5 | What does `asleep=1` mean: asleep in bed throughout, or fell asleep at the end of a lap scene? | Bed only: keep "nothing". Lap only: a normal scene with history and memory but no reply. Both: with `lap` > 0 a normal scene without reply, with `lap` = 0 nothing. Unknown: keep "nothing". |
| C6 | Does the installed CHIM client have `requestMessageForEligibleActor`, `getAgentByName` and `getChimInteractionState`, registered as natives? With CHIM switched off, does anything from the bridge reach the server? | The bridge uses `logMessage` only; v1 ships without replies. |
| C7 | At the moment the event fires, is the actor already released from Awww!'s scene, and does `requestMessageForEligibleActor` return 1 for an ordinary follower? | The bridge waits 2 seconds before step 6; an event still waiting when a game is loaded is dropped (a load counter is compared after the wait). |
| C8 | What access control do plugin pages have in this deployment? | Ship without the settings page; settings stay at their defaults, stored memory can then only be removed by removing the plugin's data on the server, and the README says so. |

## 10. Acceptance for v1

Each line is a different kind of proof and is reported separately.

1. Fixtures: the validator accepts the documented payload on both paths (with and without the
   client prefix) and accepts a non-ASCII NPC name. With a crafted player name or location that
   imitates the payload, only the real trailing payload is used. Each malformed variant is
   rejected.
2. Fixtures: the sentence builder matches 7.2, including the all-zero, cut, asleep, kiss-off,
   unknown-mood, fight, kiss-only with `mention_kisses` off, lap with and without pats, all-zero with each ending, and over-length cases. The prompt line matches 7.5 for one scene, for several, and for each kind of tail.
3. Test clone: an accepted scene gives exactly one sentence row and one memory update, counted separately on the log path and on the reply path (where core may add its own directive row); a repeat
   with the same game timestamp gives none; `enabled` off gives none; `replies` off gives history
   but no reply; an exception forced inside the plugin leaves no raw payload in history.
4. Test clone: the prompt line appears for an NPC with memory, and is absent with the plugin off,
   with no memory, within 10 minutes of the scene, and after an older save is loaded.
5. Test clone: an older game timestamp after a newer one resets the memory.
6. Test clone: package install, update over a previous version, and removal, recording what removal leaves behind; the delete-memory
   button empties stored data.
7. In game, disposable save: a pat on a follower gives one in-character reply; a second pat within
   90 seconds gives history but no reply; a scene ending in a brawl, a sleeping NPC and a hug-only
   scene give no reply.
8. In game: an NPC who is not a CHIM agent, two agents with the same name, and a renamed agent
   produce no reply from the wrong actor and no error.
9. In game: with the server plugin removed but the bridge installed, record what happens (expected:
   raw text in history; documented as unsupported).
10. In game: with Awww! removed, and separately with CHIM removed, the game loads without bridge
    errors. Save and reload during and right after a scene causes no error.
11. With Mind Poisoning, Private Conversation and Sworn & Scorned installed on the test clone, an
    accepted scene causes no opinion, privacy or promise effect in them; and during an active Private Conversation scene with bystanders excluded, an Awww! reply does not intrude.

## 11. Open points for the owner

- O1. Replies: this spec has the NPC answer scenes that end normally or with "had enough", at most
  once per 90 seconds per NPC, with a switch to turn replies off.
- O2. An NPC touched while asleep learns nothing.
- O3. Project name `CHIM-Awww-dev` and plugin id `awww_bridge` are placeholders.
