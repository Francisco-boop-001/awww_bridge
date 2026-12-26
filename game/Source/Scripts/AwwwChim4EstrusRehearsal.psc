Scriptname AwwwChim4EstrusRehearsal extends Quest

; One same-load agreement. The alias calls ResetForLoad and InterruptPractice.
Actor teacher
Actor walker
Cell room
ObjectReference point
Float pointX
Float pointY
Float pointZ
String agreement
String phase
Float expires
String walk
Bool permitted
Float permitUntil
Float walkUntil
Float pollAt
Float secondAt
Float sendSecondAt
Int sampleCount
Int firstVisible
Int secondVisible
Bool savedPair

Actor candidate
Actor guide
String proposal
String choice
String question
String waitingPrompt
Cell promptRoom
Float answerUntil
String pending
String routeToken
Float routeUntil
Int epoch
Int sequence

Event OnInit()
    ResetForLoad()
EndEvent

Function ResetForLoad()
    ForgetPlan()
    epoch = Utility.RandomInt(1, 2147483647)
    sequence = 0
    RegisterForModEvent("CHIM_InteractActionsReady", "OnActionsReady")
    RegisterForModEvent("CHIM_Ready", "OnActionsReady")
    RegisterForModEvent("CHIM_RouteAnswered", "OnRouteAnswered")
    RegisterForModEvent("CHIM_Confirmed", "OnConfirmed")
    RegisterChoices()
EndFunction

Event OnActionsReady(String eventName, String text, Float number, Form sender)
    RegisterChoices()
EndEvent

Function RegisterChoices()
    If CHIM_API.IsPluginEnabled("awww-estrus", "")
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:drill_mark", "Mark this meeting point for a practice walk", 4, 2, 0.0, 0.0, True)
        CHIM_API.RegisterInteractAction(Self, "awww_estrus:drill_stop", "End our rendezvous practice", 1, 2, 0.0, 0.0, True)
    EndIf
EndFunction

Function ForgetProposal()
    candidate = None
    guide = None
    proposal = ""
    choice = ""
    question = ""
    waitingPrompt = ""
    promptRoom = None
EndFunction

Function ForgetPlan()
    UnregisterForUpdate()
    ForgetProposal()
    agreement = ""
    phase = ""
    walk = ""
    permitted = False
    sampleCount = 0
    savedPair = False
    teacher = None
    walker = None
    point = None
    room = None
    pending = ""
    routeToken = ""
EndFunction

String Function NextToken()
    sequence += 1
    Return "drill-" + epoch + "-" + sequence
EndFunction

AwwwChim4EstrusRehearsal Function Owner() Global
    Return Game.GetFormFromFile(0x80C, "AwwwChim4Estrus.esp") as AwwwChim4EstrusRehearsal
EndFunction

Bool Function IdleField()
    Quest bridge = Game.GetFormFromFile(0x800, "AwwwChim4Estrus.esp") as Quest
    If !bridge || !CHIM_API.IsPluginEnabled("awww-estrus", "")
        Return False
    EndIf
    AwwwChim4EstrusListener listener = bridge.GetAlias(0) as AwwwChim4EstrusListener
    If !listener || !listener.CanOperate() || listener.FieldBusy()
        Return False
    EndIf
    Actor player = Game.GetPlayer()
    Return player && !player.IsInCombat() && !player.IsDead() && OActor.GetThreadID(player) < 0 && CHIM_API.GetHostilesNearPlayer(1600.0) == 0
EndFunction

Bool Function Stable(Form obj)
    Return obj && Math.LogicalAnd(obj.GetFormID(), 0xFF000000) != 0xFF000000 && Game.GetFormEx(obj.GetFormID()) == obj
EndFunction

Bool Function Present(Actor who)
    Actor player = Game.GetPlayer()
    Return who && who != player && Stable(who) && !who.IsChild() && !who.IsDead() && !who.IsDisabled() \
        && who.Is3DLoaded() && who.GetParentCell() && who.GetParentCell() == player.GetParentCell() && who.GetDistance(player) <= 4096.0
EndFunction

