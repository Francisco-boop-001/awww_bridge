ScriptName AwwwChim4Bridge Extends Quest

Bool markerWriteInProgress
Int loadGeneration
; Skyrim saves the last 112 scene keys on this quest, independently of CHIM's game clock.
String savedSceneKeys = ""
String timelineToken = ""
Bool timelineReady
Int timelineAttempts

; CHIM calls this global load hook once after this plugin is enabled for a load.
Function OnChimGameLoaded() Global
    AwwwChim4Bridge bridge = Game.GetFormFromFile(0x00000800, "AwwwChim4Bridge.esp") as AwwwChim4Bridge
    If bridge == None
        Return
    EndIf
    bridge.ResetForLoad()
    If SKSE.GetPluginVersion("CHIM") <= 0 || CHIM_API.GetApiVersion() < 1 || !Game.IsPluginInstalled("Awww.esp")
        Return
    EndIf
    bridge.UnregisterForModEvent("Awww_SceneEnded")
    bridge.UnregisterForModEvent("CHIM_Plugin_awww_bridge_prove_actor")
    bridge.UnregisterForModEvent("CHIM_RouteAnswered")
    bridge.RegisterForModEvent("Awww_SceneEnded", "OnAwwwSceneEnded")
    bridge.RegisterForModEvent("CHIM_Plugin_awww_bridge_prove_actor", "OnProveActor")
    bridge.RegisterForModEvent("CHIM_RouteAnswered", "OnRouteAnswered")
    bridge.TryStartupWitness()
EndFunction

Function ResetForLoad()
    If loadGeneration >= 2147483647
        loadGeneration = 1
    Else
        loadGeneration += 1
    EndIf
    markerWriteInProgress = False
    UnregisterForUpdate()
    timelineToken = ""
    timelineReady = False
    timelineAttempts = 0
EndFunction

Function TryStartupWitness()
    If timelineReady || timelineAttempts >= 5
        Return
    EndIf
    timelineAttempts += 1
    Int generation = loadGeneration
    QueueSaveWitness(generation)
    If generation == loadGeneration && !timelineReady
        RegisterForSingleUpdate(0.6)
    EndIf
EndFunction

Event OnUpdate()
    TryStartupWitness()
EndEvent

Bool Function QueueSaveWitness(Int originGeneration)
    If originGeneration < 1 || originGeneration != loadGeneration
        Return False
    EndIf
    If timelineReady
        Return True
    EndIf
    If !CHIM_API.IsPluginEnabled("awww-bridge", "")
        Return False
    EndIf
    String token = "timeline-" + NewEventKey()
    ; An update can resume before CHIM's load hook. Read the quest string restored by Skyrim.
    String body = "{\"keys\":\"" + savedSceneKeys + "\"}"
    If originGeneration != loadGeneration
        Return False
    EndIf
    String previousToken = timelineToken
    timelineToken = token
    If CHIM_API.CallRoute("awww-bridge", "POST", "timeline", "", body, token)
        Return originGeneration == loadGeneration
    EndIf
    If originGeneration == loadGeneration && timelineToken == token
        timelineToken = previousToken
    EndIf
    Return False
EndFunction

Bool Function RememberSceneKey(String eventKey, Int originGeneration)
    Int attempts = 0
    While attempts < 3 && originGeneration == loadGeneration
        String previous = savedSceneKeys
        String packed = previous + eventKey
        Int byteCount = StringUtil.GetLength(packed)
        If byteCount > 3584
            packed = StringUtil.Substring(packed, byteCount - 3584, 3584)
        EndIf
        If originGeneration != loadGeneration
            Return False
        EndIf
        If savedSceneKeys == previous
            savedSceneKeys = packed
            Return True
        EndIf
        attempts += 1
    EndWhile
    Return False
EndFunction

Bool Function CanRecordScenes() Global
    If !CHIM_API.IsPluginEnabled("awww-bridge", "")
        Return False
    EndIf
    Return CHIM_API.GetPluginSettingBool("awww-bridge", "record_scenes", True)
EndFunction

Bool Function CanRecallPrompts() Global
    If !CHIM_API.IsPluginEnabled("awww-bridge", "")
        Return False
    EndIf
    Return CHIM_API.GetPluginSettingBool("awww-bridge", "recall_in_prompts", True)
