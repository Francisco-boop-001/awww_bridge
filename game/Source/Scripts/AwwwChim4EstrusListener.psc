Scriptname AwwwChim4EstrusListener extends ReferenceAlias

Bool initialized
Bool dependenciesReady
Int loadNonce
Int runCounter
Int activeRun
Actor targetActor
Int targetThread = -1
Bool runActive
String expectedPrefix
String latestScene
Int confirmedCount = -1

Int terminalMode
Bool terminalAck
Bool terminalCommitted
Float bindDeadline
Float bindDue
Float closeDue
Float pollDue
Float updateAt

Bool pulseOutstanding
Bool retryPending
Float retryDue
Float routeDeadline
Float turnDeadline
Float reinitDue
Int reinitAttempts
Bool threadEndedSeen
Int earlyOutcome
Bool ambiguousEnd
Int retryAttempt
Int nextStep
Int pendingStep
Int pendingMode
String pendingBody
String routeToken
Bool pulseDirty
String sentScene
Int sentCount
Int sentRun
Bool pendingHasReceipt
String sentReceiptTicket
String receiptTicket
String receiptTurn
String receiptReason
Int receiptResult
Bool receiptQueued

Bool turnOutstanding
String lastResolvedTicket
Actor turnActor
Int turnRun
String turnTicket
String turnEvent

String[] deferredTickets
String[] deferredKinds
Int[] deferredRuns
Int[] deferredCountsAsInt
String[] deferredScenes
Int deferredCount

Actor lastCompletedActor
Int lastCompletedRun
Int lastCompletedLoad
Actor queuedActor
Int queuedType
Int queuedSet
Bool hasQueuedActor
Int proofSequence

; Separate, load-local receipts for confirmed thread stops. They must not own the voice queue.
Actor[] stoppedActors
Int[] stoppedRuns
Int[] stoppedModes
Int[] outcomeAttempts
String[] outcomeTokens

Event OnInit()
    ResetForLoad()
EndEvent

Event OnPlayerLoadGame()
    UnregisterAll()
    ResetForLoad()
    reinitDue = Utility.GetCurrentRealTime() + 0.5
    ScheduleAt(reinitDue)
EndEvent

Function Initialize()
    ; The alias fallback and CHIM load callback can both arrive in one load.
    If initialized
        Return
    EndIf
    UnregisterAll()
    ResetForLoad()
    loadNonce = Utility.RandomInt(1, 2147483647)
    If loadNonce < 1
        loadNonce = 1
    EndIf
    If !CHIM_API.IsPluginEnabled("awww-estrus", "") || !HasDependencies()
        Return
    EndIf
    dependenciesReady = True
    initialized = True
    RegisterForModEvent("Estrus_Started", "OnEstrusStarted")
    RegisterForModEvent("Estrus_Ended", "OnEstrusEnded")
    RegisterForModEvent("ostim_thread_scenechanged", "OnThreadSceneChanged")
    RegisterForModEvent("ostim_actor_orgasm", "OnActorOrgasm")
    RegisterForModEvent("ostim_thread_end", "OnThreadEnded")
    RegisterForModEvent("CHIM_RouteAnswered", "OnRouteAnswered")
    RegisterForModEvent("CHIM_PluginTurnResult", "OnPluginTurnResult")
    RegisterForModEvent("CHIM_Plugin_awww_estrus_proof", "OnActorProof")
EndFunction

Function UnregisterAll()
    UnregisterForModEvent("Estrus_Started")
    UnregisterForModEvent("Estrus_Ended")
    UnregisterForModEvent("ostim_thread_scenechanged")
    UnregisterForModEvent("ostim_actor_orgasm")
    UnregisterForModEvent("ostim_thread_end")
    UnregisterForModEvent("CHIM_RouteAnswered")
    UnregisterForModEvent("CHIM_PluginTurnResult")
    UnregisterForModEvent("CHIM_Plugin_awww_estrus_proof")
    UnregisterForUpdate()
EndFunction

Function ResetForLoad()
    ClearRun()
    ResetHandlers()
    reinitDue = 0.0
    reinitAttempts = 0
    initialized = False
    dependenciesReady = False
    loadNonce = 0
    runCounter = 0
    stoppedActors = new Actor[12]
    stoppedRuns = new Int[12]
    stoppedModes = new Int[12]
    outcomeAttempts = new Int[12]
    outcomeTokens = new String[12]
    lastCompletedActor = None
    lastCompletedRun = 0
    lastCompletedLoad = 0
    queuedActor = None
    queuedType = 0
    queuedSet = 0
    hasQueuedActor = False
    proofSequence = 0
    deferredTickets = new String[16]
    deferredKinds = new String[16]
    deferredRuns = new Int[16]
    deferredCountsAsInt = new Int[16]
    deferredScenes = new String[16]
    deferredCount = 0
EndFunction

Function ClearRun()
    targetActor = None
    targetThread = -1
    activeRun = 0
    runActive = False
    expectedPrefix = ""
    latestScene = ""
    confirmedCount = -1
    terminalMode = 0
    terminalAck = False
    terminalCommitted = False
    bindDeadline = 0.0
    bindDue = 0.0
    threadEndedSeen = False
    earlyOutcome = 0
    ambiguousEnd = False
    closeDue = 0.0
    pollDue = 0.0
    updateAt = 0.0
    pulseOutstanding = False
    retryPending = False
    retryDue = 0.0
    routeDeadline = 0.0
    retryAttempt = 0
    nextStep = 0
    pendingStep = 0
    pendingMode = 0
    pendingBody = ""
    routeToken = ""
    pulseDirty = False
    sentScene = ""
    sentCount = -1
    sentRun = 0
    pendingHasReceipt = False
    sentReceiptTicket = ""
    receiptTicket = ""
    receiptTurn = ""
    receiptReason = ""
    receiptResult = 0
    receiptQueued = False
    turnOutstanding = False
    lastResolvedTicket = ""
    turnActor = None
    turnRun = 0
    turnTicket = ""
    turnEvent = ""
    turnDeadline = 0.0
EndFunction

