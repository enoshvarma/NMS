#!/usr/bin/env bash
# Builds the Ahuva NMS Windows setup program (AhuvaNMS-Setup.exe) with NSIS 3.
#   Ubuntu/Debian: sudo apt install nsis      macOS: brew install makensis
#   ./build.sh [version]
set -euo pipefail
cd "$(dirname "$0")"
version=${1:-1.1.0}
makensis -V2 -DVERSION="$version" AhuvaNMS-Setup.nsi
sha256sum AhuvaNMS-Setup.exe | tee AhuvaNMS-Setup.exe.sha256
