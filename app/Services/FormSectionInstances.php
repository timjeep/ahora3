<?php

namespace App\Services;

use App\Models\Antenna;
use App\Models\FixedWirelessAccess;
use App\Models\Microwave;
use App\Models\Port;
use App\Models\Radio;
use App\Models\Rau;
use App\Models\Site;

class FormSectionInstances
{
    /**
     * @param  array<string, mixed>  $definition
     * @param  list<string>|null  $sectionKinds
     * @return list<array<string, mixed>>
     */
    public function expand(Site $site, array $definition, ?array $sectionKinds): array
    {
        $site->loadMissing(['antennas.radios', 'antennas.ports', 'microwaves.raus', 'fixedWirelessAccess']);

        $sections = $definition['sections'] ?? [];
        if ($sectionKinds) {
            $allowed = $sectionKinds;
            $sections = array_values(array_filter(
                $sections,
                fn (array $section): bool => in_array($section['kind'], $allowed, true),
            ));
        }

        return array_map(function (array $section) use ($site): array {
            return [
                'id' => $section['id'],
                'kind' => $section['kind'],
                'pages' => $section['pages'],
                'reportOrder' => $section['reportOrder'] ?? [],
                'instances' => $this->instances($site, $section['kind']),
            ];
        }, $sections);
    }

    /**
     * @return list<array{equipment_type: ?string, equipment_id: ?string, label: string}>
     */
    public function instances(Site $site, string $kind): array
    {
        return match ($kind) {
            'antenna' => $site->antennas->map(fn (Antenna $antenna): array => [
                'equipment_type' => Antenna::class,
                'equipment_id' => $antenna->id,
                'label' => $antenna->identifier ?: ($antenna->sector ?: 'Antenna'),
            ])->values()->all(),
            'radio' => $site->antennas->flatMap(function (Antenna $antenna) {
                return $antenna->radios->map(fn (Radio $radio): array => [
                    'equipment_type' => Radio::class,
                    'equipment_id' => $radio->id,
                    'label' => trim(($antenna->identifier ?: $antenna->sector ?: 'Antenna').' radio '.($radio->technology ?: '')),
                ]);
            })->values()->all(),
            'port' => $site->antennas->flatMap(function (Antenna $antenna) {
                return $antenna->ports->map(fn (Port $port): array => [
                    'equipment_type' => Port::class,
                    'equipment_id' => $port->id,
                    'label' => trim(($antenna->identifier ?: 'Antenna').' '.$port->identifier),
                ]);
            })->values()->all(),
            'microwave' => $site->microwaves->map(fn (Microwave $microwave): array => [
                'equipment_type' => Microwave::class,
                'equipment_id' => $microwave->id,
                'label' => $microwave->identifier ?? 'Microwave',
            ])->values()->all(),
            'rau' => $site->microwaves->flatMap(function (Microwave $microwave) {
                return $microwave->raus->map(fn (Rau $rau): array => [
                    'equipment_type' => Rau::class,
                    'equipment_id' => $rau->id,
                    'label' => trim(($microwave->identifier ?: 'Microwave').' '.$rau->identifier),
                ]);
            })->values()->all(),
            'fwa' => $site->fixedWirelessAccess->map(fn (FixedWirelessAccess $fwa): array => [
                'equipment_type' => FixedWirelessAccess::class,
                'equipment_id' => $fwa->id,
                'label' => $fwa->identifier ?: ($fwa->sector ?: 'FWA'),
            ])->values()->all(),
            default => [[
                'equipment_type' => null,
                'equipment_id' => null,
                'label' => ucfirst($kind),
            ]],
        };
    }
}
