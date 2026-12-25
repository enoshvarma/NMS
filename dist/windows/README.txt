Ahuva NMS for Windows
=====================
Ahuva NMS developed by Ahuva Enosh Varma - Elevating Tech, Empowering Lives

Ahuva NMS monitors your network: it finds switches, routers, printers, cameras
and computers, draws a live map, and warns you about loops, storms and outages.
On Windows it runs in its own Linux system (WSL 2) on this computer.


Requirements
------------
- 64-bit Windows 10 version 2004 (build 19041) or newer, or Windows 11
  (Windows 11 22H2 or newer is recommended, see "Good to know")
- Virtualization turned on in the BIOS/UEFI (Intel VT-x or AMD-V / SVM)
- 8 GB of memory recommended, 10 GB of free disk space
- An internet connection during setup


Install
-------
1. Run AhuvaNMS-Setup.exe and allow it to make changes to this computer.
   Windows SmartScreen may say "Windows protected your PC" because the setup
   program is not code-signed: choose "More info", then "Run anyway".
2. A console window opens. Answer the questions; press Enter to accept the
   suggested value in [brackets].
3. If Windows asks to restart (the first time WSL is turned on), restart and
   log in again: setup continues by itself.
4. Open https://localhost/ (desktop icon "Ahuva NMS").
   Other computers open https://<IP address of this computer>/
   The browser warns about the certificate the first time: it is the server's
   own certificate. Choose Advanced, then Continue.


What setup changes on this computer
-----------------------------------
- Turns on WSL 2 and creates the Linux system "AhuvaNMS"
  (stored in %LOCALAPPDATA%\AhuvaNMS\wsl).
- Windows 11: adds "networkingMode=mirrored" to %USERPROFILE%\.wslconfig so
  network devices can send SNMP traps and syslog to Ahuva NMS. It is not
  changed if you already chose another networking mode; when you have other
  WSL Linux systems, setup asks first. A backup is saved as .wslconfig.ahuva-backup.
- Windows firewall: allows web (TCP 80 and 443), SNMP traps (UDP 162) and
  syslog (UDP and TCP 514) on private and domain networks only - never on
  public networks.
- Two scheduled tasks keep Ahuva NMS running: "Ahuva NMS" (while you are
  logged in) and "Ahuva NMS (startup)" (from Windows start-up).
- Windows 10: forwards the web ports 80 and 443 to the Linux system
  (netsh interface portproxy).


Safe on live networks
---------------------
Ahuva NMS only reads from your devices: SNMP read-only queries, ping, and a few
TCP connection checks to recognise device types. It never changes a device's
configuration and never shuts down ports. Discovery scans only the networks
you allow, at a limited rate, and only recommends devices to add.


Good to know
------------
- Monitoring runs while this computer runs: keep it switched on and set
  Power options > Sleep to "Never". For 24/7 monitoring of a large network,
  install Ahuva NMS on an Ubuntu server instead (one command, see the project page).
- Windows 10 uses WSL NAT networking: SNMP traps and syslog from network
  devices cannot reach Ahuva NMS there. Polling, discovery, maps, loop
  detection and alerts work.
- Repair or update: Start menu > Ahuva NMS > Repair or update Ahuva NMS.
- Linux console: Start menu > Ahuva NMS > Ahuva NMS Linux console.
  All login details: cat /root/ahuva-nms-credentials.txt
- Logs: C:\ProgramData\AhuvaNMS\setup.log (Windows setup) and
  /var/log/ahuva-nms-install.log (in the Linux system).


Uninstall
---------
Settings > Apps > Ahuva NMS > Uninstall.
This deletes the Ahuva NMS Linux system and all Ahuva NMS data.


License
-------
Ahuva NMS is free software under the GNU General Public License version 3 or
later (LICENSE.txt). Copyright (C) 2026 Ahuva Enosh Varma; portions copyright
their respective authors (see AUTHORS.md in the source code).
Source code: https://github.com/enoshvarma/NMS

Support: Enosh Varma - https://github.com/enoshvarma/NMS/issues
