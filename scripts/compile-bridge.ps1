[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$Compiler,
    [Parameter(Mandatory)][string[]]$Imports
)

$ErrorActionPreference = 'Stop'
$project = Split-Path $PSScriptRoot -Parent
$source = Join-Path $project 'game\Source\Scripts\AwwwCHIMBridge.psc'
$stubRoot = Join-Path $project 'game\compile-imports'

if (!(Test-Path -LiteralPath $Compiler -PathType Leaf)) {
    throw "Caprica executable missing: $Compiler"
}
$Compiler = (Resolve-Path -LiteralPath $Compiler).ProviderPath
$flags = Join-Path (Split-Path $Compiler -Parent) 'TESV_Papyrus_Flags.flg'
foreach ($file in $source, $flags, (Join-Path $stubRoot 'AIAgentFunctions.psc')) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) {
        throw "Required compiler input missing: $file"
    }
}

$importArgs = @("--import=$stubRoot")
foreach ($path in $Imports) {
    if (!(Test-Path -LiteralPath $path -PathType Container)) {
        throw "Papyrus imports folder missing: $path"
    }
    $importArgs += "--import=$((Resolve-Path -LiteralPath $path).ProviderPath)"
}

$artifacts = Join-Path $project 'artifacts'
$outputParent = Join-Path $artifacts 'bridge'
foreach ($directory in $project, $artifacts, $outputParent) {
    if ((Test-Path -LiteralPath $directory) -and
        ((Get-Item -LiteralPath $directory -Force).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw "Compiler output cannot go through a reparse point: $directory"
    }
}
$run = Join-Path $outputParent ([DateTime]::UtcNow.ToString('yyyyMMddTHHmmssfffZ'))
if (Test-Path -LiteralPath $run) {
    throw "Compiler output already exists: $run"
}
$output = Join-Path $run 'Data\Scripts'
New-Item -ItemType Directory -Path $output | Out-Null

$arguments = @('--game=skyrim', '--skyrim-allow-unknown-events-on-non-native-class=1', "--flags=$flags", "--output=$output", '--ignorecwd', '--async-write=0', '--anonymize')
Push-Location -LiteralPath (Split-Path $source -Parent)
try {
    & $Compiler @arguments @importArgs 'AwwwCHIMBridge.psc'
    if ($LASTEXITCODE -ne 0) {
        throw "Caprica exited with code $LASTEXITCODE"
    }
} finally {
    Pop-Location
}

$pex = Join-Path $output 'AwwwCHIMBridge.pex'
$bytes = [IO.File]::ReadAllBytes($pex)
if ($bytes.Length -lt 4 -or [BitConverter]::ToString($bytes, 0, 4) -cne 'FA-57-C0-DE') {
    throw "Unexpected Skyrim PEX header: $pex"
}
$pex
