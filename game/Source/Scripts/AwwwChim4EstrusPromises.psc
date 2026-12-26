Scriptname AwwwChim4EstrusPromises extends Quest

; The chooser only opens a request. A separate, named Confirm owns the decision.
Int epoch
Int phase
Actor companion
Cell room
ObjectReference doorway
String source
String operation
String topic
String ticket
String token
Float until
Int offeredMinute
Bool allowed
Bool declining

Event OnInit()
    ResetForLoad()
EndEvent

Function ResetForLoad()
    Clear()
    RegisterForModEvent("CHIM_InteractActionsReady", "OnReady")
    RegisterForModEvent("CHIM_Ready", "OnReady")
    RegisterForModEvent("CHIM_Plugin_awww_estrus_SettingsChanged", "OnSettings")
    RegisterForModEvent("CHIM_RouteAnswered", "OnRouteAnswered")
    RegisterForModEvent("CHIM_Confirmed", "OnConfirmed")
    Actions()
EndFunction

Event OnReady(String eventName, String data, Float number, Form sender)
    Actions()
EndEvent

Event OnSettings(String eventName, String data, Float number, Form sender)
    Clear()
    Actions()
EndEvent

Bool Function Enabled()
    Return CHIM_API.IsPluginEnabled("awww-estrus", "") && CHIM_API.GetPluginSettingBool("awww-estrus", "promises", False)
EndFunction

Function Actions()
    If Enabled()
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:agreement", "Consider a check-in tomorrow", 1, 2, 0.0, 0.0, True)
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:decline_agreement", "Review declining a proposed check-in before agreeing", 1, 2, 0.0, 0.0, True)
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:follow_up", "Check in together", 1, 2, 0.0, 0.0, True)
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:cancel_agreement", "Review ending a check-in", 1, 2, 0.0, 0.0, True)
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:task", "Review a separate CHIM task", 1, 2, 0.0, 0.0, True)
    Else
        CHIM_API.UnregisterInteractAction(Self, "awww_estrus:agreement")
        CHIM_API.UnregisterInteractAction(Self, "awww_estrus:decline_agreement")
        CHIM_API.UnregisterInteractAction(Self, "awww_estrus:follow_up")
        CHIM_API.UnregisterInteractAction(Self, "awww_estrus:cancel_agreement")
        CHIM_API.UnregisterInteractAction(Self, "awww_estrus:task")
    EndIf
EndFunction

Function Clear()
    epoch += 1
    phase = 0
    allowed = False
    declining = False
    offeredMinute = -1
    companion = None
    room = None
    doorway = None
    source = ""
    operation = ""
    token = ""
    ticket = ""
    topic = ""
    UnregisterForUpdate()
EndFunction

Function Finish(Int key, String message)
    If key == epoch
        Clear()
        If message != ""
            Debug.Notification(message)
        EndIf
    EndIf
EndFunction

Event OnUpdate()
    Int key = epoch
    Float left = until - Utility.GetCurrentRealTime()
    If phase > 0 && key == epoch
        If left > 0.0
            RegisterForSingleUpdate(left)
        Else
            Finish(key, "Check-in timed out. No automatic retry.")
        EndIf
    EndIf
EndEvent

String Function FileOf(Form place)
    Int ref = place.GetFormID()
    Int index = Math.LogicalAnd(Math.RightShift(ref, 24), 255)
    If index == 254
        Return Game.GetLightModName(Math.LogicalAnd(Math.RightShift(ref, 12), 4095))
    ElseIf index < 254
        Return Game.GetModName(index)
    EndIf
    Return ""
EndFunction

Bool Function Available(Actor who, Cell here)
    Return who && here && who.GetParentCell() == here && Game.GetFormEx(who.GetFormID()) == who && \
        who.Is3DLoaded() && !who.IsDisabled() && !who.IsDead() && !who.IsChild() && !who.IsInCombat() && \
        !who.IsUnconscious() && !who.IsBleedingOut() && who.GetSleepState() == 0 && !who.GetCurrentScene() && \
        who.GetActorValue("Invisibility") <= 0.0 && OActor.GetThreadID(who) < 0
EndFunction

