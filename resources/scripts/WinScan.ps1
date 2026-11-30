<#
.SYNOPSIS
    Windows Health Scanner - read-only health check that uploads a JSON report.

.DESCRIPTION
    Reads OS, CPU, RAM, disk, process, service and Event Log data. Nothing on the
    PC is changed. The result is posted to the internal WinScan server.
    Compatible with Windows PowerShell 5.1 and PowerShell 7.

.EXAMPLE
    powershell.exe -ExecutionPolicy AllSigned -File WinScan.ps1 -SessionId <uuid> -UploadUrl https://winscan.local/api/upload
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidatePattern('^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$')]
    [string]$SessionId,

    [Parameter(Mandatory = $true)]
    [ValidatePattern('^https?://')]
    [string]$UploadUrl,

    [ValidateRange(1, 720)]
    [int]$EventHours = 168,

    # Events counted per log (the summary); more than this is reported as capped.
    [ValidateRange(100, 20000)]
    [int]$PerLogLimit = 2000,

    # Event details sent to the server, most severe and newest first.
    [ValidateRange(50, 1000)]
    [int]$MaxEventDetails = 1000
)

Set-StrictMode -Version 2.0
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'Continue'

$script:TotalSteps = 12

# Windows PowerShell 5.1 can serialise arrays as {"value":[...],"Count":n} when this ETS entry is loaded.
Remove-TypeData -TypeName System.Array -ErrorAction SilentlyContinue
$script:Activity = 'Windows Health Scanner'

function Write-ScanStep {
    param([int]$Step, [string]$Status)
    $pct = [int][math]::Floor(($Step / $script:TotalSteps) * 100)
    Write-Progress -Activity $script:Activity -Status ("{0}% - {1}" -f $pct, $Status) -PercentComplete $pct
    Write-Host ("[{0,3}%] {1}" -f $pct, $Status)
}

function Invoke-Safely {
    # A failed probe must not abort the whole scan; the server treats null as "unknown".
    param([scriptblock]$Probe, $Default = $null, [string]$Name)
    try {
        & $Probe
    } catch {
        Write-Warning ("{0} gagal dibaca: {1}" -f $Name, $_.Exception.Message)
        $Default
    }
}

function Get-FirstLine {
    param([string]$Text, [int]$Max = 300)
    if ([string]::IsNullOrWhiteSpace($Text)) { return $null }
    $line = ($Text -split "`r?`n" | Where-Object { $_.Trim() } | Select-Object -First 1)
    if ($null -eq $line) { return $null }
    $line = $line.Trim()
    if ($line.Length -gt $Max) { $line = $line.Substring(0, $Max) }
    return $line
}

function Get-PrimaryIPv4 {
    $isUsable = {
        param($ip)
        $ip -and $ip -notlike '127.*' -and $ip -notlike '169.254.*' -and $ip -ne '0.0.0.0'
    }

    if (Get-Command Get-NetIPConfiguration -ErrorAction SilentlyContinue) {
        $withGateway = Get-NetIPConfiguration -ErrorAction SilentlyContinue |
            Where-Object { $_.IPv4DefaultGateway -and $_.NetAdapter -and $_.NetAdapter.Status -eq 'Up' } |
            ForEach-Object { $_.IPv4Address } |
            Where-Object { & $isUsable $_.IPAddress } |
            Select-Object -First 1
        if ($withGateway) { return $withGateway.IPAddress }

        $preferred = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
            Where-Object { $_.AddressState -eq 'Preferred' -and (& $isUsable $_.IPAddress) } |
            Sort-Object InterfaceMetric |
            Select-Object -First 1
        if ($preferred) { return $preferred.IPAddress }
    }

    $legacy = Get-CimInstance Win32_NetworkAdapterConfiguration -Filter 'IPEnabled = TRUE' |
        Sort-Object { if ($_.DefaultIPGateway) { 0 } else { 1 } } |
        ForEach-Object { $_.IPAddress } |
        Where-Object { $_ -match '^\d{1,3}(\.\d{1,3}){3}$' -and (& $isUsable $_) } |
        Select-Object -First 1
    return $legacy
}

function Get-CpuLoad {
    # WMI perf class is locale independent (Get-Counter paths are translated on non-English Windows).
    $samples = @()
    for ($i = 0; $i -lt 3; $i++) {
        $cpu = Get-CimInstance Win32_PerfFormattedData_PerfOS_Processor -Filter "Name = '_Total'"
        $samples += [double]$cpu.PercentProcessorTime
        if ($i -lt 2) { Start-Sleep -Milliseconds 700 }
    }
    return [math]::Round(($samples | Measure-Object -Average).Average, 1)
}

