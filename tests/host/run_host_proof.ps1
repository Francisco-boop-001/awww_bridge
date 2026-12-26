[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$PgBin,
    [Parameter(Mandatory)][string]$Runtime,
    [Parameter(Mandatory)][string]$Source
)

$ErrorActionPreference = 'Stop'

$project = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$hostArtifacts = Join-Path $project 'artifacts\host'
$runName = 'run-{0}-{1}' -f [DateTime]::UtcNow.ToString('yyyyMMddTHHmmssZ'), [Guid]::NewGuid().ToString('N').Substring(0, 8)
$runRoot = Join-Path $hostArtifacts $runName
$data = Join-Path $runRoot 'pgdata'
$log = Join-Path $runRoot 'postgres.log'
$passFile = Join-Path $runRoot 'initdb-password.txt'
$initdb = Join-Path $pgBin 'initdb.exe'
$pgctl = Join-Path $pgBin 'pg_ctl.exe'
$psql = Join-Path $pgBin 'psql.exe'
$createdb = Join-Path $pgBin 'createdb.exe'
$php = Join-Path $runtime 'php.exe'
$dbName = 'awww_test_' + [Guid]::NewGuid().ToString('N').Substring(0, 12)
$user = 'awww_test_' + [Guid]::NewGuid().ToString('N').Substring(0, 8)
$password = [Guid]::NewGuid().ToString('N') + [Guid]::NewGuid().ToString('N')
$attemptedStart = $false
$port = 0
$envNames = @('PHPRC', 'AW_ESTRUS_FIXTURE', 'PHP_INI_SCAN_DIR', 'AW_ESTRUS_PROJECT', 'CHIM_PINNED_SERVER',
    'AW_ESTRUS_TEST_PORT', 'AW_ESTRUS_TEST_DB', 'AW_ESTRUS_TEST_USER', 'AW_ESTRUS_TEST_PASSWORD', 'PGPASSWORD')
$oldEnv = @{}
foreach ($name in $envNames) {
    $oldEnv[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
}

function Get-OwnedClusterPid {
    if (-not (Test-Path -LiteralPath (Join-Path $data 'postmaster.pid'))) {
        return $null
    }
    try {
        $lines = @(Get-Content -LiteralPath (Join-Path $data 'postmaster.pid'))
        if ($lines.Count -lt 6) { return $null }
        $pidValue = [int]$lines[0]
        $pidData = [IO.Path]::GetFullPath($lines[1])
        $expectedData = [IO.Path]::GetFullPath($data)
        $pidPort = [int]$lines[3]
        $listen = $lines[5]
        $process = Get-Process -Id $pidValue -ErrorAction Stop
        if ($pidData -eq $expectedData -and $pidPort -eq $port -and $process.ProcessName -eq 'postgres' -and $listen -match '127\.0\.0\.1') {
            return $pidValue
        }
    } catch {
        return $null
    }
    return $null
}

try {
    New-Item -ItemType Directory -Path $runRoot -Force | Out-Null
    foreach ($path in @($initdb, $pgctl, $psql, $createdb, $php)) {
        if (-not (Test-Path -LiteralPath $path -PathType Leaf)) {
            throw "Required standalone test executable is missing: $path"
        }
    }
    if (Test-Path -LiteralPath $data) {
        throw 'The fresh PostgreSQL data path already exists.'
    }

    $listener = [System.Net.Sockets.TcpListener]::new([Net.IPAddress]::Parse('127.0.0.1'), 0)
    try {
        $listener.Start()
        $port = [int]$listener.LocalEndpoint.Port
    } finally {
        $listener.Stop()
    }
    if ($port -lt 49152) {
        throw "The selected private test port was not in the high ephemeral range: $port"
    }

    $password | Set-Content -LiteralPath $passFile -NoNewline -Encoding Ascii
    & $initdb -D $data -U $user "--pwfile=$passFile" --auth-local=scram-sha-256 --auth-host=scram-sha-256 --encoding=UTF8 --no-locale
    if ($LASTEXITCODE -ne 0) {
        throw "initdb failed with exit code $LASTEXITCODE"
    }
    Remove-Item -LiteralPath $passFile -Force

    $options = "-h 127.0.0.1 -p $port -c listen_addresses=127.0.0.1"
    $attemptedStart = $true
    & $pgctl -D $data -l $log -o $options -w start
    if ($LASTEXITCODE -ne 0) {
        throw "pg_ctl start failed with exit code $LASTEXITCODE"
    }
    $ownerPid = Get-OwnedClusterPid
    if ($null -eq $ownerPid) {
        throw 'The private cluster ownership proof failed after startup.'
    }

    $env:PGPASSWORD = $password
    $identity = & $psql -X -qAt -v ON_ERROR_STOP=1 -h 127.0.0.1 -p $port -U $user -d postgres -c "SELECT inet_server_addr()::text || '|' || inet_server_port() || '|' || current_user || '|' || current_database()"
    if ($LASTEXITCODE -ne 0) {
        throw "psql ownership probe failed with exit code $LASTEXITCODE"
    }
    $expectedIdentity = "127.0.0.1/32|$port|$user|postgres"
    if ($identity.Trim() -ne $expectedIdentity) {
        throw "The private test server identity did not match. Observed: $($identity.Trim())"
    }

    & $createdb -h 127.0.0.1 -p $port -U $user -E UTF8 -T template0 $dbName
    if ($LASTEXITCODE -ne 0) {
        throw "createdb failed with exit code $LASTEXITCODE"
    }
    Write-Output "Owned isolated PostgreSQL: data=$data pid=$ownerPid address=127.0.0.1:$port database=$dbName"

    $env:PHPRC = Join-Path $runtime 'php.ini'
    $env:PHP_INI_SCAN_DIR = ''
    $env:AW_ESTRUS_PROJECT = $project
    $env:AW_ESTRUS_FIXTURE = $runRoot
    $env:CHIM_PINNED_SERVER = $source
    $env:AW_ESTRUS_TEST_PORT = [string]$port
    $env:AW_ESTRUS_TEST_DB = $dbName
    $env:AW_ESTRUS_TEST_USER = $user
    $env:AW_ESTRUS_TEST_PASSWORD = $password
    $proofOutput = @(& $php (Join-Path $PSScriptRoot 'host_proof.php'))
    if ($LASTEXITCODE -ne 0) {
        throw "The native host proof failed with exit code $LASTEXITCODE"
    }
    $proofJson = $proofOutput -join [Environment]::NewLine
    [IO.File]::WriteAllText((Join-Path $runRoot 'host-proof.json'), $proofJson + [Environment]::NewLine, [Text.UTF8Encoding]::new($false))
    Write-Output $proofJson
} finally {
    if ($attemptedStart) {
        $ownerPid = Get-OwnedClusterPid
        if ($null -ne $ownerPid) {
            & $pgctl -D $data -m fast -w stop
            if ($LASTEXITCODE -ne 0) {
                Write-Warning "Could not stop the verified private test cluster (pid $ownerPid) with pg_ctl."
            }
        } elseif (Test-Path -LiteralPath (Join-Path $data 'postmaster.pid')) {
            Write-Warning 'A postmaster.pid exists but does not match the private data path, port, process, and loopback binding. It was not stopped.'
        }
    }
    if (Test-Path -LiteralPath $passFile) {
        Remove-Item -LiteralPath $passFile -Force
    }
    foreach ($name in $envNames) {
        [Environment]::SetEnvironmentVariable($name, $oldEnv[$name], 'Process')
    }
}
