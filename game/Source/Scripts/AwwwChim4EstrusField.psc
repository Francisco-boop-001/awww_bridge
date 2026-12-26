Scriptname AwwwChim4EstrusField extends Quest

; One current observation, replaced on the next verified encounter or load.
Actor subject
Int encounter
Int epoch
Int sequence
Bool ended
Bool ready
Bool signalled
Int seconds
Int[] candidates
Actor[] witnesses

String awaiting
String routeToken
Float routeUntil

Cell room
Float originX
Float originY
Float originZ
Float expires
Bool departed
String question
String grant
Float answerUntil
Actor[] recipients

Event OnInit()
    ResetForLoad()
EndEvent

Function ResetForLoad()
    ClearObservation()
    RegisterForModEvent("CHIM_InteractActionsReady", "OnActionsReady")
    RegisterForModEvent("CHIM_RouteAnswered", "OnRouteAnswered")
    RegisterForModEvent("CHIM_Confirmed", "OnConfirmed")
    RegisterForModEvent("CHIM_Plugin_awww_estrus_control", "OnPanelControl")
    RegisterSignals()
EndFunction

Event OnActionsReady(String eventName, String data, Float number, Form sender)
    RegisterSignals()
EndEvent

Function RegisterSignals()
    If CHIM_API.IsPluginEnabled("awww-estrus", "")
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:keep_watch", "Signal that you are keeping watch", 1, 2, 0.0, 0.0, True)
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:give_space", "Signal that you will give some space", 1, 2, 0.0, 0.0, True)
    EndIf
EndFunction

Function ClearObservation()
    subject = None
    epoch = Utility.RandomInt(1, 2147483647)
    UnregisterForUpdate()
    encounter = 0
    ended = False
    ready = False
    signalled = False
    candidates = new Int[6]
    witnesses = new Actor[6]
    recipients = new Actor[6]
    routeToken = ""
    awaiting = ""
    room = None
    departed = False
    question = ""
    grant = ""
EndFunction

AwwwChim4EstrusListener Function Listener()
    Quest owner = Game.GetFormFromFile(0x800, "AwwwChim4Estrus.esp") as Quest
    If owner
        Return owner.GetAlias(0) as AwwwChim4EstrusListener
    EndIf
    Return None
EndFunction

Bool Function Bound(Int key)
    Actor who = subject
    Return who && CHIM_API.IsPluginEnabled("awww-estrus", "") && Game.GetFormEx(who.GetFormID()) == who && who == subject && key == epoch
EndFunction

Bool Function Current(Int key)
    AwwwChim4EstrusListener owner = Listener()
    Return Bound(key) && owner && owner.FieldMarked(subject, encounter) && key == epoch
EndFunction

Bool Function Active(Int key)
    AwwwChim4EstrusListener owner = Listener()
    Return ready && !ended && Bound(key) && owner && owner.FieldOwns(subject, encounter) && key == epoch && !ended
EndFunction

Bool Function Present(Actor who)
    Return who && Game.GetFormEx(who.GetFormID()) == who && who.Is3DLoaded() && !who.IsDisabled() && !who.IsDead() && !who.IsChild()
EndFunction

Bool Function Sees(Actor observer, Actor visible, Float radius)
    If observer == visible || !Present(observer) || !Present(visible)
        Return False
    EndIf
    Cell here = observer.GetParentCell()
    Return here && here == visible.GetParentCell() && observer.GetDistance(visible) <= radius && \
        observer.GetSleepState() == 0 && !observer.IsUnconscious() && !observer.IsBleedingOut() && \
        visible.GetActorValue("Invisibility") <= 0.0 && (!visible.IsSneaking() || visible.IsDetectedBy(observer)) && observer.HasLOS(visible)
EndFunction

Bool Function Send(Int key, String op, String extra = "", Bool expectReply = False)
    If !Current(key)
        Return False
    EndIf
    String body = "{\"op\":\"" + op + "\",\"ref\":" + subject.GetFormID() + ",\"run\":" + encounter + extra + "}"
    sequence += 1
    String token = "field-" + key + "-" + sequence
    If key != epoch
        Return False
    EndIf
    If (op == "watch" || op == "space" || op == "stayed" || op == "distance") && (ended || !ControlsFree())
        Return False
    EndIf
    If expectReply
        awaiting = op
        routeToken = token
        routeUntil = Utility.GetCurrentRealTime() + 8.0
    EndIf
    Bool queued = CHIM_API.CallRoute("awww-estrus", "POST", "field", "", body, token)
    If !queued && token == routeToken
        awaiting = ""
        routeToken = ""
    EndIf
    Return queued && key == epoch
