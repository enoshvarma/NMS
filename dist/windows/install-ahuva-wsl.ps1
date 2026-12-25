#Requires -Version 5.1
<#
.SYNOPSIS
    Ahuva NMS for Windows: installs Ahuva NMS in its own WSL 2 Linux system.

.DESCRIPTION
    Ahuva NMS developed by Ahuva Enosh Varma - Elevating Tech, Empowering Lives
    Support: Enosh Varma - https://github.com/enoshvarma/NMS/issues

    What this script does:
      1. Turns on WSL 2 (Windows Subsystem for Linux) when it is not on yet.
      2. Downloads the official Ubuntu image for WSL and checks its SHA-256 checksum.
      3. Creates the Linux system "AhuvaNMS" and runs the normal Ahuva NMS installer in it.
      4. Keeps Ahuva NMS running in the background and opens the Windows firewall
         for it on private and domain networks only.

    Run it again at any time to repair or update Ahuva NMS.

    Copyright (C) 2026 Ahuva Enosh Varma
    This program is free software: you can redistribute it and/or modify it under the
    terms of the GNU General Public License as published by the Free Software
    Foundation, either version 3 of the License, or (at your option) any later version.
    See LICENSE.txt.

.PARAMETER Unattended
    Do not ask questions: use the defaults and generate the admin password.

.PARAMETER NoMirroredNetworking
    Do not switch WSL to mirrored networking (see README.txt).
#>
[CmdletBinding()]
param(
    [switch]$Resume,
    [switch]$Unattended,
    [switch]$NoMirroredNetworking
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
Set-StrictMode -Version 2.0

$Distro       = 'AhuvaNMS'
$DataDir      = Join-Path $env:ProgramData 'AhuvaNMS'
$DistroDir    = Join-Path $env:LOCALAPPDATA 'AhuvaNMS\wsl'
$LogFile      = Join-Path $DataDir 'setup.log'
$InstallerUrl = 'https://raw.githubusercontent.com/enoshvarma/NMS/main/install.sh'
$SupportText  = 'Support: Enosh Varma - https://github.com/enoshvarma/NMS/issues'
$TaskLogon    = 'Ahuva NMS'
$TaskStartup  = 'Ahuva NMS (startup)'
$HyperVVmCreatorId = '{40E0AC32-46A5-438A-A0B2-2B479E8F2E90}'
$TotalSteps   = 7

function Get-SelfArguments {
    $list = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', ('"{0}"' -f $PSCommandPath))
    if ($Resume) { $list += '-Resume' }
    if ($Unattended) { $list += '-Unattended' }
    if ($NoMirroredNetworking) { $list += '-NoMirroredNetworking' }
    return $list
}

# ------------------------------------------------------------------ helpers
function Write-Step([string]$Text) {
    $script:Step++
    Write-Host ''
    Write-Host ('[{0}/{1}] {2}' -f $script:Step, $TotalSteps, $Text) -ForegroundColor Cyan
}
function Write-Ok([string]$Text) { Write-Host "  OK  $Text" -ForegroundColor Green }
function Write-Info([string]$Text) { Write-Host "  ..  $Text" }
function Write-Note([string]$Text) { Write-Host "  !!  $Text" -ForegroundColor Yellow }

function Wait-ForEnter {
    if (-not $Unattended) {
        Write-Host ''
        Read-Host '  Press Enter to close this window' | Out-Null
    }
}

function Stop-Setup([string]$Text, [int]$Code = 1) {
    Write-Host ''
    Write-Host "  ERROR: $Text" -ForegroundColor Red
    Write-Host "  Setup log: $LogFile"
    Write-Host '  Fix the problem, then run: Start menu > Ahuva NMS > Repair or update Ahuva NMS'
    Write-Host "  $SupportText"
    Wait-ForEnter
    try { Stop-Transcript | Out-Null } catch { }
    exit $Code
}

function Read-YesNo([string]$Question, [bool]$Default = $true) {
    if ($Unattended) { return $Default }
    $hint = if ($Default) { '[Y/n]' } else { '[y/N]' }
    while ($true) {
        $answer = (Read-Host "  $Question $hint").Trim().ToLowerInvariant()
        if ($answer -eq '') { return $Default }
        if ($answer -in @('y', 'yes')) { return $true }
        if ($answer -in @('n', 'no')) { return $false }
    }
}

# runs wsl.exe and returns its output as one string; the exit code is in $LASTEXITCODE
function Invoke-Wsl([string[]]$Arguments) {
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = & $Wsl @Arguments 2>&1 | ForEach-Object { "$_" }
    } finally {
        $ErrorActionPreference = $previous
    }
    return ((@($output) -join "`n") -replace "`0", '').Trim()
}

