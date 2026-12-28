ScriptName AwwwBridgeChim Extends Quest
{CHIM game half of the Awww! bridge. Attached to AwwwBridgeChimQuest in AwwwBridgeChim.esp. Passes each
Awww_SceneEnded to CHIM as plugin.awww-bridge.scene_ended; the server half writes the history line and memory.}

; Called by chim.dll after every game load and new game while the plugin is enabled (plugin.json "load_script").
; Mod event registrations do not survive a load, so this is where the bridge registers.
Function OnChimGameLoaded() Global
    AwwwBridgeChim bridge = Quest.GetQuest("AwwwBridgeChimQuest") as AwwwBridgeChim
    If bridge && Game.IsPluginInstalled("Awww.esp")
        bridge.RegisterForModEvent("Awww_SceneEnded", "OnAwwwSceneEnded")
    EndIf
    ; The Estrus listener is the quest's second script. It registers only when Estrus for OStim is loaded.
    AwwwEstrusChim estrus = Quest.GetQuest("AwwwBridgeChimQuest") as AwwwEstrusChim
    If estrus
        estrus.Initialize()
    EndIf
EndFunction

Event OnAwwwSceneEnded(String eventName, String strArg, Float numArg, Form sender)
    If SKSE.GetPluginVersion("CHIM") <= 0 || CHIM_API.GetApiVersion() < 1
        Return
    EndIf
    If !CHIM_API.GetPluginSettingBool("awww-bridge", "record_scenes", True)
        Return
    EndIf

    Actor who = sender as Actor
    If who == None || who == Game.GetPlayer() || who.IsDead() || !who.Is3DLoaded()
        Return
    EndIf
    Keyword actorTypeNpc = Game.GetFormFromFile(0x00013794, "Skyrim.esm") as Keyword
    If actorTypeNpc == None || !who.HasKeyword(actorTypeNpc)
        Return
    EndIf

    If StringUtil.Find(strArg, "v=1;") != 0 || !CleanBytes(strArg, 400)
        Return
    EndIf
    If !(numArg >= 0.0 && numArg <= 3600.0)
        Return
    EndIf
    String name = who.GetDisplayName()
    If !CleanBytes(name, 80)
        Return
    EndIf

    Int seconds = Math.Floor(numArg + 0.5)
    Actor[] actors = new Actor[1]
    actors[0] = who
    String[] roles = new String[1]
    roles[0] = "touched"
    Bool sent = CHIM_API.SendContextEvent("plugin.awww-bridge.scene_ended", actors, roles, \
        "{\"raw\":\"" + strArg + "\",\"seconds\":" + seconds + ",\"npc_name\":\"" + name + "\"}")
    Debug.Trace("[AwwwBridgeChim] sent=" + sent)
EndEvent

; Keeps the JSON payload safe: no control characters, quotes, backslashes or pipes.
Bool Function CleanBytes(String s, Int maxBytes) Global
    Int byteCount = StringUtil.GetLength(s)
    If byteCount < 1 || byteCount > maxBytes
        Return False
    EndIf
    Int i = 0
    While i < byteCount
        Int code = StringUtil.AsOrd(StringUtil.GetNthChar(s, i))
        If (code >= 1 && code <= 31) || code == 127 || code == 34 || code == 92 || code == 124
            Return False
        EndIf
        i += 1
    EndWhile
    Return True
EndFunction