Bool Function Together(Actor who, Cell here)
    Quest owner = Game.GetFormFromFile(0x800, "AwwwChim4Estrus.esp") as Quest
    If !Enabled() || !owner
        Return False
    EndIf
    AwwwChim4EstrusListener listener = owner.GetAlias(0) as AwwwChim4EstrusListener
    Actor player = Game.GetPlayer()
    Return listener && !listener.FieldBusy() && here && here.IsAttached() && here.IsInterior() && who != player && \
        Available(who, here) && Available(player, here) && FileOf(who) != "" && who.GetDistance(player) <= 384.0 && \
        who.HasLOS(player) && player.HasLOS(who) && !CHIM_API.IsLocked(who) && !CHIM_API.IsMouthBusy(who) && !CHIM_API.IsAnimationBusy(who) && \
        CHIM_API.GetHostilesNearPlayer(1024.0) == 0
EndFunction

; Limit any cell scan. Looking at a door makes no claim about where it leads or what is safe.
ObjectReference Function VisibleDoor(Actor who, Cell here)
    Actor player = Game.GetPlayer()
    Int count = here.GetNumRefs(29)
    Int index = 0
    While index < count && index < 32
        ObjectReference candidate = here.GetNthRef(index, 29)
        If candidate && candidate.GetParentCell() == here && candidate.Is3DLoaded() && !candidate.IsDisabled() && \
            (candidate.GetBaseObject() as Door) && candidate.GetDistance(player) <= 600.0 && candidate.GetDistance(who) <= 600.0 && \
            FileOf(candidate) != "" && who.HasLOS(candidate) && player.HasLOS(candidate)
            Return candidate
        EndIf
        index += 1
    EndWhile
    Return None
EndFunction

Bool Function Quiet(Actor who, Cell here)
    Int count = here.GetNumRefs(62)
    If count < 2 || count > 32
        Return False
    EndIf
    Bool playerSeen = False
    Bool companionSeen = False
    Int index = 0
    While index < count
        Actor other = here.GetNthRef(index, 62) as Actor
        If !other
            Return False
        ElseIf other == Game.GetPlayer()
            playerSeen = True
        ElseIf other == who
            companionSeen = True
        ElseIf !other.IsDead() && !other.IsDisabled()
            Return False
        EndIf
        index += 1
    EndWhile
    Return playerSeen && companionSeen
EndFunction

Bool Function Observe(Int key)
    Actor who = companion
    Cell here = room
    If key != epoch || !Together(who, here) || key != epoch || FileOf(here) != source
        Return False
    EndIf
    If operation == "follow_up"
        If topic == "door"
            Return doorway && VisibleDoor(who, here) == doorway && key == epoch
        ElseIf topic == "meeting"
            Return Quiet(who, here) && key == epoch
        EndIf
        Return False
    EndIf
    Return key == epoch
EndFunction

String Function OperationFor(String actionId)
    If actionId == "awww_estrus:agreement" || actionId == "awww_estrus:decline_agreement"
        Return "agreement"
    ElseIf actionId == "awww_estrus:follow_up"
        Return "follow_up"
    ElseIf actionId == "awww_estrus:cancel_agreement"
        Return "cancel_agreement"
    ElseIf actionId == "awww_estrus:task"
        Return "task"
    EndIf
    Return ""
EndFunction

Event OnChimInteractAction(String requestId, Int step, String actionId, ObjectReference target, Form itemBase, Float value)
    Int key = epoch
    If OperationFor(actionId) == "" || !CHIM_API.IsInteractActionPending(Self, requestId, step)
        Return
    EndIf
    Actor who = target as Actor
    Cell here = Game.GetPlayer().GetParentCell()
    If phase != 0 || itemBase || value != 0.0 || !Together(who, here) || FileOf(here) == ""
        CHIM_API.CompleteInteractAction(Self, requestId, step, "skipped", "No options opened.")
        Debug.Notification("Check in face to face indoors, out of danger.")
        Return
    EndIf
    If key != epoch || !CHIM_API.IsInteractActionPending(Self, requestId, step) || \
        !CHIM_API.CompleteInteractAction(Self, requestId, step, "succeeded", "Requested options only.") || key != epoch || phase != 0
        Return
    EndIf
    If Game.GetPlayer().GetParentCell() == here && key == epoch
        RequestOption(actionId, who)
    EndIf
EndEvent

; Shared with direct player controls. True means queued for review only.
Bool Function RequestOption(String actionId, Actor who)
    Int key = epoch
    String op = OperationFor(actionId)
    Cell here = Game.GetPlayer().GetParentCell()
    If op == "" || phase != 0 || !Together(who, here)
        Return False
    EndIf
    String roomFile = FileOf(here)
    ObjectReference seenDoor
    If op == "follow_up"
        seenDoor = VisibleDoor(who, here)
        If !Together(who, here)
            Return False
        EndIf
    EndIf
    If roomFile == "" || key != epoch || phase != 0
        Return False
    EndIf
    phase = 1
    companion = who
    room = here
    operation = op
    declining = actionId == "awww_estrus:decline_agreement"
    source = roomFile
    doorway = seenDoor
    Return Send(key, -1)
