<?php

namespace IapwsIf97\Equations;

/**
 * Backward equations T(p, h) and T(p, s) for region 1, IAPWS-IF97 Eqs. (11) and (13) and
 * Tables 6 and 8.
 *
 * They agree with the basic equation, Eq. (7), within 25 mK, and are not valid for
 * superheated (metastable) liquid.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class Region1Backward
{
    /** Reducing enthalpy of Eq. (11), kJ/kg. */
    private const float REFERENCE_ENTHALPY = 2500.0;

    /** @var list<array{int, int, float}> [I, J, n], Table 6 */
    private const array ENTHALPY_TERMS = [
        [0, 0, -0.23872489924521e3],
        [0, 1, 0.40421188637945e3],
        [0, 2, 0.11349746881718e3],
        [0, 6, -0.58457616048039e1],
        [0, 22, -0.15285482413140e-3],
        [0, 32, -0.10866707695377e-5],
        [1, 0, -0.13391744872602e2],
        [1, 1, 0.43211039183559e2],
        [1, 2, -0.54010067170506e2],
        [1, 3, 0.30535892203916e2],
        [1, 4, -0.65964749423638e1],
        [1, 10, 0.93965400878363e-2],
        [1, 32, 0.11573647505340e-6],
        [2, 10, -0.25858641282073e-4],
        [2, 32, -0.40644363084799e-8],
        [3, 10, 0.66456186191635e-7],
        [3, 32, 0.80670734103027e-10],
        [4, 32, -0.93477771213947e-12],
        [5, 32, 0.58265442020601e-14],
        [6, 32, -0.15020185953503e-16],
    ];

    /** @var list<array{int, int, float}> [I, J, n], Table 8 */
    private const array ENTROPY_TERMS = [
        [0, 0, 0.17478268058307e3],
        [0, 1, 0.34806930892873e2],
        [0, 2, 0.65292584978455e1],
        [0, 3, 0.33039981775489],
        [0, 11, -0.19281382923196e-6],
        [0, 31, -0.24909197244573e-22],
        [1, 0, -0.26107636489332],
        [1, 1, 0.22592965981586],
        [1, 2, -0.64256463395226e-1],
        [1, 3, 0.78876289270526e-2],
        [1, 12, 0.35672110607366e-9],
        [1, 31, 0.17332496994895e-23],
        [2, 0, 0.56608900654837e-3],
        [2, 1, -0.32635483139717e-3],
        [2, 2, 0.44778286690632e-4],
        [2, 9, -0.51322156908507e-9],
        [2, 31, -0.42522657042207e-25],
        [3, 10, 0.26400441360689e-12],
        [3, 32, 0.78124600459723e-28],
        [4, 32, -0.30732199903668e-30],
    ];

    /**
     * Temperature (K) at pressure (MPa) and specific enthalpy (kJ/kg), Eq. (11).
     */
    public static function temperatureFromEnthalpy(float $pressure, float $enthalpy): float
    {
        $eta = $enthalpy / self::REFERENCE_ENTHALPY + 1.0;
        $theta = 0.0;

        foreach (self::ENTHALPY_TERMS as [$i, $j, $n]) {
            $theta += $n * $pressure ** $i * $eta ** $j;
        }

        return $theta;
    }

    /**
     * Temperature (K) at pressure (MPa) and specific entropy (kJ/(kg·K)), Eq. (13).
     */
    public static function temperatureFromEntropy(float $pressure, float $entropy): float
    {
        $sigma = $entropy + 2.0;
        $theta = 0.0;

        foreach (self::ENTROPY_TERMS as [$i, $j, $n]) {
            $theta += $n * $pressure ** $i * $sigma ** $j;
        }

        return $theta;
    }
}
