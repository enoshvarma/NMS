# Ahuva NMS – User Guide

Ahuva NMS developed by Ahuva Enosh Varma · *Elevating Tech, Empowering Lives*

This guide covers what Ahuva NMS adds on top of standard network monitoring:
automatic discovery, end device identification, live topology, loop and storm detection, real-time logs and alerts.
For installation see [INSTALL.md](INSTALL.md).

| Page | Menu | What it is for |
|---|---|---|
| Discovery | **Devices → Discovery** | Find devices on your networks and get a recommendation for each one |
| End Devices | **Devices → End Devices** | Every PC, printer, camera, phone and IoT device, with brand, type and switch port |
| Network Health | **Devices → Network Health** | Loops, storms, MAC flapping, spanning tree problems and lost links |
| Live Topology | **Maps → Live Topology** | A map of switches, routers and end devices that updates by itself |
| Appearance | **User menu → Appearance** | Choose one of 14 themes, light or dark, density, high contrast and colour-blind safe colours |

---

## Safe on live networks

Ahuva NMS was built to run on production networks during working hours.

* **Read only.** It never changes a device. No SNMP SET, no configuration changes and no port shutdowns. Problems are reported with advice; a person decides what to do.
* **Only the networks you list are scanned.** Nothing outside them is touched. Each network can be at most a /16 (65,536 addresses), you can exclude ranges, and one scan stops at 4,096 hosts.
* **Gentle scanning.** One ping every 20 ms, at most 16 hosts checked at the same time, short timeouts.
* **No logins and no attacks.** The port check only opens a TCP connection to about 20 well known ports (web, printing, file sharing, remote desktop, cameras and similar) and closes it. No passwords are tried and no vulnerabilities are exploited.
* **Recommend only.** Found devices are listed with a recommendation. Nothing is added to monitoring until you click **Add**, unless you turn on automatic adding yourself.

Tip: tell the customer's security team before the first scan. An intrusion detection system may notice the port check. If that is a problem, switch off **Check common ports to identify device types** in the Discovery settings; ping, DNS and SNMP still work.

---

## 1. Find devices automatically (Discovery)

### Choose the networks

The installer asks which networks to scan and suggests the server's own network.
To change them later open **Devices → Discovery → Settings** and enter one network per line, for example:

```
192.168.1.0/24
10.20.0.0/22
```

Settings on the same page:

| Setting | Default | Meaning |
|---|---|---|
| Never scan | empty | Addresses or ranges that are never touched, such as medical or industrial equipment |
| Scan automatically every | 6 hours | 0 means only when you click **Scan now** |
| Add devices that answer SNMP automatically | off | When on, recommended devices are added without asking |
| Check common ports to identify device types | on | The TCP port check that helps identify printers, cameras, PCs and servers |
| Discovery enabled | on | Turns scheduled scans on or off |

SNMP communities and SNMPv3 users are taken from **Settings → Polling → SNMP → Default Credentials**. Add the credentials your devices use there before the first scan; the Discovery page shows a reminder with a link while none are saved.

### What a scan does

1. Ping sweep of the allowed networks.
2. Reverse DNS name for each host that answers.
3. SNMP read of the system name, description and type, using your configured credentials.
4. TCP port check (optional), web page title and NetBIOS name, to identify the kind of device.

Click **Scan now** to start a scan at once and watch the progress live.

### Recommendations

| Recommendation | Meaning |
|---|---|
| **Recommended: add** | SNMP answers. Add it to monitor ports, traffic, health and the MAC tables used by End Devices and Topology. |
| **Enable SNMP** | It looks like a switch, router, firewall or server but SNMP did not answer. Enable SNMP on it or add its credentials, then scan again. |
| **Add with ping** | A printer, camera, UPS or similar without SNMP. Add it to watch up/down state and latency. |
| **End device** | A PC, phone or similar. It does not need to be monitored; End Devices lists it, with its switch port, once the switch it is plugged into is monitored. |
| **No action** | Already monitored, or nothing more is known yet. |