# runs a shell command as root inside the Ahuva NMS Linux system
function Invoke-Linux([string]$Command) {
    return Invoke-Wsl @('-d', $Distro, '-u', 'root', '-e', 'sh', '-c', $Command)
}

function Set-LinuxFile([string]$Path, [string]$Content) {
    $bytes = [Text.Encoding]::UTF8.GetBytes(($Content -replace "`r`n", "`n"))
    $encoded = [Convert]::ToBase64String($bytes)
    Invoke-Linux "echo $encoded | base64 -d > $Path" | Out-Null
    if ($LASTEXITCODE -ne 0) { Stop-Setup "Could not write $Path in the Linux system." }
}

function Get-WslVersion {
    $text = Invoke-Wsl @('--version')
    if ($LASTEXITCODE -ne 0 -or -not $text) { return $null }
    if ($text -match 'WSL[^:\n]*:\s*([0-9]+(\.[0-9]+)+)') { return [version]$Matches[1] }
    if ($text -match '([0-9]+\.[0-9]+\.[0-9]+(\.[0-9]+)?)') { return [version]$Matches[1] }
    return $null
}

function Get-Distros {
    $text = Invoke-Wsl @('--list', '--quiet')
    if ($LASTEXITCODE -ne 0) { return @() }
    return @($text -split "`n" | ForEach-Object { $_.Trim() } | Where-Object { $_ })
}

function Test-DistroExists { return (Get-Distros) -contains $Distro }

function Save-Download([string]$Url, [string]$OutFile) {
    $curl = Join-Path $env:WINDIR 'System32\curl.exe'
    if (Test-Path $curl) {
        & $curl -fL --retry 3 --retry-delay 5 -o $OutFile $Url
        if ($LASTEXITCODE -eq 0) { return }
        Write-Note 'Download with curl failed, trying again with PowerShell (this uses the Windows proxy settings).'
    }
    Invoke-WebRequest -Uri $Url -OutFile $OutFile -UseBasicParsing
}

function Get-WebText([string]$Url) {
    $response = Invoke-WebRequest -Uri $Url -UseBasicParsing
    if ($response.Content -is [byte[]]) { return [Text.Encoding]::UTF8.GetString($response.Content) }
    return [string]$response.Content
}

# newest official Ubuntu image for WSL: 26.04 LTS where available, otherwise 24.04 LTS
function Get-UbuntuImages {
    $arch = if ($env:PROCESSOR_ARCHITECTURE -eq 'ARM64') { 'arm64' } else { 'amd64' }
    $sources = @(
        @{ Base = 'https://releases.ubuntu.com/26.04/'; Pattern = "^ubuntu-26\.04(\.(\d+))?-wsl-$arch\.wsl$"; Label = 'Ubuntu 26.04 LTS' },
        @{ Base = 'https://cloud-images.ubuntu.com/wsl/releases/24.04/current/'; Pattern = "^ubuntu-noble-wsl-$arch-wsl\.rootfs\.tar\.gz$"; Label = 'Ubuntu 24.04 LTS' }
    )
    $images = @()
    foreach ($source in $sources) {
        try {
            $sums = Get-WebText ($source.Base + 'SHA256SUMS')
        } catch {
            continue
        }
        $found = @()
        foreach ($line in ($sums -split "`n")) {
            if ($line.Trim() -match '^([0-9a-fA-F]{64})\s+\*?(\S+)$') {
                $name = $Matches[2]; $hash = $Matches[1]
                if ($name -match $source.Pattern) {
                    $point = 0
                    if ($Matches.ContainsKey(2) -and $Matches[2]) { $point = [int]$Matches[2] }
                    $found += [pscustomobject]@{ Url = $source.Base + $name; Name = $name; Sha256 = $hash.ToUpperInvariant(); Label = $source.Label; Point = $point }
                }
            }
        }
        if ($found.Count -gt 0) {
            $images += ($found | Sort-Object Point -Descending | Select-Object -First 1)
        }
    }
    return $images
}

