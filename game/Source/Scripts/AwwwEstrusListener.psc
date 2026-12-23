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
Float positiveAt = -10.0
Bool escapeObserved
Float recoverAfter
Float reactionDue
Float phaseBegan
Int reactionCheckSeq
String reactionPhase
Int loadNonce
Int encounterNumber
Int eventSequence
Bool startSubmitted
String closingEncounter
Bool sendingClose
Actor queuedActor
Int queuedType
Int queuedSet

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

Function ClearEncounter(Bool keepQueued = False)
    If !keepQueued
        queuedActor = None
    EndIf
    If recoverAfter > 0.0 || reactionDue > 0.0
        UnregisterForUpdate()
    EndIf
    recoverAfter = 0.0
    reactionDue = 0.0
    reactionPhase = ""
    phaseBegan = 0.0
    reactionCheckSeq = 0
    escapeObserved = False
    targetActor = None
    targetThread = -1
    pendingScene = False
    encounter = ""
    targetName = ""
    expectedPrefix = ""
    latestScene = ""
    highestCount = -1
    positiveAt = -10.0
    eventSequence = 0
    startSubmitted = False
    closingEncounter = ""
    sendingClose = False
EndFunction

Event OnEstrusStarted(Form akTarget, Int aiType, Int aiSetNum)
    StartEncounter(akTarget as Actor, aiType, aiSetNum)
EndEvent

Function StartEncounter(Actor who, Int aiType, Int aiSetNum)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If who == None || who == Game.GetPlayer()
        Return
    EndIf
    Bool owns = targetActor != None && OwnsThread()
    If closingEncounter != ""
        ; Hand off the confirmed terminal before binding the next OStim thread.
        queuedType = aiType
        queuedSet = aiSetNum
        queuedActor = who
        Return
    EndIf
    If owns
        Return
    EndIf
    If targetActor != None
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
    String starting = encounter
    String setName = ExpectedSet(aiType, aiSetNum)
    If setName == ""
        ClearEncounter()
        Return
    EndIf
    expectedPrefix = "estrus_" + setName + "_"
    TryBind(who, starting)
    If encounter != starting
        Return
    EndIf
    If targetThread < 0
        ClearEncounter()
        Return
    EndIf
    ; A placed actor can outlive CHIM's cached load-order index.
    Bool marked = AIAgentFunctions.getAgentByName(name) == who && WriteActorMark(who, starting)
    If IsDynamicRef(who.GetFormID()) && !marked
        If encounter == starting
            ClearEncounter(True)
            StartQueuedEncounter()
        EndIf
        Return
    EndIf
    String payload = BuildPacket(starting, "start", ",\"set\":\"" + setName + "\"")
    If encounter != starting
        Return
    EndIf
    If payload == ""
        ClearEncounter(True)
        StartQueuedEncounter()
        Return
    EndIf
    SendPacket(payload)
    If encounter == starting
        startSubmitted = True
        If closingEncounter == starting
            SubmitClose(starting)
        ElseIf !pendingScene
            SampleThread()
        EndIf
    EndIf
EndFunction

Function StartQueuedEncounter()
    Actor who = queuedActor
    Int sceneType = queuedType
    Int setNumber = queuedSet
    queuedActor = None
    If who != None
        StartEncounter(who, sceneType, setNumber)
    EndIf
EndFunction

Event OnEstrusEnded(Form akTarget, Bool abEscaped)
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    If targetActor == None || akTarget != targetActor
        Return
    EndIf
    ; This event can arrive before OStim stops, and carries no thread instance.
    String ending = encounter
    If OwnsThread() && encounter == ending
        If abEscaped
            escapeObserved = True
        EndIf
        SampleThread()
    EndIf
    If encounter == ending && recoverAfter == 0.0
        reactionDue = 0.0
        recoverAfter = Utility.GetCurrentRealTime() + 3.0
        RegisterForSingleUpdate(3.0)
    EndIf
EndEvent