Use **Add**, **Add (ping only)**, **Add all recommended** or **Ignore** for each host.

---

## 2. End devices

**Devices → End Devices** lists every device seen on your network, including devices that are not monitored.

Every 15 minutes Ahuva NMS reads the MAC address tables, ARP tables and LLDP/CDP neighbours of your monitored switches and routers (read only). Each MAC address is placed on the switch port it is connected to. Uplinks between switches are recognised and skipped, so a device is shown on its real access port.

For every device you see:

* **Type** – printer, camera, NVR, PC (Windows, Mac or Linux), server, storage, IP phone, mobile, access point, UPS, IoT, door controller and more
* **Brand** – from the MAC address vendor list (35,000+ vendors, built in, works without internet)
* **IP address, host name, switch, port and VLAN**
* **First seen, last seen and moves** between ports
* **Confidence** and the reasons behind it, for example "MAC vendor Brother; printer ports 631/9100 open; web page title Brother MFC-L2750DW"

The type is worked out from all the clues together: MAC vendor, open ports, web page title, NetBIOS name, LLDP and SNMP. Monitored devices use the type and operating system detected by monitoring.

Phones and laptops often use a random "private" MAC address on Wi-Fi. Such devices are shown as a likely mobile device with low confidence, because the address does not reveal the brand.

Search by IP address, name, MAC address, brand or type, filter by type, and export the list as CSV.

---

## 3. Live topology

**Maps → Live Topology** draws the network by itself.

* **Physical (L2)** – switches, routers, firewalls and access points from LLDP/CDP, link aggregations shown as one link.
* **Logical (L3)** – routers and the IP subnets they connect.
* **End devices** – switch on to show PCs, printers and cameras under their switch ports.
* **Tiered layout** – the core (spanning tree root, routers and firewalls) at the top, then distribution and access layers.
* **Link colours** – up, down, and blocked by spanning tree. Devices with open network issues are marked.
* **Trace path** – pick two devices to see the path between them. Blocked links are avoided unless they are the only way.
* **Export** – PNG picture, draw.io diagram or JSON.
* **History** – a snapshot is saved every hour. Compare any snapshot with now to see which devices and links appeared or disappeared.

The map refreshes every 30 seconds while it is open.

---

## 4. Network health

**Devices → Network Health** is checked every 5 minutes. Messages from switches, such as loop or BPDU guard messages, are checked as they arrive.

| Problem | How it is found |
|---|---|
| **Loop: cable between two ports of the same switch** | The switch sees itself as an LLDP/CDP neighbour |
| **Loop: redundant link not blocked** | Two active links between the same switches with no spanning tree blocking and no link aggregation |
| **Broadcast or multicast storm** | More than 1,000 broadcast or 5,000 multicast packets per second on a port (several ports at once means a loop is likely) |
| **MAC address flapping** | The same MAC address on two access ports of one switch at the same time |
| **Loop reported by a switch** | Syslog messages about MAC flapping, loop protection, BPDU guard or storm control |
| **Spanning tree keeps changing** | 10 or more topology changes in 5 minutes, or a new root bridge |
| **Possible unmanaged switch or hub** | 4 or more devices behind one access port that is not an access point or a virtual machine host |
| **Link between switches lost** | An LLDP/CDP neighbour disappeared |
| **New device on the network** | A MAC address seen for the first time |

Each issue shows its severity, the switch and port, when it started and advice on how to fix it.
**Acknowledge** an issue to stop its alerts. Issues resolve themselves when the problem is gone, and come back as new if it returns.
**Check now** runs all checks at once.

Ahuva NMS never shuts a port by itself; turn on loop protection, BPDU guard and storm control on your switches for automatic protection.

---

## 5. Real-time syslog and SNMP traps

The installer sets up the server to receive:

* **Syslog** on UDP and TCP port 514 – shown under **Overview → Syslog** and used by Network Health.
* **SNMP traps** on UDP port 162 – shown in the device event log (for example "Interface went Down").

Point your devices at the Ahuva NMS server. Cisco IOS example (replace 192.168.1.50 with your server):

