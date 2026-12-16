<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Region;
use IapwsIf97\State;

/**
 * Basic equation for region 5 (high-temperature steam), IAPWS-IF97 Eqs. (32) to (34) and Tables 37 and 38.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class Region5
{
    private const float REFERENCE_TEMPERATURE = 1000.0;

    /** @var list<array{int, float}> [J°, n°] */
    private const array IDEAL_GAS_TERMS = [
        [0, -0.13179983674201e2],
        [1, 0.68540841634434e1],
        [-3, -0.24805148933466e-1],
        [-2, 0.36901534980333],
        [-1, -0.31161318213925e1],
        [2, -0.32961626538917],
    ];

    /** @var list<array{int, int, float}> [I, J, n] */
    private const array RESIDUAL_TERMS = [
        [1, 1, 0.15736404855259e-2],
        [1, 2, 0.90153761673944e-3],
        [1, 3, -0.50270077677648e-2],
        [2, 3, 0.22440037409485e-5],
        [2, 9, -0.41163275453471e-5],
        [3, 7, 0.37919454822955e-7],
    ];

    /**
     * Properties at pressure (MPa) and temperature (K).
     */
    public static function state(float $pressure, float $temperature): State
    {
        return self::gibbs($pressure, $temperature)->toState(Region::HighTemperature, $pressure, $temperature);
    }

    public static function gibbs(float $pressure, float $temperature): GibbsDerivatives
    {
        $pi = $pressure;
        $tau = self::REFERENCE_TEMPERATURE / $temperature;

        $gamma = log($pi);
        $gammaPi = 1.0 / $pi;
        $gammaPiPi = -1.0 / ($pi * $pi);
        $gammaTau = $gammaTauTau = $gammaPiTau = 0.0;

        foreach (self::IDEAL_GAS_TERMS as [$j, $n]) {
            $gamma += $n * $tau ** $j;
            $gammaTau += $n * $j * $tau ** ($j - 1);
            $gammaTauTau += $n * $j * ($j - 1) * $tau ** ($j - 2);
        }

        foreach (self::RESIDUAL_TERMS as [$i, $j, $n]) {
            $piI1 = $pi ** ($i - 1);
            $tauJ1 = $tau ** ($j - 1);

            $gamma += $n * $piI1 * $pi * $tauJ1 * $tau;
            $gammaPi += $n * $i * $piI1 * $tauJ1 * $tau;
            $gammaPiPi += $n * $i * ($i - 1) * $pi ** ($i - 2) * $tauJ1 * $tau;
            $gammaTau += $n * $piI1 * $pi * $j * $tauJ1;
            $gammaTauTau += $n * $piI1 * $pi * $j * ($j - 1) * $tau ** ($j - 2);
            $gammaPiTau += $n * $i * $piI1 * $j * $tauJ1;
        }

        return new GibbsDerivatives($pi, $tau, $gamma, $gammaPi, $gammaPiPi, $gammaTau, $gammaTauTau, $gammaPiTau);
    }
}