Bool Function Free(Actor who)
    Return Present(who) && !who.IsInCombat() && !who.IsOnMount() && !who.GetCurrentScene() && !who.IsBleedingOut() && !who.IsUnconscious() \
        && who.GetSleepState() == 0 && who.GetSitState() == 0 && who.GetAV("WaitingForPlayer") <= 0.0 \
        && OActor.GetThreadID(who) < 0 && !CHIM_API.IsLocked(who) && !CHIM_API.IsAnimationBusy(who) && !CHIM_API.IsMouthBusy(who)
EndFunction

Bool Function Landmark(ObjectReference obj)
    If !Stable(obj) || !obj.Is3DLoaded() || obj.IsDisabled() || obj.GetParentCell() != Game.GetPlayer().GetParentCell()
        Return False
    EndIf
    Form base = obj.GetBaseObject()
    ; Do not select a door, a movable light, an actor, a trigger or a loose inventory item.
    Return (base as Static) != None || (base as Furniture) != None || (base as Container) != None
EndFunction

Bool Function SamePoint()
    Return room && Game.GetPlayer().GetParentCell() == room && Landmark(point) \
        && Math.Abs(point.GetPositionX() - pointX) < 16.0 && Math.Abs(point.GetPositionY() - pointY) < 16.0 \
        && Math.Abs(point.GetPositionZ() - pointZ) < 16.0
EndFunction

Bool Function ReadyToTry()
    If !IdleField() || !Free(walker) || !SamePoint() || Utility.GetCurrentRealTime() >= expires
        Return False
    EndIf
    If walker != teacher && (!Free(teacher) || !teacher.HasLOS(walker) || !walker.HasLOS(teacher))
        Return False
    EndIf
    Float distance = walker.GetDistance(point)
    Return distance > 320.0 && distance <= 4096.0
EndFunction

String Function LandmarkName(ObjectReference obj)
    String label = obj.GetDisplayName()
    If label == ""
        label = "the selected landmark"
    EndIf
    Return label + " (#" + obj.GetFormID() + ")"
EndFunction

Bool Function ValidKey(String key)
    If StringUtil.GetLength(key) != 32
        Return False
    EndIf
    Int i = 0
    While i < 32
        If StringUtil.Find("0123456789abcdef", StringUtil.GetNthChar(key, i)) < 0
            Return False
        EndIf
        i += 1
    EndWhile
    Return True
EndFunction

; Ordinary dialogue only. A completed request here means the proposal was passed on, never that a walk ran.
Function OnChimAction(String requestId, String actionName, Actor who, ObjectReference target, Float value, String argsJson) Global
    AwwwChim4EstrusRehearsal drill = Owner()
    If actionName != "Rendezvous" || !drill || !who || target || value != 0.0
        CHIM_API.CompleteRequest(requestId, "skipped", "No rehearsal proposed.")
        Return
    EndIf
    drill.Consider(requestId, who, argsJson)
EndFunction

