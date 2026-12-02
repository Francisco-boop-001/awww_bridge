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
    If IsDynamicRef(who.GetFormID())
        If AIAgentFunctions.getAgentByName(name) != who || !WriteActorMark(who)
            ClearEncounter()
            Return
        EndIf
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

Bool Function IsDynamicRef(Int formId) Global
    Return formId >= -16777216 && formId < 0
EndFunction

Bool Function WriteActorMark(Actor who)
    ; Each rank is a base-128 digit. The last rank commits both numbers.
    Faction lastRank = Game.GetFormFromFile(0x0000080B, "AwwwCHIMBridge.esp") as Faction
    If lastRank == None || loadNonce < 1 || encounterNumber < 1
        Return False
    EndIf
    who.RemoveFromFaction(lastRank)
    If who.IsInFaction(lastRank)
        Return False
    EndIf
    Return WriteMarkerNumber(who, 0x00000802, loadNonce) && WriteMarkerNumber(who, 0x00000807, encounterNumber) && ReadActorMark(who) == encounter
EndFunction

Bool Function WriteMarkerNumber(Actor who, Int firstForm, Int value) Global
    Int index = 0
    While index < 5
        Faction digit = Game.GetFormFromFile(firstForm + index, "AwwwCHIMBridge.esp") as Faction
        If digit == None
            Return False
        EndIf
        If !who.IsInFaction(digit)
            who.AddToFaction(digit)
        EndIf
        who.SetFactionRank(digit, value % 128)
        value /= 128
        index += 1
    EndWhile
    Return True
EndFunction

Int Function ReadMarkerNumber(Actor who, Int firstForm) Global
    Int index = 4
    Int value = 0
    While index >= 0
        Faction digit = Game.GetFormFromFile(firstForm + index, "AwwwCHIMBridge.esp") as Faction
        If digit == None
            Return 0
        EndIf
        Int rank = who.GetFactionRank(digit)
        If rank < 0 || rank > 127 || (index == 4 && rank > 7)
            Return 0
        EndIf
        value = value * 128 + rank
        index -= 1
    EndWhile
    Return value
EndFunction

String Function ReadActorMark(Actor who)
    Int nonce = ReadMarkerNumber(who, 0x00000802)
    Int counter = ReadMarkerNumber(who, 0x00000807)
    If nonce < 1 || nonce != loadNonce || counter < 1
        Return ""
    EndIf
    Return nonce + "-" + counter
EndFunction

Bool Function SafeWireString(String value, Int limit) Global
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
    Int formId = targetActor.GetFormID()
    Int version = 1
    If IsDynamicRef(formId)
        If ReadActorMark(targetActor) != encounter
            Return ""
        EndIf
        version = 2
    EndIf
    eventSequence += 1
    Return "{\"v\":" + version + ",\"kind\":\"" + kind + "\",\"encounter_id\":\"" + encounter + \
        "\",\"seq\":" + eventSequence + ",\"formid\":" + formId + \
        ",\"name\":\"" + targetName + "\"" + facts + "}"
EndFunction

Function SendPacket(String payload)
    If CanSend() && payload != ""
        SendPassive(payload)
    EndIf
EndFunction

Function SendPassive(String payload) Global
    AIAgentFunctions.logMessage(payload, "ext_passive_awww_estrus")
EndFunction

Function DispatchExternalCommand(String npcName, String fullCommand, String challenge) Global
    If fullCommand != "ExtCmdAwwwEstrusListener_Proof" || StringUtil.GetLength(challenge) != 32 || !SafeWireString(npcName, 80)
        Return
    EndIf
    Quest bridge = Game.GetFormFromFile(0x00000800, "AwwwCHIMBridge.esp") as Quest
    If bridge == None
        Return
    EndIf
    AwwwEstrusListener listener = bridge.GetAlias(0) as AwwwEstrusListener
    If listener == None || !listener.CanSend()
        Return
    EndIf
    Int index = 0
    While index < 32
        If StringUtil.Find("0123456789abcdef", StringUtil.GetNthChar(challenge, index)) < 0
            Return
        EndIf
        index += 1
    EndWhile

    Actor responder = AIAgentFunctions.getAgentByName(npcName)
    If responder == None || responder.GetDisplayName() != npcName
        Return
    EndIf
    Int formId = responder.GetFormID()
    If !IsDynamicRef(formId)
        Return
    EndIf
    String mark = listener.ReadActorMark(responder)
    If mark == ""
        Return
    EndIf
    SendPassive("{\"v\":2,\"kind\":\"proof\",\"challenge\":\"" + challenge + "\",\"encounter_id\":\"" + mark + \
        "\",\"formid\":" + formId + ",\"name\":\"" + responder.GetDisplayName() + "\"}")
EndFunction
