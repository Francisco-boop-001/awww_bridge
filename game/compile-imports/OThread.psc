ScriptName OThread Hidden

; Compile-only OStim native declarations. This script is never compiled or shipped.
String Function GetScene(Int threadId) Global Native
Actor[] Function GetActors(Int threadId) Global Native
Bool Function HasMetadata(Int threadId, String metadata) Global Native
Function AddMetadata(Int threadId, String metadata) Global Native
