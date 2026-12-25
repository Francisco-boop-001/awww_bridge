ScriptName AwwwEstrusChim Extends Quest
{CHIM game half of the Awww! Estrus support. Attached to AwwwBridgeChimQuest next to AwwwBridgeChim. Follows one
Estrus OStim thread per caught NPC, as AwwwEstrusListener.psc does for CHIM (Legacy), and reports it to the
awww-bridge server half with CHIM_API: SendContextEvent for the encounter, RequestTurn for cries and stage reactions.}

String Property PLUGIN_ID = "awww-bridge" AutoReadOnly

Bool dependenciesReady
Actor targetActor
Int targetThread = -1
Bool pendingScene
String encounter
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

; Called by AwwwBridgeChim.OnChimGameLoaded after every game load and new game. Mod event registrations and
; encounters do not survive a load, so every load starts clean with a new encounter nonce.
Function Initialize()
    ClearEncounter()
    loadNonce = Utility.RandomInt(1, 2147483647)
    encounterNumber = 0
    dependenciesReady = HasDependencies()

    UnregisterForModEvent("Estrus_Started")
    UnregisterForModEvent("Estrus_Ended")
    UnregisterForModEvent("ostim_thread_scenechanged")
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
    If !Game.IsPluginInstalled("EstrusOStim.esp") || !Game.IsPluginInstalled("OStim.esp")
        Return False
    EndIf
    Return SKSE.GetPluginVersion("OStim") >= 0x07030053
EndFunction

Bool Function CanSend()
    Return dependenciesReady && SKSE.GetPluginVersion("CHIM") > 0 && CHIM_API.GetApiVersion() >= 1 && \
        CHIM_API.GetPluginSettingBool(PLUGIN_ID, "estrus_enabled", False)
EndFunction

Function ClearEncounter(Bool keepQueued = False)
    If !keepQueued
        queuedActor = None
    EndIf
    If recoverAfter > 0.0 || reactionDue > 0.0
        UnregisterForUpdate()
    EndIf
    If targetActor != None
        ; CHIM sent the NPC no talking gestures or idles while OStim posed it.
        CHIM_API.SetAnimationBusy(targetActor, False)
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

    targetActor = who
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
    CHIM_API.SetAnimationBusy(who, True)
    If !SendUpdate(starting, "start", ",\"set\":\"" + setName + "\"")
        ClearEncounter(True)
        StartQueuedEncounter()
        Return
    EndIf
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
    String sceneId = OJSON.GetScene(data)
    Bool verifiedScene = expectedPrefix != "" && MatchesSet(sceneId) && SafeWireString(sceneId, 48)
    If encounter != closing || closingEncounter != ""
        Return
    EndIf
    If verifiedScene
        RecordScene(sceneId)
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
        ; The count ends a pending comment's window on the server. Keep the next quiet-gap check.
        SampleThread()
    EndIf
EndEvent

Function TryBind(Actor who, String starting)
    Int id = OActor.GetThreadID(who)
    If id < 0 || !OThread.HasMetadata(id, "estrus") || !IncludesActor(id, who)
        Return
    EndIf
    String sceneId = OThread.GetScene(id)
    If encounter != starting || (sceneId != "" && !MatchesSet(sceneId))
        Return
    EndIf
    OThread.AddMetadata(id, "awww_estrus_" + starting)
    If encounter == starting
        targetThread = id
        pendingScene = sceneId == ""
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

Bool Function MatchesSet(String sceneId)
    ; Papyrus compares strings case-insensitively. The server canonicalizes the ID before classifying it.
    Int prefixLength = StringUtil.GetLength(expectedPrefix)
    Return StringUtil.GetLength(sceneId) > prefixLength && StringUtil.Substring(sceneId, 0, prefixLength) == expectedPrefix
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
    String sceneId = OThread.GetScene(thread)
    If sceneId == "" || encounter != sampling
        Return
    EndIf
    If !MatchesSet(sceneId) || !SafeWireString(sceneId, 48)
        If encounter == sampling
            expectedPrefix = ""
        EndIf
        Return
    EndIf
    Int count = OActor.GetTimesClimaxed(who)
    If !OwnsThread() || encounter != sampling
        Return
    EndIf
    If OThread.GetScene(thread) != sceneId || encounter != sampling || closingEncounter != ""
        Return
    EndIf
    pendingScene = False
    If sceneId == latestScene && count <= highestCount
        Return
    EndIf
    RecordScene(sceneId)
    Bool newCry = count > 0 && count > highestCount
    If newCry
        positiveAt = Utility.GetCurrentRealTime()
    EndIf
    If count > highestCount
        highestCount = count
    EndIf
    Emit(sampling, "sample", sceneId, highestCount, newCry)
    If encounter == sampling && sceneId == latestScene && count == highestCount && closingEncounter == "" && recoverAfter == 0.0
        ScheduleReaction(sceneId)
    EndIf
