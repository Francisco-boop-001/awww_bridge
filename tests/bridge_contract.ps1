$ErrorActionPreference = 'Stop'

$project = Split-Path $PSScriptRoot -Parent
$sourcePath = Join-Path $project 'game\Source\Scripts\AwwwCHIMBridge.psc'

function Assert-Bridge([bool]$Condition, [string]$Label) {
    if (!$Condition) {
        throw "FAIL: $Label"
    }
}

function Get-PapyrusBody([string]$Kind, [string]$Name) {
    $block = [regex]::Match(
        $source,
        "(?ims)^[ \t]*(?:\w+[ \t]+)?$Kind[ \t]+$Name\([^\r\n]*\)(?:[ \t]+Global)?\r?\n(?<body>.*?)^[ \t]*End$Kind\b"
    )
    Assert-Bridge $block.Success "Missing $Kind $Name"
    return $block.Groups['body'].Value
}

Assert-Bridge (Test-Path -LiteralPath $sourcePath -PathType Leaf) 'Bridge source missing'
$source = (Get-Content -LiteralPath $sourcePath -Raw).Replace("`r`n", "`n")
$source = $source -replace '(?m)^[ \t]*;[^\r\n]*', ''

Assert-Bridge ($source -match '(?im)^ScriptName AwwwCHIMBridge Extends ReferenceAlias\b') 'Bridge must be a player-alias script'
foreach ($event in 'OnInit', 'OnPlayerLoadGame') {
    $body = Get-PapyrusBody 'Event' $event
    Assert-Bridge ($body -match '(?im)^[ \t]*Hook\(\)[ \t]*$') "$event must call Hook"
}

$hook = Get-PapyrusBody 'Function' 'Hook'
$handler = Get-PapyrusBody 'Event' 'OnAwwwSceneEnded'
foreach ($body in $hook, $handler) {
    Assert-Bridge ($body -match '^\s*If !Game\.IsPluginInstalled\("Awww\.esp"\) \|\| !Game\.IsPluginInstalled\("AIAgent\.esp"\)\s+Return\s+EndIf\b') 'Installed mods must be checked before acting'
}
Assert-Bridge ($hook -match 'RegisterForModEvent\("Awww_SceneEnded",\s*"OnAwwwSceneEnded"\)') 'Hook must register the scene-ended event'

$buildIndex = $handler.IndexOf('BuildPayload(')
Assert-Bridge ($buildIndex -ge 0) 'Scene handler must build the payload'
$beforePayload = $handler.Substring(0, $buildIndex)
foreach ($guard in 'sender\s+as\s+Actor', '\.IsDead\(\)', '\.Is3DLoaded\(\)', 'Game\.GetPlayer\(\)', '\.HasKeyword\(') {
    Assert-Bridge ($beforePayload -match $guard) "Missing actor guard before payload: $guard"
}

foreach ($literal in '"v=1;"', '"awww_scene"') {
    Assert-Bridge ($source.Contains($literal)) "Missing contract literal $literal"
}

$called = @(
    [regex]::Matches($source, '\bAIAgentFunctions\s*\.\s*(\w+)\s*\(') |
        ForEach-Object { $_.Groups[1].Value } |
        Sort-Object -Unique
)
Assert-Bridge (($called -join ',') -ieq 'logMessage') 'History-only bridge must call only CHIM logMessage'
Assert-Bridge ([regex]::Matches($handler, '\bAIAgentFunctions\.logMessage\s*\(').Count -eq 1) 'An accepted scene must be logged once'
Assert-Bridge ($source -notmatch '\b(RegisterForSingleUpdate|StorageUtil|logMessageForActor|Auto|AutoReadOnly)\b') 'Bridge must not schedule updates, store state, or use an unapproved native'

$builder = Get-PapyrusBody 'Function' 'BuildPayload'
$keys = @([regex]::Matches($builder, '\\"(v|formid|seconds|name|raw)\\"\s*:') |
    ForEach-Object { $_.Groups[1].Value })
Assert-Bridge (($keys -join ',') -ceq 'v,formid,seconds,name,raw') 'Payload keys must have their version 1 order'

'PASS: Papyrus bridge source contract'

$estrusPath = Join-Path $project 'game\Source\Scripts\AwwwEstrusListener.psc'
Assert-Bridge (Test-Path -LiteralPath $estrusPath -PathType Leaf) 'Estrus listener missing'
$source = (Get-Content -LiteralPath $estrusPath -Raw) -replace '(?m)^[ \t]*;[^\r\n]*', ''
foreach ($event in 'OnInit', 'OnPlayerLoadGame') {
    Assert-Bridge ((Get-PapyrusBody 'Event' $event) -match '\bInitializeAndReset\(\)') "$event must reset the listener"
}

$init = Get-PapyrusBody 'Function' 'InitializeAndReset'
Assert-Bridge ($init -match 'GetFormFromFile\(0x00000801,\s*"AwwwCHIMBridge\.esp"\)\s+as\s+GlobalVariable') 'Listener must find the in-package switch'
Assert-Bridge ($init -match 'Utility\.RandomInt\(1,\s*2147483647\)') 'Reload must generate a fresh nonce'
$gate = Get-PapyrusBody 'Function' 'CanSend'
Assert-Bridge ($gate -match 'sendEnabled\s*!=\s*None\s*&&\s*sendEnabled\.GetValue\(\)\s*==\s*1\.0') 'Only an exact value of one enables sending'
foreach ($mod in 'AIAgent.esp', 'EstrusOStim.esp', 'OStim.esp') {
    Assert-Bridge ($source.Contains('Game.IsPluginInstalled("' + $mod + '")')) "Missing optional dependency guard for $mod"
}
Assert-Bridge ($source -match 'SKSE\.GetPluginVersion\("OStim"\)\s*>=\s*0x07030053') 'Bind only to a supported OStim API'
foreach ($event in 'OnEstrusStarted', 'OnEstrusEnded', 'OnThreadSceneChanged', 'OnOrgasm') {
    $body = Get-PapyrusBody 'Event' $event
    Assert-Bridge ($body -match '^\s*If !CanSend\(\)') "$event must check the enable gate first"
}
$nativeCalls = @([regex]::Matches($source, '\bAIAgentFunctions\.(\w+)\s*\(') |
    ForEach-Object { $_.Groups[1].Value } | Sort-Object -Unique)
