ScriptName AwwwCHIMBridge Extends ReferenceAlias

Event OnInit()
    Hook()
EndEvent

Event OnPlayerLoadGame()
    Hook()
EndEvent

Function Hook()
    If !Game.IsPluginInstalled("Awww.esp") || !Game.IsPluginInstalled("AIAgent.esp")
        Return
    EndIf
    RegisterForModEvent("Awww_SceneEnded", "OnAwwwSceneEnded")
EndFunction

Event OnAwwwSceneEnded(String eventName, String strArg, Float numArg, Form sender)
    If !Game.IsPluginInstalled("Awww.esp") || !Game.IsPluginInstalled("AIAgent.esp")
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
    Int formId = who.GetFormID()
    String payload
    If AwwwActorIdentity.IsDynamic(formId)
        payload = AwwwActorIdentity.TouchPacket(who, name, seconds, strArg)
        If payload == ""
            Return
        EndIf
    Else
        payload = BuildPayload(formId, seconds, name, strArg)
    EndIf
    Int result = AIAgentFunctions.logMessage(payload, "awww_scene")
    Debug.Trace("[AwwwCHIMBridge] accepted log=" + result)
EndEvent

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

String Function BuildPayload(Int formId, Int seconds, String name, String raw)
    Return "{\"v\":1,\"formid\":" + formId + ",\"seconds\":" + seconds + ",\"name\":\"" + name + "\",\"raw\":\"" + raw + "\"}"
EndFunction
