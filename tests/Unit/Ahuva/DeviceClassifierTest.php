<?php

/**
 * DeviceClassifierTest.php
 *
 * End devices are recognised from what is known about them: the MAC vendor,
 * open TCP ports, the web page title and LLDP.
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

namespace LibreNMS\Tests\Unit\Ahuva;

use App\Services\Ahuva\Fingerprint\DeviceClassifier;
use App\Services\Ahuva\Fingerprint\DeviceType;
use App\Services\Ahuva\Fingerprint\Evidence;
use LibreNMS\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class DeviceClassifierTest extends TestCase
{
    #[DataProvider('endDevices')]
    public function testRecognisesEndDevices(Evidence $evidence, DeviceType $type, ?string $brand): void
    {
        $result = (new DeviceClassifier())->classify($evidence);

        $this->assertSame($type, $result->type, 'reasons: ' . implode('; ', $result->reasons));
        $this->assertSame($brand, $result->brand);
        $this->assertGreaterThanOrEqual(60, $result->confidence);
        $this->assertNotEmpty($result->reasons);
    }

    public static function endDevices(): array
    {
        return [
            'HP printer' => [new Evidence(mac: '00:01:e6:10:a1:b2', vendor: 'Hewlett Packard', openPorts: [80, 515, 631, 9100], httpTitle: 'HP LaserJet Pro M404dn'), DeviceType::Printer, 'HP'],
            'Brother printer' => [new Evidence(mac: '001ba922c3d4', vendor: 'Brother industries, LTD.', openPorts: [80, 631, 9100], httpTitle: 'Brother MFC-L2750DW series'), DeviceType::Printer, 'Brother'],
            'Hikvision camera' => [new Evidence(mac: '04:03:12:33:e5:f6', vendor: 'Hangzhou Hikvision Digital Technology Co.,Ltd.', openPorts: [80, 554, 8000], httpTitle: 'Hikvision IP Camera'), DeviceType::Camera, 'Hikvision'],
            'Windows PC' => [new Evidence(mac: '00065b550304', vendor: 'Dell Inc.', openPorts: [139, 445, 3389]), DeviceType::Windows, 'Dell'],
            'Synology storage' => [new Evidence(mac: '00113288090a', vendor: 'Synology Incorporated', openPorts: [22, 139, 445, 5000], httpTitle: 'Synology DiskStation'), DeviceType::Storage, 'Synology'],
            'Yealink IP phone' => [new Evidence(mac: '001565990b0c', vendor: 'XIAMEN YEALINK NETWORK TECHNOLOGY CO.,LTD', openPorts: [80, 5060], httpTitle: 'Yealink T46U Phone'), DeviceType::IpPhone, 'Yealink'],
            'MacBook' => [new Evidence(mac: '000393aa0d0e', vendor: 'Apple, Inc.', openPorts: [22, 445]), DeviceType::Mac, 'Apple'],
            'iPhone' => [new Evidence(mac: '000a95020201', vendor: 'Apple, Inc.', openPorts: [62078]), DeviceType::Mobile, 'Apple'],
            'APC UPS' => [new Evidence(mac: '00c0b7bb0f10', vendor: 'AMERICAN POWER CONVERSION CORP', openPorts: [80], httpTitle: 'APC | Log On'), DeviceType::Ups, 'APC'],
            'Espressif IoT' => [new Evidence(mac: '083a8dee1516', vendor: 'Espressif Inc.'), DeviceType::Iot, 'Espressif'],
            'phone found by LLDP only' => [new Evidence(mac: '001565123456', lldpPlatform: 'Yealink SIP-T54W'), DeviceType::IpPhone, null],
        ];
    }

    public function testTrustsTheOsOfAMonitoredDevice(): void
    {
        $result = (new DeviceClassifier())->classify(new Evidence(mac: '00:11:22:33:44:55', openPorts: [80], monitoredType: 'printer', monitoredOs: 'brother'));

        $this->assertSame(DeviceType::Printer, $result->type);
        $this->assertSame(95, $result->confidence);
    }

    public function testUnknownWithoutEvidence(): void
    {
        $result = (new DeviceClassifier())->classify(new Evidence(mac: '0c:11:22:33:44:55'));

        $this->assertSame(DeviceType::Unknown, $result->type);
        $this->assertLessThan(60, $result->confidence);
    }

    public function testPrivateWifiAddressIsAWeakMobileGuess(): void
    {
        // phones and laptops use random, locally administered MACs for Wi-Fi privacy
        $result = (new DeviceClassifier())->classify(new Evidence(mac: 'aa:bb:cc:dd:ee:ff'));

        $this->assertSame(DeviceType::Mobile, $result->type);
        $this->assertLessThan(60, $result->confidence);

        // a Linux-like TTL fits a phone too, but it is still only a guess
        $result = (new DeviceClassifier())->classify(new Evidence(mac: '9e:33:64:ee:a4:4e', ttl: 64));

        $this->assertSame(DeviceType::Mobile, $result->type);
        $this->assertLessThan(60, $result->confidence);
    }

    public function testRecognisesVirtualMachinesByMac(): void
    {
        foreach (['52:54:00:12:34:56' => 'KVM / QEMU', 'bc:24:11:aa:bb:cc' => 'Proxmox', '00:50:56:01:02:03' => 'VMware'] as $mac => $platform) {
            $result = (new DeviceClassifier())->classify(new Evidence(mac: $mac, ttl: 64));

            $this->assertSame(DeviceType::VirtualMachine, $result->type, $mac);
            $this->assertSame($platform, $result->brand, $mac);
        }
    }

    public function testMacHelpers(): void
    {
        $this->assertSame('001ba922c3d4', (new Evidence(mac: '00-1B-A9-22-C3-D4'))->macHex());
        $this->assertSame('001ba922c3d4', (new Evidence(mac: '001b.a922.c3d4'))->macHex());
        $this->assertNull((new Evidence(mac: 'not a mac'))->macHex());
        $this->assertTrue((new Evidence(mac: 'da:a1:19:00:00:01'))->isRandomizedMac());
        $this->assertFalse((new Evidence(mac: '00:1b:a9:22:c3:d4'))->isRandomizedMac());
    }
}
