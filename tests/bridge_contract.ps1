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
        "(?ims)^[ \t]*(?:\w+[ \t]+)?$Kind[ \t]+$Name\([^\r\n]*\)\r?\n(?<body>.*?)^[ \t]*End$Kind\b"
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