Bool Function FieldMarked(Actor who, Int run)
    Int epoch = loadNonce
    Return run > 0 && epoch > 0 && CanOperate() && IsEligibleActor(who) && ReadActorMark(who, epoch) == run && epoch == loadNonce
EndFunction

Bool Function FieldOwns(Actor who, Int run)
    Return FieldMarked(who, run) && who == targetActor && run == activeRun && latestScene != "" && OwnsThread() && MatchesSet(OThread.GetScene(targetThread)) && runActive && !threadEndedSeen && terminalMode == 0 && run == activeRun
EndFunction

Bool Function FieldBusy()
    Return targetActor != None || hasQueuedActor
EndFunction

AwwwChim4EstrusField Function FieldHandler()
    Return Game.GetFormFromFile(0x80B, "AwwwChim4Estrus.esp") as AwwwChim4EstrusField
EndFunction

AwwwChim4EstrusRehearsal Function PracticeHandler()
    Return Game.GetFormFromFile(0x80C, "AwwwChim4Estrus.esp") as AwwwChim4EstrusRehearsal
EndFunction

Function ResetHandlers()
    AwwwChim4EstrusField field = FieldHandler()
    AwwwChim4EstrusRehearsal drill = PracticeHandler()
    AwwwChim4EstrusPromises reminders = Game.GetFormFromFile(0x80D, "AwwwChim4Estrus.esp") as AwwwChim4EstrusPromises
    If field
        field.ResetForLoad()
    EndIf
    If drill
        drill.ResetForLoad()
    EndIf
    If reminders
        reminders.ResetForLoad()
    EndIf
EndFunction

Bool Function HasDependencies()
    If !Game.IsPluginInstalled("EstrusOStim.esp") || !Game.IsPluginInstalled("OStim.esp")
        Return False
    EndIf
    Return SKSE.GetPluginVersion("OStim") >= 0x07030053
EndFunction

Bool Function CanOperate()
    Return initialized && dependenciesReady && CHIM_API.IsPluginEnabled("awww-estrus", "")
EndFunction

Bool Function IsEligibleActor(Actor who)
    Return who != None && who != Game.GetPlayer() && !who.IsDead() && !who.IsChild()
EndFunction

Event OnEstrusStarted(Form akTarget, Int aiType, Int aiSetNum)
    If !CanOperate()
        Return
    EndIf
    StartEncounter(akTarget as Actor, aiType, aiSetNum)
EndEvent

Function StartEncounter(Actor who, Int sceneType, Int setNumber)
    If !IsEligibleActor(who)
        Return
    EndIf
    String setName = ExpectedSet(sceneType, setNumber)
    If setName == ""
        Return
    EndIf
    If targetActor != None
        If targetActor == who && runActive && terminalMode == 0 && (targetThread < 0 || OwnsThread())
            Return
        EndIf
        If !hasQueuedActor
            queuedActor = who
            queuedType = sceneType
            queuedSet = setNumber
            hasQueuedActor = True
        EndIf
        If terminalMode == 0 && !threadEndedSeen
            If earlyOutcome > 0 && !OwnsThread()
                BeginTerminal(earlyOutcome)
            Else
                BeginTerminal(3)
            EndIf
        EndIf
        Return
    EndIf

    ; A positive actor marker outlives the ring. Eviction never resolves an unknown verdict.
    Int priorRun = ReadActorMark(who, loadNonce)
    ambiguousEnd = priorRun > 0 && !OutcomeWasResolved(who)
    Int previous = stoppedActors.Find(who)
    If previous >= 0
        ForgetOutcome(previous, stoppedRuns[previous])
    EndIf
    runCounter += 1
    activeRun = runCounter
    targetActor = who
    targetThread = -1
    runActive = True
    expectedPrefix = "estrus_" + setName + "_"
    latestScene = ""
    confirmedCount = -1
    terminalMode = 0
    terminalAck = False
    nextStep = 0
    pulseDirty = False
    AwwwChim4EstrusRehearsal drill = PracticeHandler()
    If drill
        drill.InterruptPractice()
    EndIf
    bindDeadline = Utility.GetCurrentRealTime() + 10.0
    bindDue = Utility.GetCurrentRealTime()
    If !WriteActorMark(who, loadNonce, activeRun)
        BeginTerminal(3)
        Return
    EndIf
    TryBind()
    If targetThread >= 0 && latestScene != ""
        bindDue = 0.0
        SampleThread()
    Else
        bindDue = Utility.GetCurrentRealTime() + 0.25
        ScheduleAt(bindDue)
    EndIf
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

Function TryBind()
    If targetActor == None || activeRun < 1 || terminalMode != 0
        Return
    EndIf
    Int foundThread = OActor.GetThreadID(targetActor)
    If foundThread < 0 || !OThread.HasMetadata(foundThread, "estrus")
        Return
    EndIf
    Actor[] roster = OThread.GetActors(foundThread)
    If roster == None || roster.Find(targetActor) < 0
        Return
    EndIf
    String scene = OThread.GetScene(foundThread)
    If scene != "" && !SafeScene(scene)
        Return
    EndIf
    If scene != "" && !MatchesSet(scene)
        Return
    EndIf
    OThread.AddMetadata(foundThread, EncounterTag())
    targetThread = foundThread
    If scene != ""
        SampleThread()
    Else
        bindDue = Utility.GetCurrentRealTime() + 0.25
        ScheduleAt(bindDue)
    EndIf
EndFunction

String Function EncounterTag()
    Return "awww_estrus_" + loadNonce + "_" + activeRun
EndFunction

Bool Function OwnsThread()
    If targetActor == None || targetThread < 0 || activeRun < 1
        Return False
    EndIf
    If ReadActorMark(targetActor, loadNonce) != activeRun
        Return False
    EndIf
    If OActor.GetThreadID(targetActor) != targetThread
        Return False
    EndIf
    If !OThread.HasMetadata(targetThread, "estrus") || !OThread.HasMetadata(targetThread, EncounterTag())
        Return False
    EndIf
    Actor[] roster = OThread.GetActors(targetThread)
    Return roster != None && roster.Find(targetActor) >= 0
