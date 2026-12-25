; Ahuva NMS for Windows - setup program (NSIS 3)
; Ahuva NMS developed by Ahuva Enosh Varma - Elevating Tech, Empowering Lives
; Copyright (C) 2026 Ahuva Enosh Varma - GNU GPL v3 or later, see LICENSE.txt
;
; Build on Linux:    sudo apt install nsis && ./build.sh
; Build on Windows:  makensis AhuvaNMS-Setup.nsi

Unicode true
!include "MUI2.nsh"
!include "x64.nsh"
!include "LogicLib.nsh"
!include "WinVer.nsh"

!ifndef VERSION
  !define VERSION "1.1.0"
!endif
!define APP_NAME "Ahuva NMS"
!define PUBLISHER "Ahuva Enosh Varma"
!define WEB_URL "https://localhost/"
!define PROJECT_URL "https://github.com/enoshvarma/NMS"
!define UNINSTALL_KEY "Software\Microsoft\Windows\CurrentVersion\Uninstall\AhuvaNMS"
!define POWERSHELL "$WINDIR\System32\WindowsPowerShell\v1.0\powershell.exe"

Name "${APP_NAME}"
OutFile "AhuvaNMS-Setup.exe"
InstallDir "$PROGRAMFILES64\Ahuva NMS"
RequestExecutionLevel admin
SetCompressor /SOLID lzma
ShowInstDetails show
ShowUninstDetails show
BrandingText "Ahuva NMS developed by Ahuva Enosh Varma"

VIProductVersion "${VERSION}.0"
VIAddVersionKey "ProductName" "${APP_NAME}"
VIAddVersionKey "CompanyName" "${PUBLISHER}"
VIAddVersionKey "FileDescription" "Ahuva NMS setup"
VIAddVersionKey "FileVersion" "${VERSION}"
VIAddVersionKey "ProductVersion" "${VERSION}"
VIAddVersionKey "LegalCopyright" "Copyright (C) 2026 Ahuva Enosh Varma and contributors - GNU GPL v3"
VIAddVersionKey "Comments" "Elevating Tech, Empowering Lives"

!define MUI_ICON "ahuva-nms.ico"
!define MUI_UNICON "ahuva-nms.ico"
!define MUI_ABORTWARNING

!define MUI_WELCOMEPAGE_TITLE "Welcome to Ahuva NMS"
!define MUI_WELCOMEPAGE_TEXT "Ahuva NMS monitors your network: it finds your switches, routers, printers, cameras and computers, draws a live map, and warns you about loops, storms and outages.$\r$\n$\r$\nOn Windows, Ahuva NMS runs in its own Linux system (WSL 2) on this computer. Setup turns on WSL when needed, downloads the official Ubuntu image (about 400 MB) and installs Ahuva NMS in it.$\r$\n$\r$\nYou need: 64-bit Windows 10 (2004 or newer) or Windows 11, an internet connection and about 10 GB of free disk space. Setup takes 10-20 minutes; Windows may ask to restart once.$\r$\n$\r$\nAhuva NMS developed by Ahuva Enosh Varma$\r$\nElevating Tech, Empowering Lives"
!insertmacro MUI_PAGE_WELCOME
!insertmacro MUI_PAGE_LICENSE "../../LICENSE.txt"
!insertmacro MUI_PAGE_INSTFILES
!define MUI_FINISHPAGE_TITLE "Ahuva NMS setup finished"
!define MUI_FINISHPAGE_TEXT "Ahuva NMS opens in your web browser at ${WEB_URL}$\r$\n$\r$\nThe browser warns about the certificate the first time: it is the server's own certificate. Choose Advanced, then Continue.$\r$\n$\r$\nStart menu > Ahuva NMS has the web address, a repair and update tool and the Linux console."
!define MUI_FINISHPAGE_LINK "Open Ahuva NMS"
!define MUI_FINISHPAGE_LINK_LOCATION "${WEB_URL}"
!insertmacro MUI_PAGE_FINISH

!define MUI_UNCONFIRMPAGE_TEXT_TOP "This removes Ahuva NMS from this computer, including its Linux system and ALL its data: devices, graphs, alerts and settings. Back up anything you want to keep first."
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES

!insertmacro MUI_LANGUAGE "English"

Function .onInit
  ${IfNot} ${RunningX64}
    MessageBox MB_ICONSTOP "Ahuva NMS needs 64-bit Windows 10 (version 2004 or newer) or Windows 11."
    Abort
  ${EndIf}
  ${IfNot} ${AtLeastBuild} 19041
    MessageBox MB_ICONSTOP "Ahuva NMS needs Windows 10 version 2004 (build 19041) or newer, or Windows 11. Run Windows Update first."
    Abort
  ${EndIf}
  SetRegView 64
FunctionEnd

Function un.onInit
  SetRegView 64
FunctionEnd

