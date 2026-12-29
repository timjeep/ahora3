<?php

namespace App\Support;

class FieldValue
{
    /**
     * @param  array<string, mixed>  $config
     */
    public static function display(string $type, mixed $value, array $config, ?string $units): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (is_string($value)) {
            return $value;
        }

        if (! is_array($value)) {
            return (string) $value;
        }

        return match ($type) {
            'boolean' => ! empty($value['checked']) ? 'Yes' : 'No',
            'select' => self::selectDisplay($value),
            'decision' => self::decisionDisplay($value, $config),
            'table' => self::tableDisplay($value),
            'distance' => self::lengthDisplay($value['mm'] ?? null, (string) ($config['scale'] ?? 'short'), $units),
            'pipe' => trim(self::lengthDisplay($value['length_mm'] ?? null, 'long', $units).' × '.self::lengthDisplay($value['diameter_mm'] ?? null, 'short', $units)),
            'electrical' => self::lines($value['runs'] ?? [], fn (array $run): string => trim(($run['from'] ?? '').' → '.($run['to'] ?? '').' '.self::areaDisplay($run['size_mm2'] ?? null, $units))),
            'grounding' => self::lines($value['points'] ?? [], fn (array $point): string => trim(($point['label'] ?? '').' '.self::lengthDisplay($point['length_mm'] ?? null, 'short', $units))),
            'issues' => self::lines($value['items'] ?? [], fn (array $item): string => trim(($item['severity'] ?? '').' '.($item['description'] ?? ''))),
            'deload' => self::lines($value['rows'] ?? [], fn (array $row): string => trim(($row['equipment'] ?? '').' '.($row['weight_g'] ?? '').' g')),
            'battery' => self::batteryDisplay($value),
            'ohms' => isset($value['milliohms']) ? ((float) $value['milliohms'] / 1000).' Ω' : '',
            'bom' => self::lines($value['lines'] ?? [], fn (array $line): string => trim(($line['category'] ?? '').' '.($line['item'] ?? '').' × '.($line['quantity'] ?? ''))),
            'longtext', 'text', 'number', 'date', 'time', 'datetime', 'phone', 'email', 'range' => (string) ($value['text'] ?? ''),
            default => (string) ($value['text'] ?? $value['option'] ?? ''),
        };
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function selectDisplay(array $value): string
    {
        $selected = $value['options'] ?? $value['option'] ?? null;
        if (is_array($selected)) {
            $labels = $selected;
        } elseif ($selected) {
            $labels = [$selected];
        } else {
            $labels = [];
        }

        if (! empty($value['other'])) {
            $labels[] = $value['other'];
        }

        return implode(', ', array_filter($labels, fn ($label): bool => $label !== null && $label !== ''));
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, mixed>  $config
     */
    private static function decisionDisplay(array $value, array $config): string
    {
        $chosen = $value['option'] ?? null;
        foreach ($config['options'] ?? [] as $option) {
            if (is_array($option) && ($option['value'] ?? null) === $chosen) {
                return (string) ($option['label'] ?? $chosen);
            }
        }

        return is_string($chosen) ? $chosen : '';
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function tableDisplay(array $value): string
    {
        $rows = $value['rows'] ?? [];

        return implode('; ', array_map(
            fn (array $row): string => implode(' | ', $row),
            $rows,
        ));
    }

    private static function lengthDisplay(mixed $millimetres, string $scale, ?string $units): string
    {
        if ($millimetres === null || $millimetres === '') {
            return '';
        }

        $shown = Units::lengthFromMillimetres($millimetres, $scale, $units);

        return $shown.' '.Units::lengthLabel($scale, $units);
    }

    private static function areaDisplay(mixed $squareMillimetres, ?string $units): string
    {
        if ($squareMillimetres === null || $squareMillimetres === '') {
            return '';
        }

        $shown = Units::areaFromSquareMillimetres($squareMillimetres, $units);

        return $shown.' '.Units::areaLabel($units);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function lines(array $rows, callable $format): string
    {
        return implode('; ', array_map($format, $rows));
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function batteryDisplay(array $value): string
    {
        $parts = [];
        foreach ($value['strings'] ?? [] as $string) {
            $readings = [];
            foreach ($string['batteries'] ?? [] as $battery) {
                $readings[] = ($battery['charging'] ?? '–').'/'.($battery['discharging'] ?? '–');
            }
            $parts[] = 'String '.($string['name'] ?? '').': '.implode(', ', $readings);
        }

        return implode('; ', $parts);
    }
}