EndFunction

Bool Function MatchesSet(String scene)
    Int prefixLength = StringUtil.GetLength(expectedPrefix)
    Return prefixLength > 0 && StringUtil.GetLength(scene) > prefixLength && \
        StringUtil.Substring(scene, 0, prefixLength) == expectedPrefix && SafeScene(scene)
EndFunction

Bool Function SafeScene(String value) Global
    Int size = StringUtil.GetLength(value)
    If size < 1 || size > 48
        Return False
    EndIf
    Int index = 0
    While index < size
        String character = StringUtil.GetNthChar(value, index)
        If StringUtil.Find("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_", character) < 0
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Event OnThreadSceneChanged(String eventName, String sceneId, Float threadId, Form sender)
    If !CanOperate() || targetThread < 0 || threadId != targetThread as Float
        Return
    EndIf
    SampleThread()
EndEvent

Event OnActorOrgasm(String eventName, String sceneId, Float threadId, Form sender)
    If !CanOperate() || targetThread < 0 || threadId != targetThread as Float || sender != targetActor
        Return
    EndIf
    SampleThread()
EndEvent

Event OnThreadEnded(String eventName, String data, Float threadId, Form sender)
    If !CanOperate() || threadEndedSeen || targetActor == None || targetThread < 0 || threadId != targetThread as Float
        Return
    EndIf
    Actor who = targetActor
    Int ending = activeRun
    Int epoch = loadNonce
    String[] tags = OJSON.GetMetadata(data)
    Actor[] roster = OJSON.GetActors(data)
    If tags == None || tags.Find(EncounterTag()) < 0 || roster == None || roster.Find(who) < 0
        Return
    EndIf
    String endedScene = OJSON.GetScene(data)
    Bool finalMatches = endedScene != "" && MatchesSet(endedScene)
    If ReadActorMark(who, epoch) != ending || epoch != loadNonce || who != targetActor || ending != activeRun || threadEndedSeen
        Return
    EndIf
    threadEndedSeen = True
    runActive = False
    bindDue = 0.0
    pollDue = 0.0
    closeDue = 0.0
    If !terminalCommitted && finalMatches
        latestScene = endedScene
    EndIf
    ; Field lookup and observation can re-enter OnEstrusEnded. Reserve its slot
    ; before either call, and never clear a verdict recorded during observation.
    If !terminalCommitted && (terminalMode == 0 || terminalMode == 3) && !ambiguousEnd && earlyOutcome == 0 && latestScene != "" && confirmedCount >= 0
        RememberStop(0)
    EndIf
    AwwwChim4EstrusField observer = FieldHandler()
    If observer
        observer.Stopped(who, ending)
    EndIf
    If epoch != loadNonce || who != targetActor || ending != activeRun
        Return
    EndIf
    If terminalMode == 0 || (terminalMode == 3 && !terminalCommitted)
        If earlyOutcome > 0 && !ambiguousEnd
            BeginTerminal(earlyOutcome)
        Else
            BeginTerminal(4)
        EndIf
    ElseIf (terminalMode == 1 || terminalMode == 2) && !terminalCommitted
        CompleteTerminal()
    EndIf
EndEvent

Event OnEstrusEnded(Form akTarget, Bool escaped)
    Actor who = akTarget as Actor
    If !CanOperate() || !IsEligibleActor(who)
        Return
    EndIf
    Int mode = 1
    If escaped
        mode = 2
    EndIf
    ; The tagged stop can run while these native calls read the actor. Look up its slot afterwards.
    Int epoch = loadNonce
    Int marked = ReadActorMark(who, epoch)
    Bool live = who == targetActor && !threadEndedSeen && targetThread >= 0 && OwnsThread()
    If epoch != loadNonce || marked <= 0
        Return
    EndIf
    Int slot = stoppedActors.Find(who)
    If slot >= 0 && stoppedModes[slot] < 0
        ForgetOutcome(slot, stoppedRuns[slot])
        Return
    EndIf
    If slot >= 0 && stoppedModes[slot] == 0
        Int stopped = stoppedRuns[slot]
        If marked != stopped
            ; The event carries no run ID. Never apply an unresolved older result to a replacement.
            ForgetOutcome(slot, stopped)
            Return
        EndIf
        stoppedModes[slot] = mode
        MarkResolved(who, stopped)
        If stopped != activeRun || terminalAck
            SendOutcome(slot, stopped)
        EndIf
        Return
    EndIf
    If who != targetActor || threadEndedSeen || ambiguousEnd || terminalCommitted || marked != activeRun
        Return
    EndIf
    If earlyOutcome > 0 && earlyOutcome != mode
        ambiguousEnd = True
        earlyOutcome = 0
    ElseIf live
        ; A bare actor event alone cannot stop a live, tagged thread.
        earlyOutcome = mode
        SampleThread(False, True)
    Else
        BeginTerminal(mode)
    EndIf
EndEvent

Function RememberStop(Int mode)
    Int slot = activeRun % stoppedRuns.Length
    stoppedActors[slot] = targetActor
    stoppedRuns[slot] = activeRun
    stoppedModes[slot] = mode
    outcomeAttempts[slot] = 0
    outcomeTokens[slot] = ""
EndFunction

Function ForgetOutcome(Int slot, Int stopped)
    If stoppedRuns[slot] == stopped
        stoppedActors[slot] = None
        stoppedRuns[slot] = 0
        stoppedModes[slot] = 0
        outcomeTokens[slot] = ""
    EndIf
EndFunction