EndFunction

Bool Function Send(Int key, Int answer)
    If key != epoch || !companion || !room
        Return False
    EndIf
    Int doorId = 0
    If doorway
        doorId = doorway.GetFormID()
    EndIf
    String body = "{\"op\":\"" + operation + "\",\"ref\":" + companion.GetFormID() + ",\"cell\":" + room.GetFormID() + \
        ",\"source\":\"" + source + "\",\"door\":" + doorId + ",\"ticket\":\"" + ticket + "\",\"answer\":" + answer + "}"
    String nextToken = "check-in-" + key + "-" + phase + "-" + Utility.RandomInt(1, 2147483647)
    If key != epoch
        Return False
    EndIf
    token = nextToken
    until = Utility.GetCurrentRealTime() + 10.0
    RegisterForSingleUpdate(10.0)
    If key == epoch && CHIM_API.CallRoute("awww-estrus", "POST", "promises", "", body, nextToken)
        Return True
    EndIf
    Finish(key, "Could not send check-in request.")
    Return False
EndFunction

String Function Question()
    String name = companion.GetDisplayName()
    If StringUtil.GetLength(name) > 32
        name = StringUtil.Substring(name, 0, 32)
    EndIf
    String plan = "meet for a quiet check-in"
    If topic == "door"
        plan = "look over a doorway together"
    EndIf
    If operation == "agreement"
        If topic == "door"
            String place = room.GetName()
            If place != ""
                place = " (" + StringUtil.Substring(place, 0, 28) + ")"
            EndIf
            plan += " in this room" + place
        EndIf
        If declining
            Return name + " - decline the proposal to " + plan + "? Allow closes this proposal. Cancel leaves it open."
        EndIf
        Return name + " - " + plan + " in 24 to 72 game hours? Keep one reminder with this save."
    ElseIf operation == "task"
        Return name + " - add a CHIM task to " + plan + "? It can enter prompts and survives rewind, withdrawal and uninstall. Manage it in Tasks."
    ElseIf operation == "cancel_agreement"
        Return "End the check-in with " + name + "? A separate CHIM task would stay in Tasks."
    EndIf
    Return name + " - " + plan + " now? Stay in sight for two seconds. A successful check displays one field note."
EndFunction

; A plugin route carries the load ID but no game timestamp. Check CHIM's latest event against the calendar.
Bool Function ClockCurrent()
    Int now = Math.Floor(Utility.GetCurrentGameTime() * 1440.0)
    Return offeredMinute >= 0 && now >= offeredMinute - 1 && now <= offeredMinute + 15
EndFunction

; Interact can retain focus after the native step completes. Share the original route deadline.
Bool Function AwaitControls(Int key, String nonce)
    Int attempts = 0
    While CHIM_API.IsInputCaptured() || Utility.IsInMenuMode()
        If key != epoch || phase != 5 || nonce != ticket || !Enabled() || Utility.GetCurrentRealTime() >= until || attempts >= 40
            Return False
        EndIf
        If attempts == 0
            Debug.Notification("Close Interact to review your check-in.")
        EndIf
        Utility.WaitMenuMode(0.25)
        attempts += 1
    EndWhile
    Return key == epoch && phase == 5 && nonce == ticket && Utility.GetCurrentRealTime() < until
EndFunction