Function Consider(String requestId, Actor who, String args)
    String ticket = CHIM_API.GetArgString(args, "drill_key")
    String decision = CHIM_API.GetArgString(args, "choice")
    Int guideRef = CHIM_API.GetArgString(args, "drill_guide") as Int
    If !ValidKey(ticket) || (CHIM_API.GetArgString(args, "drill_ref") as Int) != who.GetFormID() || !Present(who)
        CHIM_API.CompleteRequest(requestId, "skipped", "No matching companion proposal.")
        Return
    EndIf
    If decision == "withdraw"
        If CHIM_API.CompleteRequest(requestId, "succeeded", "Withdrew the practice proposal.")
            ; The offer ticket binds the decision even if an earlier route answer was lost.
            String withdrawal = "{\"op\":\"accept\",\"ticket\":\"" + ticket + "\",\"ref\":" + who.GetFormID() + ",\"cell\":" + who.GetParentCell().GetFormID() + "}"
            CHIM_API.CallRoute("awww-estrus", "POST", "practice", "", withdrawal, NextToken())
            If who == walker || who == teacher
                StopPractice()
            EndIf
        EndIf
        Return
    EndIf
    If !IdleField() || !who.HasLOS(Game.GetPlayer()) || question != "" || pending != "" || walk != ""
        CHIM_API.CompleteRequest(requestId, "skipped", "The exercise cannot start here.")
        Return
    EndIf
    Actor leader = Game.GetFormEx(guideRef) as Actor
    String prompt = ""
    If decision == "offer" && who == leader
        prompt = "Choose a meeting point with " + who.GetDisplayName() + "? You can approve one practice walk later."
    ElseIf decision == "revise" && who == teacher && who == leader
        prompt = "Discard the old route and choose a new point with " + who.GetDisplayName() + "?"
    ElseIf teacher == leader && SamePoint() && (CHIM_API.GetArgString(args, "drill_spot") as Int) == point.GetFormID()
        If decision == "teach" && who == teacher && phase == "confirmed"
            prompt = "Let " + who.GetDisplayName() + " teach only the route to " + LandmarkName(point) + " to a willing companion?"
        ElseIf decision == "demonstrate" && phase == "teach" && who != teacher && Free(teacher) && teacher.HasLOS(who) && who.HasLOS(teacher)
            prompt = "Let " + who.GetDisplayName() + " try " + teacher.GetDisplayName() + "'s route to " + LandmarkName(point) + "? You approve the walk separately."
        EndIf
    EndIf
    If prompt == ""
        CHIM_API.CompleteRequest(requestId, "skipped", "That exercise is no longer available.")
        Return
    EndIf
    If !CHIM_API.CompleteRequest(requestId, "succeeded", "Proposed a rendezvous exercise. No walk yet.")
        Return
    EndIf
    candidate = who
    guide = leader
    choice = decision
    proposal = ticket
    AskPlayer(who, prompt)
EndFunction

Function AskPlayer(Actor who, String prompt)
    question = NextToken()
    waitingPrompt = prompt
    promptRoom = who.GetParentCell()
    ; Both the 42 s mark lease and the 50 s proposal lease include this wait.
    answerUntil = Utility.GetCurrentRealTime() + 31.0
    TryPrompt()
EndFunction

Function TryPrompt()
    String token = question
    Actor who = candidate
    If proposal == ""
        who = walker
    EndIf
    If token == "" || waitingPrompt == ""
        Return
    EndIf
    If Utility.GetCurrentRealTime() >= answerUntil || !IdleField() || !Present(who) || who.GetParentCell() != promptRoom
        If token == question
            Decline()
        EndIf
        Return
    EndIf
    ; A successful Interact step can still own the UI until the player closes it.
    If Utility.IsInMenuMode() || CHIM_API.IsInputCaptured() || CHIM_API.IsMouthBusy(who) || CHIM_API.IsLocked(who)
        RegisterForSingleUpdate(0.25)
        Return
    EndIf
    Bool valid = False
    If proposal != ""
        valid = Free(candidate) && candidate.HasLOS(Game.GetPlayer()) && Free(guide)
        If choice == "teach" || choice == "demonstrate"
            valid = valid && SamePoint() && (candidate == guide || (candidate.HasLOS(guide) && guide.HasLOS(candidate)))
        EndIf
    ElseIf walk != "" && phase == "confirm"
        valid = ReadyToTry()
    EndIf
    If token != question || waitingPrompt == ""
        Return
    EndIf
    String message = waitingPrompt
    waitingPrompt = ""
    If !valid || Utility.GetCurrentRealTime() >= answerUntil || !CHIM_API.Confirm(who, message, token)
        If token == question
            Decline()
        EndIf
        Return
    EndIf
    RegisterForSingleUpdate(1.0)
EndFunction

Function Decline()
    If proposal != "" && candidate
        String b = "{\"op\":\"decline\",\"ticket\":\"" + proposal + "\",\"ref\":" + candidate.GetFormID() + "}"
        CHIM_API.CallRoute("awww-estrus", "POST", "practice", "", b, NextToken())
        ForgetProposal()
    ElseIf walk != ""
        InterruptPractice()
    EndIf
EndFunction