Assert-Bridge (($nativeCalls -join ',') -ieq 'getAgentByName,logMessage') 'Estrus resolves the managed actor and only sends passive events'
Assert-Bridge ($source -match '"ext_passive_awww_estrus"') 'Estrus passive event type is missing'
Assert-Bridge ($init -match 'RegisterForModEvent\("ostim_actor_orgasm",\s*"OnOrgasm"\)') 'Use the orgasm event emitted for NPC-only threads'
Assert-Bridge ($init -notmatch '(?m)^\s*RegisterForModEvent\("ostim_orgasm"') 'The thread-0 orgasm event cannot drive NPC sampling'
Assert-Bridge ($init -match 'RegisterForModEvent\("ostim_thread_end",\s*"OnThreadEnded"\)') 'Register for authoritative thread teardown'
$orgasm = Get-PapyrusBody 'Event' 'OnOrgasm'
Assert-Bridge ($orgasm -match 'threadId\s*==\s*targetThread as Float' -and $orgasm -match 'sender\s*==\s*targetActor') 'Orgasm sampling must match both thread and actor'
$bind = Get-PapyrusBody 'Function' 'TryBind'
Assert-Bridge ($bind -match 'OThread\.AddMetadata\(id,\s*EncounterTag\(\)\)') 'Include the encounter marker in the teardown event'
$actorStart = Get-PapyrusBody 'Event' 'OnEstrusStarted'
Assert-Bridge ($actorStart -match 'TryBind\(\)' -and $actorStart -match 'If\s+targetThread\s*<\s*0\s+ClearEncounter\(\)\s+Return\s+EndIf' -and $actorStart -notmatch 'Emit\("start",\s*""\)') 'Start events require a verified set and bound thread'
$actorEnd = Get-PapyrusBody 'Event' 'OnEstrusEnded'
Assert-Bridge ($actorEnd -notmatch 'Emit\(' -and $actorEnd -match 'RegisterForSingleUpdate\(') 'Actor-only end may schedule recovery and cannot emit a close'
Assert-Bridge ($actorEnd -match '(?is)If OwnsThread\(\).*?If abEscaped\s+escapeObserved\s*=\s*True\s+EndIf') 'abEscaped may set escapeObserved only inside OwnsThread()'
$threadEnd = Get-PapyrusBody 'Event' 'OnThreadEnded'
Assert-Bridge ($threadEnd -match '^\s*If !CanSend\(\)' -and $threadEnd -match 'OJSON\.GetMetadata\(data\)' -and
    $threadEnd -match 'OJSON\.GetActors\(data\)' -and $threadEnd -match 'EncounterTag\(\)' -and
    $threadEnd -match 'CloseVerifiedEncounter\(\)' -and $threadEnd -notmatch 'If pendingScene') 'Teardown must verify its marker and actor roster and always close a bound encounter'
$update = Get-PapyrusBody 'Event' 'OnUpdate'
Assert-Bridge ($update -match 'ClearEncounter\(' -and $update -notmatch 'Emit\(') 'Recovery can clear local state without fabricating a close'
$finish = Get-PapyrusBody 'Function' 'CloseVerifiedEncounter'
Assert-Bridge ($finish -match '(?s)ClearEncounter\(\).*SendPacket\(') 'Retire the encounter before sending its single terminal packet'
$sample = Get-PapyrusBody 'Function' 'SampleThread'
Assert-Bridge ($sample -match '(?is)If !OwnsThread\(\)\s+Return\s+EndIf') 'A late sample must preserve the identity used by the queued teardown'
$dispatch = Get-PapyrusBody 'Function' 'DispatchExternalCommand'
Assert-Bridge ($dispatch -match 'ExtCmdAwwwEstrusListener_Proof' -and
    $dispatch -match 'AIAgentFunctions\.getAgentByName\(npcName\)' -and
    $dispatch -match 'ReadActorMark\(responder\)' -and $dispatch -match 'SendPassive\(') 'CHIM proof must read the mark from its resolved actor'
Assert-Bridge ($actorStart -match 'AIAgentFunctions\.getAgentByName\(name\)\s*!=\s*who' -and
    $actorStart -match 'WriteActorMark\(who\)') 'FF starts must mark the exact actor bound by the listener'
$marker = Get-PapyrusBody 'Function' 'WriteActorMark'
Assert-Bridge ($marker -match '(?s)RemoveFromFaction\(lastRank\).*WriteMarkerNumber\(who.*ReadActorMark\(who\) == encounter') 'Invalidate old marks during an update and confirm the new mark'
$reader = Get-PapyrusBody 'Function' 'ReadActorMark'
Assert-Bridge ($reader -match 'nonce\s*!=\s*loadNonce' -and $dispatch -match 'listener\.ReadActorMark\(responder\)') 'A saved mark must match the listener nonce for this game load'
$packet = Get-PapyrusBody 'Function' 'BuildPacket'
Assert-Bridge ($packet -match '(?s)IsDynamicRef\(formId\).*ReadActorMark\(targetActor\) != encounter.*version = 2') 'Send an FF update only from the actor holding its exact mark'
'PASS: Papyrus Estrus listener source contract'