Event OnUpdate()
    If !CanSend()
        ClearEncounter()
        Return
    EndIf
    String recovering = encounter
    Float recovery = recoverAfter
    If closingEncounter != ""
        Return
    EndIf
    If recovery == 0.0
        OfferReaction(recovering)
        Return
    EndIf
    Float remaining = recovery - Utility.GetCurrentRealTime()
    If encounter != recovering || recoverAfter != recovery || closingEncounter != ""
        Return
    EndIf
    If remaining > 0.0
        RegisterForSingleUpdate(remaining)
        Return
    EndIf
    Bool stillOwnsThread = OwnsThread()
    If encounter != recovering || recoverAfter != recovery || closingEncounter != ""
        Return
    EndIf
    recoverAfter = 0.0
    If !stillOwnsThread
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
    String closing = encounter
    String tag = EncounterTag()
    Actor who = targetActor
    String[] tags = OJSON.GetMetadata(data)
    Actor[] roster = OJSON.GetActors(data)
    If tags == None || tags.Find(tag) < 0 || roster == None || roster.Find(who) < 0
        Return
    EndIf
    String scene = OJSON.GetScene(data)
    Bool verifiedScene = expectedPrefix != "" && MatchesSet(scene) && SafeWireString(scene, 48)
    If encounter != closing || closingEncounter != ""
        Return
    EndIf
    If verifiedScene
        RecordScene(scene)
    EndIf
    CloseVerifiedEncounter(closing)
EndEvent

Function CloseVerifiedEncounter(String closing)
    If encounter != closing || closingEncounter != ""
        Return
    EndIf
    closingEncounter = closing
    If startSubmitted
        SubmitClose(closing)
    EndIf
EndFunction

Function SubmitClose(String closing)
    If encounter != closing || closingEncounter != closing || sendingClose
        Return
    EndIf
    sendingClose = True
    Emit(closing, "end", latestScene, highestCount)
    If encounter == closing
        ClearEncounter(True)
        StartQueuedEncounter()
    EndIf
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
        ; The count cancels stale words on the server. Keep the next quiet-gap check.
        SampleThread()
    EndIf
EndEvent

Function TryBind(Actor who, String starting)
    Int id = OActor.GetThreadID(who)
    If id < 0 || !OThread.HasMetadata(id, "estrus") || !IncludesActor(id, who)
        Return
    EndIf
    String scene = OThread.GetScene(id)
    If encounter != starting || (scene != "" && !MatchesSet(scene))
        Return
    EndIf
    OThread.AddMetadata(id, "awww_estrus_" + starting)
    If encounter == starting
        targetThread = id
        pendingScene = scene == ""
    EndIf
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
    If expectedPrefix == "" || !startSubmitted || closingEncounter != ""
        Return
    EndIf
    String sampling = encounter
    Actor who = targetActor
    Int thread = targetThread
    If !OwnsThread() || encounter != sampling
        Return
    EndIf
    String scene = OThread.GetScene(thread)
    If scene == "" || encounter != sampling
        Return
    EndIf
    If !MatchesSet(scene) || !SafeWireString(scene, 48)
        If encounter == sampling
            expectedPrefix = ""
        EndIf
        Return
    EndIf
    Int count = OActor.GetTimesClimaxed(who)
    If !OwnsThread() || encounter != sampling
        Return
    EndIf
    If OThread.GetScene(thread) != scene || encounter != sampling || closingEncounter != ""
        Return
    EndIf
    pendingScene = False
    If scene == latestScene && count <= highestCount
        Return
    EndIf
    RecordScene(scene)
    Bool newCry = count > 0 && count > highestCount
    If newCry
        positiveAt = Utility.GetCurrentRealTime()
    EndIf
    If count > highestCount
        highestCount = count
    EndIf
    Emit(sampling, "sample", scene, highestCount, newCry)
    If encounter == sampling && scene == latestScene && count == highestCount && closingEncounter == "" && recoverAfter == 0.0
        ScheduleReaction(scene)
    EndIf
EndFunction

; ShARMAT can close both native callbacks. Offer exactly the observed count
; on a separate non-interrupting stream. The passive sample remains authoritative.
Function OfferCry(Actor who, String name, String expected, Int sequence, Int count, String scene)
    String msg = "awww_suggestion@" + expected + "@" + who.GetFormID() + "@" + sequence + "@" + count + "@" + scene + "@cry@" + name
    ; A just-completed encounter can still have a verified cry in flight.
    If CanSend() && AIAgentFunctions.getAgentByName(name) == who && ReadActorMark(who) == expected
        AIAgentFunctions.requestMessageForEligibleActor(msg, "ext_passive_awww_estrus", name)
    EndIf
EndFunction

