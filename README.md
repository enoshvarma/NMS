# Ahuva NMS

**Ahuva NMS developed by Ahuva Enosh Varma**
*Elevating Tech, Empowering Lives*

Ahuva NMS is an auto-discovering network monitoring system. It discovers devices over CDP, FDP, LLDP, OSPF, BGP, SNMP and ARP, and supports a wide range of network hardware and operating systems, including Cisco, Juniper, Aruba, Allied Telesis, HP, Linux and Windows.

## Features

**Ahuva network intelligence** (user guide: [GUIDE.md](GUIDE.md))

- **Safe network discovery** – scans only the networks you allow, rate limited and read only, and recommends which devices to add
- **End device identification** – every PC, printer, camera, phone, NAS, UPS and IoT device found from the switches' MAC address tables, with brand, type, switch port and VLAN
- **Live topology** – physical (L2) and logical (L3) maps that draw and refresh themselves, with end devices, path tracing, hourly history and PNG / draw.io export
- **Network health** – loop, broadcast storm, MAC flapping, spanning tree, unmanaged switch and lost link detection, with advice for each problem
- **Real-time syslog and SNMP traps**, ready-made alert rules and **WhatsApp** alerts
- **HTTPS by default**, read-only user roles and NVD vulnerability matching

**Monitoring platform**

- SNMP polling, graphs and historical performance data
- Alerting (email, WhatsApp, Slack, Teams, Telegram, webhooks and more)
- Device, port, wireless, sensor and service monitoring
- REST API, distributed polling, role-based access
- Dark theme by default

## Installation

### Ubuntu or Debian server

One command on a fresh Ubuntu 24.04 or 26.04 server (full guide: [INSTALL.md](INSTALL.md)):

```bash
curl -fsSL https://raw.githubusercontent.com/enoshvarma/NMS/main/install.sh | sudo bash
```

The installer asks six questions, sets up everything and prints the web address and admin login at the end.
Automatic code updates are **off** by default; see INSTALL.md for how to update.

### Windows 10 / 11

Download and run **[AhuvaNMS-Setup.exe](https://github.com/enoshvarma/NMS/raw/main/dist/windows/AhuvaNMS-Setup.exe)**.
It sets up Ahuva NMS inside Windows Subsystem for Linux (WSL 2) and adds a Start menu shortcut.
See [Install on Windows](INSTALL.md#install-on-windows) for requirements. A Linux server is recommended for monitoring large networks.

## Support

For issues, support and customisation contact:

**Enosh Varma** – [varmaenosh@gmail.com](mailto:varmaenosh@gmail.com)

## License

Ahuva NMS is distributed under the GNU General Public License v3.0. See [LICENSE.txt](LICENSE.txt).

- Ahuva NMS branding and modifications: Copyright (C) 2026 Ahuva Enosh Varma
- Other portions: Copyright (C) their respective authors, see [AUTHORS.md](AUTHORS.md)
