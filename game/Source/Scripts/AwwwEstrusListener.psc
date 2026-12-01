ScriptName AwwwEstrusListener Extends ReferenceAlias

GlobalVariable sendEnabled
Bool dependenciesReady
Actor targetActor
Int targetThread = -1
Bool pendingScene
String encounter
String targetName
String expectedPrefix
String latestScene
Int highestCount = -1
Bool escapeObserved
Float recoverAfter
Int loadNonce
Int encounterNumber
Int eventSequence

Event OnInit()
    InitializeAndReset()
EndEvent

Event OnPlayerLoadGame()
    InitializeAndReset()
EndEvent

Function InitializeAndReset()
    ClearEncounter()
    loadNonce = Utility.RandomInt(1, 2147483647)
    encounterNumber = 0
    sendEnabled = Game.GetFormFromFile(0x00000801, "AwwwCHIMBridge.esp") as GlobalVariable
    dependenciesReady = HasDependencies()

    UnregisterForModEvent("Estrus_Started")
    UnregisterForModEvent("Estrus_Ended")
    UnregisterForModEvent("ostim_thread_scenechanged")
    UnregisterForModEvent("ostim_orgasm")
    UnregisterForModEvent("ostim_actor_orgasm")
    UnregisterForModEvent("ostim_thread_end")
    If dependenciesReady
        RegisterForModEvent("Estrus_Started", "OnEstrusStarted")
        RegisterForModEvent("Estrus_Ended", "OnEstrusEnded")
        RegisterForModEvent("ostim_thread_scenechanged", "OnThreadSceneChanged")
        RegisterForModEvent("ostim_actor_orgasm", "OnOrgasm")
        RegisterForModEvent("ostim_thread_end", "OnThreadEnded")
    EndIf
EndFunction

Bool Function HasDependencies()
    If !Game.IsPluginInstalled("AIAgent.esp") || !Game.IsPluginInstalled("EstrusOStim.esp") || !Game.IsPluginInstalled("OStim.esp")
        Return False
    EndIf
    Return SKSE.GetPluginVersion("OStim") >= 0x07030053
EndFunction

Bool Function CanSend()
    Return dependenciesReady && sendEnabled != None && sendEnabled.GetValue() == 1.0
EndFunction

Function ClearEncounter()
    If recoverAfter > 0.0
        UnregisterForUpdate()
    EndIf
    recoverAfter = 0.0
    escapeObserved = False
    targetActor = None
    targetThread = -1
    pendingScene = False
    encounter = ""
    targetName = ""
    expectedPrefix = ""
    latestScene = ""
    highestCount = -1
    eventSequence = 0
EndFunction

Event OnEstrusStarted(Form akTarget, Int aiType, Int aiSetNum)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    Actor who = akTarget as Actor
    If who == None || who == Game.GetPlayer()
        Return
    EndIf
    If targetActor != None
        If OwnsThread()
            Return
        EndIf
        ClearEncounter()
    EndIf

    String name = who.GetDisplayName()
    If !SafeWireString(name, 80)
        Return
    EndIf
    targetActor = who
    targetName = name
    encounterNumber += 1
    encounter = loadNonce + "-" + encounterNumber
    String setName = ExpectedSet(aiType, aiSetNum)
    If setName == ""
        ClearEncounter()
        Return
    EndIf
    expectedPrefix = "estrus_" + setName + "_"
    TryBind()
    If targetThread < 0
        ClearEncounter()
        Return
    EndIf
    Emit("start", ",\"set\":\"" + setName + "\"")
    If !pendingScene
        SampleThread()
    EndIf
EndEvent

Event OnEstrusEnded(Form akTarget, Bool abEscaped)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If targetActor == None || akTarget != targetActor
        Return
    EndIf
    ; This event can arrive before OStim stops, and carries no thread instance.
    If OwnsThread()
        If abEscaped
            escapeObserved = True
        EndIf
        SampleThread()
    EndIf
    If recoverAfter == 0.0
        recoverAfter = Utility.GetCurrentRealTime() + 3.0
        RegisterForSingleUpdate(3.0)
    EndIf
EndEvent

Event OnUpdate()
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If recoverAfter == 0.0
        Return
    EndIf
    Float remaining = recoverAfter - Utility.GetCurrentRealTime()
    If remaining > 0.0
        RegisterForSingleUpdate(remaining)
        Return
    EndIf
    recoverAfter = 0.0
    If !OwnsThread()
        ClearEncounter()
    EndIf
EndEvent

Event OnThreadEnded(String eventName, String data, Float threadId, Form sender)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If targetActor == None || targetThread < 0 || threadId != targetThread as Float
        Return
    EndIf
    String[] tags = OJSON.GetMetadata(data)
    Actor[] roster = OJSON.GetActors(data)
    If tags == None || tags.Find(EncounterTag()) < 0 || roster == None || roster.Find(targetActor) < 0
        Return
    EndIf
    String scene = OJSON.GetScene(data)
    Bool verifiedScene = expectedPrefix != "" && MatchesSet(scene) && SafeWireString(scene, 48)
    If verifiedScene
        RecordScene(scene)
    EndIf
    CloseVerifiedEncounter()
EndEvent

