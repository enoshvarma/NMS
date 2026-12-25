#Requires -Version 5.1
<#
    Ahuva NMS for Windows: removes the Ahuva NMS Linux system and everything setup added.
    Run by the uninstaller (Settings > Apps > Ahuva NMS > Uninstall).

    WARNING: this deletes the Ahuva NMS Linux system with all its data (devices, graphs,
    alerts and settings).

    Ahuva NMS developed by Ahuva Enosh Varma - Elevating Tech, Empowering Lives
    Copyright (C) 2026 Ahuva Enosh Varma - GNU GPL v3 or later, see LICENSE.txt
#>
$ErrorActionPreference = 'Continue'
$env:WSL_UTF8 = '1'
$Distro = 'AhuvaNMS'
$Wsl = Join-Path $env:WINDIR 'System32\wsl.exe'
$DataDir = Join-Path $env:ProgramData 'AhuvaNMS'

Write-Host 'Removing Ahuva NMS...'

# 1. background tasks
foreach ($task in 'Ahuva NMS', 'Ahuva NMS (startup)') {
    Stop-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $task -Confirm:$false -ErrorAction SilentlyContinue
}
Get-CimInstance Win32_Process -Filter "Name = 'powershell.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.CommandLine -like '*ahuva-nms-start.ps1*' } |
    ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }

# 2. the Linux system and its data
$distros = (& $Wsl --list --quiet 2>$null | Out-String) -replace "`0", ''
if (($distros -split "`r?`n" | ForEach-Object { $_.Trim() }) -contains $Distro) {
    & $Wsl --terminate $Distro 2>$null | Out-Null
    & $Wsl --unregister $Distro | Out-Null
    Write-Host "  Linux system '$Distro' removed"
}

# 3. firewall rules and port forwarding
Get-NetFirewallRule -Group 'Ahuva NMS' -ErrorAction SilentlyContinue | Remove-NetFirewallRule -ErrorAction SilentlyContinue
if (Get-Command Remove-NetFirewallHyperVRule -ErrorAction SilentlyContinue) {
    foreach ($name in 'AhuvaNMS-Web', 'AhuvaNMS-Traps', 'AhuvaNMS-SyslogUdp', 'AhuvaNMS-SyslogTcp') {
        Remove-NetFirewallHyperVRule -Name $name -ErrorAction SilentlyContinue
    }
}
if (Test-Path (Join-Path $DataDir 'nat-mode')) {
    foreach ($port in 80, 443) {
        & netsh.exe interface portproxy delete v4tov4 listenaddress=0.0.0.0 listenport=$port | Out-Null
    }
}

# 4. the mirrored networking line that setup added to .wslconfig
$marker = Join-Path $DataDir 'wslconfig-mirrored-added'
if (Test-Path $marker) {
    $path = (Get-Content -Path $marker -Raw).Trim()
    if ($path -and (Test-Path $path)) {
        $lines = @(Get-Content -Path $path | Where-Object { $_ -notmatch '^\s*networkingMode\s*=\s*mirrored\s*$' })
        [IO.File]::WriteAllLines($path, [string[]]$lines)
        Write-Host '  Mirrored networking setting removed from .wslconfig'
    }
}

# 5. setup files
Remove-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\RunOnce' -Name 'AhuvaNMSSetup' -ErrorAction SilentlyContinue
Remove-Item -Recurse -Force -Path $DataDir -ErrorAction SilentlyContinue
Remove-Item -Recurse -Force -Path (Join-Path $env:LOCALAPPDATA 'AhuvaNMS') -ErrorAction SilentlyContinue
Write-Host 'Ahuva NMS was removed.'
exit 0