```
logging host 192.168.1.50
logging trap warnings
snmp-server host 192.168.1.50 version 2c AhuvaRO
snmp-server enable traps snmp linkdown linkup
```

Other brands have equivalent "syslog server" and "trap receiver" settings. Messages and traps are matched to a monitored device by the address they come from (any interface address Ahuva NMS knows for that device); those from unknown senders are not stored, so add a device before pointing its logs at the server.

---

## 6. Alerts

### Ready-made alert rules

Open **Alerts → Alert Rules → Create rule from collection** and search for **Ahuva NMS**:

| Rule | Severity |
|---|---|
| Ahuva NMS: Network loop detected | critical |
| Ahuva NMS: Broadcast or multicast storm | critical |
| Ahuva NMS: Spanning tree keeps changing | warning |
| Ahuva NMS: Link between switches lost | warning |
| Ahuva NMS: Possible unmanaged switch or hub | warning |
| Ahuva NMS: New spanning tree root bridge | warning |
| Ahuva NMS: New device on the network | ok (information) |

The issue rules alert while an issue is open and not acknowledged, and recover when it is resolved or acknowledged.

### Where alerts are sent

Under **Alerts → Alert Transports** add email, Microsoft Teams, Slack, Telegram, webhooks and many more, or **WhatsApp**:

| Field | Value |
|---|---|
| Phone number ID | From Meta for Developers → WhatsApp → API Setup (not the phone number itself) |
| Access token | A permanent token of a system user with the `whatsapp_business_messaging` permission |
| Send to | Phone numbers in international format, comma separated, for example `+91 98765 43210` |
| Message template | Optional. An approved template with one body parameter. WhatsApp requires a template to reach people who have not messaged your business number in the last 24 hours |

Use **Test** on the transport to send a test message.

---

## 7. Security

* **HTTPS** is on by default with a certificate created during installation. Browsers show a warning the first time; accept it, or replace the files `/etc/ssl/ahuva-nms/ahuva-nms.crt` and `/etc/ssl/ahuva-nms/ahuva-nms.key` with your own certificate and run `sudo systemctl reload nginx`.
* **Firewall** – if `ufw` is active the installer opens only the ports Ahuva NMS uses: 80 and 443 (web), 161/162 UDP (SNMP and traps) and 514 (syslog).
* **Vulnerabilities** – **Devices → Vulnerabilities** matches device software versions against the public NVD CVE list.
* **Users and roles** – create read-only users for viewers under **Settings → Manage Users**. Read-only users can view Live Topology, End Devices and Network Health, but cannot open Discovery, scan, add devices, acknowledge issues or change settings.

---

## 8. Settings and commands

All settings can be changed under **Settings → Global Settings → Ahuva Network**, or with `lnms config:set` as the `librenms` user:

| Setting | Default | Meaning |
|---|---|---|
| `ahuva.discovery.networks` | from installer | Networks that may be scanned |
| `ahuva.discovery.exclude` | none | Ranges never scanned |
| `ahuva.discovery.scan_interval` | 6 | Hours between scans, 0 = manual only |
| `ahuva.discovery.auto_add` | false | Add devices that answer SNMP automatically |
| `ahuva.discovery.tcp_probes` | true | TCP port check during scans |
| `ahuva.discovery.ping_interval` | 20 | Milliseconds between pings |
| `ahuva.discovery.concurrency` | 16 | Hosts checked at the same time |
| `ahuva.discovery.max_hosts` | 4096 | Hosts per scan |
| `ahuva.l2_refresh` | 15 | Minutes between MAC/ARP/LLDP refreshes |
| `ahuva.endpoint_retention` | 30 | Days to keep end devices that are no longer seen |
| `ahuva.health.broadcast_pps` | 1000 | Broadcast storm threshold, packets per second |
| `ahuva.health.multicast_pps` | 5000 | Multicast storm threshold, packets per second |
| `ahuva.health.stp_changes` | 10 | Spanning tree changes in 5 minutes before warning |
| `ahuva.health.unmanaged_macs` | 4 | Devices behind one access port before warning |
| `ahuva.appearance.theme` | t01 | Default theme for users who have not chosen one |
| `ahuva.appearance.density` | comfortable | Default density: comfortable or compact |
| `ahuva.appearance.locked` | false | Everyone uses the default theme and density |