Function SendOutcome(Int slot, Int stopped)
    Actor who = stoppedActors[slot]
    Int nonce = loadNonce
    If stoppedRuns[slot] != stopped || stoppedModes[slot] == 0 || outcomeTokens[slot] != ""
        Return
    EndIf
    If !CanOperate() || !IsEligibleActor(who) || (Game.GetFormEx(who.GetFormID()) as Actor) != who || ReadActorMark(who, nonce) != stopped
        ForgetOutcome(slot, stopped)
        Return
    EndIf
    String body = "{\"run\":" + stopped + ",\"ref\":" + who.GetFormID() + ",\"mode\":" + stoppedModes[slot] + "}"
    If nonce != loadNonce || stoppedRuns[slot] != stopped || outcomeTokens[slot] != ""
        Return
    EndIf
    outcomeAttempts[slot] += 1
    String token = "result-" + nonce + "-" + stopped + "-" + outcomeAttempts[slot]
    outcomeTokens[slot] = token
    If !CHIM_API.CallRoute("awww-estrus", "POST", "outcome", "", body, token)
        RetryOutcome(slot, token)
    EndIf
EndFunction

Function RetryOutcome(Int slot, String token)
    If outcomeTokens[slot] != token
        Return
    EndIf
    Int stopped = stoppedRuns[slot]
    If outcomeAttempts[slot] >= 3
        ForgetOutcome(slot, stopped)
        Return
    EndIf
    Utility.Wait(0.25)
    If outcomeTokens[slot] == token
        outcomeTokens[slot] = ""
        SendOutcome(slot, stopped)
    EndIf
EndFunction

Function SampleThread(Bool heartbeat = False, Bool observeOnly = False)
    If targetActor == None || targetThread < 0 || terminalMode > 0 || threadEndedSeen
        Return
    EndIf
    If !OwnsThread()
        If earlyOutcome > 0 && !ambiguousEnd
            BeginTerminal(earlyOutcome)
        Else
            BeginTerminal(3)
        EndIf
        Return
    EndIf
    ; An invalid sample needs another observation. Never renew the old snapshot.
    If heartbeat
        pollDue = Utility.GetCurrentRealTime() + 1.0
    EndIf
    String scene = OThread.GetScene(targetThread)
    If scene == ""
        Return
    EndIf
    If !MatchesSet(scene)
        BeginTerminal(3)
        Return
    EndIf
    Int count = OActor.GetTimesClimaxed(targetActor)
    If count < 0 || count < confirmedCount || !OwnsThread() || OThread.GetScene(targetThread) != scene || threadEndedSeen || terminalMode > 0
        Return
    EndIf
    bindDue = 0.0
    If heartbeat
        pollDue = 0.0
    EndIf
    Bool changed = scene != latestScene || count > confirmedCount
    latestScene = scene
    If count > confirmedCount
        confirmedCount = count
    EndIf
    If observeOnly
        If changed
            pulseDirty = True
        EndIf
    ElseIf changed || (heartbeat && !pulseOutstanding && !retryPending && pendingBody == "")
        SubmitPulse(0)
    EndIf
EndFunction

Function BeginTerminal(Int mode)
    If targetActor == None
        Return
    EndIf
    If terminalMode > 0
        If terminalMode == 3 && (mode == 1 || mode == 2 || mode == 4) && !terminalCommitted
            terminalMode = mode
            If ReadActorMark(targetActor, loadNonce) == activeRun
                lastCompletedActor = targetActor
                lastCompletedRun = activeRun
                lastCompletedLoad = loadNonce
            EndIf
            pulseDirty = True
            If pendingBody != "" && pendingMode == 3 && !pulseOutstanding
                pendingBody = ""
                pendingStep = 0
                pendingMode = 0
                pendingHasReceipt = False
                sentReceiptTicket = ""
                retryPending = False
                retryDue = 0.0
            EndIf
            If threadEndedSeen
                CompleteTerminal()
            Else
                closeDue = Utility.GetCurrentRealTime() + 2.0
                ScheduleAt(closeDue)
            EndIf
        EndIf
        Return
    EndIf
    terminalMode = mode
    runActive = False
    bindDue = 0.0
    pollDue = 0.0
    If (mode == 1 || mode == 2 || mode == 4) && ReadActorMark(targetActor, loadNonce) == activeRun
        lastCompletedActor = targetActor
        lastCompletedRun = activeRun
        lastCompletedLoad = loadNonce
    EndIf
    If threadEndedSeen
        CompleteTerminal()
        Return
    EndIf
    If targetThread >= 0 && OwnsThread()
        String scene = OThread.GetScene(targetThread)
        If scene != "" && MatchesSet(scene)
            latestScene = scene
        EndIf
        Int count = OActor.GetTimesClimaxed(targetActor)
        If count > confirmedCount
            confirmedCount = count
        EndIf
    EndIf
    closeDue = Utility.GetCurrentRealTime() + 2.0
    ScheduleAt(closeDue)
EndFunction

Function CompleteTerminal()
    closeDue = 0.0
    If targetActor == None || latestScene == "" || confirmedCount < 0
        FinishRun()
        Return
    EndIf
    SubmitPulse(terminalMode)
EndFunction

Function FinishRun()
    If targetActor == None
        Return
    EndIf
    If deferredCount > 0 && !receiptQueued
        QueueNextDeferredAsStale()
        SubmitPulse(terminalMode)
        Return
    EndIf
    If pulseOutstanding || retryPending || pendingBody != "" || turnOutstanding || receiptQueued
        Return
    EndIf
    If terminalMode == 1 || terminalMode == 2
        MarkResolved(targetActor, activeRun)
    ElseIf terminalMode == 3 && targetThread >= 0
        RememberStop(-1)
    EndIf
    ClearRun()
    StartQueuedEncounter()
EndFunction

Function StartQueuedEncounter()
    If !CanOperate()
        queuedActor = None
        queuedType = 0
        queuedSet = 0
        hasQueuedActor = False
        Return
    EndIf
    If !hasQueuedActor
        Return
    EndIf
    Actor nextActor = queuedActor
    Int nextType = queuedType
    Int nextSet = queuedSet
    queuedActor = None
    queuedType = 0
    queuedSet = 0
    hasQueuedActor = False
    If IsEligibleActor(nextActor)
        StartEncounter(nextActor, nextType, nextSet)
    EndIf
EndFunction