Section "Ahuva NMS" SecMain
  SectionIn RO
  SetOutPath "$INSTDIR"
  File "install-ahuva-wsl.ps1"
  File "uninstall-ahuva-wsl.ps1"
  File "ahuva-nms-start.ps1"
  File "ahuva-nms.ico"
  File "README.txt"
  File "/oname=LICENSE.txt" "../../LICENSE.txt"
  WriteUninstaller "$INSTDIR\Uninstall.exe"

  ; Settings > Apps entry
  WriteRegStr HKLM "${UNINSTALL_KEY}" "DisplayName" "${APP_NAME}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "DisplayVersion" "${VERSION}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "Publisher" "${PUBLISHER}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "DisplayIcon" "$INSTDIR\ahuva-nms.ico"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "URLInfoAbout" "${PROJECT_URL}"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "HelpLink" "${PROJECT_URL}/issues"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "InstallLocation" "$INSTDIR"
  WriteRegStr HKLM "${UNINSTALL_KEY}" "UninstallString" '"$INSTDIR\Uninstall.exe"'
  WriteRegDWORD HKLM "${UNINSTALL_KEY}" "NoModify" 1
  WriteRegDWORD HKLM "${UNINSTALL_KEY}" "NoRepair" 1

  ; shortcuts
  WriteINIStr "$INSTDIR\Ahuva NMS.url" "InternetShortcut" "URL" "${WEB_URL}"
  WriteINIStr "$INSTDIR\Ahuva NMS.url" "InternetShortcut" "IconFile" "$INSTDIR\ahuva-nms.ico"
  WriteINIStr "$INSTDIR\Ahuva NMS.url" "InternetShortcut" "IconIndex" "0"
  CreateDirectory "$SMPROGRAMS\Ahuva NMS"
  CopyFiles /SILENT "$INSTDIR\Ahuva NMS.url" "$SMPROGRAMS\Ahuva NMS"
  CopyFiles /SILENT "$INSTDIR\Ahuva NMS.url" "$DESKTOP"
  ${DisableX64FSRedirection}
  CreateShortCut "$SMPROGRAMS\Ahuva NMS\Repair or update Ahuva NMS.lnk" "${POWERSHELL}" '-NoProfile -ExecutionPolicy Bypass -File "$INSTDIR\install-ahuva-wsl.ps1"' "$INSTDIR\ahuva-nms.ico"
  CreateShortCut "$SMPROGRAMS\Ahuva NMS\Ahuva NMS Linux console.lnk" "$WINDIR\System32\wsl.exe" "-d AhuvaNMS -u root --cd ~" "$INSTDIR\ahuva-nms.ico"
  ${EnableX64FSRedirection}
  CreateShortCut "$SMPROGRAMS\Ahuva NMS\Read me.lnk" "$INSTDIR\README.txt"
  CreateShortCut "$SMPROGRAMS\Ahuva NMS\Uninstall Ahuva NMS.lnk" "$INSTDIR\Uninstall.exe"

  ; WSL, the Linux system and Ahuva NMS itself, in a console window
  DetailPrint "Setting up WSL and the Ahuva NMS Linux system."
  DetailPrint "A console window shows the progress and asks a few questions - keep it open."
  ${DisableX64FSRedirection}
  ExecWait '"${POWERSHELL}" -NoProfile -ExecutionPolicy Bypass -File "$INSTDIR\install-ahuva-wsl.ps1"' $0
  ${EnableX64FSRedirection}
  ${If} $0 == 3010
    DetailPrint "Windows must restart to finish turning on WSL; setup continues after the restart."
    SetRebootFlag true
  ${ElseIf} $0 != 0
    DetailPrint "Ahuva NMS setup did not finish (code $0)."
    MessageBox MB_ICONEXCLAMATION "Ahuva NMS setup did not finish (code $0).$\r$\n$\r$\nThe log is in C:\ProgramData\AhuvaNMS\setup.log. Fix the problem shown in the console window, then run Start menu > Ahuva NMS > Repair or update Ahuva NMS."
  ${Else}
    DetailPrint "Ahuva NMS is installed."
  ${EndIf}
SectionEnd

Section "Uninstall"
  ${DisableX64FSRedirection}
  ExecWait '"${POWERSHELL}" -NoProfile -ExecutionPolicy Bypass -File "$INSTDIR\uninstall-ahuva-wsl.ps1"' $0
  ${EnableX64FSRedirection}

  Delete "$DESKTOP\Ahuva NMS.url"
  RMDir /r "$SMPROGRAMS\Ahuva NMS"
  Delete "$INSTDIR\install-ahuva-wsl.ps1"
  Delete "$INSTDIR\uninstall-ahuva-wsl.ps1"
  Delete "$INSTDIR\ahuva-nms-start.ps1"
  Delete "$INSTDIR\ahuva-nms.ico"
  Delete "$INSTDIR\README.txt"
  Delete "$INSTDIR\LICENSE.txt"
  Delete "$INSTDIR\Ahuva NMS.url"
  Delete "$INSTDIR\Uninstall.exe"
  RMDir "$INSTDIR"
  DeleteRegKey HKLM "${UNINSTALL_KEY}"
SectionEnd