Event OnConfirmed(String eventName, String token, Float result, Form sender)
    If token == "" || token != question || waitingPrompt != ""
        Return
    EndIf
    question = ""
    If result != 1.0 || Utility.GetCurrentRealTime() >= answerUntil || !IdleField() || Game.GetPlayer().GetParentCell() != promptRoom
        Decline()
        Return
    EndIf
    If proposal != ""
        If !Free(candidate) || !candidate.HasLOS(Game.GetPlayer()) || !Free(guide)
            Decline()
            Return
        EndIf
        If (choice == "teach" || choice == "demonstrate") && (!SamePoint() || (candidate != guide && (!candidate.HasLOS(guide) || !guide.HasLOS(candidate))))
            Decline()
            Return
        EndIf
        Send("accept", ",\"ticket\":\"" + proposal + "\",\"ref\":" + candidate.GetFormID() + ",\"cell\":" + candidate.GetParentCell().GetFormID())
    ElseIf walk != "" && phase == "confirm"
        If !ReadyToTry()
            InterruptPractice()
            Return
        EndIf
        phase = "go"
        sampleCount = 0
        savedPair = False
        permitted = False
        permitUntil = Utility.GetCurrentRealTime() + 10.0
        walkUntil = Utility.GetCurrentRealTime() + 55.0
        Send("go", Fields())
    EndIf
EndEvent

; A script may rewind to a previous top-level checkpoint. The whole approach is inside this guarded branch.
Bool Function CanWalk(Actor who, ObjectReference destination, String token) Global
    AwwwChim4EstrusRehearsal drill = Owner()
    Return drill && drill.TakePermit(who, destination, token)
EndFunction

Bool Function TakePermit(Actor who, ObjectReference destination, String token)
    If token == "" || token != walk || who != walker || destination != point || permitted || (phase != "go" && phase != "walking")
        Return False
    EndIf
    If !ReadyToTry() || Utility.GetCurrentRealTime() >= permitUntil || token != walk
        Return False
    EndIf
    permitted = True
    Return True
EndFunction

Event OnChimInteractAction(String requestId, Int step, String actionId, ObjectReference target, Form itemBase, Float value)
    Bool stopping = actionId == "awww_estrus:drill_stop"
    If !stopping && actionId != "awww_estrus:drill_mark"
        Return
    EndIf
    If !CHIM_API.IsInteractActionPending(Self, requestId, step)
        Return
    EndIf
    If !target || itemBase || value != 0.0 || agreement == "" || !CHIM_API.IsPluginEnabled("awww-estrus", "")
        CHIM_API.CompleteInteractAction(Self, requestId, step, "skipped", "No matching practice agreement.")
        Debug.Notification("Ask a companion to propose a rendezvous first.")
        Return
    EndIf
    If stopping
        If target != teacher && target != walker
            CHIM_API.CompleteInteractAction(Self, requestId, step, "skipped", "No practice with that companion.")
        ElseIf CHIM_API.CompleteInteractAction(Self, requestId, step, "succeeded", "Abandoned this exercise.")
            StopPractice()
        EndIf
        Return
    EndIf
    String original = agreement
    If !CanMark(target) || agreement != original || !CHIM_API.IsInteractActionPending(Self, requestId, step)
        CHIM_API.CompleteInteractAction(Self, requestId, step, "skipped", "No landmark needed or available here.")
        Return
    EndIf
    If CHIM_API.CompleteInteractAction(Self, requestId, step, "succeeded", "Point selected. Close Interact to confirm the walk.")
        MarkPoint(original, target)
    EndIf
EndEvent

Function PanelPractice(String op, String key, ObjectReference target)
    If !ValidKey(key) || !CHIM_API.IsPluginEnabled("awww-estrus", "")
        Return
    EndIf
    ; When both an acceptance reply and its cancellation disappeared, only the
    ; server knows the key. It checks this exact participant. Never import the plan.
    If op == "drill_stop" && agreement == ""
        Actor participant = target as Actor
        If Present(participant) && pending == "" && proposal == "" && question == "" && walk == "" && agreement == ""
            Debug.Notification("Checking the earlier practice agreement.")
            Send("cancel", ",\"key\":\"" + key + "\",\"ref\":" + participant.GetFormID())
        Else
            Debug.Notification("Look at your practice companion and try again.")
        EndIf
        Return
    EndIf
    If key != agreement
        Return
    EndIf
    If op == "drill_stop"
        If target && (target == teacher || target == walker)
            StopPractice()
        Else
            Debug.Notification("Look at the companion who agreed to practice.")
        EndIf
    ElseIf op == "drill_mark" && CanMark(target)
        MarkPoint(key, target)
    EndIf