EndFunction

Function Observe(Actor who, Int run)
    AwwwChim4EstrusListener owner = Listener()
    If !owner || !who || !owner.FieldOwns(who, run) || !Present(who)
        Return
    EndIf
    If who != subject || run != encounter
        ClearObservation()
        subject = who
        encounter = run
        Actor player = Game.GetPlayer()
        Cell here = who.GetParentCell()
        ; A first trusted position, not a trigger reference. Never upgrade a later pulse.
        If here && here.IsInterior() && Present(player) && player.GetParentCell() == here && player.GetDistance(who) <= 1024.0
            room = here
            originX = who.GetPositionX()
            originY = who.GetPositionY()
            originZ = who.GetPositionZ()
        EndIf
    EndIf
    Int key = epoch
    If ended
        Return
    ElseIf ready
        CheckWitnesses(key)
    ElseIf awaiting == "" || Utility.GetCurrentRealTime() > routeUntil
        Int cellId = 0
        If room
            cellId = room.GetFormID()
        EndIf
        Send(key, "begin", ",\"cell\":" + cellId, True)
    EndIf
EndFunction

Event OnRouteAnswered(String eventName, String data, Float status, Form sender)
    If routeToken == "" || CHIM_API.GetArgString(data, "plugin_id") != "awww-estrus"
        Return
    EndIf
    Int key = epoch
    String token = CHIM_API.GetArgString(data, "token")
    If token == "" || token != routeToken || !Current(key) || token != routeToken
        Return
    EndIf
    String op = awaiting
    awaiting = ""
    routeToken = ""
    If status != 200.0 || CHIM_API.GetArgInt(data, "http_status", 0) != 200 || \
        CHIM_API.GetArgInt(data, "route_status", 0) != 200 || CHIM_API.GetArgBool(data, "truncated", False) || \
        Utility.GetCurrentRealTime() > routeUntil
        If op == "left" && key == epoch
            ClearObservation()
        EndIf
        Return
    EndIf
    String body = CHIM_API.GetArgString(data, "body")
    If CHIM_API.GetArgInt(body, "ok", 0) != 1
        If key == epoch && ended
            ClearObservation()
        EndIf
        Return
    EndIf
    If op == "begin" && key == epoch && !ended
        seconds = CHIM_API.GetArgInt(body, "seconds", 3)
        If seconds < 1 || seconds > 10
            seconds = 3
        EndIf
        Int index = 0
        While index < candidates.Length && key == epoch
            Int ref = CHIM_API.GetArgInt(body, "w" + index, 0)
            ; Only placed witnesses. FE light references are signed too.
            If (ref > 0 || ref < -16777216) && ref != subject.GetFormID() && ref != Game.GetPlayer().GetFormID() && candidates.Find(ref) < 0
                candidates[index] = ref
            EndIf
            index += 1
        EndWhile
        If key == epoch && !ended
            ready = True
            CheckWitnesses(key)
        EndIf
    ElseIf op == "left" && key == epoch && ended
        departed = True
    ElseIf op == "return" && key == epoch && ended
        OfferWarning(key, CHIM_API.GetArgString(body, "grant"))
    EndIf
EndEvent

; Candidate membership alone never proves a sighting. Retry the unseen on fresh pulses.
Function CheckWitnesses(Int key)
    Int index = 0
    While index < candidates.Length && key == epoch && !ended
        Int ref = candidates[index]
        If ref != 0 && witnesses[index] == None
            Actor witness = Game.GetFormEx(ref) as Actor
            If witness && witness.GetFormID() == ref && Sees(witness, subject, 1024.0) && Active(key)
                If Send(key, "seen", ",\"observer\":" + ref)
                    witnesses[index] = witness
                EndIf
            EndIf
        EndIf
        index += 1
    EndWhile
EndFunction