Event OnRouteAnswered(String eventName, String data, Float result, Form sender)
    Int key = epoch
    String received = CHIM_API.GetArgString(data, "token")
    If received == "" || received != token || (phase != 1 && phase != 4) || CHIM_API.GetArgString(data, "plugin_id") != "awww-estrus"
        Return
    EndIf
    String body = CHIM_API.GetArgString(data, "body")
    String status = CHIM_API.GetArgString(body, "status")
    If key != epoch || received != token
        Return
    EndIf
    token = ""
    If !Enabled() || Utility.GetCurrentRealTime() > until || result != 200.0 || CHIM_API.GetArgInt(data, "http_status", 0) != 200 || CHIM_API.GetArgInt(data, "route_status", 0) != 200
        Finish(key, "No check-in receipt. No automatic retry.")
        Return
    EndIf
    If phase == 1 && status == "ask"
        String kind = CHIM_API.GetArgString(body, "topic")
        String nonce = CHIM_API.GetArgString(body, "ticket")
        Int issued = CHIM_API.GetArgInt(body, "minute", -1)
        If (kind != "door" && kind != "meeting") || StringUtil.GetLength(nonce) != 32 || key != epoch || phase != 1
            Finish(key, "")
            Return
        EndIf
        offeredMinute = issued
        topic = kind
        ticket = nonce
        phase = 5
        If !AwaitControls(key, nonce)
            Finish(key, "Check-in choice expired. No change.")
            Return
        EndIf
        String prompt = Question()
        If !Observe(key)
            Finish(key, "Check the room and your line of sight.")
            Return
        EndIf
        If !ClockCurrent()
            Finish(key, "CHIM needs a recent game update. Speak to your companion first.")
            Return
        EndIf
        If key != epoch || phase != 5 || ticket != nonce || Utility.GetCurrentRealTime() >= until || \
            CHIM_API.IsInputCaptured() || Utility.IsInMenuMode() || !Enabled() || key != epoch
            Finish(key, "Check-in interrupted.")
            Return
        EndIf
        phase = 2
        token = "choice-" + nonce
        until = Utility.GetCurrentRealTime() + 34.0
        RegisterForSingleUpdate(34.0)
        If key != epoch || phase != 2 || ticket != nonce || !CHIM_API.Confirm(companion, prompt, token)
            Finish(key, "Check-in choice unavailable.")
        EndIf
    ElseIf key == epoch
        Report(key, status, CHIM_API.GetArgString(body, "task"))
    EndIf
EndEvent

Event OnConfirmed(String eventName, String answerToken, Float result, Form sender)
    Int key = epoch
    If phase != 2 || answerToken == "" || token != answerToken || sender != companion
        Return
    EndIf
    phase = 3
    token = ""
    ; Zero also means the native confirmation could not open. Only an explicit Allow can make a decision.
    If result != 1.0 || Utility.GetCurrentRealTime() > until || !Enabled()
        Finish(key, "")
        Return
    EndIf
    If operation == "follow_up"
        If !Observe(key)
            Finish(key, "A clear check-in needs a visible door or a quiet room.")
            Return
        EndIf
        Utility.Wait(2.0)
    EndIf
    If key != epoch || !ClockCurrent() || !Observe(key) || key != epoch || Utility.GetCurrentRealTime() > until
        Finish(key, "Check-in interrupted.")
        Return
    EndIf
    allowed = !declining
    phase = 4
    If declining
        Send(key, 0)
    Else
        Send(key, 1)
    EndIf
EndEvent

Function Report(Int key, String status, String task)
    If key != epoch
        Return
    EndIf
    String note = ""
    If phase == 4 && allowed && operation == "follow_up" && status == topic + "_note"
        If topic == "door"
            note = "Field note\n\nWe both had a view of the same door on two checks. Its far side is still untested."
        ElseIf topic == "meeting"
            note = "Field note\n\nWe met face to face in a quiet room."
        EndIf
        If task == "completed"
            note += "\n\nCHIM task marked complete."
        ElseIf task == "review"
            note += "\n\nCheck the separate task in CHIM. Completion unconfirmed."
        EndIf
        If note != "" && Observe(key) && key == epoch
            Clear()
            Debug.MessageBox(note)
        Else
            Finish(key, "")
        EndIf
    ElseIf phase == 4 && allowed && operation == "agreement" && status == "saved"
        Finish(key, "Check in together in 24 to 72 game hours.")
    ElseIf phase == 4 && allowed && operation == "cancel_agreement" && status == "closed" && task == "review"
        Finish(key, "Check-in closed. A separate task remains in CHIM.")
    ElseIf phase == 4 && allowed && operation == "cancel_agreement" && status == "closed"
        Finish(key, "Check-in closed.")
    ElseIf phase == 4 && declining && operation == "agreement" && status == "closed"
        Finish(key, "Proposal declined.")
    ElseIf status == "early"
        Finish(key, "The check-in is not due yet.")
    ElseIf status == "door_needed"
        Finish(key, "Both of you need a view of a door in the agreed room.")
    ElseIf status == "refresh"
        Finish(key, "Speak to your companion before trying again.")
    ElseIf phase == 4 && allowed && operation == "task" && status == "task_saved"
        Finish(key, "Task added to CHIM.")
    ElseIf status == "task_refused"
        Finish(key, "Check CHIM Tasks. No new task confirmed.")
    Else
        Finish(key, "No matching check-in available.")
    EndIf
EndFunction
