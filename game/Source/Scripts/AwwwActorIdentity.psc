ScriptName AwwwActorIdentity Extends Quest

; The last rank commits a marker. Ordinary scenes never change a committed mark.
Function Prepare(String reference)
    If GetState() != ""
        Return
    EndIf
    GoToState("Preparing")
    PrepareSelected(reference)
    GoToState("")
EndFunction

State Preparing
    Function Prepare(String reference)
        Debug.Notification("An actor pairing is already being prepared.")
    EndFunction
EndState

Function PrepareSelected(String reference)
    If !Game.IsPluginInstalled("AIAgent.esp")
        Return
    EndIf
    Int formId = ParseReference(reference)
    If formId == 0
        Debug.Notification("Enter the actor's eight-digit FF reference.")
        Return
    EndIf
    Actor who = Game.GetFormEx(formId) as Actor
    If who == None || who.IsDead() || !who.Is3DLoaded()
        Debug.Notification("Select an FF actor who is currently loaded.")
        Return
    EndIf
    String name = who.GetDisplayName()
    If !AwwwCHIMBridge.CleanBytes(name, 80) || AIAgentFunctions.getAgentByName(name) != who
        Debug.Notification("CHIM must recognize this exact actor before pairing.")
        Return
    EndIf
    If AwwwEstrusListener.IsActiveForPairing(who)
        Debug.Notification("Wait until this actor's Estrus encounter ends before pairing.")
        Return
    EndIf
    String actorId = ReadId(who)
    If actorId == ""
        actorId = CreateId(who)
    EndIf
    If actorId == "" || !who.Is3DLoaded() || who.IsDead() || AIAgentFunctions.getAgentByName(name) != who
        Debug.Notification("The actor marker could not be verified.")
        Return
    EndIf
    If AwwwEstrusListener.IsActiveForPairing(who)
        Debug.Notification("Wait until this actor's Estrus encounter ends before pairing.")
        Return
    EndIf
    SendPacket(PacketHead("prepare", name, formId, actorId) + "}")
    Debug.Notification("Open the Awww! Plugin Page to confirm the actor.")
EndFunction

Int Function HexDigit(String value) Global
    Int rank = StringUtil.Find("0123456789abcdef", value)
    If rank < 0
        rank = StringUtil.Find("0123456789ABCDEF", value)
    EndIf
    Return rank
EndFunction

Int Function ParseReference(String value) Global
    If StringUtil.GetLength(value) != 8 || HexDigit(StringUtil.GetNthChar(value, 0)) != 15 || HexDigit(StringUtil.GetNthChar(value, 1)) != 15
        Return 0
    EndIf
    Int result = -1
    Int index = 2
    While index < 8
        Int rank = HexDigit(StringUtil.GetNthChar(value, index))
        If rank < 0
            Return 0
        EndIf
        result = result * 16 + rank
        index += 1
    EndWhile
    Return result
EndFunction

Bool Function IsDynamic(Int formId) Global
    Return formId >= -16777216 && formId < 0
EndFunction

String Function ReadId(Actor who) Global
    If who == None || !IsDynamic(who.GetFormID())
        Return ""
    EndIf
    Faction commitRank = Game.GetFormFromFile(0x0000082C, "AwwwCHIMBridge.esp") as Faction
    If commitRank == None || !who.IsInFaction(commitRank)
        Return ""
    EndIf
    String value = ""
    Int index = 0
    While index < 32
        Faction digit = Game.GetFormFromFile(0x0000080D + index, "AwwwCHIMBridge.esp") as Faction
        If digit == None || !who.IsInFaction(digit)
            Return ""
        EndIf
        Int rank = who.GetFactionRank(digit)
        If rank < 0 || rank > 15
            Return ""
        EndIf
        value += StringUtil.GetNthChar("0123456789abcdef", rank)
        index += 1
    EndWhile
    Return value
EndFunction

String Function CreateId(Actor who) Global
    Faction commitRank = Game.GetFormFromFile(0x0000082C, "AwwwCHIMBridge.esp") as Faction
    If commitRank == None || who.IsInFaction(commitRank)
        Return ""
    EndIf
    Faction[] digits = New Faction[32]
    Int index = 0
    While index < 32
        digits[index] = Game.GetFormFromFile(0x0000080D + index, "AwwwCHIMBridge.esp") as Faction
        If digits[index] == None
            Return ""
        EndIf
        index += 1
    EndWhile
    String value = ""
    index = 0
    While index < 32
        ; This is an actor identifier, not an authorization credential.
        Int rank = Utility.RandomInt(0, 15)
        who.SetFactionRank(digits[index], rank)
        value += StringUtil.GetNthChar("0123456789abcdef", rank)
        index += 1
    EndWhile
    If ReadId(who) != value
        Return ""
    EndIf
    Return value
EndFunction

String Function PacketHead(String kind, String name, Int formId, String actorId) Global
    Return "{\"v\":2,\"kind\":\"" + kind + "\",\"name\":\"" + name + "\",\"formid\":" + formId + ",\"actor_id\":\"" + actorId + "\""
EndFunction

String Function TouchPacket(Actor who, String name, Int seconds, String raw) Global
    String actorId = ReadId(who)
    If actorId == "" || AIAgentFunctions.getAgentByName(name) != who
        Return ""
    EndIf
    Return PacketHead("touch", name, who.GetFormID(), actorId) + ",\"seconds\":" + seconds + ",\"raw\":\"" + raw + "\"}"
EndFunction

Function SendPacket(String payload) Global
    AIAgentFunctions.logMessage(payload, "awww_scene")
EndFunction

Function DispatchExternalCommand(String npcName, String fullCommand, String challenge) Global
    If fullCommand != "ExtCmdAwwwActorIdentity_Proof" || StringUtil.GetLength(challenge) != 32 || !AwwwCHIMBridge.CleanBytes(npcName, 80)
        Return
    EndIf
    Int index = 0
    While index < 32
        If HexDigit(StringUtil.GetNthChar(challenge, index)) < 0
            Return
        EndIf
        index += 1
    EndWhile
    Actor who = AIAgentFunctions.getAgentByName(npcName)
    String actorId = ReadId(who)
    If who == None || actorId == "" || !who.Is3DLoaded() || who.IsDead() || who.GetDisplayName() != npcName || AIAgentFunctions.getAgentByName(npcName) != who
        Return
    EndIf
    SendPacket(PacketHead("proof", npcName, who.GetFormID(), actorId) + ",\"challenge\":\"" + challenge + "\"}")
EndFunction