; Called only at the listener's verified tagged stop. Never infer release from a timer.
Function Stopped(Actor who, Int run)
    Int key = epoch
    Float deadline = Utility.GetCurrentRealTime() + 1.0
    If who != subject || run != encounter || ended || !Current(key) || ended
        Return
    EndIf
    If !ready
        ClearObservation()
        Return
    EndIf
    ended = True
    Int index = 0
    While index < witnesses.Length && key == epoch && Utility.GetCurrentRealTime() <= deadline
        Actor witness = witnesses[index]
        If witness && Sees(witness, who, 1024.0) && Utility.GetCurrentRealTime() <= deadline
            Send(key, "saw_stop", ",\"observer\":" + candidates[index])
        EndIf
        index += 1
    EndWhile
    Int minutes = CHIM_API.GetPluginSettingInt("awww-estrus", "aftermath", 0)
    If room && minutes > 0 && minutes <= 60 && key == epoch
        expires = Utility.GetCurrentRealTime() + 60.0 * minutes
        RegisterForSingleUpdate(2.0)
    ElseIf key == epoch
        ClearObservation()
    EndIf
EndFunction

Event OnChimInteractAction(String requestId, Int step, String actionId, ObjectReference target, Form itemBase, Float value)
    If !CHIM_API.IsInteractActionPending(Self, requestId, step)
        Return
    EndIf
    Int key = epoch
    Actor who = target as Actor
    Actor player = Game.GetPlayer()
    Bool watch = actionId == "awww_estrus:keep_watch"
    If (!watch && actionId != "awww_estrus:give_space") || itemBase || value != 0.0 || !who || \
        who != subject || signalled || !Active(key) || !Sees(who, player, 512.0) || !Sees(player, who, 512.0)
        CHIM_API.CompleteInteractAction(Self, requestId, step, "failed", "No clear exchange of signals.")
        Return
    EndIf
    Cell here = who.GetParentCell()
    If !Active(key) || signalled || !here || here != who.GetParentCell() || !Sees(player, who, 512.0) || !Sees(who, player, 512.0)
        CHIM_API.CompleteInteractAction(Self, requestId, step, "unknown", "The signal could not be verified.")
        Return
    EndIf
    If !CHIM_API.IsInteractActionPending(Self, requestId, step) || key != epoch || ended
        Return
    EndIf
    ; Close the planner step first. Interact keeps keyboard focus on its result screen.
    If !CHIM_API.CompleteInteractAction(Self, requestId, step, "succeeded", "Signal requested. Close Interact to give it.") || !Active(key)
        Return
    EndIf
    StartSignal(key, who, player, here, watch)
EndEvent

Event OnPanelControl(String eventName, String data, Float number, Form sender)
    Int key = epoch
    String op = CHIM_API.GetArgString(data, "op")
    If key != epoch || !CHIM_API.IsPluginEnabled("awww-estrus", "")
        Return
    EndIf
    If op == "keep_watch" || op == "give_space"
        Actor who = subject
        If !who || CHIM_API.GetArgInt(data, "ref", 0) != who.GetFormID() || CHIM_API.GetArgInt(data, "run", 0) != encounter || !Active(key) || signalled
            Return
        EndIf
        StartSignal(key, who, Game.GetPlayer(), who.GetParentCell(), op == "keep_watch")
        Return
    EndIf
    Bool practice = op == "drill_mark" || op == "drill_stop"
    If !practice && op != "agreement" && op != "decline_agreement" && op != "cancel_agreement" && op != "task" && op != "follow_up"
        Return
    EndIf
    Float deadline = Utility.GetCurrentRealTime() + 8.0
    Cell here = Game.GetPlayer().GetParentCell()
    While !ControlsFree() && key == epoch && Utility.GetCurrentRealTime() < deadline
        Utility.WaitMenuMode(0.20)
    EndWhile
    If key != epoch || !here || !ControlsFree() || Utility.GetCurrentRealTime() >= deadline
        Return
    EndIf
    ; Reticle queries during the menu can refer to the previous selection.
    Utility.WaitMenuMode(0.25)
    ObjectReference target = Game.GetCurrentCrosshairRef()
    Utility.WaitMenuMode(0.35)
    If key != epoch || !ControlsFree() || Utility.GetCurrentRealTime() >= deadline || here != Game.GetPlayer().GetParentCell() || !CHIM_API.IsPluginEnabled("awww-estrus", "")
        Return
    EndIf
    If !target || target != Game.GetCurrentCrosshairRef()
        Debug.Notification("Keep the crosshair on one target as Actions closes.")
        Return
    EndIf
    If practice
        AwwwChim4EstrusRehearsal drill = Game.GetFormFromFile(0x80C, "AwwwChim4Estrus.esp") as AwwwChim4EstrusRehearsal
        If drill && key == epoch
            drill.PanelPractice(op, CHIM_API.GetArgString(data, "key"), target)
        EndIf
    Else
        AwwwChim4EstrusPromises book = Game.GetFormFromFile(0x80D, "AwwwChim4Estrus.esp") as AwwwChim4EstrusPromises
        If !book || key != epoch || !book.RequestOption("awww_estrus:" + op, target as Actor)
            Debug.Notification("Look at your companion indoors, nearby and out of danger.")
        EndIf
    EndIf
