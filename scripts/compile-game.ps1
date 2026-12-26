[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$Compiler,
    [Parameter(Mandatory)][string]$Imports
)

# Pass the local Caprica executable and pinned offline psc_deps or modified SKSE import folder.
$ErrorActionPreference = "Stop"
$project = Split-Path $PSScriptRoot -Parent
$sourceRoot = Join-Path $project "game\Source\Scripts"
$importRoot = Join-Path $project "game\compile-imports"
$artifactRoot = Join-Path $project "artifacts\game"
$dataRoot = Join-Path $artifactRoot "Data"
$output = Join-Path $dataRoot "Scripts"
$scripts = "AwwwChim4EstrusLoader", "AwwwChim4EstrusListener", "AwwwChim4EstrusField", "AwwwChim4EstrusRehearsal", "AwwwChim4EstrusPromises"
$flags = Join-Path (Split-Path $Compiler -Parent) "TESV_Papyrus_Flags.flg"

foreach ($path in @($Compiler, $flags, $Imports, $importRoot, $sourceRoot)) {
    if (!(Test-Path -LiteralPath $path)) {
        throw "Required offline compiler input missing: $path"
    }
}

foreach ($directory in @($project, $artifactRoot, $dataRoot, $output)) {
    if ((Test-Path -LiteralPath $directory) -and
        ((Get-Item -LiteralPath $directory -Force).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw "Compiler output cannot go through a reparse point: $directory"
    }
}

python (Join-Path $PSScriptRoot "build-game.py") --out $dataRoot
if ($LASTEXITCODE -ne 0) {
    throw "ESP and SEQ build failed with code $LASTEXITCODE"
}

New-Item -ItemType Directory -Force -Path $output | Out-Null
$sources = $scripts | ForEach-Object { Join-Path $sourceRoot "$_.psc" }
$stubs = "CHIM_API", "OActor", "OJSON", "OThread" | ForEach-Object { Join-Path $importRoot "$_.psc" }
foreach ($file in ($sources + $stubs)) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) {
        throw "Required Papyrus source missing: $file"
    }
}

$arguments = @(
    "--game=skyrim",
    "--flags=$flags",
    "--output=$output",
    "--import=$importRoot",
    "--import=$Imports",
    "--ignorecwd",
    "--async-write=0",
    "--anonymize",
    "--strict=1",
    "--all-warnings-as-errors",
    "--disable-warning=7000",
    "--allow-unknown-events=1",
    "--skyrim-allow-unknown-events-on-non-native-class=1"
)
Push-Location -LiteralPath $sourceRoot
try {
    & $Compiler @arguments @sources
    if ($LASTEXITCODE -ne 0) {
        throw "Caprica exited with code $LASTEXITCODE"
    }
} finally {
    Pop-Location
}

python (Join-Path $PSScriptRoot "build-game.py") --canonicalize $output
if ($LASTEXITCODE -ne 0) {
    throw "PEX metadata canonicalization failed with code $LASTEXITCODE"
}

foreach ($script in $scripts) {
    $pex = Join-Path $output "$script.pex"
    $bytes = [IO.File]::ReadAllBytes($pex)
    if ($bytes.Length -lt 4 -or [BitConverter]::ToString($bytes, 0, 4) -cne "FA-57-C0-DE") {
        throw "Unexpected Skyrim PEX header: $pex"
    }
    $pex
}