EndFunction

Event OnAwwwSceneEnded(String eventName, String strArg, Float numArg, Form sender)
    Int originGeneration = loadGeneration
    If originGeneration < 1 || eventName != "Awww_SceneEnded" || !Game.IsPluginInstalled("Awww.esp") || !CanRecordScenes()
        Return
    EndIf

    Actor who = sender as Actor
    If !IsEligibleNpc(who)
        Return
    EndIf
    If StringUtil.Find(strArg, "v=1;") != 0 || !CleanBytes(strArg, 400)
        Return
    EndIf
    If !(numArg >= 0.0 && numArg <= 3600.0)
        Return
    EndIf

    Int formId = who.GetFormID()
    If formId == 0 || !IsEligibleNpc(who) || who.GetFormID() != formId
        Return
    EndIf

    Int seconds = Math.Floor(numArg + 0.5)
    String marker = ""
    If IsDynamicRef(formId)
        marker = EnsureActorMarker(who, formId, originGeneration)
        If marker == "retry"
            Utility.Wait(0.1)
            If originGeneration != loadGeneration || !CanRecordScenes() || !IsEligibleNpc(who) || who.GetFormID() != formId
                Return
            EndIf
            marker = ReadActorMarker(who)
            If marker == ""
                marker = EnsureActorMarker(who, formId, originGeneration)
            EndIf
            If marker == "retry"
                Debug.Trace("[AwwwChim4Bridge] touch refused")
                Return
            EndIf
        EndIf
        If marker == "" || originGeneration != loadGeneration || who.GetFormID() != formId || ReadActorMarker(who) != marker
            Return
        EndIf
    EndIf

    String eventKey = NewEventKey()
    String body = "{\"form_id\":" + formId + ",\"seconds\":" + seconds + ",\"report\":\"" + strArg + "\",\"event_key\":\"" + eventKey + "\",\"marker\":\"" + marker + "\"}"
    If originGeneration != loadGeneration || !CanRecordScenes() || who.GetFormID() != formId
        Return
    EndIf
    SubmitTouch(who, formId, marker, originGeneration, body, eventKey)
EndEvent

Function SubmitTouch(Actor who, Int formId, String marker, Int originGeneration, String body, String eventKey)
    String token = "touch-" + eventKey
    If !CanRetryTouch(who, formId, marker, originGeneration)
        Debug.Trace("[AwwwChim4Bridge] touch refused")
        Return
    EndIf
    ; A failed startup witness can be retried ahead of this receipt on CHIM's ordered queue.
    If !QueueSaveWitness(originGeneration) || !CanRetryTouch(who, formId, marker, originGeneration)
        Debug.Trace("[AwwwChim4Bridge] touch refused")
        Return
    EndIf
    If !RememberSceneKey(eventKey, originGeneration) || originGeneration != loadGeneration
        Debug.Trace("[AwwwChim4Bridge] touch refused")
        Return
    EndIf
    If CHIM_API.CallRoute("awww-bridge", "POST", "touch", "", body, token)
        Return
    EndIf
    If !CanRetryTouch(who, formId, marker, originGeneration)
        Debug.Trace("[AwwwChim4Bridge] touch refused")
        Return
    EndIf
    If !CHIM_API.CallRoute("awww-bridge", "POST", "touch", "", body, token)
        Debug.Trace("[AwwwChim4Bridge] touch refused")
    EndIf
EndFunction

Bool Function CanRetryTouch(Actor who, Int formId, String marker, Int originGeneration)
    If originGeneration < 1 || originGeneration != loadGeneration || !CanRecordScenes() || !Game.IsPluginInstalled("Awww.esp") || !IsEligibleNpc(who) || who.GetFormID() != formId
        Return False
    EndIf
    Actor verified = Game.GetFormEx(formId) as Actor
    If verified != who
        Return False
    EndIf
    If IsDynamicRef(formId)
        If marker == "" || !IsHex32(marker) || ReadActorMarker(who) != marker
            Return False
        EndIf
    ElseIf marker != ""
        Return False
    EndIf
    Return originGeneration == loadGeneration && CanRecordScenes()
EndFunction