Function SubmitPulse(Int mode)
    If targetActor == None || latestScene == "" || confirmedCount < 0
        Return
    EndIf
    ; A receipt arriving inside Stopped belongs on the upcoming terminal pulse.
    If !terminalCommitted && ((terminalMode == 3 && closeDue > 0.0) || (threadEndedSeen && (terminalMode == 0 || terminalMode == 3)))
        pulseDirty = True
        Return
    EndIf
    pulseDirty = True
    If pulseOutstanding || retryPending || pendingBody != ""
        Return
    EndIf
    BuildPendingPulse(mode)
    AttemptPendingPulse()
EndFunction

Function BuildPendingPulse(Int mode)
    If terminalMode > 0
        mode = terminalMode
    EndIf
    nextStep += 1
    pendingStep = nextStep
    pendingMode = mode
    sentScene = latestScene
    sentCount = confirmedCount
    sentRun = activeRun
    pendingHasReceipt = receiptQueued
    sentReceiptTicket = ""
    String extra = ""
    If pendingHasReceipt
        sentReceiptTicket = receiptTicket
        extra = ",\"ticket\":\"" + receiptTicket + "\",\"turn\":\"" + receiptTurn + \
            "\",\"result\":" + receiptResult + ",\"reason\":\"" + receiptReason + "\""
    EndIf
    pendingBody = "{\"run\":" + activeRun + ",\"step\":" + pendingStep + \
        ",\"ref\":" + targetActor.GetFormID() + ",\"scene\":\"" + latestScene + \
        "\",\"count\":" + confirmedCount + ",\"mode\":" + mode + extra + "}"
    pulseDirty = False
    retryAttempt = 0
EndFunction

Function AttemptPendingPulse()
    If pendingBody == "" || targetActor == None || !CanOperate()
        Return
    EndIf
    retryAttempt += 1
    routeToken = "pulse-" + loadNonce + "-" + activeRun + "-" + pendingStep + "-" + retryAttempt
    If CHIM_API.CallRoute("awww-estrus", "POST", "pulse", "", pendingBody, routeToken)
        pulseOutstanding = True
        If pendingMode > 0
            terminalCommitted = True
        EndIf
        routeDeadline = Utility.GetCurrentRealTime() + 30.0
        retryPending = False
        retryDue = 0.0
        ScheduleAt(routeDeadline)
    Else
        pulseOutstanding = False
        routeDeadline = 0.0
        SchedulePulseRetry()
    EndIf
EndFunction

Function SchedulePulseRetry()
    If retryAttempt >= 5
        DropRun()
        Return
    EndIf
    retryPending = True
    Float delay = retryAttempt as Float
    If delay > 5.0
        delay = 5.0
    EndIf
    retryDue = Utility.GetCurrentRealTime() + delay
    ScheduleAt(retryDue)
EndFunction

Event OnRouteAnswered(String eventName, String data, Float routeStatus, Form sender)
    If !CanOperate()
        Return
    EndIf
    String token = CHIM_API.GetArgString(data, "token")
    If token == ""
        Return
    EndIf
    Int resultSlot = outcomeTokens.Find(token)
    If resultSlot < 0 && (!pulseOutstanding || token != routeToken)
        Return
    EndIf
    String pluginId = CHIM_API.GetArgString(data, "plugin_id")
    Int httpStatus = CHIM_API.GetArgInt(data, "http_status", 0)
    Int routeCode = CHIM_API.GetArgInt(data, "route_status", -1)
    String body = CHIM_API.GetArgString(data, "body")
    If pluginId != "awww-estrus" || routeCode != routeStatus as Int
        Return
    EndIf
    If resultSlot >= 0
        If httpStatus == 0 || httpStatus >= 500 || routeCode < 1 || routeCode >= 500
            RetryOutcome(resultSlot, token)
        ElseIf outcomeTokens[resultSlot] == token
            ForgetOutcome(resultSlot, stoppedRuns[resultSlot])
        EndIf
        Return
    EndIf
    pulseOutstanding = False
    routeDeadline = 0.0
    If httpStatus != 200 || routeCode != 200
        If httpStatus == 0 || httpStatus >= 500 || routeCode < 1 || routeCode >= 500
            SchedulePulseRetry()
        Else
            DropRun()
        EndIf
        Return
    EndIf
    Int accepted = CHIM_API.GetArgInt(body, "accepted", -1)
    Int responseStep = CHIM_API.GetArgInt(body, "step", -1)
    If accepted < 0 || responseStep < 0
        SchedulePulseRetry()
        Return
    EndIf
    If accepted != 1 || responseStep != pendingStep
        DropRun()
        Return
    EndIf

    String answeredTicket = CHIM_API.GetArgString(body, "ticket")
    String kind = CHIM_API.GetArgString(body, "kind")
    Int waitSeconds = CHIM_API.GetArgInt(body, "wait", 0)
    Bool wasTerminal = pendingMode > 0
    If pendingHasReceipt && receiptQueued && receiptTicket == sentReceiptTicket
        receiptQueued = False
        receiptTicket = ""
        receiptTurn = ""
        receiptReason = ""
        receiptResult = 0
    EndIf
    pendingBody = ""
    pendingStep = 0
    pendingMode = 0
    pendingHasReceipt = False
    sentReceiptTicket = ""
    retryPending = False
    retryDue = 0.0
    Int stopped = 0
    If wasTerminal
        If !terminalAck && terminalMode == 4
            stopped = activeRun
        EndIf
        terminalAck = True
    EndIf

    Int acceptedRun = sentRun
    Actor acceptedActor = targetActor
    If answeredTicket != ""
        HandleTicket(answeredTicket, kind, sentRun, sentScene, sentCount)
    EndIf
    If !wasTerminal && runActive && acceptedRun == activeRun && acceptedActor == targetActor
        AwwwChim4EstrusField observer = FieldHandler()
        If observer
            observer.Observe(acceptedActor, acceptedRun)
        EndIf
    EndIf

    If stopped > 0
        ; FinishRun may immediately re-mark this actor for a queued encounter.
        Int ackLoad = loadNonce
        SendOutcome(stopped % stoppedRuns.Length, stopped)
        If ackLoad != loadNonce || stopped != activeRun
            Return
        EndIf
    EndIf
    If targetActor == None
        Return
    EndIf
    If receiptQueued || pulseDirty
        SubmitPulse(terminalMode)
    ElseIf terminalMode > 0 && terminalAck
        FinishRun()
    ElseIf runActive
        If waitSeconds < 1
            waitSeconds = 15
        EndIf
        If waitSeconds > 30
            waitSeconds = 30
        EndIf
        pollDue = Utility.GetCurrentRealTime() + waitSeconds as Float
        ScheduleAt(pollDue)
    EndIf
