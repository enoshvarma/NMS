<?php

/**
 * PathFinderTest.php
 *
 * Trace path on the live topology: the route between two devices prefers
 * healthy links and falls back to blocked or down links only when needed.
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

use App\Services\Ahuva\Topology\PathFinder;
use LibreNMS\Tests\TestCase;

final class PathFinderTest extends TestCase
{
    /**
     * core -- acc1 -- acc2, plus a direct acc2 -- core link that spanning tree blocks
     */
    private function edges(string $directStatus = 'blocked'): array
    {
        return [
            ['id' => 'e1', 'from' => 'core', 'to' => 'acc1', 'status' => 'up'],
            ['id' => 'e2', 'from' => 'acc1', 'to' => 'acc2', 'status' => 'up'],
            ['id' => 'e3', 'from' => 'acc2', 'to' => 'core', 'status' => $directStatus],
        ];
    }

    public function testAvoidsBlockedLinks(): void
    {
        $path = (new PathFinder())->find($this->edges(), 'acc2', 'core');

        $this->assertTrue($path['found']);
        $this->assertSame(['acc2', 'acc1', 'core'], $path['nodes']);
        $this->assertSame(['e2', 'e1'], $path['edges']);
        $this->assertTrue($path['avoided_blocked']);
    }

    public function testUsesTheShortestHealthyPath(): void
    {
        $path = (new PathFinder())->find($this->edges('up'), 'acc2', 'core');

        $this->assertSame(['acc2', 'core'], $path['nodes']);
        $this->assertSame(['e3'], $path['edges']);
        $this->assertFalse($path['avoided_blocked']);
    }

    public function testFallsBackToABlockedLinkWhenItIsTheOnlyWay(): void
    {
        $edges = [['id' => 'e9', 'from' => 'a', 'to' => 'b', 'status' => 'down']];
        $path = (new PathFinder())->find($edges, 'b', 'a');

        $this->assertTrue($path['found']);
        $this->assertSame(['b', 'a'], $path['nodes']);
    }

    public function testNoPath(): void
    {
        $path = (new PathFinder())->find($this->edges(), 'core', 'printer');

        $this->assertFalse($path['found']);
        $this->assertSame([], $path['nodes']);
    }

    public function testSameDevice(): void
    {
        $path = (new PathFinder())->find($this->edges(), 'core', 'core');

        $this->assertTrue($path['found']);
        $this->assertSame(['core'], $path['nodes']);
        $this->assertSame([], $path['edges']);
    }
}