# the Windows network card that has the default gateway: its IPv4 address and LAN (at most a /24)
function Get-LanInfo {
    try {
        $config = Get-NetIPConfiguration -ErrorAction Stop |
            Where-Object { $_.IPv4DefaultGateway -and $_.IPv4Address -and $_.NetAdapter -and $_.NetAdapter.Status -eq 'Up' } |
            Select-Object -First 1
    } catch {
        return $null
    }
    if (-not $config) { return $null }
    $address = @($config.IPv4Address)[0]
    return [pscustomobject]@{ IP = $address.IPAddress; Network = (Get-NetworkCidr -Address $address.IPAddress -Length ([int]$address.PrefixLength)) }
}

function Get-NetworkCidr([string]$Address, [int]$Length) {
    if ($Length -lt 24) { $Length = 24 }
    $bytes = ([Net.IPAddress]::Parse($Address)).GetAddressBytes()
    [Array]::Reverse($bytes)
    $value = [BitConverter]::ToUInt32($bytes, 0)
    $mask = [uint32]([math]::Pow(2, 32) - [math]::Pow(2, 32 - $Length))
    $networkBytes = [BitConverter]::GetBytes([uint32]($value -band $mask))
    [Array]::Reverse($networkBytes)
    return '{0}/{1}' -f (New-Object Net.IPAddress (, $networkBytes)).ToString(), $Length
}

# Windows time zone name -> Linux (IANA) name, for the most used zones
function Get-LinuxTimeZone([string]$WindowsId = [TimeZoneInfo]::Local.Id) {
    $map = @{
        'India Standard Time' = 'Asia/Kolkata'; 'Sri Lanka Standard Time' = 'Asia/Colombo'; 'Nepal Standard Time' = 'Asia/Kathmandu'
        'Bangladesh Standard Time' = 'Asia/Dhaka'; 'Pakistan Standard Time' = 'Asia/Karachi'; 'Arabian Standard Time' = 'Asia/Dubai'
        'Arab Standard Time' = 'Asia/Riyadh'; 'Arabic Standard Time' = 'Asia/Baghdad'; 'Iran Standard Time' = 'Asia/Tehran'
        'Afghanistan Standard Time' = 'Asia/Kabul'; 'West Asia Standard Time' = 'Asia/Tashkent'; 'Myanmar Standard Time' = 'Asia/Yangon'
        'SE Asia Standard Time' = 'Asia/Bangkok'; 'Singapore Standard Time' = 'Asia/Singapore'; 'China Standard Time' = 'Asia/Shanghai'
        'Taipei Standard Time' = 'Asia/Taipei'; 'Tokyo Standard Time' = 'Asia/Tokyo'; 'Korea Standard Time' = 'Asia/Seoul'
        'Israel Standard Time' = 'Asia/Jerusalem'; 'Turkey Standard Time' = 'Europe/Istanbul'; 'Russian Standard Time' = 'Europe/Moscow'
        'GMT Standard Time' = 'Europe/London'; 'Greenwich Standard Time' = 'Atlantic/Reykjavik'; 'W. Europe Standard Time' = 'Europe/Berlin'
        'Romance Standard Time' = 'Europe/Paris'; 'Central Europe Standard Time' = 'Europe/Budapest'; 'Central European Standard Time' = 'Europe/Warsaw'
        'GTB Standard Time' = 'Europe/Bucharest'; 'FLE Standard Time' = 'Europe/Kyiv'; 'E. Europe Standard Time' = 'Europe/Chisinau'
        'Egypt Standard Time' = 'Africa/Cairo'; 'South Africa Standard Time' = 'Africa/Johannesburg'; 'E. Africa Standard Time' = 'Africa/Nairobi'
        'W. Central Africa Standard Time' = 'Africa/Lagos'; 'Morocco Standard Time' = 'Africa/Casablanca'; 'Eastern Standard Time' = 'America/New_York'
        'Central Standard Time' = 'America/Chicago'; 'Mountain Standard Time' = 'America/Denver'; 'US Mountain Standard Time' = 'America/Phoenix'
        'Pacific Standard Time' = 'America/Los_Angeles'; 'Alaskan Standard Time' = 'America/Anchorage'; 'Hawaiian Standard Time' = 'Pacific/Honolulu'
        'Atlantic Standard Time' = 'America/Halifax'; 'Canada Central Standard Time' = 'America/Regina'; 'Central Standard Time (Mexico)' = 'America/Mexico_City'
        'SA Pacific Standard Time' = 'America/Bogota'; 'E. South America Standard Time' = 'America/Sao_Paulo'; 'Argentina Standard Time' = 'America/Argentina/Buenos_Aires'
        'Pacific SA Standard Time' = 'America/Santiago'; 'AUS Eastern Standard Time' = 'Australia/Sydney'; 'E. Australia Standard Time' = 'Australia/Brisbane'
        'Cen. Australia Standard Time' = 'Australia/Adelaide'; 'W. Australia Standard Time' = 'Australia/Perth'; 'New Zealand Standard Time' = 'Pacific/Auckland'
        'UTC' = 'Etc/UTC'
    }
    if ($map.ContainsKey($WindowsId)) { return $map[$WindowsId] }
    return ''
}