Example: `sudo su - librenms -c "lnms config:set ahuva.discovery.scan_interval 12"`

Commands (they also run by themselves on schedule):

| Command | What it does |
|---|---|
| `lnms ahuva:scan` | Scan the allowed networks now |
| `lnms ahuva:refresh-l2` | Re-read MAC, ARP and LLDP/CDP tables now |
| `lnms ahuva:health` | Run all network health checks now |
| `lnms ahuva:topology-snapshot` | Save a topology snapshot now |
| `lnms ahuva:import-ouis` | Reload the built-in MAC vendor list |

The log of these jobs is `/opt/librenms/logs/ahuva.log`.

---

## 9. Themes and appearance

Open the user menu (your name, top right) and choose **Appearance**. Every change applies at once, without reloading the page, and is saved to your account, so it follows you to any browser.

* **Theme** – 14 themes, each with its own colours, fonts and corners. Click a preview card to use it.
* **Light or dark** – Light, Dark, or *Same as my computer*, which follows the light/dark setting of your computer and changes with it. Campus Health and Cloud Summary also have **Midnight**, a deeper dark for night shifts. The light/dark switch in the user menu still works too.
* **Density** – *Compact* fits more rows on the screen.
* **High contrast** – stronger text, lines and focus outlines.
* **Colour-blind safe status colours** – "up" turns blue instead of green, so it stays apart from red for red-green colour blindness. Every status also has its own shape and word (circle with a tick for up, triangle for warning, cross for down, and so on), so colour is never the only sign.
* **Wall screen** – text and rows 1.5 times bigger, for a control-room screen.
* **Accent colour** – Jade Console has four accent colours.
* **Reset to default** goes back to the default theme.

Administrators see **Default for everyone** at the bottom of the page: the theme and density for users who have not chosen, and a switch that makes everybody use them. Users can still choose light or dark, contrast, colour-blind safe colours and wall screen. The same settings are under **Settings → Global Settings → Ahuva Network → Appearance**.

All fonts are served by your Ahuva NMS server; nothing is loaded from the internet.

### Menu layouts

Each theme also brings its own menu layout. The preview cards on the Appearance page name it.

| Layout | Themes | What you see |
|---|---|---|
| Top menu | Campus Health, Digital Twin, Status Wall | The menu runs across the top. |
| Side menu | Cloud Summary, Service Levels, Time Travel, Jade Console, Indigo Observe | The menu runs down the left side; point at a section to see its pages. |
| Icon rail | Health Orbit, Sensor Tree | A slim column of icons on the left; point at an icon to see its name and pages. |
| Side menu and tool rail | AI Workspace | The side menu, plus a column of tools on the right: search, alerts, notifications, appearance, settings, help. |
| Three menu rows | Heat Map Ops | Row 1: logo, search and user menu. Row 2: the sections. Row 3: the pages of the current section. |
| Side menu and tabs | Map Violet | The side menu, plus tabs across the top with the pages of the current section. |
| Top menu and page panel | Path Slate | The top menu, plus a panel on the left with the pages of the current section. The « button folds it away; the choice is remembered in that browser. |

The section you are in is highlighted. On screens narrower than 1440 pixels the side menu shrinks to icons, and the page panel opens over the page instead of beside it. On phones the menu folds into the ☰ button, and a bar at the bottom gives Home, Alerts, Devices and Search.

### Icons, numbers and tables

Each theme also brings its own icon style, number tiles and table style, everywhere in the interface: menus, home page, topology and lists.

