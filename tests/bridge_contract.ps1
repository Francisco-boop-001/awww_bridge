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
foreach ($event in 'OnEstrusEnded', 'OnThreadSceneChanged', 'OnOrgasm') {
    $body = Get-PapyrusBody 'Event' $event
    Assert-Bridge ($body -match '^\s*If !CanSend\(\)') "$event must check the enable gate first"
}
$nativeCalls = @([regex]::Matches($source, '\bAIAgentFunctions\.(\w+)\s*\(') |
    ForEach-Object { $_.Groups[1].Value } | Sort-Object -Unique)
Assert-Bridge (($nativeCalls -join ',') -ieq 'getAgentByName,isActorTalking,logMessage,requestMessageForEligibleActor') 'Only the eligibility-checked native may request ambient speech'
$offer = Get-PapyrusBody 'Function' 'OfferReaction'
Assert-Bridge ($offer -match '(?s)OwnsThread\(\).*GetTimesClimaxed.*isActorTalking.*getAgentByName.*requestMessageForEligibleActor' -and
    $offer -match 'awww_suggestion@' -and $offer -match 'ext_passive_awww_estrus') 'Offer requires current thread, count, idle speaker and managed actor'
Assert-Bridge ($source -match '"ext_passive_awww_estrus"') 'Estrus passive event type is missing'
Assert-Bridge ($init -match 'RegisterForModEvent\("ostim_actor_orgasm",\s*"OnOrgasm"\)') 'Use the orgasm event emitted for NPC-only threads'
Assert-Bridge ($init -notmatch '(?m)^\s*RegisterForModEvent\("ostim_orgasm"') 'The thread-0 orgasm event cannot drive NPC sampling'
Assert-Bridge ($init -match 'RegisterForModEvent\("ostim_thread_end",\s*"OnThreadEnded"\)') 'Register for authoritative thread teardown'
$orgasm = Get-PapyrusBody 'Event' 'OnOrgasm'
Assert-Bridge ($orgasm -match 'threadId\s*==\s*targetThread as Float' -and $orgasm -match 'sender\s*==\s*targetActor') 'Orgasm sampling must match both thread and actor'
$bind = Get-PapyrusBody 'Function' 'TryBind'
Assert-Bridge ($bind -match 'OThread\.AddMetadata\(id,\s*"awww_estrus_"\s*\+\s*starting\)') 'Include the encounter marker in the teardown event'
$actorStartEvent = Get-PapyrusBody 'Event' 'OnEstrusStarted'
$actorStart = Get-PapyrusBody 'Function' 'StartEncounter'
Assert-Bridge ($actorStartEvent -match 'StartEncounter\(akTarget as Actor' -and $actorStart -match '^\s*If !CanSend\(\)') 'Send the native start through the guarded encounter entry point'
Assert-Bridge ($actorStart -match 'TryBind\(who,\s*starting\)' -and $actorStart -match 'If\s+targetThread\s*<\s*0\s+ClearEncounter\(\)\s+Return\s+EndIf' -and $actorStart -notmatch 'Emit\("start",\s*""\)') 'Start events require a verified set and bound thread'
$actorEnd = Get-PapyrusBody 'Event' 'OnEstrusEnded'
Assert-Bridge ($actorEnd -notmatch 'Emit\(' -and $actorEnd -match 'RegisterForSingleUpdate\(') 'Actor-only end may schedule recovery and cannot emit a close'
Assert-Bridge ($actorEnd -match '(?is)If OwnsThread\(\).*?If abEscaped\s+escapeObserved\s*=\s*True\s+EndIf') 'abEscaped may set escapeObserved only inside OwnsThread()'
$threadEnd = Get-PapyrusBody 'Event' 'OnThreadEnded'
Assert-Bridge ($threadEnd -match '^\s*If !CanSend\(\)' -and $threadEnd -match 'OJSON\.GetMetadata\(data\)' -and
    $threadEnd -match 'OJSON\.GetActors\(data\)' -and $threadEnd -match 'EncounterTag\(\)' -and
    $threadEnd -match 'CloseVerifiedEncounter\(closing\)' -and $threadEnd -notmatch 'If pendingScene') 'Teardown must verify its marker and actor roster and always close a bound encounter'
$update = Get-PapyrusBody 'Event' 'OnUpdate'
Assert-Bridge ($update -match 'ClearEncounter\(' -and $update -notmatch 'Emit\(') 'Recovery can clear local state without fabricating a close'
Assert-Bridge ($update -match 'OfferReaction\(' -and $orgasm -notmatch 'reactionDue = 0\.0' -and
    (Get-PapyrusBody 'Function' 'ClearEncounter') -match 'reactionDue = 0\.0') 'Closing cancels the timer and a new count preserves the next eligibility check'