# adds "networkingMode=mirrored" to the user's .wslconfig; returns added, already, other or skipped
function Set-MirroredNetworking([bool]$OtherDistros) {
    $path = Join-Path $env:USERPROFILE '.wslconfig'
    $lines = @()
    if (Test-Path $path) { $lines = @(Get-Content -Path $path) }
    $current = @($lines | Where-Object { $_ -match '^\s*networkingMode\s*=' })
    if ($current.Count -gt 0) {
        if ($current[0] -match '=\s*mirrored\s*$') { return 'already' }
        return 'other'
    }
    if ($OtherDistros) {
        Write-Note 'Mirrored networking lets network devices send traps and syslog to Ahuva NMS and lets other'
        Write-Note 'computers open it. It is a WSL setting, so it also applies to your other WSL Linux systems.'
        if ($Unattended -or -not (Read-YesNo 'Turn on mirrored networking for WSL?' $true)) { return 'skipped' }
    }
    if (Test-Path $path) { Copy-Item -Path $path -Destination "$path.ahuva-backup" -Force }
    $result = New-Object System.Collections.Generic.List[string]
    $added = $false
    foreach ($line in $lines) {
        $result.Add($line)
        if (-not $added -and $line -match '^\s*\[wsl2\]\s*$') { $result.Add('networkingMode=mirrored'); $added = $true }
    }
    if (-not $added) {
        if ($result.Count -gt 0) { $result.Add('') }
        $result.Add('[wsl2]')
        $result.Add('networkingMode=mirrored')
    }
    [IO.File]::WriteAllLines($path, $result)
    Set-Content -Path (Join-Path $DataDir 'wslconfig-mirrored-added') -Value $path
    return 'added'
}

function Set-AhuvaFirewall([bool]$Mirrored) {
    $rules = @(
        @{ Name = 'AhuvaNMS-Web'; Display = 'Ahuva NMS web interface'; Protocol = 'TCP'; Ports = @('80', '443') },
        @{ Name = 'AhuvaNMS-Traps'; Display = 'Ahuva NMS SNMP traps'; Protocol = 'UDP'; Ports = @('162') },
        @{ Name = 'AhuvaNMS-SyslogUdp'; Display = 'Ahuva NMS syslog (UDP)'; Protocol = 'UDP'; Ports = @('514') },
        @{ Name = 'AhuvaNMS-SyslogTcp'; Display = 'Ahuva NMS syslog (TCP)'; Protocol = 'TCP'; Ports = @('514') }
    )
    foreach ($rule in $rules) {
        try {
            Get-NetFirewallRule -Name $rule.Name -ErrorAction SilentlyContinue | Remove-NetFirewallRule
            New-NetFirewallRule -Name $rule.Name -DisplayName $rule.Display -Group 'Ahuva NMS' -Direction Inbound `
                -Action Allow -Protocol $rule.Protocol -LocalPort $rule.Ports -Profile Domain, Private | Out-Null
        } catch {
            Write-Note ("Could not add the Windows firewall rule '{0}': {1}" -f $rule.Display, $_.Exception.Message)
        }
        if ($Mirrored -and (Get-Command New-NetFirewallHyperVRule -ErrorAction SilentlyContinue)) {
            try {
                Get-NetFirewallHyperVRule -Name $rule.Name -ErrorAction SilentlyContinue | Remove-NetFirewallHyperVRule
                New-NetFirewallHyperVRule -Name $rule.Name -DisplayName $rule.Display -Direction Inbound -VMCreatorId $HyperVVmCreatorId `
                    -Protocol $rule.Protocol -LocalPorts $rule.Ports -Action Allow -Profiles Domain, Private | Out-Null
            } catch {
                Write-Note ("Could not add the WSL firewall rule '{0}': {1}" -f $rule.Display, $_.Exception.Message)
            }
        }
    }
}