EndEvent

Function StartSignal(Int key, Actor who, Actor player, Cell here, Bool watch)
    If signalled || key != epoch || ended
        Return
    EndIf
    signalled = True
    If !ObserveSignal(key, who, player, here, watch) && key == epoch && !ended
        ; No initial observation was sent. A new request may try again.
        signalled = False
    EndIf
EndFunction

Bool Function ControlsFree()
    Return !CHIM_API.IsInputCaptured() && !Utility.IsInMenuMode()
EndFunction

Bool Function SamePlace(Int key, Actor who, Actor player, Cell here)
    Return key == epoch && !ended && who == subject && who.GetParentCell() == here && player.GetParentCell() == here && Bound(key)
EndFunction

Bool Function ObserveSignal(Int key, Actor who, Actor player, Cell here, Bool watch)
    ; An accepted step is an intention. Start both the movement baseline and the
    ; server's follow-up clock only after the player can actually move again.
    Float deadline = Utility.GetCurrentRealTime() + 15.0
    While !ControlsFree()
        If Utility.GetCurrentRealTime() >= deadline || !SamePlace(key, who, player, here)
            Return False
        EndIf
        Utility.WaitMenuMode(0.25)
    EndWhile
    If !SamePlace(key, who, player, here) || !Active(key) || !Sees(player, who, 512.0) || !Sees(who, player, 512.0) || !ControlsFree()
        Return False
    EndIf
    Float x = who.GetPositionX()
    Float y = who.GetPositionY()
    Float z = who.GetPositionZ()
    Float initial = who.GetDistance(player)
    String op = "space"
    If watch
        op = "watch"
    EndIf
    If Utility.GetCurrentRealTime() >= deadline || !Send(key, op)
        Return False
    EndIf

    ; Never count a pause or a recaptured keyboard as a choice to stay nearby.
    Float due = Utility.GetCurrentRealTime() + seconds
    While Utility.GetCurrentRealTime() < due
        Utility.WaitMenuMode(0.25)
        If !ControlsFree() || !SamePlace(key, who, player, here)
            Return True
        EndIf
    EndWhile
    If !Active(key) || !Sees(who, player, 1024.0) || !SamePlace(key, who, player, here) || Utility.GetCurrentRealTime() > due + 2.0
        Return True
    EndIf
    If watch
        If who.GetDistance(player) <= 512.0
            Send(key, "stayed")
        EndIf
    Else
        ; The NPC being moved by a scene does not prove the player stepped back.
        Float threshold = initial + 128.0
        If who.GetDistance(player) >= threshold && SquaredDistance(player, x, y, z) >= threshold * threshold
            Send(key, "distance")
        EndIf
    EndIf
    Return True
EndFunction

Float Function SquaredDistance(Actor who, Float x, Float y, Float z)
    Float dx = who.GetPositionX() - x
    Float dy = who.GetPositionY() - y
    Float dz = who.GetPositionZ() - z
    Return dx * dx + dy * dy + dz * dz
EndFunction

; Confirm a joint departure outside the captured interior, then the same area,
; never just the same type of scene or a similar-looking interior.
Bool Function AtOrigin(Int key)
    Actor player = Game.GetPlayer()
    AwwwChim4EstrusListener owner = Listener()
    Return ended && room && Bound(key) && owner && !owner.FieldBusy() && \
        Present(player) && Present(subject) && player.GetParentCell() == room && subject.GetParentCell() == room && \
        SquaredDistance(player, originX, originY, originZ) <= 262144.0 && \
        SquaredDistance(subject, originX, originY, originZ) <= 262144.0 && \
        Sees(subject, player, 1024.0) && !player.IsInCombat() && !subject.IsInCombat() && \
        !subject.IsInDialogueWithPlayer() && !player.GetDialogueTarget() && !CHIM_API.IsMouthBusy(subject) && \
        !CHIM_API.IsLocked(subject) && !CHIM_API.IsAnimationBusy(subject) && \
        CHIM_API.GetPluginSettingInt("awww-estrus", "aftermath", 0) > 0 && Utility.GetCurrentRealTime() < expires && Current(key)