EndEvent

Function HandleTicket(String ticket, String kind, Int responseRun, String responseScene, Int responseCount)
    If !SafeWireToken(ticket)
        Return
    EndIf
    If ticket == lastResolvedTicket || ticket == turnTicket
        Return
    EndIf
    If turnOutstanding || receiptQueued
        StoreDeferred(ticket, kind, responseRun, responseScene, responseCount)
        Return
    EndIf
    Int deferredIndex = FindDeferred(ticket)
    If kind != "cry" && kind != "stage"
        If deferredIndex >= 0
            RemoveDeferred(deferredIndex)
        EndIf
        QueueReceipt(ticket, "", 0, "stale")
        Return
    EndIf
    If deferredIndex >= 0
        RemoveDeferred(deferredIndex)
    EndIf
    RequestTicketTurn(ticket, kind, responseRun, responseScene, responseCount)
EndFunction

Function RequestTicketTurn(String ticket, String kind, Int responseRun, String responseScene, Int responseCount)
    ; A newer observation can preserve a count or a same-phase offer. Let the server reconcile it.
    SampleThread(False, True)
    If pulseDirty && TicketSnapshotIsFresh(responseRun, latestScene, confirmedCount, True)
        Return
    EndIf
    If !TicketSnapshotIsFresh(responseRun, responseScene, responseCount)
        QueueReceipt(ticket, "", 0, "stale")
        Return
    EndIf
    Actor speaker = targetActor
    ; Decline locally through the existing short-lived retry. Never seize the speech channel.
    Bool busyNow = CHIM_API.IsInputCaptured() || CHIM_API.IsMouthBusy(speaker) || CHIM_API.IsLocked(speaker) || CHIM_API.GetHostilesNearPlayer(1024.0) > 0
    If speaker != targetActor || activeRun != responseRun || !runActive || terminalMode > 0 || threadEndedSeen
        Return
    EndIf
    If busyNow
        QueueReceipt(ticket, "", 0, "busy")
        Return
    EndIf
    String eventType = "plugin.awww-estrus." + kind
    String details = "{\"ticket\":\"" + ticket + "\"}"
    turnOutstanding = True
    turnActor = speaker
    turnRun = activeRun
    turnTicket = ticket
    turnEvent = eventType
    turnDeadline = Utility.GetCurrentRealTime() + 90.0
    ScheduleAt(turnDeadline)
    If !CHIM_API.RequestTurn(speaker, eventType, details, False)
        turnOutstanding = False
        turnActor = None
        turnRun = 0
        turnTicket = ""
        turnEvent = ""
        turnDeadline = 0.0
        QueueReceipt(ticket, "", 0, "not_queued")
    EndIf
EndFunction

Bool Function TicketSnapshotIsFresh(Int responseRun, String responseScene, Int responseCount, Bool refreshing = False)
    If !runActive || terminalMode > 0 || threadEndedSeen || responseRun != activeRun || targetActor == None
        Return False
    EndIf
    If responseScene == "" || responseScene != latestScene || responseCount != confirmedCount || (pulseDirty && !refreshing)
        Return False
    EndIf
    If !IsEligibleActor(targetActor) || !targetActor.Is3DLoaded() || !OwnsThread()
        Return False
    EndIf
    Return OThread.GetScene(targetThread) == responseScene && OActor.GetTimesClimaxed(targetActor) == responseCount
EndFunction

Event OnPluginTurnResult(String eventName, String data, Float resultArg, Form sender)
    If !CanOperate() || !turnOutstanding
        Return
    EndIf
    String pluginId = CHIM_API.GetArgString(data, "plugin_id")
    String resultEvent = CHIM_API.GetArgString(data, "event")
    String turnId = CHIM_API.GetArgString(data, "turn_id")
    If pluginId != "awww-estrus" || sender != turnActor || resultEvent != turnEvent || turnId == ""
        Return
    EndIf
    Int result = resultArg as Int
    String reason = CHIM_API.GetArgString(data, "reason")
    If result < -1 || result > 1
        result = -1
    EndIf
    If result == 1 && !TurnEvidenceIsFresh()
        result = 0
        reason = "stale"
    ElseIf result == 0 && reason == ""
        reason = "skipped"
    ElseIf result == -1 && reason == ""
        reason = "failed"
    EndIf
    If !SafeReason(reason)
        reason = "failed"
    EndIf
    QueueReceipt(turnTicket, turnId, result, reason)
    turnOutstanding = False
    lastResolvedTicket = ""
    turnActor = None
    turnRun = 0
    turnTicket = ""
    turnEvent = ""
    turnDeadline = 0.0
    If terminalMode > 0
        QueueAllDeferredAsStale()
    EndIf
    If receiptQueued
        SubmitPulse(terminalMode)
    EndIf
EndEvent

Bool Function TurnEvidenceIsFresh()
    If turnActor == None || targetActor != turnActor || turnRun != activeRun || activeRun < 1
        Return False
    EndIf
    If ReadActorMark(turnActor, loadNonce) != turnRun
        Return False
    EndIf
    Actor currentActor = Game.GetFormEx(turnActor.GetFormID()) as Actor
    Return currentActor == turnActor
EndFunction

Function QueueReceipt(String ticket, String turn, Int result, String reason)
    If receiptQueued || !SafeWireToken(ticket) || (turn != "" && !SafeWireToken(turn))
        Return
    EndIf
    If result < -1 || result > 1 || !SafeReason(reason)
        Return
    EndIf
    receiptTicket = ticket
    lastResolvedTicket = ticket
    receiptTurn = turn
    receiptResult = result
    receiptReason = reason
    receiptQueued = True
    pulseDirty = True