Event OnRouteAnswered(String eventName, String strArg, Float numArg, Form sender)
    Int originGeneration = loadGeneration
    If eventName != "CHIM_RouteAnswered" || CHIM_API.GetArgString(strArg, "plugin_id") != "awww-bridge"
        Return
    EndIf
    String token = CHIM_API.GetArgString(strArg, "token")
    If token != "" && token == timelineToken
        If CHIM_API.GetArgInt(strArg, "http_status", -1) == 200 && CHIM_API.GetArgInt(strArg, "route_status", -1) == 200
            String timelineBody = CHIM_API.GetArgString(strArg, "body")
            If CHIM_API.GetArgString(timelineBody, "status") == "witnessed" && originGeneration == loadGeneration && token == timelineToken
                timelineReady = True
                UnregisterForUpdate()
            EndIf
        EndIf
        Return
    EndIf
    If StringUtil.GetLength(token) != 38 || StringUtil.Substring(token, 0, 6) != "touch-" || !IsHex32(StringUtil.Substring(token, 6, 32))
        Return
    EndIf

    Int httpStatus = CHIM_API.GetArgInt(strArg, "http_status", -1)
    Int routeStatus = CHIM_API.GetArgInt(strArg, "route_status", -1)
    If httpStatus == 0
        Debug.Trace("[AwwwChim4Bridge] touch unconfirmed")
        Return
    EndIf
    If httpStatus != 200 || routeStatus != 200
        Debug.Trace("[AwwwChim4Bridge] touch refused")
        Return
    EndIf

    String body = CHIM_API.GetArgString(strArg, "body")
    String result = CHIM_API.GetArgString(body, "status")
    Int eventId = CHIM_API.GetArgInt(body, "event_id", 0)
    If (result == "recorded" || result == "duplicate") && eventId > 0
        Debug.Trace("[AwwwChim4Bridge] touch accepted")
    Else
        Debug.Trace("[AwwwChim4Bridge] touch refused")
    EndIf
EndEvent

Event OnProveActor(String eventName, String strArg, Float numArg, Form sender)
    Int originGeneration = loadGeneration
    If originGeneration < 1 || eventName != "CHIM_Plugin_awww_bridge_prove_actor" || !Game.IsPluginInstalled("Awww.esp") || !CanRecallPrompts()
        Return
    EndIf
    Int formId = CHIM_API.GetArgInt(strArg, "form_id", 0)
    String challenge = CHIM_API.GetArgString(strArg, "challenge")
    If !IsDynamicRef(formId) || !IsHex32(challenge)
        Return
    EndIf

    Actor who = Game.GetFormEx(formId) as Actor
    If !IsEligibleNpc(who) || who.GetFormID() != formId
        Return
    EndIf
    String marker = ReadActorMarker(who)
    If marker == "" || !IsHex32(marker)
        Return
    EndIf
    Actor verified = Game.GetFormEx(formId) as Actor
    If verified != who || who.GetFormID() != formId || !IsEligibleNpc(who) || originGeneration != loadGeneration
        Return
    EndIf

    String body = "{\"form_id\":" + formId + ",\"challenge\":\"" + challenge + "\",\"marker\":\"" + marker + "\"}"
    If originGeneration != loadGeneration || !CanRecallPrompts()
        Return
    EndIf
    If !CHIM_API.CallRoute("awww-bridge", "POST", "proof", "", body, "proof-" + challenge)
        Debug.Trace("[AwwwChim4Bridge] proof refused")
    EndIf
EndEvent

Bool Function IsEligibleNpc(Actor who)
    If who == None || who == Game.GetPlayer() || who.IsDead() || !who.Is3DLoaded()
        Return False
    EndIf
    Keyword actorTypeNpc = Game.GetFormFromFile(0x00013794, "Skyrim.esm") as Keyword
    Return actorTypeNpc != None && who.HasKeyword(actorTypeNpc)
EndFunction

Bool Function CleanBytes(String value, Int maxBytes) Global
    Int byteCount = StringUtil.GetLength(value)
    If byteCount < 1 || byteCount > maxBytes
        Return False
    EndIf
    Int index = 0
    While index < byteCount
        Int code = StringUtil.AsOrd(StringUtil.GetNthChar(value, index))
        If (code >= 1 && code <= 31) || code == 127 || code == 34 || code == 92 || code == 124
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Bool Function IsDynamicRef(Int formId) Global
    Return formId >= -16777216 && formId < 0
EndFunction

