<?php

namespace App\Support;

class Units
{
    public const METRIC = 'metric';

    public const SAE = 'sae';

    private const MM_PER_INCH = 25.4;

    private const MM_PER_FOOT = 304.8;

    private const MM_PER_METRE = 1000;

    private const MM2_PER_IN2 = 645.16;

    public static function normalize(?string $system): string
    {
        return $system === self::SAE ? self::SAE : self::METRIC;
    }

    public static function lengthToMillimetres(float|int|string|null $value, string $scale, ?string $system): float
    {
        $amount = (float) $value;
        $system = self::normalize($system);

        if ($scale === 'long') {
            return $system === self::SAE ? round($amount * self::MM_PER_FOOT, 1) : $amount * self::MM_PER_METRE;
        }

        return $system === self::SAE ? round($amount * self::MM_PER_INCH, 1) : $amount;
    }

    public static function lengthFromMillimetres(float|int|string|null $millimetres, string $scale, ?string $system): float
    {
        $amount = (float) $millimetres;
        $system = self::normalize($system);

        if ($scale === 'long') {
            return $system === self::SAE
                ? round($amount / self::MM_PER_FOOT, 2)
                : round($amount / self::MM_PER_METRE, 3);
        }

        return $system === self::SAE ? round($amount / self::MM_PER_INCH, 2) : $amount;
    }

    public static function areaToSquareMillimetres(float|int|string|null $value, ?string $system): float
    {
        $amount = (float) $value;

        return self::normalize($system) === self::SAE ? round($amount * self::MM2_PER_IN2, 1) : $amount;
    }

    public static function areaFromSquareMillimetres(float|int|string|null $squareMillimetres, ?string $system): float
    {
        $amount = (float) $squareMillimetres;

        return self::normalize($system) === self::SAE
            ? round($amount / self::MM2_PER_IN2, 3)
            : $amount;
    }

    public static function lengthLabel(string $scale, ?string $system): string
    {
        if ($scale === 'long') {
            return self::normalize($system) === self::SAE ? 'ft' : 'm';
        }

        return self::normalize($system) === self::SAE ? 'in' : 'mm';
    }

    public static function areaLabel(?string $system): string
    {
        return self::normalize($system) === self::SAE ? 'in2' : 'mm2';
    }
}