EndFunction

Bool Function SafeReason(String reason) Global
    Int size = StringUtil.GetLength(reason)
    If size > 64
        Return False
    EndIf
    Int index = 0
    While index < size
        If StringUtil.Find("abcdefghijklmnopqrstuvwxyz0123456789_-", StringUtil.GetNthChar(reason, index)) < 0
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Bool Function SafeWireToken(String value) Global
    Int size = StringUtil.GetLength(value)
    If size < 1 || size > 128
        Return False
    EndIf
    Int index = 0
    While index < size
        If StringUtil.Find("abcdefghijklmnopqrstuvwxyz0123456789_-", StringUtil.GetNthChar(value, index)) < 0
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Function StoreDeferred(String ticket, String kind, Int run, String scene, Int count)
    If FindDeferred(ticket) >= 0
        Return
    EndIf
    If deferredCount >= 16
        Return
    EndIf
    deferredTickets[deferredCount] = ticket
    deferredKinds[deferredCount] = kind
    deferredRuns[deferredCount] = run
    deferredScenes[deferredCount] = scene
    deferredCountsAsInt[deferredCount] = count
    deferredCount += 1
EndFunction

Int Function FindDeferred(String ticket)
    Int index = 0
    While index < deferredCount
        If deferredTickets[index] == ticket
            Return index
        EndIf
        index += 1
    EndWhile
    Return -1
EndFunction

Function RemoveDeferred(Int index)
    If index < 0 || index >= deferredCount
        Return
    EndIf
    Int cursor = index
    While cursor < deferredCount - 1
        deferredTickets[cursor] = deferredTickets[cursor + 1]
        deferredKinds[cursor] = deferredKinds[cursor + 1]
        deferredRuns[cursor] = deferredRuns[cursor + 1]
        deferredScenes[cursor] = deferredScenes[cursor + 1]
        deferredCountsAsInt[cursor] = deferredCountsAsInt[cursor + 1]
        cursor += 1
    EndWhile
    deferredCount -= 1
    deferredTickets[deferredCount] = ""
    deferredKinds[deferredCount] = ""
    deferredRuns[deferredCount] = 0
    deferredScenes[deferredCount] = ""
    deferredCountsAsInt[deferredCount] = 0
EndFunction



Function QueueAllDeferredAsStale()
    If deferredCount > 0 && !receiptQueued
        QueueNextDeferredAsStale()
    EndIf
EndFunction

Function QueueNextDeferredAsStale()
    If deferredCount < 1 || receiptQueued
        Return
    EndIf
    String staleTicket = deferredTickets[0]
    RemoveDeferred(0)
    QueueReceipt(staleTicket, "", 0, "stale")
EndFunction

Event OnActorProof(String eventName, String data, Float eventNumber, Form sender)
    If !CanOperate()
        Return
    EndIf
    String nonce = CHIM_API.GetArgString(data, "nonce")
    Int formId = CHIM_API.GetArgInt(data, "ref", 0)
    Int requestedRun = CHIM_API.GetArgInt(data, "run", 0)
    If !SafeNonce(nonce) || formId == 0 || requestedRun < 1
        Return
    EndIf
    Int epoch = loadNonce
    Actor who = Game.GetFormEx(formId) as Actor
    If !IsEligibleActor(who) || who.GetFormID() != formId || ReadActorMark(who, epoch) != requestedRun
        Return
    EndIf
    Int live = 0
    Int measured = -1
    String scene = ""
    If who == targetActor && runActive && activeRun == requestedRun && !threadEndedSeen && OwnsThread()
        scene = OThread.GetScene(targetThread)
        measured = OActor.GetTimesClimaxed(who)
        If !MatchesSet(scene) || measured < 0 || !OwnsThread() || OThread.GetScene(targetThread) != scene
            Return
        EndIf
        If threadEndedSeen || terminalMode > 0 || !runActive || who != targetActor || requestedRun != activeRun
            Return
        EndIf
        live = 1
    ElseIf who != lastCompletedActor || lastCompletedRun != requestedRun || lastCompletedLoad != epoch
        Return
    EndIf
    If epoch != loadNonce
        Return
    EndIf
    proofSequence += 1
    String proofToken = "proof-" + nonce + "-" + requestedRun + "-" + proofSequence
    String proofBody = "{\"nonce\":\"" + nonce + "\",\"ref\":" + formId + ",\"run\":" + requestedRun + \
        ",\"active\":" + live + ",\"scene\":\"" + scene + "\",\"count\":" + measured + "}"
    CHIM_API.CallRoute("awww-estrus", "POST", "proof", "", proofBody, proofToken)
EndEvent

Bool Function SafeNonce(String nonce) Global
    If StringUtil.GetLength(nonce) != 32
        Return False
    EndIf
    Int index = 0
    While index < 32
        If StringUtil.Find("0123456789abcdef", StringUtil.GetNthChar(nonce, index)) < 0
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Event OnUpdate()
    updateAt = 0.0
    Float now = Utility.GetCurrentRealTime()
    If !initialized
        If reinitDue > 0.0 && now >= reinitDue
            reinitDue = 0.0
            If CHIM_API.IsPluginEnabled("awww-estrus", "")
                Initialize()
            Else
                reinitAttempts += 1
                If reinitAttempts < 20
                    reinitDue = now + 0.5
                    ScheduleAt(reinitDue)
                Else
                    reinitDue = 0.0
                EndIf
            EndIf
        ElseIf reinitDue > 0.0
            ScheduleAt(reinitDue)
        EndIf
        Return
    EndIf
    If !CanOperate()
        DropRun()
        Return
    EndIf
    If pulseOutstanding && routeDeadline > 0.0 && now >= routeDeadline
        DropRun()
        Return
    EndIf
    If retryPending && retryDue > 0.0 && now >= retryDue && !(threadEndedSeen && pendingMode == 3 && !terminalCommitted)
        retryPending = False
        AttemptPendingPulse()
    EndIf
    If targetActor != None && turnOutstanding && turnDeadline > 0.0 && now >= turnDeadline
        String staleTicket = turnTicket
        turnOutstanding = False
        turnActor = None
        turnRun = 0
        turnTicket = ""
        turnEvent = ""
        turnDeadline = 0.0
        QueueReceipt(staleTicket, "", 0, "stale")
        If terminalMode > 0
            QueueAllDeferredAsStale()
        EndIf
        SubmitPulse(terminalMode)
    EndIf
    If targetActor != None && terminalMode == 0 && bindDue > 0.0 && now >= bindDue
        If targetThread < 0
            TryBind()
        Else
            SampleThread()
        EndIf
        If targetActor != None && (targetThread < 0 || latestScene == "")
            If now >= bindDeadline
                terminalMode = 3
                FinishRun()
            Else
                bindDue = now + 0.25
            EndIf
        Else
            bindDue = 0.0
        EndIf
    EndIf
    If targetActor != None && closeDue > 0.0 && now >= closeDue
        If terminalMode > 0
            CompleteTerminal()
        EndIf
    EndIf
    If targetActor != None && runActive && terminalMode == 0 && !threadEndedSeen && pollDue > 0.0 && now >= pollDue
        pollDue = 0.0
        SampleThread(True)
    EndIf
    ScheduleNextUpdate()