| Icon style | Themes | What you see |
|---|---|---|
| Line | Campus Health, Health Orbit, Service Levels, AI Workspace, Sensor Tree, Indigo Observe, Map Violet | Outline icons. |
| Line with a light fill | Cloud Summary | Outline icons with a light fill inside. |
| Line with a glow | Digital Twin | Outline icons that glow softly in dark mode. |
| Solid | Time Travel, Jade Console | Filled icons. |
| Solid with a status badge | Status Wall | Filled icons; devices carry a small status mark at the bottom right. |
| Tiles | Heat Map Ops | Devices are white icons on square tiles in their status colour; menus keep outline icons. |
| Rings | Path Slate | Devices are outline icons inside a ring in their status colour; menus keep outline icons. |

**Number tiles.** Status Wall fills a whole tile with the status colour when something is wrong (a tile with nothing wrong stays grey). Every other theme shows the number on the card with its status mark.

**Tables.** Jade Console draws full grid lines and a grey head. Map Violet alternates the row colours. Sensor Tree tints each row with its status (light red for down, light amber for warning, with a coloured edge). Heat Map Ops adds a thin bar under percent values. Cloud Summary has a bold head with a dark line under it, and Time Travel shows IP and MAC addresses in a fixed-width font. The others use thin row lines.

**Charts** take each theme's own chart colours. Each theme's colours stay apart for colour-blind users up to a set number of lines (2 for Status Wall, 5 to 8 for the others). When a chart has more lines than that, the extra lines are also dashed, and on wide charts every line is named at its end. More than eight lines are grouped: the first seven, then *Other*.

**Device icons.** A device is shown with an icon of what it is (switch, router, firewall, access point, server, camera, UPS and so on), in the device list, on the device page, in search and on the maps. No manufacturer logos are used. The icon follows the device type: if one is wrong, change the type in the device's settings.

The icons come from two open icon sets, Tabler Icons (MIT License) and Font Awesome Free (CC BY 4.0), both served by your Ahuva NMS server; see **About**.

## 10. Home page

**Overview → Home** opens a home page laid out for your theme. Every theme shows the same data, from your own devices, arranged its own way. By default the home page is also your start page: the logo and the address of your server open it. To keep the classic dashboards as your start page instead, open **Appearance** and choose **Start page → My dashboards**. Administrators set the default for everyone under **Default for everyone**, or in **Settings → Global Settings → Ahuva Network → Appearance**. The dashboards are always one click away: **My dashboards** at the top of the home page, or **Overview → Dashboard**.

| Theme | What the home page shows |
|---|---|
| Campus Health | Health gauges for network, wireless, firewalls, servers, storage and power; health by site; alerts; health over time. |
| Cloud Summary | Devices, alerts by severity and problems with the devices they affect, on tabs for 24 hours or 7 days; health score by site. |
| Health Orbit | Site picker with its score; health over the last 3 hours; network health; properties; usage; events. |
| Service Levels | End devices over time, then seven service levels with a sparkline and their causes. |
| Digital Twin | Health radar, latency, traffic, device types; counts; applications, users and network as layers; end device types; device systems; top CPU; top traffic. |
| AI Workspace | Devices, top CPU, share of alerts over time, top traffic, and **Ask** at the bottom, which searches your devices, sites, alerts and events (it runs on your server; no AI service is used). |
| Time Travel | Live topology, details, alerts, and a time bar fixed at the bottom with Live and 1 hour / 24 hours / 7 days. |
| Jade Console | Five columns: system information, licences, resources, front panel of your busiest switch, alert console; then connectivity, config, policy and licence status. |
| Status Wall | Large status counts, alarms, network issues, sites, device groups, applications, backups and hardware health. |
| Heat Map Ops | Live topology, availability, top CPU, every device as a coloured tile, alarms. |
| Sensor Tree | Counts of devices, ports, sensors, services and alerts; views; states; sensors against their limits; all devices as a sunburst (click to zoom in); alerts. |
| Indigo Observe | Top traffic, planned work for the next 7 days, device types, device groups, latency, every device as a honeycomb cell, availability. |
| Map Violet | Live topology on top, a bar you drag to resize it, and tabs with latency, alerts and the device list below. |
| Path Slate | Topology changes, and a path finder that shows every hop between two devices with its latency and loss. |