$schedule = Get-PapyrusBody 'Function' 'ScheduleReaction'
Assert-Bridge ($schedule -match '(?s)phase == "s6" && !longSet\s+delay = 30\.0' -and $offer -match '"retry"' -and $offer -match '"hold"' -and
    $offer -match '(?s)RegisterForSingleUpdate.*isActorTalking') 'Sustained sixth phases and busy turns require fresh timed offers'
Assert-Bridge ((Get-PapyrusBody 'Function' 'SampleThread') -match '(?s)Emit\(sampling, "sample".*ScheduleReaction\(') 'Passive intake precedes optional speech'
$close = Get-PapyrusBody 'Function' 'CloseVerifiedEncounter'
$finish = Get-PapyrusBody 'Function' 'SubmitClose'
Assert-Bridge ($close -match '(?s)closingEncounter = closing.*If startSubmitted.*SubmitClose\(closing\)' -and
    $actorStart -match '(?s)SendPacket\(payload\).*startSubmitted = True.*closingEncounter == starting.*SubmitClose\(starting\)' -and
    $update -match '(?s)OwnsThread\(\).*closingEncounter != "".*ClearEncounter\(\)') 'Send a queued terminal packet after start and protect it from recovery'
Assert-Bridge ($finish -match '(?s)Emit\(closing, "end", latestScene, highestCount\).*encounter == closing.*ClearEncounter\(True\).*StartQueuedEncounter\(\)') 'Hand off the single verified terminal before clearing and binding a successor'
$queued = Get-PapyrusBody 'Function' 'StartQueuedEncounter'
Assert-Bridge ($actorStart -match '(?s)If closingEncounter != "".*queuedActor = who\s+Return\s+EndIf.*ClearEncounter\(\)' -and
    $queued -match '(?s)Actor who = queuedActor.*queuedActor = None.*StartEncounter\(who, sceneType, setNumber\)') 'A back-to-back start on a second actor waits for the original close and then rechecks OStim ownership'
$sample = Get-PapyrusBody 'Function' 'SampleThread'
$emit = Get-PapyrusBody 'Function' 'Emit'
Assert-Bridge ($sample -match '(?s)count > 0 && count > highestCount.*positiveAt = .*highestCount = count.*Emit\(sampling, "sample", scene, highestCount, newCry\)' -and
    $offer -match 'Emit\(expected, "sample", scene, count\)' -and
    $emit -match '(?s)count > 0.*newCry.*age >= 0\.0 && age <= 3\.0' -and
    (Get-PapyrusBody 'Function' 'ClearEncounter') -match 'positiveAt = -10\.0') 'A competing pose or close may offer the same positive count only in its three-second window'
Assert-Bridge ($emit -match '(?s)SampleFacts\(scene, count\).*escapeObserved.*BuildPacket\(.*receipt\).*encounter != expectedEncounter.*SendPacket\(payload\).*OfferCry\(who, speaker, expectedEncounter, receipt\[0\], count, scene\)' -and
    $emit -notmatch 'OfferCry\([^\r\n]*eventSequence' -and
    (Get-PapyrusBody 'Function' 'BuildPacket') -match 'receipt\[0\] = sequence') 'Offer must reuse the local passive sequence even across another pose or End'
$cry = Get-PapyrusBody 'Function' 'OfferCry'
Assert-Bridge ($cry -match '(?s)awww_suggestion@.*@cry@.*getAgentByName.*ReadActorMark.*requestMessageForEligibleActor' -and
    $cry -match 'ext_passive_awww_estrus' -and $cry -notmatch 'isActorTalking|IsInDialogueWithPlayer|reactionDue') 'Cry offers are actor-bound and independent of optional stage and dialogue gates'
Assert-Bridge ($sample -match '(?is)If !OwnsThread\(\) \|\| encounter != sampling\s+Return\s+EndIf') 'A late sample must preserve the identity used by the queued teardown'
$dispatch = Get-PapyrusBody 'Function' 'DispatchExternalCommand'
Assert-Bridge ($dispatch -match 'ExtCmdAwwwEstrusListener_Proof' -and
    $dispatch -match 'AIAgentFunctions\.getAgentByName\(npcName\)' -and
    $dispatch -match '(?s)ReadActorMark\(responder\).*AwwwActorIdentity\.ReadId\(responder\).*ReadActorMark\(responder\) != mark' -and
    $dispatch -match 'SendPassive\(') 'Combined proof must recheck the encounter after reading the resolved actor mark'
