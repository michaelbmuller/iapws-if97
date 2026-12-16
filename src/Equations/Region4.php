<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Constants;
use IapwsIf97\Exceptions\OutOfRangeException;

/**
 * Saturation line (region 4), IAPWS-IF97 Eqs. (29) to (31) and Table 34.
 */
final class Region4
{
    /** @var array<int, float> */
    private const array N = [
        1 => 0.11670521452767e4,
        2 => -0.72421316703206e6,
        3 => -0.17073846940092e2,
        4 => 0.12020824702470e5,
        5 => -0.32325550322333e7,
        6 => 0.14915108613530e2,
        7 => -0.48232657361591e4,
        8 => 0.40511340542057e6,
        9 => -0.23855557567849,
        10 => 0.65017534844798e3,
    ];

    /**
     * Saturation pressure (MPa) at temperature (K), Eq. (30).
     */
    public static function saturationPressure(float $temperature): float
    {
        if ($temperature < Constants::MINIMUM_TEMPERATURE || $temperature > Constants::CRITICAL_TEMPERATURE) {
            throw new OutOfRangeException("Saturation temperature {$temperature} K is outside 273.15 K to 647.096 K.");
        }

        $n = self::N;
        $theta = $temperature + $n[9] / ($temperature - $n[10]);
        $a = $theta * $theta + $n[1] * $theta + $n[2];
        $b = $n[3] * $theta * $theta + $n[4] * $theta + $n[5];
        $c = $n[6] * $theta * $theta + $n[7] * $theta + $n[8];

        return (2.0 * $c / (-$b + sqrt($b * $b - 4.0 * $a * $c))) ** 4;
    }

    /**
     * Saturation temperature (K) at pressure (MPa), Eq. (31).
     */
    public static function saturationTemperature(float $pressure): float
    {
        if ($pressure < Constants::MINIMUM_SATURATION_PRESSURE || $pressure > Constants::CRITICAL_PRESSURE) {
            throw new OutOfRangeException("Saturation pressure {$pressure} MPa is outside 611.213 Pa to 22.064 MPa.");
        }

        $n = self::N;
        $beta = $pressure ** 0.25;
        $e = $beta * $beta + $n[3] * $beta + $n[6];
        $f = $n[1] * $beta * $beta + $n[4] * $beta + $n[7];
        $g = $n[2] * $beta * $beta + $n[5] * $beta + $n[8];
        $d = 2.0 * $g / (-$f - sqrt($f * $f - 4.0 * $e * $g));

        return ($n[10] + $d - sqrt(($n[10] + $d) ** 2 - 4.0 * ($n[9] + $n[10] * $d))) / 2.0;
    }
}