Function ScheduleReaction(String scene)
    String phase = StringUtil.Substring(scene, StringUtil.GetLength(expectedPrefix))
    ; S41 through S46 are poses of S4. E4 and E41 are separate escape steps.
    If StringUtil.GetNthChar(phase, 0) == "s"
        phase = StringUtil.Substring(phase, 0, 2)
    EndIf
    If phase == reactionPhase
        Return
    EndIf
    reactionPhase = phase
    phaseBegan = Utility.GetCurrentRealTime()
    reactionCheckSeq = 0
    reactionDue = 0.0
    If phase == "s8"
        Return
    EndIf
    ; The short sets enter their final sequence at S6. Start with a hold
    ; check there, not a spoken interruption at the transition itself.
    Bool longSet = expectedPrefix == "estrus_tentacle01_" || expectedPrefix == "estrus_tentacle02_" || \
        expectedPrefix == "estrus_machine01_" || expectedPrefix == "estrus_etc02_"
    Float delay = 1.0
    If phase == "s6" && !longSet
        delay = 30.0
    EndIf
    reactionDue = phaseBegan + delay
    RegisterForSingleUpdate(delay)
EndFunction

Function OfferReaction(String expected)
    Float due = reactionDue
    If due <= 0.0 || expected == "" || expected != encounter || recoverAfter != 0.0
        Return
    EndIf
    Float remaining = due - Utility.GetCurrentRealTime()
    If reactionDue != due || encounter != expected || closingEncounter != "" || recoverAfter != 0.0
        Return
    EndIf
    If remaining > 0.0
        RegisterForSingleUpdate(remaining)
        Return
    EndIf
    Actor who = targetActor
    String name = targetName
    String scene = latestScene
    Int sequence = eventSequence
    Int count = highestCount
    String phase = reactionPhase
    Float age = Utility.GetCurrentRealTime() - phaseBegan
    If expected != encounter || reactionDue != due || closingEncounter != "" || recoverAfter != 0.0
        Return
    EndIf
    reactionDue = 0.0
    String mode = "entry"
    Bool sustained = phase == "s4" || phase == "s6"
    Float delay = 0.0
    If age >= 30.0 && sustained
        mode = "hold"
        delay = 10.0
    Else
        If age >= 5.0
            mode = "retry"
        EndIf
        If age < 13.0
            delay = 7.0
        ElseIf sustained
            delay = 30.0 - age
        EndIf
    EndIf
    ; Arm the next eligibility check before any busy or changed-actor exit.
    ; Only the server can authorize speech or roll a new opportunity.
    If delay > 0.0
        reactionDue = phaseBegan + age + delay
        RegisterForSingleUpdate(delay)
    EndIf
    If !OwnsThread() || expected != encounter || sequence != eventSequence || count < 0 || \
        OThread.GetScene(targetThread) != scene || OActor.GetTimesClimaxed(who) != count
        Return
    EndIf
    ; During a static pose, renew the existing observed sample and give
    ; passive intake a head start. A later check will use its new sequence.
    If mode == "hold" && sequence == reactionCheckSeq
        If expected == encounter && sequence == eventSequence && closingEncounter == ""
            Emit(expected, "sample", scene, count)
        EndIf
        Return
    EndIf
    reactionCheckSeq = sequence
    If !who.Is3DLoaded() || who.IsDead() || who.IsInDialogueWithPlayer() || AIAgentFunctions.isActorTalking(name) != 0
        Return
    EndIf
    ; CHIM 3.5.1 treats "suggestion" streams as non-interrupting. Older
    ; Awww! servers discard this non-JSON message on the passive route.
    String msg = "awww_suggestion@" + expected + "@" + who.GetFormID() + "@" + sequence + "@" + count + "@" + scene + "@" + mode + "@" + name
    If CanSend() && AIAgentFunctions.getAgentByName(name) == who && ReadActorMark(who) == expected && \
        OwnsThread() && OActor.GetTimesClimaxed(who) == count && encounter == expected && eventSequence == sequence && \
        latestScene == scene && closingEncounter == "" && recoverAfter == 0.0
        AIAgentFunctions.requestMessageForEligibleActor(msg, "ext_passive_awww_estrus", name)
    EndIf
EndFunction

Function RecordScene(String scene)
    latestScene = scene
    String stage = StringUtil.Substring(scene, StringUtil.GetLength(expectedPrefix))
    If stage == "e1" || stage == "e11" || stage == "e4" || stage == "e41" || stage == "e6" || stage == "e61" || stage == "e8" || stage == "e81"
        escapeObserved = True
    EndIf
EndFunction

String Function SampleFacts(String scene, Int count)
    String facts = ""
    If scene != ""
        facts += ",\"scene\":\"" + scene + "\""
    EndIf
    If count >= 0
        facts += ",\"count\":" + count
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