function Test-ProcessSuspended {
    # Store/UWP apps (Settings, Photos, Calculator) are suspended in the background and then
    # report Responding = False although they are not hung.
    param($Process)
    try {
        $threads = @($Process.Threads)
        if ($threads.Count -eq 0) { return $false }
        foreach ($thread in $threads) {
            if ([string]$thread.ThreadState -ne 'Wait' -or [string]$thread.WaitReason -ne 'Suspended') { return $false }
        }
        return $true
    } catch {
        return $false
    }
}

function ConvertTo-ProcessRow {
    # Processes can exit or deny access while being read; skip those instead of failing the scan.
    param($Process)
    try {
        $cpu = $null
        try { $cpu = [math]::Round($Process.TotalProcessorTime.TotalSeconds, 1) } catch { $cpu = $null }
        $responding = $true
        try { $responding = [bool]$Process.Responding } catch { $responding = $true }
        [pscustomobject][ordered]@{
            Name       = $Process.ProcessName
            Id         = $Process.Id
            RamMB      = [math]::Round($Process.WorkingSet64 / 1MB, 1)
            CpuSec     = $cpu
            Responding = $responding
        }
    } catch {
        $null
    }
}

function Test-ProcessHung {
    param($Process)
    try {
        return ($Process.MainWindowHandle -ne 0 -and -not $Process.Responding -and -not (Test-ProcessSuspended $Process))
    } catch {
        return $false
    }
}

$scanStarted = Get-Date
Write-Host ''
Write-Host '=== Windows Health Scanner (read-only) ===' -ForegroundColor Cyan
Write-Host ("Sesi : {0}" -f $SessionId)
Write-Host ''

# 1. System identity
Write-ScanStep 0 'Memulai scan'
Write-ScanStep 1 'Membaca informasi sistem operasi'
$os = Get-CimInstance Win32_OperatingSystem
$uptimeHours = [math]::Round(((Get-Date) - $os.LastBootUpTime).TotalHours, 1)
$fastStartup = Invoke-Safely -Name 'Fast Startup' -Probe {
    $value = Get-ItemProperty -Path 'HKLM:\SYSTEM\CurrentControlSet\Control\Session Manager\Power' -Name HiberbootEnabled -ErrorAction Stop
    [bool]($value.HiberbootEnabled -eq 1)
}

# 2. Network
Write-ScanStep 2 'Mendeteksi alamat IPv4 aktif'
$ipAddress = Invoke-Safely -Name 'IP address' -Probe { Get-PrimaryIPv4 }

# 3. CPU
Write-ScanStep 3 'Mengukur beban CPU (3 sampel)'
$cpuLoad = Invoke-Safely -Name 'CPU' -Probe { Get-CpuLoad }

# 4. Memory
Write-ScanStep 4 'Membaca pemakaian RAM'
$totalRamGb = [math]::Round($os.TotalVisibleMemorySize / 1MB, 2)
$freeRamGb = [math]::Round($os.FreePhysicalMemory / 1MB, 2)
$usedRamPct = if ($os.TotalVisibleMemorySize -gt 0) {
    [math]::Round((1 - ($os.FreePhysicalMemory / $os.TotalVisibleMemorySize)) * 100, 1)
} else { $null }

# 5. Logical disks
Write-ScanStep 5 'Membaca kapasitas drive'
$logicalDisks = @(Invoke-Safely -Name 'Logical disk' -Default @() -Probe {
    Get-CimInstance Win32_LogicalDisk -Filter 'DriveType = 3' | ForEach-Object {
        $freePct = if ($_.Size -gt 0) { [math]::Round(($_.FreeSpace / $_.Size) * 100, 1) } else { $null }
        [ordered]@{
            DeviceID   = $_.DeviceID
            VolumeName = $_.VolumeName
            FileSystem = $_.FileSystem
            SizeGB     = [math]::Round($_.Size / 1GB, 2)
            FreeGB     = [math]::Round($_.FreeSpace / 1GB, 2)
            FreePct    = $freePct
        }
    }
})
$systemDrive = $logicalDisks | Where-Object { $_.DeviceID -eq $env:SystemDrive } | Select-Object -First 1

