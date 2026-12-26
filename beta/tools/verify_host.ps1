[CmdletBinding()]
param(
    [Parameter(Mandatory)][string] $Php,
    [Parameter(Mandatory)][string] $CoreServer,
    [string] $PluginFolder
)

$ErrorActionPreference = 'Stop'
$project = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$fixture = Join-Path $project 'beta/tests/NativeBetaHostTest.php'
$phpIni = Join-Path (Split-Path $Php -Parent) 'php.ini'
$phpUnit = Join-Path $CoreServer 'vendor/bin/phpunit'
$autoload = Join-Path $CoreServer 'vendor/autoload.php'
$scratch = Join-Path $project 'artifacts/awww-beta1-host-test'
foreach ($file in $Php, $phpIni, $phpUnit, $autoload, $fixture) {
    if (!(Test-Path -LiteralPath $file -PathType Leaf)) {
        throw "Fixture input is missing: $file"
    }
}
[IO.Directory]::CreateDirectory($scratch) | Out-Null
$previousScan = [Environment]::GetEnvironmentVariable('PHP_INI_SCAN_DIR', 'Process')
$previousPlugin = [Environment]::GetEnvironmentVariable('AWWW_CHIM4_FIXTURE_PLUGIN', 'Process')
try {
    [Environment]::SetEnvironmentVariable('PHP_INI_SCAN_DIR', '', 'Process')
    [Environment]::SetEnvironmentVariable('AWWW_CHIM4_FIXTURE_PLUGIN', $null, 'Process')
    if ($PluginFolder) {
        $candidate = (Resolve-Path -LiteralPath $PluginFolder).Path
        [Environment]::SetEnvironmentVariable('AWWW_CHIM4_FIXTURE_PLUGIN', $candidate, 'Process')
    }
    & $Php -c $phpIni -d "sys_temp_dir=$scratch" $phpUnit --no-configuration --do-not-record-test-run-history --bootstrap $autoload $fixture
    if ($LASTEXITCODE -ne 0) {
        throw "Pinned host fixture exited with $LASTEXITCODE"
    }
}
finally {
    [Environment]::SetEnvironmentVariable('PHP_INI_SCAN_DIR', $previousScan, 'Process')
    [Environment]::SetEnvironmentVariable('AWWW_CHIM4_FIXTURE_PLUGIN', $previousPlugin, 'Process')
}