EndFunction

; Asks the server for one outcry about exactly this count. It claims each count once, also when the encounter ended
; moments ago, so the update and end packets that follow a climax can each offer it.
Function OfferCry(Actor who, String expected, Int count, String sceneId)
    If CanSend() && who != None && who.Is3DLoaded() && !who.IsDead()
        CHIM_API.RequestTurn(who, "plugin." + PLUGIN_ID + ".estrus_cry", \
            "{\"encounter\":\"" + expected + "\",\"count\":" + count + ",\"scene\":\"" + sceneId + "\"}", True)
    EndIf
EndFunction

Function ScheduleReaction(String sceneId)
    String phase = StringUtil.Substring(sceneId, StringUtil.GetLength(expectedPrefix))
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
    String sceneId = latestScene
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
        OThread.GetScene(targetThread) != sceneId || OActor.GetTimesClimaxed(who) != count
        Return
    EndIf
    ; During a static pose, renew the existing observed sample first. A later check uses its new sequence.
    If mode == "hold" && sequence == reactionCheckSeq
        If expected == encounter && sequence == eventSequence && closingEncounter == ""
            Emit(expected, "sample", sceneId, count)
        EndIf
        Return
    EndIf
    reactionCheckSeq = sequence
    ; CHIM itself skips the turn while the player talks or another line plays.
    If !who.Is3DLoaded() || who.IsDead() || who.IsInDialogueWithPlayer()
        Return
    EndIf
    If CanSend() && OwnsThread() && OActor.GetTimesClimaxed(who) == count && encounter == expected && eventSequence == sequence && \
        latestScene == sceneId && closingEncounter == "" && recoverAfter == 0.0
        CHIM_API.RequestTurn(who, "plugin." + PLUGIN_ID + ".estrus_reaction", \
            "{\"encounter\":\"" + expected + "\",\"seq\":" + sequence + ",\"count\":" + count + ",\"scene\":\"" + sceneId + \
            "\",\"mode\":\"" + mode + "\"}", True)
    EndIf
EndFunction

Function RecordScene(String sceneId)
    latestScene = sceneId
    String stage = StringUtil.Substring(sceneId, StringUtil.GetLength(expectedPrefix))
    If stage == "e1" || stage == "e11" || stage == "e4" || stage == "e41" || stage == "e6" || stage == "e61" || stage == "e8" || stage == "e81"
        escapeObserved = True
    EndIf
EndFunction

String Function SampleFacts(String sceneId, Int count)
    String facts = ""
    If sceneId != ""
        facts += ",\"scene\":\"" + sceneId + "\""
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

Function Emit(String expectedEncounter, String kind, String sceneId, Int count, Bool newCry = False)
    If !CanSend() || encounter != expectedEncounter
        Return
    EndIf
    Actor who = targetActor
    ; A newer pose or End may reach CHIM first. During the same short window,
    ; offer each competing packet. The server claims each count once.
    Float age = Utility.GetCurrentRealTime() - positiveAt
    Bool offer = count > 0 && (newCry || (age >= 0.0 && age <= 3.0))
    String facts = SampleFacts(sceneId, count)
    If kind == "end" && escapeObserved
        facts += ",\"escape_started\":true"
    EndIf
    If SendUpdate(expectedEncounter, kind, facts) && offer
        OfferCry(who, expectedEncounter, count, sceneId)
    EndIf
EndFunction

; Sends one encounter packet: estrus_ended for the end, estrus_update for the start and each sample. Returns True
; when sent.
Bool Function SendUpdate(String expectedEncounter, String kind, String facts)
    Actor who = targetActor
    If !CanSend() || who == None || encounter != expectedEncounter || (closingEncounter != "" && kind == "sample")
        Return False
    EndIf
    eventSequence += 1
    Actor[] actors = new Actor[1]
    actors[0] = who
    String[] roles = new String[1]
    roles[0] = "caught"
    String header = "{\"encounter\":\"" + expectedEncounter + "\",\"seq\":" + eventSequence
    If kind == "end"
        Return CHIM_API.SendContextEvent("plugin." + PLUGIN_ID + ".estrus_ended", actors, roles, header + facts + "}")
    EndIf
    Return CHIM_API.SendContextEvent("plugin." + PLUGIN_ID + ".estrus_update", actors, roles, \
        header + ",\"kind\":\"" + kind + "\"" + facts + "}")
EndFunction