Assert-Bridge ($actorStart -match 'AIAgentFunctions\.getAgentByName\(name\)\s*==\s*who\s*&&\s*WriteActorMark\(who,\s*starting\)' -and
    $actorStart -match 'If IsDynamicRef\(who\.GetFormID\(\)\) && !marked') 'FF starts must mark the exact actor bound by the listener'
$marker = Get-PapyrusBody 'Function' 'WriteActorMark'
Assert-Bridge ($marker -match '(?s)RemoveFromFaction\(lastRank\).*WriteMarkerNumber\(who.*ReadActorMark\(who\) == starting') 'Invalidate old marks during an update and confirm the new mark'
$reader = Get-PapyrusBody 'Function' 'ReadActorMark'
Assert-Bridge ($reader -match 'nonce\s*!=\s*loadNonce' -and $dispatch -match 'listener\.ReadActorMark\(responder\)') 'A saved mark must match the listener nonce for this game load'
$packet = Get-PapyrusBody 'Function' 'BuildPacket'
Assert-Bridge ($packet -match '(?s)IsDynamicRef\(formId\).*AwwwActorIdentity\.ReadId\(who\).*ReadActorMark\(who\) != expectedEncounter.*version = 2.*encounter != expectedEncounter') 'Send an FF update only from its original actor and encounter'
Assert-Bridge ($packet -match '(?s)ElseIf ReadActorMark\(who\) == expectedEncounter\s+version = 3' -and
    $dispatch -match '(?s)Int version = 3.*If IsDynamicRef\(formId\).*version = 2.*listener\.ReadActorMark\(responder\) != mark') 'Only a verified placed actor can send the remap protocol'
Assert-Bridge ($packet -match '(?s)Int sequence = eventSequence.*ReadId\(who\).*encounter != expectedEncounter' -and
    $close -match 'closingEncounter = closing' -and $finish -match 'sendingClose = True' -and $sample -match 'closingEncounter != ""') 'Reserve sequence before proof reads and send no samples while a close is in progress'
'PASS: Papyrus Estrus listener source contract'

$identityPath = Join-Path $project 'game\Source\Scripts\AwwwActorIdentity.psc'
Assert-Bridge (Test-Path -LiteralPath $identityPath -PathType Leaf) 'Shared identity script is missing'
$identity = Get-Content -LiteralPath $identityPath -Raw
Assert-Bridge ($identity -match '(?im)^ScriptName AwwwActorIdentity Extends Quest\b') 'Pairing must use the dedicated quest'
Assert-Bridge ($identity -match 'Function Prepare\(' -and $identity -match 'AIAgentFunctions\.getAgentByName\(name\)\s*!=\s*who') 'Pairing must verify the selected CHIM actor'
Assert-Bridge ($identity -match '0x0000080D' -and $identity -match '0x0000082C' -and $identity -match 'ReadId\(who\) != value') 'Use the dedicated committed rank marker and verify read-back'
Assert-Bridge ($identity -match 'ExtCmdAwwwActorIdentity_Proof' -and $identity -match 'AIAgentFunctions\.logMessage\(payload,\s*"awww_scene"\)') 'Identity proof must use the passive touch route'
Assert-Bridge ($identity -notmatch '\b(?:requestMessage\w*|logMessageForActor|OnPlayerLoadGame)\b') 'Shared identity does not call reply natives or rotate on reload'
Assert-Bridge ($identity -match '(?s)GoToState\("Preparing"\).*PrepareSelected\(reference\).*GoToState\(""\)' -and
    $identity -match 'IsActiveForPairing\(who\)') 'Serialize marker preparation and wait for active Estrus scenes'
Assert-Bridge ($identity -match '(?s)Function DispatchExternalCommand.*ReadId\(who\).*Is3DLoaded\(\).*IsDead\(\).*getAgentByName\(npcName\) != who') 'Check that CHIM still resolves the loaded actor after reading its persistent marker'
$touchPacket = [regex]::Match($identity, '(?is)String Function TouchPacket\(.*?EndFunction').Value
Assert-Bridge ($touchPacket -match 'ReadId\(who\)' -and $touchPacket -notmatch 'IsActiveForPairing|Debug\.Notification') 'Ordinary FF touch uses its marker independently of Estrus enrollment timing'
'PASS: Papyrus shared actor identity source contract'
