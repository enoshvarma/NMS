<?php

/**
 * HelpersTest.php
 *
 * SNMP answers from new devices and the names Ahuva NMS shows for devices.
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

use App\Services\Ahuva\Discovery\DiscoveryService;
use App\Services\Ahuva\Names;
use LibreNMS\Tests\TestCase;

final class HelpersTest extends TestCase
{
    public function testParsesSnmpGetOutput(): void
    {
        $output = implode("\n", [
            'SNMPv2-MIB::sysDescr.0 = STRING: Edge-Core ECS2100-28P',
            'Managed switch, firmware 1.2.2.31',
            'SNMPv2-MIB::sysObjectID.0 = OID: SNMPv2-SMI::enterprises.259.10.1.43.101',
            'SNMPv2-MIB::sysName.0 = STRING: acc-sw1',
            'SNMPv2-MIB::sysLocation.0 = No Such Object available on this agent at this OID',
            'SNMPv2-MIB::sysContact.0 = ""',
        ]);

        $values = DiscoveryService::parseSnmpGet($output);

        $this->assertSame("Edge-Core ECS2100-28P\nManaged switch, firmware 1.2.2.31", $values['sysDescr']);
        $this->assertSame('SNMPv2-SMI::enterprises.259.10.1.43.101', $values['sysObjectID']);
        $this->assertSame('acc-sw1', $values['sysName']);
        $this->assertArrayNotHasKey('sysLocation', $values);
    }

    public function testParsesEmptyOutput(): void
    {
        $this->assertSame([], DiscoveryService::parseSnmpGet(''));
        $this->assertSame([], DiscoveryService::parseSnmpGet('Timeout: No Response from 192.0.2.1'));
    }

    public function testPicksTheFriendliestDeviceName(): void
    {
        // a display name set by the user wins
        $this->assertSame('Core switch', Names::pick('Core switch', '10.0.0.1', 'core-sw'));
        // a display name that is just the hostname: the SNMP system name is friendlier
        $this->assertSame('core-sw', Names::pick('10.0.0.1', '10.0.0.1', 'core-sw'));
        $this->assertSame('core-sw', Names::pick(null, '10.0.0.1', 'core-sw'));
        // nothing better than the hostname
        $this->assertSame('10.0.0.1', Names::pick(null, '10.0.0.1', null));
        $this->assertSame('10.0.0.1', Names::pick('', '10.0.0.1', ''));
    }
}
