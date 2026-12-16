<?php

namespace IapwsIf97\Equations;

/**
 * Boundary between regions 2 and 3 (B23-equation), IAPWS-IF97 Eqs. (5) and (6) and Table 1.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class Boundary23
{
    private const float N1 = 0.34805185628969e3;

    private const float N2 = -0.11671859879975e1;

    private const float N3 = 0.10192970039326e-2;

    private const float N4 = 0.57254459862746e3;

    private const float N5 = 0.13918839778870e2;

    /**
     * Boundary pressure (MPa) at temperature (K), Eq. (5).
     */
    public static function pressure(float $temperature): float
    {
        return self::N1 + self::N2 * $temperature + self::N3 * $temperature * $temperature;
    }

    /**
     * Boundary temperature (K) at pressure (MPa), Eq. (6).
     */
    public static function temperature(float $pressure): float
    {
        return self::N4 + sqrt(($pressure - self::N5) / self::N3);
    }
}