EndFunction

Bool Function CanMark(ObjectReference target)
    If (phase != "mark" && phase != "back" && phase != "demo") || pending != "" || question != "" || walk != ""
        Debug.Notification("Try a different spot by agreement, or leave together and return to retest.")
        Return False
    EndIf
    If !Landmark(target) || target.GetParentCell() != room || (point && (target != point || !SamePoint()))
        Debug.Notification("Choose fixed scenery, a container or furniture in the agreed area.")
        Return False
    EndIf
    If !IdleField() || !Free(walker) || walker.GetDistance(target) <= 320.0 || walker.GetDistance(target) > 4096.0
        Debug.Notification("Choose a calm moment and leave your companion some distance to walk.")
        Return False
    EndIf
    Return True
EndFunction

Function MarkPoint(String key, ObjectReference target)
    If key == "" || key != agreement || pending != "" || question != "" || walk != ""
        Return
    EndIf
    If !point
        point = target
        pointX = target.GetPositionX()
        pointY = target.GetPositionY()
        pointZ = target.GetPositionZ()
    EndIf
    Send("mark", Fields())
EndFunction

String Function Fields()
    Return ",\"key\":\"" + agreement + "\",\"ref\":" + walker.GetFormID() + ",\"cell\":" + walker.GetParentCell().GetFormID() + \
        ",\"spot\":" + point.GetFormID() + ",\"walk\":\"" + walk + "\""
EndFunction

Function CancelKey(String key, Actor who)
    If key != "" && who
        String b = "{\"op\":\"cancel\",\"key\":\"" + key + "\",\"ref\":" + who.GetFormID() + "}"
        CHIM_API.CallRoute("awww-estrus", "POST", "practice", "", b, NextToken())
    EndIf
EndFunction

Function ReleaseKeys()
    ; On a lost revision acknowledgement either key may be the one the server committed.
    If proposal != agreement
        CancelKey(proposal, candidate)
    EndIf
    CancelKey(agreement, walker)
    ForgetPlan()
EndFunction

Function StopPractice()
    ReleaseKeys()
    Debug.Notification("Practice stopped here. A step underway may finish. Server cancellation unconfirmed.")
EndFunction

Function InterruptPractice()
    ; Invalidate the game permit first. Never clear an order owned by the player or another plugin.
    permitted = False
    If walk != "" && walker
        String b = "{\"op\":\"abort\",\"key\":\"" + agreement + "\",\"ref\":" + walker.GetFormID() + ",\"walk\":\"" + walk + "\"}"
        walk = ""
        phase = "unknown"
        routeToken = ""
        pending = ""
        question = ""
        waitingPrompt = ""
        promptRoom = None
        CHIM_API.CallRoute("awww-estrus", "POST", "practice", "", b, NextToken())
        Debug.Notification("Practice stopped. No lookout confirmed. A step underway may still finish.")
    ElseIf pending == "mark"
        StopPractice()
    ElseIf proposal != "" && pending == ""
        Decline()
    EndIf
EndFunction

Function Send(String op, String fieldsJson)
    If pending != ""
        Return
    EndIf
    pending = op
    routeToken = NextToken()
    routeUntil = Utility.GetCurrentRealTime() + 8.0
    String b = "{\"op\":\"" + op + "\"" + fieldsJson + "}"
    If !CHIM_API.CallRoute("awww-estrus", "POST", "practice", "", b, routeToken)
        Unconfirmed()
        Return
    EndIf
    If phase == "walking" || phase == "go"
        RegisterForSingleUpdate(0.3)
    Else
        RegisterForSingleUpdate(1.0)
    EndIf
EndFunction

Function Unconfirmed()
    If pending == "cancel"
        pending = ""
        routeToken = ""
        Debug.Notification("Cancellation unconfirmed. Try End practice again when connected.")
    ElseIf walk != ""
        InterruptPractice()
    Else
        ReleaseKeys()
        Debug.Notification("Could not confirm practice. No new walk authorized.")
    EndIf
EndFunction

