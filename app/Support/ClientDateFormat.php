<?php

namespace App\Support;

use App\Models\Client;
use Carbon\CarbonInterface;

class ClientDateFormat
{
    public const DATE_DEFAULT = 'j M Y';

    public const TIME_DEFAULT = 'H:i';

    public const TIME_NONE = 'none';

    /**
     * @return array<string, string>
     */
    public static function dateChoices(): array
    {
        return [
            'j M Y' => '5 Dec 2026',
            'd/m/Y' => '05/12/2026',
            'm/d/Y' => '12/05/2026',
            'Y-m-d' => '2026-12-05',
            'F j, Y' => 'December 5, 2026',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function timeChoices(): array
    {
        return [
            self::TIME_NONE => 'Date only',
            'H:i' => '16:40',
            'g:i A' => '4:40 PM',
        ];
    }

    public static function datePattern(?string $format): string
    {
        return array_key_exists((string) $format, self::dateChoices()) ? (string) $format : self::DATE_DEFAULT;
    }

    public static function timePattern(?string $format): string
    {
        if ($format === null || $format === '') {
            return self::TIME_DEFAULT;
        }

        return array_key_exists($format, self::timeChoices()) ? $format : self::TIME_DEFAULT;
    }

    public static function label(?string $dateFormat, ?string $timeFormat): string
    {
        $date = self::dateChoices()[self::datePattern($dateFormat)];
        $time = self::timePattern($timeFormat);

        if ($time === self::TIME_NONE) {
            return $date;
        }

        return $date.' '.(self::timeChoices()[$time] ?? '');
    }

    public static function format(mixed $value, ?Client $client, bool $withTime = true): string
    {
        if (! $value instanceof CarbonInterface) {
            return '';
        }

        $stamp = $value->timezone((string) config('app.timezone'));
        $formatted = $stamp->format(self::datePattern($client?->date_format));
        $time = $withTime ? self::timePattern($client?->time_format) : self::TIME_NONE;

        if ($time === self::TIME_NONE) {
            return $formatted;
        }

        return $formatted.' '.$stamp->format($time);
    }
}