Bool Function WriteActorMark(Actor who, String starting)
    ; Each rank is a base-128 digit. The last rank commits both numbers.
    Int nonce = loadNonce
    Int count = encounterNumber
    Faction lastRank = Game.GetFormFromFile(0x0000080B, "AwwwCHIMBridge.esp") as Faction
    If lastRank == None || encounter != starting || nonce < 1 || count < 1
        Return False
    EndIf
    who.RemoveFromFaction(lastRank)
    If who.IsInFaction(lastRank)
        Return False
    EndIf
    Return WriteMarkerNumber(who, 0x00000802, nonce) && encounter == starting && \
        WriteMarkerNumber(who, 0x00000807, count) && ReadActorMark(who) == starting && encounter == starting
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

Function Emit(String expectedEncounter, String kind, String scene, Int count, Bool newCry = False)
    If !CanSend() || encounter != expectedEncounter
        Return
    EndIf
    Actor who = targetActor
    String speaker = targetName
    ; A newer pose or End may reach CHIM first. During the same short window,
    ; offer each competing packet. Only the first stored count tuple can speak.
    Float age = Utility.GetCurrentRealTime() - positiveAt
    Bool offer = count > 0 && (newCry || (age >= 0.0 && age <= 3.0))
    String facts = SampleFacts(scene, count)
    If kind == "end" && escapeObserved
        facts += ",\"escape_started\":true"
    EndIf
    Int[] receipt = new Int[1]
    String payload = BuildPacket(expectedEncounter, kind, facts, receipt)
    If payload == "" || encounter != expectedEncounter
        Return
    EndIf
    SendPacket(payload)
    If offer && receipt[0] > 0
        OfferCry(who, speaker, expectedEncounter, receipt[0], count, scene)
    EndIf
EndFunction

String Function BuildPacket(String expectedEncounter, String kind, String facts, Int[] receipt = None)
    Actor who = targetActor
    String name = targetName
    If who == None || encounter != expectedEncounter || (closingEncounter != "" && kind == "sample")
        Return ""
    EndIf
    eventSequence += 1
    Int sequence = eventSequence
    If receipt != None
        receipt[0] = sequence
    EndIf
    Int formId = who.GetFormID()
    Int version = 1
    String identity = ""
    If IsDynamicRef(formId)
        String actorId = AwwwActorIdentity.ReadId(who)
        If ReadActorMark(who) != expectedEncounter
            Return ""
        EndIf
        version = 2
        If actorId != ""
            identity = ",\"actor_id\":\"" + actorId + "\""
        EndIf
    ElseIf ReadActorMark(who) == expectedEncounter
        version = 3
    EndIf
    If encounter != expectedEncounter || targetActor != who || targetName != name || (closingEncounter != "" && kind == "sample")
        Return ""
    EndIf
    Return "{\"v\":" + version + ",\"kind\":\"" + kind + "\",\"encounter_id\":\"" + expectedEncounter + \
        "\",\"seq\":" + sequence + ",\"formid\":" + formId + \
        ",\"name\":\"" + name + "\"" + identity + facts + "}"
EndFunction

Function SendPacket(String payload)
    If CanSend() && payload != ""
        SendPassive(payload)
    EndIf
EndFunction

Function SendPassive(String payload) Global
    AIAgentFunctions.logMessage(payload, "ext_passive_awww_estrus")
EndFunction

Bool Function IsActiveForPairing(Actor who) Global
    Quest bridge = Game.GetFormFromFile(0x00000800, "AwwwCHIMBridge.esp") as Quest
    If bridge == None
        Return False
    EndIf
    AwwwEstrusListener listener = bridge.GetAlias(0) as AwwwEstrusListener
    Return listener != None && listener.OwnsActorEncounter(who)
EndFunction

Bool Function OwnsActorEncounter(Actor who)
    Return targetActor == who && OwnsThread() && targetActor == who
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
    String mark = listener.ReadActorMark(responder)
    Int version = 3
    String actorId = ""
    If IsDynamicRef(formId)
        version = 2
        actorId = AwwwActorIdentity.ReadId(responder)
    EndIf
    If mark == "" || !responder.Is3DLoaded() || responder.IsDead() || AIAgentFunctions.getAgentByName(npcName) != responder || \
        listener.ReadActorMark(responder) != mark
        Return
    EndIf
    String identity = ""
    If actorId != ""
        identity = ",\"actor_id\":\"" + actorId + "\""
    EndIf
    SendPassive("{\"v\":" + version + ",\"kind\":\"proof\",\"challenge\":\"" + challenge + "\",\"encounter_id\":\"" + mark + \
        "\",\"formid\":" + formId + ",\"name\":\"" + npcName + "\"" + identity + "}")
EndFunction
