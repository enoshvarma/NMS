#Requires -Version 5.1
<#
    Ahuva NMS for Windows: starts the Ahuva NMS Linux system and keeps it running.
    Started by the scheduled tasks "Ahuva NMS" and "Ahuva NMS (startup)".

    Ahuva NMS developed by Ahuva Enosh Varma - Elevating Tech, Empowering Lives
    Copyright (C) 2026 Ahuva Enosh Varma - GNU GPL v3 or later, see LICENSE.txt
#>
$ErrorActionPreference = 'Continue'
$env:WSL_UTF8 = '1'
$Distro = 'AhuvaNMS'
$Wsl = Join-Path $env:WINDIR 'System32\wsl.exe'
$NatFlag = Join-Path (Join-Path $env:ProgramData 'AhuvaNMS') 'nat-mode'

# start the Linux system and wait until its services are running
& $Wsl -d $Distro -u root -e sh -c 'systemctl is-system-running --wait >/dev/null 2>&1; true' | Out-Null

# NAT networking (Windows 10): forward the web ports from Windows to the Linux system,
# whose address changes every time it starts
if (Test-Path $NatFlag) {
    $address = (& $Wsl -d $Distro -u root -e sh -c 'set -- $(hostname -I); echo $1' | Out-String).Trim()
    if ($address -match '^\d{1,3}(\.\d{1,3}){3}$') {
        foreach ($port in 80, 443) {
            & netsh.exe interface portproxy delete v4tov4 listenaddress=0.0.0.0 listenport=$port | Out-Null
            & netsh.exe interface portproxy add v4tov4 listenaddress=0.0.0.0 listenport=$port connectaddress=$address connectport=$port | Out-Null
        }
    }
}

# WSL stops a Linux system when no Windows program is attached to it: stay attached
while ($true) {
    & $Wsl -d $Distro -u root -e sleep infinity
    Start-Sleep -Seconds 15
}