Event OnRouteAnswered(String eventName, String data, Float status, Form sender)
    If pending == "" || CHIM_API.GetArgString(data, "token") != routeToken || CHIM_API.GetArgString(data, "plugin_id") != "awww-estrus"
        Return
    EndIf
    String op = pending
    String body = CHIM_API.GetArgString(data, "body")
    String outcome = CHIM_API.GetArgString(body, "state")
    If op != pending || CHIM_API.GetArgString(data, "token") != routeToken
        Return
    EndIf
    pending = ""
    routeToken = ""
    Bool answered = status == 200.0 && CHIM_API.GetArgInt(data, "http_status", 0) == 200 && CHIM_API.GetArgInt(data, "route_status", 0) == 200 \
        && Utility.GetCurrentRealTime() < routeUntil
    Bool accepted = answered && CHIM_API.GetArgInt(body, "accepted", 0) == 1
    If op == "cancel"
        If accepted && outcome == "clear"
            Debug.Notification("Practice ended. A step underway may still finish.")
        ElseIf answered
            Debug.Notification("Cancellation unconfirmed. Check the selected companion.")
        Else
            Debug.Notification("Cancellation unconfirmed. Try End practice again when connected.")
        EndIf
        Return
    EndIf
    If !accepted || outcome == "clear"
        Unconfirmed()
        Return
    EndIf
    If op == "accept"
        If !candidate || !guide || proposal == "" || CHIM_API.GetArgString(body, "key") != proposal
            Unconfirmed()
            Return
        EndIf
        teacher = guide
        walker = candidate
        agreement = proposal
        ForgetProposal()
        If outcome == "mark"
            room = teacher.GetParentCell()
            point = None
            expires = Utility.GetCurrentRealTime() + 1800.0
            Debug.Notification("Choose a fixed landmark with Interact, then approve the walk.")
        ElseIf outcome == "teach"
            Debug.Notification("Ask a second companion to demonstrate the route here.")
        ElseIf outcome == "demo"
            Debug.Notification("Choose the same landmark with Interact for the learner's walk.")
        Else
            StopPractice()
            Return
        EndIf
    ElseIf op == "mark" && outcome == "confirm"
        String key = CHIM_API.GetArgString(body, "walk")
        If !ValidKey(key)
            StopPractice()
            Return
        EndIf
        walk = key
        phase = "confirm"
        If !ReadyToTry()
            InterruptPractice()
            Return
        EndIf
        AskPlayer(walker, "Ask " + walker.GetDisplayName() + " to walk once to " + LandmarkName(point) + "? Stay in sight. A step underway can finish after you stop.")
        Return
    ElseIf outcome == "walking"
        If op == "go"
            Debug.Notification("Practice walk requested. Let your companion see you from the landmark.")
        EndIf
        phase = outcome
        pollAt = Utility.GetCurrentRealTime() + 1.0
        RegisterForSingleUpdate(0.3)
        Return
    ElseIf outcome == "inspect"
        If !permitted
            InterruptPractice()
            Return
        EndIf
        phase = outcome
        CollectSight()
        savedPair = sampleCount == 2
        Observe(1)
        Return
    ElseIf outcome == "again"
        phase = outcome
        sendSecondAt = Utility.GetCurrentRealTime() + 1.0
        RegisterForSingleUpdate(1.25)
        Return
    ElseIf outcome == "back"
        Debug.Notification("Back at " + LandmarkName(point) + ". Mark it again to retest the sightline.")
    ElseIf outcome != "left"
        walk = ""
        permitted = False
        Report(outcome)
    EndIf
    phase = outcome
    RegisterForSingleUpdate(1.0)
EndEvent

; The native follower resumes following on arrival. Observe there while the matching plan receipt is
; still pending, even if the route queue is busy. Only a completed script unlocks the pair for use.
Function CollectSight()
    If !permitted || sampleCount == 2 || walk == ""
        Return
    EndIf
    String attempt = walk
    If !IdleField() || !Free(walker) || !SamePoint() || walker.GetDistance(point) > 300.0 \
        || (walker != teacher && (!Free(teacher) || !teacher.HasLOS(walker)))
        sampleCount = 0
        Return
    EndIf
    Float now = Utility.GetCurrentRealTime()
    Int visible = walker.HasLOS(Game.GetPlayer()) as Int
    If attempt != walk
        Return
    EndIf
    If sampleCount == 0 || now > secondAt + 2.0
        firstVisible = visible
        secondAt = now + 0.8
        sampleCount = 1
    ElseIf now >= secondAt
        secondVisible = visible
        sampleCount = 2
    EndIf