Bool Function IsHex32(String value) Global
    If StringUtil.GetLength(value) != 32
        Return False
    EndIf
    Int index = 0
    While index < 32
        If StringUtil.Find("0123456789abcdefABCDEF", StringUtil.GetNthChar(value, index)) < 0
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

String Function NewEventKey()
    String alphabet = "0123456789abcdef"
    String value = ""
    Int index = 0
    While index < 32
        value += StringUtil.GetNthChar(alphabet, Utility.RandomInt(0, 15))
        index += 1
    EndWhile
    Return value
EndFunction

String Function EnsureActorMarker(Actor who, Int expectedFormId, Int originGeneration)
    If who == None || !IsDynamicRef(expectedFormId) || who.GetFormID() != expectedFormId || originGeneration != loadGeneration || !CanRecordScenes()
        Return ""
    EndIf
    String existing = ReadActorMarker(who)
    If existing != ""
        Return existing
    EndIf
    If originGeneration != loadGeneration || !CanRecordScenes()
        Return ""
    EndIf
    If markerWriteInProgress
        Return "retry"
    EndIf

    markerWriteInProgress = True
    existing = ReadActorMarker(who)
    If originGeneration != loadGeneration || !CanRecordScenes() || who.GetFormID() != expectedFormId
        markerWriteInProgress = False
        Return ""
    EndIf
    If existing != ""
        markerWriteInProgress = False
        Return existing
    EndIf
    String created = CreateActorMarker(who, expectedFormId, originGeneration)
    markerWriteInProgress = False
    Return created
EndFunction

String Function CreateActorMarker(Actor who, Int expectedFormId, Int originGeneration)
    Faction commitRank = Game.GetFormFromFile(0x00000820, "AwwwChim4Bridge.esp") as Faction
    If who == None || commitRank == None || !IsDynamicRef(expectedFormId) || who.GetFormID() != expectedFormId || who.IsInFaction(commitRank) || originGeneration != loadGeneration || !CanRecordScenes()
        Return ""
    EndIf

    Faction[] digits = New Faction[32]
    Int index = 0
    While index < 32
        digits[index] = Game.GetFormFromFile(0x00000801 + index, "AwwwChim4Bridge.esp") as Faction
        If digits[index] == None
            Return ""
        EndIf
        index += 1
    EndWhile

    String marker = ""
    index = 0
    While index < 31
        If originGeneration != loadGeneration || !CanRecordScenes() || who.GetFormID() != expectedFormId || who.IsInFaction(commitRank)
            Return ""
        EndIf
        Int rank = Utility.RandomInt(0, 15)
        who.SetFactionRank(digits[index], rank)
        marker += StringUtil.GetNthChar("0123456789abcdef", rank)
        If originGeneration != loadGeneration || who.GetFormID() != expectedFormId || who.IsInFaction(commitRank)
            Return ""
        EndIf
        index += 1
    EndWhile

    If originGeneration != loadGeneration || !CanRecordScenes() || who.GetFormID() != expectedFormId || who.IsInFaction(commitRank)
        Return ""
    EndIf
    Int lastRank = Utility.RandomInt(0, 15)
    who.SetFactionRank(digits[31], lastRank)
    marker += StringUtil.GetNthChar("0123456789abcdef", lastRank)
    If originGeneration != loadGeneration || who.GetFormID() != expectedFormId || ReadActorMarker(who) != marker
        Return ""
    EndIf
    Return marker
EndFunction

String Function ReadActorMarker(Actor who)
    If who == None || !IsDynamicRef(who.GetFormID())
        Return ""
    EndIf
    Faction commitRank = Game.GetFormFromFile(0x00000820, "AwwwChim4Bridge.esp") as Faction
    If commitRank == None || !who.IsInFaction(commitRank)
        Return ""
    EndIf

    String marker = ""
    Int index = 0
    While index < 32
        Faction digit = Game.GetFormFromFile(0x00000801 + index, "AwwwChim4Bridge.esp") as Faction
        If digit == None || !who.IsInFaction(digit)
            Return ""
        EndIf
        Int rank = who.GetFactionRank(digit)
        If rank < 0 || rank > 15
            Return ""
        EndIf
        marker += StringUtil.GetNthChar("0123456789abcdef", rank)
        index += 1
    EndWhile
    Return marker
EndFunction
