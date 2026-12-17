ScriptName AIAgentFunctions Hidden

; Compile-only declarations for CHIM natives. This script is never compiled or shipped.
Int Function logMessage(String a_msg, String type) Global Native
Int Function requestMessageForEligibleActor(String a_msg, String type, String npc) Global Native
Int Function isActorTalking(String npc) Global Native
Actor Function getAgentByName(String npcName) Global Native