function Register-KeepAlive {
    $user = $identity.Name
    $starter = Join-Path $PSScriptRoot 'ahuva-nms-start.ps1'
    $arguments = '-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "{0}"' -f $starter
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument $arguments
    $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable `
        -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) -MultipleInstances IgnoreNew
    # 1. while you are logged in to Windows (always works)
    $logon = New-ScheduledTaskPrincipal -UserId $user -LogonType Interactive -RunLevel Highest
    Register-ScheduledTask -TaskName $TaskLogon -Action $action -Trigger (New-ScheduledTaskTrigger -AtLogOn -User $user) `
        -Principal $logon -Settings $settings -Description 'Keeps Ahuva NMS running while you are logged in.' -Force | Out-Null
    # 2. from Windows start-up, before anyone logs in (works on most Windows versions)
    try {
        $s4u = New-ScheduledTaskPrincipal -UserId $user -LogonType S4U -RunLevel Highest
        Register-ScheduledTask -TaskName $TaskStartup -Action $action -Trigger (New-ScheduledTaskTrigger -AtStartup) `
            -Principal $s4u -Settings $settings -Description 'Starts Ahuva NMS when Windows starts.' -Force | Out-Null
    } catch {
        Write-Note 'Could not add the start-up task; Ahuva NMS will start when you log in.'
    }
    Start-ScheduledTask -TaskName $TaskLogon
}

# setup notes in ProgramData are read by tasks that run with administrator rights:
# only administrators and SYSTEM may change them
function Protect-DataDir {
    try {
        $acl = New-Object Security.AccessControl.DirectorySecurity
        $acl.SetAccessRuleProtection($true, $false)
        $inherit = [Security.AccessControl.InheritanceFlags]'ContainerInherit, ObjectInherit'
        $none = [Security.AccessControl.PropagationFlags]::None
        foreach ($entry in @(@('S-1-5-18', 'FullControl'), @('S-1-5-32-544', 'FullControl'), @('S-1-5-32-545', 'ReadAndExecute'))) {
            $sid = New-Object Security.Principal.SecurityIdentifier($entry[0])
            $rights = [Security.AccessControl.FileSystemRights]$entry[1]
            $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($sid, $rights, $inherit, $none, 'Allow')))
        }
        Set-Acl -Path $DataDir -AclObject $acl
    } catch {
        Write-Host ('  !!  Could not restrict access to {0}: {1}' -f $DataDir, $_.Exception.Message) -ForegroundColor Yellow
    }
}

# lets the helper functions be tested without running setup ($env:AHUVA_SETUP_LOAD_ONLY = '1'; . .\install-ahuva-wsl.ps1)
if ($env:AHUVA_SETUP_LOAD_ONLY -eq '1') { return }

# 64-bit PowerShell is needed: 32-bit programs cannot see wsl.exe
if ([Environment]::Is64BitOperatingSystem -and -not [Environment]::Is64BitProcess) {
    $ps64 = Join-Path $env:WINDIR 'Sysnative\WindowsPowerShell\v1.0\powershell.exe'
    $proc = Start-Process -FilePath $ps64 -ArgumentList (Get-SelfArguments) -Wait -PassThru -NoNewWindow
    exit $proc.ExitCode
}

# administrator rights are needed for WSL, the firewall and the scheduled tasks
$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = New-Object Security.Principal.WindowsPrincipal($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    try {
        $proc = Start-Process -FilePath 'powershell.exe' -ArgumentList (Get-SelfArguments) -Verb RunAs -Wait -PassThru
        exit $proc.ExitCode
    } catch {
        Write-Host 'Ahuva NMS setup needs administrator rights. Right-click it and choose "Run as administrator".' -ForegroundColor Red
        exit 5
    }
}

$env:WSL_UTF8 = '1'
$Wsl = Join-Path $env:WINDIR 'System32\wsl.exe'
$script:Step = 0

New-Item -ItemType Directory -Force -Path $DataDir | Out-Null
Protect-DataDir
try { Start-Transcript -Path $LogFile -Append | Out-Null } catch { }
try { $Host.UI.RawUI.WindowTitle = 'Ahuva NMS setup' } catch { }
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12


# ------------------------------------------------------------------ banner
Clear-Host
Write-Host '=================================================================' -ForegroundColor Cyan
Write-Host '  Ahuva NMS for Windows' -ForegroundColor Cyan
Write-Host '  Ahuva NMS developed by Ahuva Enosh Varma'
Write-Host '  Elevating Tech, Empowering Lives'
Write-Host '=================================================================' -ForegroundColor Cyan
Write-Host '  Ahuva NMS runs in its own Linux system (WSL 2) on this computer.'
Write-Host '  Keep this window open; setup takes about 10-20 minutes.'

# ------------------------------------------------------------------ 1. checks
Write-Step 'Checking this computer'
$os = Get-CimInstance Win32_OperatingSystem
$build = [int]$os.BuildNumber
if (-not [Environment]::Is64BitOperatingSystem) { Stop-Setup 'Ahuva NMS needs 64-bit Windows.' }
if ($build -lt 19041) { Stop-Setup ('Windows 10 version 2004 (build 19041) or newer is needed; this is build {0}. Run Windows Update first.' -f $build) }
$drive = Get-PSDrive -Name $DataDir.Substring(0, 1) -ErrorAction SilentlyContinue
if ($drive -and $drive.Free -lt 10GB) { Stop-Setup ('At least 10 GB of free disk space is needed on drive {0}:.' -f $drive.Name) }
$memoryGb = [math]::Round($os.TotalVisibleMemorySize / 1MB, 1)
if ($memoryGb -lt 4) { Write-Note ('This computer has {0} GB of memory; 8 GB or more is recommended.' -f $memoryGb) }
Write-Ok ('{0} (build {1}), {2} GB memory' -f $os.Caption, $build, $memoryGb)

# ------------------------------------------------------------------ 2. WSL
Write-Step 'Turning on WSL 2 (Windows Subsystem for Linux)'
$wslVersion = Get-WslVersion
if (-not $wslVersion) {
    Write-Info 'Installing WSL (this downloads it from Microsoft)...'
    & $Wsl --install --no-distribution
    $wslVersion = Get-WslVersion
    $pending = $false
    foreach ($feature in 'VirtualMachinePlatform', 'Microsoft-Windows-Subsystem-Linux') {
        try {
            $state = (Get-WindowsOptionalFeature -Online -FeatureName $feature -ErrorAction Stop).State.ToString()
            if ($state -ne 'Enabled') { $pending = $true }
        } catch { }
    }
    if ($pending -or -not $wslVersion) {
        $runOnce = 'HKCU:\Software\Microsoft\Windows\CurrentVersion\RunOnce'
        $command = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -File "{0}" -Resume' -f $PSCommandPath
        if ($Unattended) { $command += ' -Unattended' }
        if ($NoMirroredNetworking) { $command += ' -NoMirroredNetworking' }
        New-ItemProperty -Path $runOnce -Name 'AhuvaNMSSetup' -Value $command -PropertyType String -Force | Out-Null
        Write-Host ''
        Write-Note 'Windows must restart to finish turning on WSL.'
        Write-Note 'After the restart, log in again: Ahuva NMS setup continues by itself.'
        Wait-ForEnter
        try { Stop-Transcript | Out-Null } catch { }
        exit 3010
    }
}
Write-Info 'Checking for WSL updates...'
Invoke-Wsl @('--update') | Out-Null
$wslVersion = Get-WslVersion
if ($wslVersion) { Write-Ok "WSL $wslVersion is ready" } else { Write-Ok 'WSL is ready' }

# ------------------------------------------------------------------ 3. Linux system
Write-Step 'Creating the Ahuva NMS Linux system'
if (Test-DistroExists) {
    Write-Ok "The Linux system '$Distro' already exists - it will be repaired or updated"
} else {
    Write-Info 'Finding the newest official Ubuntu image for WSL...'
    $images = @(Get-UbuntuImages)
    if ($images.Count -eq 0) { Stop-Setup 'Could not reach releases.ubuntu.com or cloud-images.ubuntu.com. Check the internet connection.' }
    New-Item -ItemType Directory -Force -Path $DistroDir | Out-Null
    $imported = $false
    foreach ($image in $images) {
        $file = Join-Path $DataDir 'ubuntu-wsl.tar.gz'
        Write-Info ('Downloading {0} ({1}) - about 400 MB...' -f $image.Label, $image.Name)
        try {
            Save-Download -Url $image.Url -OutFile $file
        } catch {
            Write-Note ('Download failed: {0}' -f $_.Exception.Message)
            continue
        }
        $hash = (Get-FileHash -Path $file -Algorithm SHA256).Hash.ToUpperInvariant()
        if ($hash -ne $image.Sha256) {
            Remove-Item -Force $file
            Write-Note 'The download is damaged (checksum does not match); trying the next image.'
            continue
        }
        Write-Ok 'Download checked (SHA-256 checksum matches)'
        Write-Info 'Creating the Linux system (about a minute)...'
        $output = Invoke-Wsl @('--import', $Distro, $DistroDir, $file, '--version', '2')
        $code = $LASTEXITCODE
        Remove-Item -Force $file -ErrorAction SilentlyContinue
        if ($code -eq 0 -and (Test-DistroExists)) { $imported = $true; break }
        Write-Note "WSL could not create the Linux system: $output"
        if ($output -match 'HCS_E_HYPERV_NOT_INSTALLED|virtuali[sz]ation|0x80370102|BIOS') {
            Stop-Setup 'Virtualization is turned off. Turn on Intel VT-x / AMD-V (SVM) in the BIOS or UEFI settings of this computer, then run setup again.'
        }
    }
    if (-not $imported) { Stop-Setup 'The Ahuva NMS Linux system could not be created.' }
    Write-Ok "Linux system '$Distro' created in $DistroDir"
}

$wslConf = @'
# Ahuva NMS for Windows
[boot]
systemd=true

[user]
default=root

[interop]
appendWindowsPath=false
'@
Set-LinuxFile -Path '/etc/wsl.conf' -Content $wslConf

# ------------------------------------------------------------------ 4. networking
Write-Step 'Setting up networking'
$mirrored = $false
$natMode = $true
$mirroredSupported = ($build -ge 22621) -and $wslVersion -and ($wslVersion -ge [version]'2.0.0')
if ($NoMirroredNetworking) {
    Write-Info 'Mirrored networking not requested (-NoMirroredNetworking).'
} elseif (-not $mirroredSupported) {
    Write-Note 'Mirrored networking needs Windows 11 (22H2 or newer). On this Windows version Ahuva NMS can'
    Write-Note 'monitor and scan your network, but it cannot receive SNMP traps or syslog from other devices.'
} else {
    $others = @(Get-Distros | Where-Object { $_ -ne $Distro }).Count -gt 0
    $result = Set-MirroredNetworking -OtherDistros $others
    switch ($result) {
        'added' { $mirrored = $true; Write-Ok 'Mirrored networking turned on (WSL restarts now)' }
        'already' { $mirrored = $true; Write-Ok 'Mirrored networking is already on' }
        'other' { Write-Note 'Your .wslconfig already sets another networking mode; it was left unchanged.' }
        default { Write-Info 'Mirrored networking left off.' }
    }
}
if ($mirrored) { $natMode = $false }
$natFlag = Join-Path $DataDir 'nat-mode'
if ($natMode) {
    Set-Content -Path $natFlag -Value 'WSL NAT networking: web ports are forwarded by ahuva-nms-start.ps1'
} else {
    Remove-Item -Force $natFlag -ErrorAction SilentlyContinue
}

# restart WSL so wsl.conf (systemd) and .wslconfig changes take effect
Invoke-Wsl @('--shutdown') | Out-Null
Start-Sleep -Seconds 3
Invoke-Linux 'systemctl is-system-running --wait >/dev/null 2>&1; true' | Out-Null
$systemd = Invoke-Linux 'ps -p 1 -o comm='
if ($systemd -notmatch 'systemd') { Stop-Setup 'systemd did not start in the Linux system. Run "wsl --update" and try again.' }
Write-Ok 'Linux system started with systemd'
Set-AhuvaFirewall -Mirrored $mirrored
Write-Ok 'Firewall opened for Ahuva NMS on private and domain networks (web 80/443, traps 162, syslog 514)'

# ------------------------------------------------------------------ 5. Ahuva NMS
Write-Step 'Installing Ahuva NMS in the Linux system'
Write-Info 'The Ahuva NMS installer asks a few questions; press Enter to accept the value in [brackets].'
$lan = Get-LanInfo
$timeZone = Get-LinuxTimeZone
$assignments = @()
if ($lan) {
    $assignments += "AHUVA_HOST=$($lan.IP)"
    $assignments += "AHUVA_NETWORKS=$($lan.Network)"
}
if ($timeZone) { $assignments += "AHUVA_TIMEZONE=$timeZone" }
$flags = ''
if ($Unattended) { $flags = '--yes' }
$command = 'set -e; command -v curl >/dev/null 2>&1 || { apt-get update -qq && apt-get install -y -qq curl ca-certificates; }; ' +
    "curl -fsSL --retry 3 $InstallerUrl -o /root/ahuva-install.sh; env $($assignments -join ' ') bash /root/ahuva-install.sh $flags"
& $Wsl -d $Distro -u root -e bash -c $command
if ($LASTEXITCODE -ne 0) {
    Stop-Setup ('The Ahuva NMS installer stopped (code {0}). Its log is in the Linux system: /var/log/ahuva-nms-install.log' -f $LASTEXITCODE)
}
Write-Ok 'Ahuva NMS installed'

# ------------------------------------------------------------------ 6. keep it running
Write-Step 'Keeping Ahuva NMS running in the background'
try {
    Register-KeepAlive
    Write-Ok "Scheduled tasks '$TaskLogon' and '$TaskStartup' added"
} catch {
    Write-Note ('Could not add the scheduled tasks: {0}' -f $_.Exception.Message)
}

# ------------------------------------------------------------------ 7. done
Write-Step 'Done'
$credentials = Invoke-Linux 'cat /root/ahuva-nms-credentials.txt 2>/dev/null'
Write-Host ''
Write-Host '=================================================================' -ForegroundColor Green
Write-Host '  Ahuva NMS is installed!' -ForegroundColor Green
Write-Host '=================================================================' -ForegroundColor Green
Write-Host '  On this computer : https://localhost/'
if ($lan) { Write-Host ('  From other PCs   : https://{0}/' -f $lan.IP) }
Write-Host ''
if ($credentials) {
    foreach ($line in ($credentials -split "`n")) {
        if ($line -match '^(Admin user|Admin password)') { Write-Host "  $line" }
    }
    Write-Host '  (all details: Start menu > Ahuva NMS > Ahuva NMS Linux console, then: cat /root/ahuva-nms-credentials.txt)'
}
Write-Host ''
Write-Host '  The browser warns about the certificate the first time: it is the'
Write-Host '  server''s own certificate. Choose Advanced > Continue.'
if ($natMode) {
    Write-Host ''
    Write-Note 'WSL NAT networking: other PCs reach Ahuva NMS through port forwarding; SNMP traps and syslog'
    Write-Note 'from network devices cannot reach it. Use Windows 11 or an Ubuntu server for those.'
}
Write-Host ''
Write-Host '  Keep this computer switched on: Ahuva NMS monitors your network while it runs.'
Write-Host "  Ahuva NMS developed by Ahuva Enosh Varma - $SupportText"
Wait-ForEnter
try { Stop-Transcript | Out-Null } catch { }
exit 0