EndFunction

Event OnUpdate()
    Int key = epoch
    Float now = Utility.GetCurrentRealTime()
    If !ended || !room
        Return
    EndIf
    If now >= expires || !Bound(key) || CHIM_API.GetPluginSettingInt("awww-estrus", "aftermath", 0) <= 0
        If key == epoch
            ClearObservation()
        EndIf
        Return
    EndIf
    If now > routeUntil
        If awaiting == "left"
            ClearObservation()
            Return
        EndIf
        awaiting = ""
        routeToken = ""
    EndIf
    If now > answerUntil
        question = ""
        grant = ""
    EndIf
    If awaiting == "" && question == "" && !Utility.IsInMenuMode()
        Actor player = Game.GetPlayer()
        If departed
            If !CHIM_API.IsInputCaptured() && AtOrigin(key)
                departed = False
                Send(key, "return", ",\"cell\":" + room.GetFormID(), True)
            EndIf
        ElseIf Present(player) && Present(subject)
            Cell here = player.GetParentCell()
            If here && here != room && subject.GetParentCell() == here && player.GetDistance(subject) <= 1024.0
                ; Never flood the shared CHIM request queue when the route is offline.
                If !Send(key, "left", ",\"cell\":" + room.GetFormID(), True) && key == epoch
                    ClearObservation()
                    Return
                EndIf
            EndIf
        EndIf
    EndIf
    If key == epoch && room
        RegisterForSingleUpdate(2.0)
    EndIf
EndEvent

Bool Function ValidGrant(String value)
    If StringUtil.GetLength(value) != 16
        Return False
    EndIf
    Int index = 0
    While index < 16
        If StringUtil.Find("0123456789abcdef", StringUtil.GetNthChar(value, index)) < 0
            Return False
        EndIf
        index += 1
    EndWhile
    Return True
EndFunction

Function OfferWarning(Int key, String ticket)
    If !ValidGrant(ticket) || !AtOrigin(key) || !ControlsFree()
        Return
    EndIf
    ; Consent applies only to this set. No late arrival inherits it.
    Actor[] here = new Actor[6]
    Bool canSignal = False
    Int index = 0
    While index < witnesses.Length && key == epoch
        Actor witness = witnesses[index]
        If witness && Sees(witness, Game.GetPlayer(), 1024.0)
            here[index] = witness
            canSignal = True
        EndIf
        index += 1
    EndWhile
    String text = "This area looks familiar. Watch your footing. The exact danger and any safe route are unknown. "
    If canSignal
        text += "Signal caution to nearby companions who saw the danger here?"
    Else
        text += "Acknowledge this private reminder?"
    EndIf
    If !AtOrigin(key)
        Return
    EndIf
    recipients = here
    grant = ticket
    answerUntil = Utility.GetCurrentRealTime() + 30.0
    String token = "field-cue-" + key + "-" + sequence
    question = token
    If (!ControlsFree() || !CHIM_API.Confirm(subject, text, token)) && question == token
        question = ""
        grant = ""
    EndIf
EndFunction

Event OnConfirmed(String eventName, String token, Float result, Form sender)
    If token == "" || token != question || sender != subject
        Return
    EndIf
    Int key = epoch
    String ticket = grant
    question = ""
    grant = ""
    ; Native answer 0 can also mean refusal before opening. Only Allow proves display.
    If result != 1.0 || Utility.GetCurrentRealTime() > answerUntil || !AtOrigin(key)
        Return
    EndIf
    String extra = ",\"cell\":" + room.GetFormID() + ",\"grant\":\"" + ticket + "\""
    If Send(key, "displayed", extra)
        Int index = 0
        While index < recipients.Length && key == epoch
            Actor witness = recipients[index]
            If witness && Sees(witness, Game.GetPlayer(), 1024.0) && AtOrigin(key)
                Send(key, "share", extra + ",\"observer\":" + candidates[index])
            EndIf
            index += 1
        EndWhile
    EndIf
    If key == epoch
        ClearObservation()
    EndIf
EndEvent
