<?php

/**
 * Classification.php
 *
 * The result of identifying a device: its type, how sure Ahuva NMS is, and
 * the reasons, so an engineer can see why a device was labelled as it was.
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

final readonly class Classification
{
    /**
     * @param  string[]  $reasons
     */
    public function __construct(
        public DeviceType $type,
        public int $confidence,
        public array $reasons = [],
        public ?string $brand = null,
    ) {
    }

    /**
     * Short description such as "Printer (Brother)".
     */
    public function description(): string
    {
        return $this->brand ? $this->type->label() . ' (' . $this->brand . ')' : $this->type->label();
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'label' => $this->type->label(),
            'icon' => $this->type->icon(),
            'confidence' => $this->confidence,
            'reasons' => $this->reasons,
            'brand' => $this->brand,
            'description' => $this->description(),
        ];
    }
}
