<#
.SYNOPSIS
    Monitor the local QuickQ proxy and alert when the link goes down.

.DESCRIPTION
    Every interval, checks two layers:
      1. TCP reachability of the local proxy port (127.0.0.1:8800).
      2. A real HTTPS request through the proxy. http_code != 000 means the
         upstream node is alive (DNS is poisoned on this machine, so a bare
         TCP / Test-NetConnection check always fails and proves nothing).
    Alerts only after N consecutive failures, and once again on recovery.
    Every round is appended to a CSV log so you can correlate with Codex
    "reconnecting" / "network permission was revoked" events afterwards.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\proxy-monitor.ps1
    powershell -ExecutionPolicy Bypass -File .\proxy-monitor.ps1 -IntervalSeconds 5 -Once
    powershell -ExecutionPolicy Bypass -File .\proxy-monitor.ps1 -NoToast -Beep
#>
[CmdletBinding()]
param(
    [string]$ProxyHost       = '127.0.0.1',
    [int]   $ProxyPort       = 8800,
    [string]$TargetUrl       = 'https://chatgpt.com/',
    [int]   $IntervalSeconds = 10,
    [int]   $FailThreshold   = 3,
    [int]   $TimeoutSeconds  = 8,
    [string]$LogPath         = '',
    [switch]$NoToast,
    [switch]$Beep,
    [switch]$Once
)

$ErrorActionPreference = 'Continue'
$proxyUri = "http://${ProxyHost}:${ProxyPort}"
if ([string]::IsNullOrWhiteSpace($LogPath)) {
    $LogPath = Join-Path $PSScriptRoot 'proxy-monitor.log'
}

if (-not (Test-Path -LiteralPath $LogPath)) {
    'timestamp,state,port_open,http_code,elapsed_ms,detail' |
        Out-File -LiteralPath $LogPath -Encoding utf8
}

$notify = $null
if (-not $NoToast) {
    try {
        Add-Type -AssemblyName System.Windows.Forms -ErrorAction Stop
        Add-Type -AssemblyName System.Drawing   -ErrorAction Stop
        $notify = New-Object System.Windows.Forms.NotifyIcon
        $notify.Icon = [System.Drawing.SystemIcons]::Information
        $notify.BalloonTipTitle = 'Proxy monitor'
        $notify.Visible = $true
    } catch {
        Write-Warning "Tray notification unavailable: $($_.Exception.Message)"
        $notify = $null
    }
}

function Test-ProxyPort {
    param([string]$HostName, [int]$Port, [int]$TimeoutMs = 2000)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $iar = $client.BeginConnect($HostName, $Port, $null, $null)
        if (-not $iar.AsyncWaitHandle.WaitOne($TimeoutMs, $false)) { return $false }
        $client.EndConnect($iar)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Test-ProxyRequest {
    param([string]$Proxy, [string]$Url, [int]$Timeout)
    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $raw = & curl.exe --silent --max-time $Timeout --proxy $Proxy `
                      --output NUL --write-out '%{http_code}' $Url 2>$null
    $sw.Stop()
    $code = [string]($raw | Select-Object -Last 1)
    if ([string]::IsNullOrWhiteSpace($code)) { $code = '000' }
    return @{ Code = $code.Trim(); ElapsedMs = [int]$sw.ElapsedMilliseconds }
}

function Send-Alert {
    param([string]$Title, [string]$Text, [string]$Color)
    $stamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    Write-Host "[$stamp] $Title - $Text" -ForegroundColor $Color
    if ($null -ne $notify) {
        try {
            $notify.ShowBalloonTip(6000, $Title, $Text,
                [System.Windows.Forms.ToolTipIcon]::Warning)
        } catch {}
    }
    if ($Beep) { try { [Console]::Beep(880, 250) } catch {} }
}

Write-Host "Monitoring $proxyUri -> $TargetUrl every ${IntervalSeconds}s" -ForegroundColor Cyan
Write-Host "Alert after $FailThreshold consecutive failures. Log: $LogPath" -ForegroundColor Cyan
Write-Host 'Press Ctrl+C to stop.' -ForegroundColor Gray

$state = 'unknown'
$failStreak = 0

try {
    while ($true) {
        $stamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
        $portOpen = Test-ProxyPort -HostName $ProxyHost -Port $ProxyPort -TimeoutMs 2000

        if ($portOpen) {
            $r = Test-ProxyRequest -Proxy $proxyUri -Url $TargetUrl -Timeout $TimeoutSeconds
            $code = $r.Code
            $elapsed = $r.ElapsedMs
        } else {
            $code = '000'
            $elapsed = 0
        }

        $ok = ($portOpen -and $code -ne '000')
        if ($ok) { $failStreak = 0 } else { $failStreak++ }

        $stateText = 'down'
        if ($ok) { $stateText = 'up' }
        $detail = "proxy=$proxyUri target=$TargetUrl"
        if (-not $portOpen) { $detail = "proxy port ${ProxyHost}:${ProxyPort} unreachable" }

        "$stamp,$stateText,$portOpen,$code,$elapsed,$detail" |
            Out-File -LiteralPath $LogPath -Encoding utf8 -Append

        $line = "[$stamp] $($stateText.ToUpper()) port=$portOpen http=$code ${elapsed}ms"
        if ($ok) { Write-Host $line -ForegroundColor Green }
        else     { Write-Host $line -ForegroundColor Red }

        if ((-not $ok) -and $failStreak -ge $FailThreshold -and $state -ne 'down') {
            $state = 'down'
            Send-Alert -Title 'Proxy DOWN' `
                -Text "QuickQ $proxyUri failed $failStreak times in a row. Reconnect or switch node." `
                -Color 'Red'
        }
        if ($ok -and $state -eq 'down') {
            $state = 'up'
            Send-Alert -Title 'Proxy UP' -Text "Link recovered (http=$code)." -Color 'Green'
        }
        if ($ok -and $state -eq 'unknown') { $state = 'up' }

        if ($Once) { break }
        Start-Sleep -Seconds $IntervalSeconds
    }
} finally {
    if ($null -ne $notify) {
        $notify.Visible = $false
        $notify.Dispose()
    }
    Write-Host "Stopped. Log: $LogPath" -ForegroundColor Gray
}