# 6. Physical disks
Write-ScanStep 6 'Membaca status fisik disk'
$physicalDisks = @(Invoke-Safely -Name 'Physical disk' -Default @() -Probe {
    if (-not (Get-Command Get-PhysicalDisk -ErrorAction SilentlyContinue)) { return @() }
    Get-PhysicalDisk | ForEach-Object {
        [ordered]@{
            FriendlyName      = [string]$_.FriendlyName
            MediaType         = [string]$_.MediaType
            HealthStatus      = [string]$_.HealthStatus
            OperationalStatus = (@($_.OperationalStatus) | ForEach-Object { [string]$_ }) -join ', '
            SizeGB            = if ($_.Size) { [math]::Round($_.Size / 1GB, 1) } else { $null }
        }
    }
})

# 7. Processes
Write-ScanStep 7 'Mencari proses dengan RAM/CPU tertinggi'
$allProcesses = @(Get-Process)
$processRows = @($allProcesses | ForEach-Object { ConvertTo-ProcessRow $_ } | Where-Object { $null -ne $_ })
$topByRam = $processRows | Sort-Object -Property { $_.RamMB } -Descending | Select-Object -First 10
$topByCpu = $processRows | Where-Object { $null -ne $_.CpuSec } | Sort-Object -Property { $_.CpuSec } -Descending | Select-Object -First 10
$topProcesses = @(@($topByRam) + @($topByCpu) |
    Sort-Object -Property { $_.Id } -Unique |
    Sort-Object -Property { $_.RamMB } -Descending)

# 8. Hung GUI apps (checked twice so a momentary busy window is not reported)
Write-ScanStep 8 'Memeriksa aplikasi yang tidak merespons (hang)'
$suspects = @($allProcesses | Where-Object { Test-ProcessHung $_ })
$hungApps = @()
if ($suspects.Count -gt 0) {
    Start-Sleep -Seconds 3
    $hungApps = @($suspects | ForEach-Object {
        $current = Get-Process -Id $_.Id -ErrorAction SilentlyContinue
        $row = if ($current -and (Test-ProcessHung $current)) { ConvertTo-ProcessRow $current } else { $null }
        if ($null -ne $row) {
            [ordered]@{
                Name            = $row.Name
                Id              = $row.Id
                MainWindowTitle = $current.MainWindowTitle
                RamMB           = $row.RamMB
                CpuSec          = $row.CpuSec
            }
        }
    })
}

# 9. Services
Write-ScanStep 9 'Memeriksa service Automatic yang berhenti'
$stoppedServices = @(Invoke-Safely -Name 'Service' -Default @() -Probe {
    Get-CimInstance Win32_Service -Filter "StartMode = 'Auto' AND State = 'Stopped'" | ForEach-Object {
        [ordered]@{
            Name        = $_.Name
            DisplayName = $_.DisplayName
            StartMode   = $_.StartMode
            State       = $_.State
        }
    }
})

# 10. Event Log: every readable log, Critical/Error/Warning
Write-ScanStep 10 ("Membaca semua Event Log (critical/error/warning) {0} jam terakhir" -f $EventHours)
$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
$eventStart = (Get-Date).AddHours(-$EventHours)
$eventSummary = @()
$skippedLogs = @()
$detailCandidates = New-Object System.Collections.Generic.List[object]

# Analytic/Debug logs cannot be queried newest-first and are normally disabled.
$eventLogs = @(Get-WinEvent -ListLog * -ErrorAction SilentlyContinue |
    Where-Object { $_.IsEnabled -and $_.RecordCount -gt 0 -and [string]$_.LogType -notin @('Analytical', 'Debug') })
if (-not $isAdmin) { $skippedLogs += 'Security' }

$logIndex = 0
foreach ($log in $eventLogs) {
    $logIndex++
    if ($logIndex % 25 -eq 0) {
        Write-Progress -Activity $script:Activity -Status ("83% - Event Log {0}/{1}: {2}" -f $logIndex, $eventLogs.Count, $log.LogName) -PercentComplete 83
    }

    try {
        $events = @(Get-WinEvent -FilterHashtable @{ LogName = $log.LogName; Level = @(1, 2, 3); StartTime = $eventStart } -MaxEvents $PerLogLimit -ErrorAction Stop)
    } catch {
        if ($_.FullyQualifiedErrorId -notlike 'NoMatchingEventsFound*') { $skippedLogs += $log.LogName }
        continue
    }

    $eventSummary += [ordered]@{
        LogName  = $log.LogName
        Critical = @($events | Where-Object { $_.Level -eq 1 }).Count
        Error    = @($events | Where-Object { $_.Level -eq 2 }).Count
        Warning  = @($events | Where-Object { $_.Level -eq 3 }).Count
        Capped   = ($events.Count -ge $PerLogLimit)
    }

    # Keep a bounded set per log so one noisy log cannot crowd out the rest.
    $errorQuota = if ($log.LogName -in @('System', 'Application')) { 300 } else { 50 }
    $events | Where-Object { $_.Level -le 2 } | Select-Object -First $errorQuota | ForEach-Object { $detailCandidates.Add($_) }
    $events | Where-Object { $_.Level -eq 3 } | Select-Object -First 30 | ForEach-Object { $detailCandidates.Add($_) }
}