EndEvent

Function ScheduleAt(Float when)
    If when <= 0.0
        Return
    EndIf
    If updateAt == 0.0 || when < updateAt
        updateAt = when
        Float delay = when - Utility.GetCurrentRealTime()
        If delay < 0.1
            delay = 0.1
        EndIf
        RegisterForSingleUpdate(delay)
    EndIf
EndFunction

Function ScheduleNextUpdate()
    If retryPending
        ScheduleAt(retryDue)
    EndIf
    If pulseOutstanding && routeDeadline > 0.0
        ScheduleAt(routeDeadline)
    EndIf
    If turnOutstanding && turnDeadline > 0.0
        ScheduleAt(turnDeadline)
    EndIf
    If !initialized && reinitDue > 0.0
        ScheduleAt(reinitDue)
    EndIf
    If targetActor != None && terminalMode == 0 && bindDue > 0.0
        ScheduleAt(bindDue)
    EndIf
    If closeDue > 0.0
        ScheduleAt(closeDue)
    EndIf
    If targetActor != None && runActive && pollDue > 0.0
        ScheduleAt(pollDue)
    EndIf
EndFunction

Bool Function WriteActorMark(Actor who, Int nonce, Int run)
    Faction commit = Game.GetFormFromFile(0x0000080A, "AwwwChim4Estrus.esp") as Faction
    If who == None || commit == None || nonce < 1 || run < 1
        Return False
    EndIf
    who.RemoveFromFaction(commit)
    If who.IsInFaction(commit)
        Return False
    EndIf
    If !WriteMarkerNumber(who, 0x00000801, nonce) || !WriteMarkerNumber(who, 0x00000806, run)
        Return False
    EndIf
    Return who.IsInFaction(commit) && ReadActorMark(who, nonce) == run
EndFunction

Bool Function WriteMarkerNumber(Actor who, Int firstForm, Int value)
    Int index = 0
    While index < 5
        Faction digit = Game.GetFormFromFile(firstForm + index, "AwwwChim4Estrus.esp") as Faction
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

Int Function ReadMarkerNumber(Actor who, Int firstForm)
    Int index = 4
    Int value = 0
    While index >= 0
        Faction digit = Game.GetFormFromFile(firstForm + index, "AwwwChim4Estrus.esp") as Faction
        If digit == None || !who.IsInFaction(digit)
            Return 0
        EndIf
        Int rank = who.GetFactionRank(digit)
        If firstForm == 0x00000806 && index == 4 && rank >= 8 && rank <= 15
            rank -= 8
        EndIf
        If rank < 0 || rank > 127 || (index == 4 && rank > 7)
            Return 0
        EndIf
        value = value * 128 + rank
        index -= 1
    EndWhile
    Return value
EndFunction

; Five base-128 digits need only three bits in the top rank for a positive 31-bit run.
; Bit 3 records the actor's resolved verdict. Writing a new run always clears it.
Bool Function OutcomeWasResolved(Actor who)
    Faction top = Game.GetFormFromFile(0x0000080A, "AwwwChim4Estrus.esp") as Faction
    If who == None || top == None || !who.IsInFaction(top)
        Return False
    EndIf
    Int rank = who.GetFactionRank(top)
    Return rank >= 8 && rank <= 15
EndFunction

Function MarkResolved(Actor who, Int run)
    Faction top = Game.GetFormFromFile(0x0000080A, "AwwwChim4Estrus.esp") as Faction
    If top == None || run <= 0 || ReadActorMark(who, loadNonce) != run
        Return
    EndIf
    Int rank = who.GetFactionRank(top)
    If rank >= 0 && rank < 8
        who.SetFactionRank(top, rank + 8)
    EndIf
EndFunction

Int Function ReadActorMark(Actor who, Int nonce)
    If who == None
        Return 0
    EndIf
    Faction commit = Game.GetFormFromFile(0x0000080A, "AwwwChim4Estrus.esp") as Faction
    If commit == None || !who.IsInFaction(commit)
        Return 0
    EndIf
    If ReadMarkerNumber(who, 0x00000801) != nonce
        Return 0
    EndIf
    Return ReadMarkerNumber(who, 0x00000806)
EndFunction

Function DropRun()
    If threadEndedSeen && !terminalAck && activeRun > 0
        ForgetOutcome(activeRun % stoppedRuns.Length, activeRun)
    ElseIf targetActor != None && targetThread >= 0 && !threadEndedSeen && earlyOutcome == 0
        RememberStop(-1)
    EndIf
    ClearRun()
    deferredCount = 0
    StartQueuedEncounter()
EndFunction

Function AbortRun()
    If targetActor != None && terminalMode == 0 && latestScene != "" && confirmedCount >= 0
        BeginTerminal(3)
    Else
        DropRun()
    EndIf
EndFunction
