# Ahuva NMS – Installation Guide

Ahuva NMS developed by Ahuva Enosh Varma · *Elevating Tech, Empowering Lives*
Support: Enosh Varma – varmaenosh@gmail.com

---

## What you need

| | |
|---|---|
| **Server** | A fresh **Ubuntu 24.04 or 26.04** server (Ubuntu 22.04 and Debian 12 also work) |
| **Size** | 2 CPU, 2 GB RAM, 20 GB disk or more (4 CPU / 8 GB / 100 GB for 200+ devices) |
| **Network** | A fixed IP address and internet access |
| **Access** | A user with `sudo` rights |

No GitHub account or token is needed.

---

## Install – one command

Log in to the server (for example `ssh youruser@192.168.1.50`) and paste:

```bash
curl -fsSL https://raw.githubusercontent.com/enoshvarma/NMS/main/install.sh | sudo bash
```

If `curl` is missing, install it first with `sudo apt install -y curl`.

The installer downloads Ahuva NMS and asks **6 questions**. Press **Enter** to accept the suggested value in `[brackets]`:

| Question | Example |
|---|---|
| Server IP address or name | `192.168.1.50` |
| Admin username | `admin` |
| Admin password | leave empty to generate a strong one |
| Admin email | `noc@customer.com` (optional) |
| Timezone | `Asia/Kolkata` |
| Networks to scan for devices | `192.168.1.0/24` (the server's own network is suggested; type `none` to skip) |

Only the networks you enter here are ever scanned. You can change them later under **Devices → Discovery → Settings**.

Then it works by itself for about **5–15 minutes** and finishes with:

```
==============================================================
  Ahuva NMS is installed!
==============================================================
  Open in your browser :  https://192.168.1.50/
  Username             :  admin
  Password             :  ********
```

Open the address in a browser and log in. The first time, the browser warns about the certificate: it is the
server's own certificate, created during installation. Choose **Advanced → Continue**. To use your own certificate,
replace `/etc/ssl/ahuva-nms/ahuva-nms.crt` and `/etc/ssl/ahuva-nms/ahuva-nms.key` and run `sudo systemctl reload nginx`.

The login details are also saved in `/root/ahuva-nms-credentials.txt` – show them with
`sudo cat /root/ahuva-nms-credentials.txt`.

The installer also sets up:

* **Syslog** on port 514 (UDP and TCP) and **SNMP traps** on UDP port 162, so switch messages arrive in real time
* The built-in **MAC vendor list**, so device brands show without internet access
* **Firewall rules** for these ports when `ufw` is active

---

## Add your devices

**Let Ahuva NMS find them.** Open **Devices → Discovery** and click **Scan now**. Every device found is listed with a
recommendation: add switches and routers that answer SNMP, add printers and cameras with ping, and leave PCs and phones
as end devices. See [GUIDE.md](GUIDE.md) for everything Discovery, End Devices, Live Topology and Network Health can do.

For devices to answer SNMP:

1. On the device, enable SNMP v2c read-only, for example:
   * Cisco: `snmp-server community AhuvaRO RO`
   * Allied Telesis: `snmp-server community AhuvaRO ro`
2. In Ahuva NMS add the community `AhuvaRO` under **Settings → Polling → SNMP → Default Credentials**, then scan again.

**Or add one device by hand:** **Devices → Add Device**, enter the device IP, choose **v2c**, community `AhuvaRO`, and click **Add Device**.

Graphs appear within 5–10 minutes. End devices appear within 15 minutes of adding a switch.

---

## Install without questions

```bash
curl -fsSL https://raw.githubusercontent.com/enoshvarma/NMS/main/install.sh \
  | sudo AHUVA_HOST=192.168.1.50 AHUVA_ADMIN_PASS='Str0ngPass!' AHUVA_TIMEZONE=Asia/Kolkata \
         AHUVA_NETWORKS=192.168.1.0/24,10.20.0.0/22 bash -s -- --yes
```

Other options:

* `--no-https` serves the web interface over plain HTTP
* `--no-web` skips the Nginx web server setup (if you use your own web server)

---

## Install on Windows

For a quick start, a demo or a small site you can run Ahuva NMS on a Windows PC.
For a customer site with many devices a Linux server is recommended.

| | |
|---|---|
| **Windows** | Windows 10 version 2004 (build 19041) or newer, or Windows 11, 64-bit |
| **PC** | Virtualization enabled in the BIOS/UEFI, 8 GB RAM recommended (4 GB minimum), 10 GB free disk |
| **Network** | Internet access during installation |

1. Download **[AhuvaNMS-Setup.exe](https://github.com/enoshvarma/NMS/raw/main/dist/windows/AhuvaNMS-Setup.exe)**.
2. Run it and accept the Windows administrator prompt.
3. Setup turns on Windows Subsystem for Linux (WSL 2), downloads the official Ubuntu image, and runs the same installer
   as on a Linux server. If Windows asks to restart, restart: setup continues by itself after you log in again.
4. At the end a window shows the web address and the admin login. Open **Ahuva NMS** from the Start menu or the desktop.

Setup adds Windows firewall rules for the web interface, syslog and SNMP traps on private and domain networks only,
and a task that starts Ahuva NMS when Windows starts. On Windows 11 22H2 and newer Ahuva NMS uses the PC's own network
address; on Windows 10 the web interface is forwarded from the PC's address.

Start menu shortcuts: **Ahuva NMS** (web interface), **Repair or update Ahuva NMS**, **Ahuva NMS Linux console**,
**Read me** and **Uninstall Ahuva NMS**. Uninstalling removes Ahuva NMS and all its data.

The installer runs PowerShell scripts that you can read before running: they are in
[`dist/windows`](dist/windows) together with the build script.

---

## If something goes wrong

* The installer stops with a red **✘** message and shows the last lines of the log.
* Fix the problem (usually the internet connection) and run it again:

  ```bash
  sudo bash /opt/librenms/install.sh
  ```

  Finished steps are skipped, nothing is lost.
* Full log: `/var/log/ahuva-nms-install.log`
* Health check at any time: `sudo su - librenms -c ./validate.php`
  (two "fping6" lines on a server without IPv6 can be ignored)

Send the log or the health check output to **varmaenosh@gmail.com** for help.

---

## Updating a server

Automatic updates are off. To update to the latest Ahuva NMS version, run the install command again:

```bash
curl -fsSL https://raw.githubusercontent.com/enoshvarma/NMS/main/install.sh | sudo bash
```

It downloads the new version and keeps your devices, graphs, history, users and passwords. It updates
the database and sets up anything the new version adds (coming from version 1.0: HTTPS and the
syslog and trap receivers). Press Enter at the questions to keep the current values; an existing
admin user keeps its password. To keep plain HTTP, add `--no-https` (`... | sudo bash -s -- --no-https`).

On Windows, use the **Repair or update Ahuva NMS** shortcut.

To update only the code and the database, without touching the rest of the server:

```bash
sudo su - librenms -c 'git pull && ./scripts/composer_wrapper.php install --no-dev && php lnms migrate --force'
```