$recentErrors = @($detailCandidates |
    Sort-Object -Property @{ Expression = { $_.Level } }, @{ Expression = { $_.TimeCreated }; Descending = $true } |
    Select-Object -First $MaxEventDetails |
    ForEach-Object {
        $appName = $null
        # Properties[0] is the faulting/hung program for Application Error (1000) and Application Hang (1002), in every UI language.
        if ($_.LogName -eq 'Application' -and $_.ProviderName -in @('Application Error', 'Application Hang') -and $_.Properties.Count -gt 0) {
            $appName = [string]$_.Properties[0].Value
        }
        $message = $null
        try { $message = Get-FirstLine $_.Message } catch { $message = $null }
        [ordered]@{
            ProviderName     = $_.ProviderName
            Id               = $_.Id
            Level            = [int]$_.Level
            LevelDisplayName = $_.LevelDisplayName
            LogName          = $_.LogName
            TimeCreated      = if ($_.TimeCreated) { $_.TimeCreated.ToUniversalTime().ToString('o') } else { $null }
            Message          = $message
            app_name         = $appName
        }
    })

$payload = [ordered]@{
    session_id            = $SessionId
    hostname              = $env:COMPUTERNAME
    ip_address            = $ipAddress
    os_caption            = $os.Caption
    uptime_hours          = $uptimeHours
    fast_startup_enabled  = $fastStartup
    cpu_load_pct          = $cpuLoad
    used_ram_pct          = $usedRamPct
    free_ram_gb           = $freeRamGb
    total_ram_gb          = $totalRamGb
    c_drive_free_pct      = if ($systemDrive) { $systemDrive.FreePct } else { $null }
    c_drive_free_gb       = if ($systemDrive) { $systemDrive.FreeGB } else { $null }
    logical_disks         = $logicalDisks
    physical_disks        = $physicalDisks
    top_processes         = $topProcesses
    hung_apps             = $hungApps
    stopped_auto_services = $stoppedServices
    is_admin              = [bool]$isAdmin
    event_hours           = $EventHours
    event_summary         = $eventSummary
    event_skipped_logs    = @($skippedLogs | Sort-Object -Unique)
    recent_errors         = $recentErrors
}

# 11. Upload
Write-ScanStep 11 'Mengirim hasil ke server'
$json = $payload | ConvertTo-Json -Depth 6 -Compress
$body = [System.Text.Encoding]::UTF8.GetBytes($json)

try {
    [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
    $response = Invoke-RestMethod -Uri $UploadUrl -Method Post -Body $body `
        -ContentType 'application/json; charset=utf-8' -Headers @{ Accept = 'application/json' } `
        -UseBasicParsing -TimeoutSec 60
} catch {
    Write-Progress -Activity $script:Activity -Completed
    $detail = $_.Exception.Message
    if ($_.ErrorDetails -and $_.ErrorDetails.Message) { $detail = $_.ErrorDetails.Message }
    Write-Host ''
    Write-Host ("Upload gagal: {0}" -f $detail) -ForegroundColor Red
    exit 1
}

$elapsed = [math]::Round(((Get-Date) - $scanStarted).TotalSeconds)
Write-ScanStep 12 ("Selesai dalam {0} detik" -f $elapsed)
Write-Progress -Activity $script:Activity -Completed
$color = switch ($response.status) { 'problem' { 'Red' } 'warning' { 'Yellow' } default { 'Green' } }

Write-Host ''
Write-Host ("PC      : {0}" -f $response.hostname)
Write-Host ("Status  : {0}" -f ([string]$response.status).ToUpper()) -ForegroundColor $color
Write-Host ("Problem : {0}  Warning : {1}  Rekomendasi : {2}" -f $response.problems, $response.warnings, $response.recommendations)
exit 0