EndFunction

Function Observe(Int n)
    String attempt = walk
    If attempt == "" || !permitted || !IdleField() || !SamePoint() || !Free(walker)
        InterruptPractice()
        Return
    EndIf
    Int near = 1
    Int visible = firstVisible
    If savedPair
        If n == 2
            visible = secondVisible
        EndIf
    Else
        If walker != teacher && (!Free(teacher) || !teacher.HasLOS(walker))
            InterruptPractice()
            Return
        EndIf
        near = (walker.GetDistance(point) <= 300.0) as Int
        visible = walker.HasLOS(Game.GetPlayer()) as Int
    EndIf
    If walk == attempt
        Send("sample", Fields() + ",\"n\":" + n + ",\"near\":" + near + ",\"visible\":" + visible)
    EndIf
EndFunction

Function Report(String result)
    If result == "proven"
        Debug.Notification("Your companion reached the spot and saw you twice. Leave together and return to retest.")
    ElseIf result == "confirmed"
        Debug.Notification("The lookout worked on both visits. Ask your companion to teach the route.")
    ElseIf result == "learned"
        Debug.Notification("The learner demonstrated the route and kept you in sight.")
    ElseIf result == "blind"
        Debug.Notification("The walk worked, but the view did not. Ask to revise the meeting point.")
    ElseIf result == "changed"
        Debug.Notification("The landmark changed. Ask to revise the rendezvous.")
    ElseIf result == "busy"
        Debug.Notification("A plan is already in progress. No new order issued.")
    ElseIf result == "held"
        Debug.Notification("Your current order remains in force. No practice walk.")
    ElseIf result == "blocked"
        Debug.Notification("The approach failed. Ask to revise the route.")
    Else
        Debug.Notification("Could not confirm the lookout. Ask to revise the route.")
    EndIf
EndFunction

Event OnUpdate()
    Float now = Utility.GetCurrentRealTime()
    If phase == "walking" || phase == "go"
        CollectSight()
    EndIf
    If pending != ""
        If now >= routeUntil
            Unconfirmed()
            Return
        EndIf
    ElseIf question != ""
        If waitingPrompt != ""
            TryPrompt()
            Return
        ElseIf now >= answerUntil
            Decline()
        EndIf
    ElseIf agreement == ""
        Return
    ElseIf now >= expires || !CHIM_API.IsPluginEnabled("awww-estrus", "")
        InterruptPractice()
        ForgetPlan()
        Return
    ElseIf phase == "walking"
        If now >= walkUntil || !IdleField() || !Free(walker) || !SamePoint()
            InterruptPractice()
            Return
        EndIf
        If now >= pollAt
            Send("poll", Fields())
        Else
            RegisterForSingleUpdate(0.3)
        EndIf
        Return
    ElseIf phase == "again"
        If now < sendSecondAt
            RegisterForSingleUpdate(sendSecondAt - now)
            Return
        EndIf
        Observe(2)
        Return
    ElseIf (phase == "proven" || phase == "confirmed" || phase == "left" || phase == "back" || phase == "teach" || phase == "demo" || phase == "learned") \
        && point && Game.GetPlayer().GetParentCell() == room && Present(walker) && IdleField() \
        && (point.IsDisabled() || (point.Is3DLoaded() && !SamePoint()))
        Send("changed", Fields())
        Return
    ElseIf phase == "proven" || phase == "confirmed" || phase == "left"
        If Present(teacher) && IdleField()
            If phase == "left"
                If SamePoint()
                    Send("back", Fields())
                    Return
                EndIf
            ElseIf teacher.GetParentCell() != room
                Send("left", Fields())
                Return
            EndIf
        EndIf
        RegisterForSingleUpdate(3.0)
        Return
    EndIf
    If pending != "" && (phase == "walking" || phase == "go")
        RegisterForSingleUpdate(0.3)
    ElseIf pending != "" || question != ""
        RegisterForSingleUpdate(1.0)
    ElseIf agreement != ""
        RegisterForSingleUpdate(10.0)
    EndIf
EndEvent