Function CloseVerifiedEncounter()
    String facts = ObservedFacts()
    If escapeObserved
        facts += ",\"escape_started\":true"
    EndIf
    String payload = BuildPacket("end", facts)
    ClearEncounter()
    SendPacket(payload)
EndFunction

Event OnThreadSceneChanged(String eventName, String sceneId, Float threadId, Form sender)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If targetThread >= 0 && threadId == targetThread as Float
        SampleThread()
    EndIf
EndEvent

Event OnOrgasm(String eventName, String sceneId, Float threadId, Form sender)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If targetThread >= 0 && threadId == targetThread as Float && sender == targetActor
        SampleThread()
    EndIf
EndEvent

Function TryBind()
    Int id = OActor.GetThreadID(targetActor)
    If id < 0 || !OThread.HasMetadata(id, "estrus") || !IncludesActor(id, targetActor)
        Return
    EndIf
    String scene = OThread.GetScene(id)
    If scene != "" && !MatchesSet(scene)
        Return
    EndIf
    OThread.AddMetadata(id, EncounterTag())
    targetThread = id
    pendingScene = scene == ""
EndFunction

Bool Function IncludesActor(Int id, Actor who)
    Actor[] roster = OThread.GetActors(id)
    If roster == None
        Return False
    EndIf
    Return roster.Find(who) >= 0
EndFunction

String Function EncounterTag()
    Return "awww_estrus_" + encounter
EndFunction

Bool Function OwnsThread()
    Return targetActor != None && targetThread >= 0 && OActor.GetThreadID(targetActor) == targetThread && \
        OThread.HasMetadata(targetThread, "estrus") && IncludesActor(targetThread, targetActor) && \
        OThread.HasMetadata(targetThread, EncounterTag())
EndFunction

Bool Function MatchesSet(String scene)
    ; Papyrus compares strings case-insensitively. The server canonicalizes the ID before classifying it.
    Int prefixLength = StringUtil.GetLength(expectedPrefix)
    Return StringUtil.GetLength(scene) > prefixLength && StringUtil.Substring(scene, 0, prefixLength) == expectedPrefix
EndFunction

Function SampleThread()
    If expectedPrefix == ""
        Return
    EndIf
    If !OwnsThread()
        Return
    EndIf
    String scene = OThread.GetScene(targetThread)
    If scene == ""
        Return
    EndIf
    If !MatchesSet(scene) || !SafeWireString(scene, 48)
        expectedPrefix = ""
        Return
    EndIf
    Int count = OActor.GetTimesClimaxed(targetActor)
    If !OwnsThread()
        Return
    EndIf
    If OThread.GetScene(targetThread) != scene
        Return
    EndIf
    pendingScene = False
    If scene == latestScene && count <= highestCount
        Return
    EndIf
    RecordScene(scene)
    If count > highestCount
        highestCount = count
    EndIf
    Emit("sample", ObservedFacts())
EndFunction

Function RecordScene(String scene)
    latestScene = scene
    String stage = StringUtil.Substring(scene, StringUtil.GetLength(expectedPrefix))
    If stage == "e1" || stage == "e11" || stage == "e4" || stage == "e41" || stage == "e6" || stage == "e61" || stage == "e8" || stage == "e81"
        escapeObserved = True
    EndIf
EndFunction

String Function ObservedFacts()
    String facts = ""
    If latestScene != ""
        facts += ",\"scene\":\"" + latestScene + "\""
    EndIf
    If highestCount >= 0
        facts += ",\"count\":" + highestCount
    EndIf
    Return facts
EndFunction

String Function ExpectedSet(Int sceneType, Int setNumber)
    If sceneType == 1 && (setNumber == 1 || setNumber == 2)
        Return "tentacle0" + setNumber
    ElseIf sceneType == 3 && (setNumber == 1 || setNumber == 2)
        Return "machine0" + setNumber
    ElseIf sceneType == 2 && (setNumber == 1 || setNumber == 2 || (setNumber >= 7 && setNumber <= 9))
        Return "etc0" + setNumber
    EndIf
    Return ""
EndFunction

Bool Function SafeWireString(String value, Int limit)
    Int size = StringUtil.GetLength(value)
    If size < 1 || size > limit
        Return False
    EndIf
    Int index = 0
    While index < size
        Int code = StringUtil.AsOrd(StringUtil.GetNthChar(value, index))
        If (code >= 0 && code <= 31) || code == 127 || code == 34 || code == 92 || code == 124
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Function Emit(String kind, String facts)
    If !CanSend() || targetActor == None
        Return
    EndIf
    SendPacket(BuildPacket(kind, facts))
EndFunction

String Function BuildPacket(String kind, String facts)
    eventSequence += 1
    Return "{\"v\":1,\"kind\":\"" + kind + "\",\"encounter_id\":\"" + encounter + \
        "\",\"seq\":" + eventSequence + ",\"formid\":" + targetActor.GetFormID() + \
        ",\"name\":\"" + targetName + "\"" + facts + "}"
EndFunction

Function SendPacket(String payload)
    If CanSend()
        AIAgentFunctions.logMessage(payload, "ext_passive_awww_estrus")
    EndIf
EndFunction
