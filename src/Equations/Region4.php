<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Constants;
use IapwsIf97\Exceptions\OutOfRangeException;

/**
 * Saturation line (region 4), IAPWS-IF97 Eqs. (29) to (31) and Table 34.
 *
 * @internal Not part of the public API; it may change in any release.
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
     *
     * Eq. (30) gives 22.064 000 000 3 MPa at the critical temperature, so the result is capped
     * at the critical pressure to keep it a valid input to Eq. (31).
     */
    public static function saturationPressure(float $temperature): float
    {
        if (! ($temperature >= Constants::MINIMUM_TEMPERATURE && $temperature <= Constants::CRITICAL_TEMPERATURE)) {
            throw new OutOfRangeException('Saturation temperature '.var_export($temperature, true).' K is outside 273.15 K to 647.096 K.');
        }

        $n = self::N;
        $theta = $temperature + $n[9] / ($temperature - $n[10]);
        $a = $theta * $theta + $n[1] * $theta + $n[2];
        $b = $n[3] * $theta * $theta + $n[4] * $theta + $n[5];
        $c = $n[6] * $theta * $theta + $n[7] * $theta + $n[8];

        return min((2.0 * $c / (-$b + sqrt($b * $b - 4.0 * $a * $c))) ** 4, Constants::CRITICAL_PRESSURE);
    }

    /**
     * Saturation temperature (K) at pressure (MPa), Eq. (31).
     *
     * Eq. (31) gives 273.149 999 99 K at the lowest saturation pressure, so the result is kept
     * at or above 273.15 K, the lowest temperature of the range.
     */
    public static function saturationTemperature(float $pressure): float
    {
        if (! ($pressure >= Constants::MINIMUM_SATURATION_PRESSURE && $pressure <= Constants::CRITICAL_PRESSURE)) {
            throw new OutOfRangeException('Saturation pressure '.var_export($pressure, true).' MPa is outside 611.213 Pa to 22.064 MPa.');
        }

        $n = self::N;
        $beta = $pressure ** 0.25;
        $e = $beta * $beta + $n[3] * $beta + $n[6];
        $f = $n[1] * $beta * $beta + $n[4] * $beta + $n[7];
        $g = $n[2] * $beta * $beta + $n[5] * $beta + $n[8];
        $d = 2.0 * $g / (-$f - sqrt($f * $f - 4.0 * $e * $g));

        return max(($n[10] + $d - sqrt(($n[10] + $d) ** 2 - 4.0 * ($n[9] + $n[10] * $d))) / 2.0, Constants::MINIMUM_TEMPERATURE);
    }
}