Every widget has a **⋮** menu: **Refresh**, **Full screen**, **Show as table** (and back to the chart), **Copy data**, **Export CSV**, **Export PNG** and **Hide widget**. Hidden widgets come back with **Show hidden widgets** at the top of the page; the choice is kept per theme. Widgets update every polling round (every 5 minutes by default) and pause while the browser tab is in the background. While a widget waits for data it says *Loading*; if the data cannot be loaded it says so, with **Try again**. When the newest data is older than two polling rounds, each widget shows a **Stale** mark with the age of the data (point at it for the full text).

Charts follow the same rules everywhere: traffic in bit/s (K, M, G), times in the server's time zone, one tooltip with every value when you point at a chart, and the same moment marked on every chart of the page. A gap in a line means no data was collected then; it is never drawn as zero.

**How the health score is worked out.** For each site, and for each step of *Health over time*: score = 100 × (1 − (devices with a critical alert or down + half of the devices with only a warning alert) ÷ devices). 100 means every device is up and free of alerts. The gauges show the share of devices that are up, in five colour steps: 95 % and over, 85 %, 70 %, 50 %, and under 50 %.

**Widgets that have no data source yet** say *No data source in Ahuva NMS for this widget yet* instead of showing made-up numbers: licences and warranty, config backups, and licence and config status. Latency and traffic charts need a few polling rounds of history before they show lines.

## 11. Wall view, phones and large networks

**Wall view** is for a screen on the wall of a control room. Open it with **Wall view** at the top of the home page, or go to `/ahuva/wall` (bookmark it on the wall computer). It is always dark, has no menus and uses larger text. The top bar always shows the clock (in the server's time zone), how long ago the devices were last polled, and the number of devices down, critical alerts and warnings. When the newest data is older than three polling rounds it says so in bold: check the poller.

- It shows the screens you choose, one after the other: Home, Topology, Alerts, Network health, Availability map and any of your dashboards. The default is Home, Topology and Alerts, 30 seconds each. Change it with the sliders button (15 to 600 seconds per screen); the choice is kept for your user.
- Keys: right and left arrows change screen, space pauses, F goes full screen. Buttons and the mouse pointer hide after 5 quiet seconds; move the mouse to bring them back.
- The screens offer no actions: check, acknowledge and filter buttons are hidden on the wall.
- If the network or the server goes away, it says *Connection lost* and tries again by itself (5 seconds, then up to every minute). When the server is back it reloads the screen on show. If the session ends it says *Signed out*: sign in again on the wall computer. Tick **Remember me** at sign-in so the wall stays signed in.
- It keeps the screen awake where the browser allows it. Browsers allow this only over HTTPS, or on the server itself; over plain HTTP set the wall computer not to sleep.
- On a 4K screen the pages are scaled up to fill the screen. The whole page reloads itself every 12 hours so a browser that runs for weeks stays lean.
- To use a separate wall account, create a user with the **Global read** role and sign in as that user on the wall computer.

**Phones.** Under 768 px wide the menu becomes a bar at the bottom (Home, Alerts, Devices, Search), and lists such as devices, ports, alerts and event log show each row as a card with the column name before each value. Down and warning rows keep a coloured edge.

**Large networks.** With more than 250 devices, **Live topology** opens with one circle per site, showing its devices and how many are down, and one line per pair of connected sites. Click a site to see its devices and their direct neighbours in other sites; **All sites** goes back. Searching for a device opens its site and moves to it, and **Trace path** shows every device on the way. Choosing a device group shows its devices directly. Tested with 1,000 devices in 10 sites: the topology opened in under 1 second (2.5 seconds with every device drawn), and the device list with all 1,004 rows scrolled smoothly. On the home page, a heat map with more than 120 devices shows small squares with the problems first.

---

## Support

Report problems and ideas at **https://github.com/enoshvarma/NMS/issues** (Enosh Varma).
Please include the output of `sudo su - librenms -c ./validate.php` and the last lines of `/opt/librenms/logs/ahuva.log`.
