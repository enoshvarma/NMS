<?php

/**
 * VendorHints.php
 *
 * What a MAC address vendor (IEEE OUI) says about the kind of device. Many
 * vendors make one kind of product, some make several, so each vendor gives
 * weights to the types it is known for and other evidence settles the rest.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * @copyright  2026 Ahuva Enosh Varma
 */

namespace App\Services\Ahuva\Fingerprint;

final class VendorHints
{
    /**
     * MAC prefixes of virtual machine NICs, checked before the vendor.
     */
    public const VM_PREFIXES = [
        '005056' => 'VMware',
        '000c29' => 'VMware',
        '000569' => 'VMware',
        '001c14' => 'VMware',
        '00155d' => 'Hyper-V',
        '080027' => 'VirtualBox',
        '525400' => 'KVM / QEMU',
        'bc2411' => 'Proxmox',
        '001c42' => 'Parallels',
        '00163e' => 'Xen',
    ];

    /**
     * [regex on lower case vendor name, brand shown to users, [type value => weight]]
     *
     * @return array<int, array{0: string, 1: string, 2: array<string, int>}>
     */
    public static function rules(): array
    {
        return [
            // printers
            ['/brother industries/', 'Brother', ['printer' => 45]],
            ['/canon/', 'Canon', ['printer' => 40, 'camera' => 5]],
            ['/seiko epson|epson/', 'Epson', ['printer' => 45]],
            ['/kyocera/', 'Kyocera', ['printer' => 45]],
            ['/ricoh/', 'Ricoh', ['printer' => 45]],
            ['/xerox/', 'Xerox', ['printer' => 45]],
            ['/lexmark/', 'Lexmark', ['printer' => 45]],
            ['/konica minolta/', 'Konica Minolta', ['printer' => 45]],
            ['/sharp corp/', 'Sharp', ['printer' => 30, 'media' => 10]],
            ['/toshiba tec/', 'Toshiba', ['printer' => 40]],
            ['/zebra technologies/', 'Zebra', ['printer' => 45]],
            ['/oki electric|oki data/', 'OKI', ['printer' => 45]],
            ['/pantum/', 'Pantum', ['printer' => 45]],
            ['/tsc auto id|tsc printronix/', 'TSC', ['printer' => 45]],
            // cameras and recorders
            ['/hikvision/', 'Hikvision', ['camera' => 40, 'nvr' => 15]],
            ['/dahua/', 'Dahua', ['camera' => 40, 'nvr' => 15]],
            ['/aditya infotech/', 'CP Plus', ['camera' => 40, 'nvr' => 15]],
            ['/uniview/', 'Uniview', ['camera' => 40, 'nvr' => 15]],
            ['/axis communications/', 'Axis', ['camera' => 45]],
            ['/hanwha|samsung techwin/', 'Hanwha', ['camera' => 45]],
            ['/vivotek/', 'Vivotek', ['camera' => 45]],
            ['/tiandy/', 'Tiandy', ['camera' => 40, 'nvr' => 10]],
            ['/bosch security/', 'Bosch', ['camera' => 40]],
            ['/pelco/', 'Pelco', ['camera' => 45]],
            ['/mobotix/', 'Mobotix', ['camera' => 45]],
            ['/avigilon/', 'Avigilon', ['camera' => 45]],
            ['/reolink/', 'Reolink', ['camera' => 45]],
            ['/ezviz/', 'Ezviz', ['camera' => 45]],
            ['/milesight/', 'Milesight', ['camera' => 40]],
            ['/hangzhou.*(xiongmai|jufeng)/', 'Xiongmai', ['camera' => 40, 'nvr' => 10]],
            ['/godrej/', 'Godrej', ['camera' => 25, 'access-control' => 15]],
            // IP phones
            ['/yealink/', 'Yealink', ['ip-phone' => 50]],
            ['/polycom|poly\b/', 'Poly', ['ip-phone' => 50]],
            ['/grandstream/', 'Grandstream', ['ip-phone' => 45]],
            ['/avaya/', 'Avaya', ['ip-phone' => 45]],
            ['/mitel/', 'Mitel', ['ip-phone' => 45]],
            ['/snom/', 'Snom', ['ip-phone' => 50]],
            ['/fanvil/', 'Fanvil', ['ip-phone' => 50]],
            ['/htek/', 'Htek', ['ip-phone' => 50]],
            ['/alcatel-lucent enterprise/', 'Alcatel-Lucent', ['ip-phone' => 25, 'switch' => 20]],
            ['/matrix comsec/', 'Matrix', ['access-control' => 30, 'ip-phone' => 15, 'camera' => 10]],
            // access control and biometrics
            ['/zkteco/', 'ZKTeco', ['access-control' => 50]],
            ['/suprema/', 'Suprema', ['access-control' => 50]],
            ['/hid global/', 'HID', ['access-control' => 50]],
            ['/essl|e-ssl/', 'eSSL', ['access-control' => 50]],
            // wireless
            ['/ubiquiti/', 'Ubiquiti', ['wireless-ap' => 30, 'switch' => 10, 'router' => 10, 'camera' => 5]],
            ['/ruckus/', 'Ruckus', ['wireless-ap' => 45]],
            ['/cisco meraki/', 'Meraki', ['wireless-ap' => 30, 'switch' => 15, 'firewall' => 10]],
            ['/aruba/', 'Aruba', ['wireless-ap' => 35, 'switch' => 15]],
            ['/cambium/', 'Cambium', ['wireless-ap' => 45]],
            ['/mojo networks|arista networks.*wireless/', 'Arista', ['wireless-ap' => 40]],
            ['/engenius/', 'EnGenius', ['wireless-ap' => 45]],
            // firewalls
            ['/fortinet/', 'Fortinet', ['firewall' => 45, 'wireless-ap' => 5, 'switch' => 5]],
            ['/palo alto networks/', 'Palo Alto', ['firewall' => 50]],
            ['/sophos/', 'Sophos', ['firewall' => 45]],
            ['/sonicwall/', 'SonicWall', ['firewall' => 50]],
            ['/watchguard/', 'WatchGuard', ['firewall' => 50]],
            ['/check point software/', 'Check Point', ['firewall' => 50]],
            ['/cyberoam/', 'Cyberoam', ['firewall' => 50]],
            ['/netgate|rubicon communications/', 'Netgate', ['firewall' => 45]],
            // switching and routing
            ['/cisco systems/', 'Cisco', ['switch' => 25, 'router' => 10, 'ip-phone' => 5, 'wireless-ap' => 5]],
            ['/juniper networks/', 'Juniper', ['switch' => 25, 'router' => 20, 'firewall' => 5]],
            ['/arista networks/', 'Arista', ['switch' => 45]],
            ['/extreme networks/', 'Extreme', ['switch' => 40, 'wireless-ap' => 5]],
            ['/allied telesis/', 'Allied Telesis', ['switch' => 45]],
            ['/hewlett packard enterprise/', 'HPE', ['switch' => 25, 'server' => 20]],
            ['/h3c|new h3c/', 'H3C', ['switch' => 40]],
            ['/ruijie/', 'Ruijie', ['switch' => 35, 'wireless-ap' => 10]],
            ['/routerboard|mikrotik/', 'MikroTik', ['router' => 45, 'switch' => 5]],
            ['/netgear/', 'Netgear', ['switch' => 20, 'router' => 15, 'wireless-ap' => 10]],
            ['/d-link/', 'D-Link', ['switch' => 20, 'router' => 15, 'wireless-ap' => 10, 'camera' => 5]],
            ['/zyxel/', 'Zyxel', ['switch' => 20, 'router' => 15, 'wireless-ap' => 10]],
            ['/tp-link|tp link/', 'TP-Link', ['wireless-ap' => 15, 'router' => 15, 'switch' => 10, 'iot' => 10]],
            ['/huawei technologies/', 'Huawei', ['switch' => 20, 'router' => 15, 'mobile' => 10]],
            ['/digisol/', 'Digisol', ['switch' => 20, 'router' => 15]],
            ['/tenda/', 'Tenda', ['router' => 30, 'wireless-ap' => 15]],
            ['/edgecore|accton/', 'Edgecore', ['switch' => 45]],
            ['/brocade|ruckus.*icx/', 'Brocade', ['switch' => 45]],
            ['/dell emc networking|force10/', 'Dell Networking', ['switch' => 45]],
            // servers and storage
            ['/super micro computer|supermicro/', 'Supermicro', ['server' => 45]],
            ['/inspur/', 'Inspur', ['server' => 45]],
            ['/synology/', 'Synology', ['storage' => 50]],
            ['/qnap/', 'QNAP', ['storage' => 50]],
            ['/netapp/', 'NetApp', ['storage' => 50]],
            ['/western digital/', 'Western Digital', ['storage' => 45]],
            ['/buffalo/', 'Buffalo', ['storage' => 40]],
            ['/asustor/', 'Asustor', ['storage' => 45]],
            // power
            ['/american power conversion|schneider electric/', 'APC', ['ups' => 50]],
            ['/eaton/', 'Eaton', ['ups' => 50]],
            ['/vertiv|emerson network power|liebert/', 'Vertiv', ['ups' => 50]],
            ['/riello/', 'Riello', ['ups' => 50]],
            ['/socomec/', 'Socomec', ['ups' => 50]],
            // computers
            ['/dell inc/', 'Dell', ['computer-windows' => 30, 'server' => 15]],
            ['/lenovo|lcfc\(hefei\)/', 'Lenovo', ['computer-windows' => 35, 'server' => 5]],
            ['/hewlett packard|hp inc/', 'HP', ['computer-windows' => 20, 'printer' => 20, 'switch' => 5, 'server' => 5]],
            ['/asustek/', 'ASUS', ['computer-windows' => 30, 'router' => 10]],
            ['/micro-star/', 'MSI', ['computer-windows' => 40]],
            ['/giga-byte|gigabyte/', 'Gigabyte', ['computer-windows' => 35, 'server' => 5]],
            ['/acer/', 'Acer', ['computer-windows' => 40]],
            ['/intel corporate/', 'Intel', ['computer-windows' => 30, 'computer-linux' => 5, 'server' => 5]],
            ['/realtek/', 'Realtek', ['computer-windows' => 25, 'iot' => 5]],
            ['/liteon|lite-on/', 'Lite-On', ['computer-windows' => 30]],
            ['/azurewave/', 'AzureWave', ['computer-windows' => 30]],
            ['/hon hai|foxconn/', 'Foxconn', ['computer-windows' => 25, 'media' => 5]],
            ['/quanta computer|wistron|compal/', 'ODM laptop', ['computer-windows' => 30]],
            ['/apple/', 'Apple', ['mobile' => 20, 'computer-mac' => 20, 'media' => 5]],
            ['/microsoft/', 'Microsoft', ['computer-windows' => 25, 'media' => 5]],
            ['/raspberry pi/', 'Raspberry Pi', ['computer-linux' => 30, 'iot' => 20]],
            // phones and tablets
            ['/samsung electronics/', 'Samsung', ['mobile' => 30, 'media' => 10]],
            ['/xiaomi/', 'Xiaomi', ['mobile' => 35, 'iot' => 10]],
            ['/oppo/', 'OPPO', ['mobile' => 45]],
            ['/vivo mobile/', 'vivo', ['mobile' => 45]],
            ['/oneplus/', 'OnePlus', ['mobile' => 45]],
            ['/huawei device/', 'Huawei', ['mobile' => 40]],
            ['/realme/', 'realme', ['mobile' => 45]],
            ['/motorola mobility/', 'Motorola', ['mobile' => 45]],
            ['/nothing technology/', 'Nothing', ['mobile' => 45]],
            ['/google/', 'Google', ['mobile' => 25, 'media' => 15]],
            // TV and media
            ['/lg electronics/', 'LG', ['media' => 30, 'mobile' => 5]],
            ['/sony/', 'Sony', ['media' => 30, 'mobile' => 10]],
            ['/tcl/', 'TCL', ['media' => 35]],
            ['/roku/', 'Roku', ['media' => 50]],
            ['/amazon technologies/', 'Amazon', ['media' => 25, 'iot' => 20]],
            // IoT
            ['/espressif/', 'Espressif', ['iot' => 45]],
            ['/tuya/', 'Tuya', ['iot' => 50]],
            ['/shelly|allterco/', 'Shelly', ['iot' => 50]],
            ['/sonoff|itead/', 'Sonoff', ['iot' => 50]],
            ['/signify|philips lighting/', 'Philips Hue', ['iot' => 50]],
        ];
    }
}
