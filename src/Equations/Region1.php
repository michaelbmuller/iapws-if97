<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Region;
use IapwsIf97\State;

/**
 * Basic equation for region 1 (compressed liquid), IAPWS-IF97 Eq. (7) and Table 2.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class Region1
{
    private const float REFERENCE_PRESSURE = 16.53;

    private const float REFERENCE_TEMPERATURE = 1386.0;

    /** @var list<array{int, int, float}> [I, J, n] */
    private const array TERMS = [
        [0, -2, 0.14632971213167],
        [0, -1, -0.84548187169114],
        [0, 0, -0.37563603672040e1],
        [0, 1, 0.33855169168385e1],
        [0, 2, -0.95791963387872],
        [0, 3, 0.15772038513228],
        [0, 4, -0.16616417199501e-1],
        [0, 5, 0.81214629983568e-3],
        [1, -9, 0.28319080123804e-3],
        [1, -7, -0.60706301565874e-3],
        [1, -1, -0.18990068218419e-1],
        [1, 0, -0.32529748770505e-1],
        [1, 1, -0.21841717175414e-1],
        [1, 3, -0.52838357969930e-4],
        [2, -3, -0.47184321073267e-3],
        [2, 0, -0.30001780793026e-3],
        [2, 1, 0.47661393906987e-4],
        [2, 3, -0.44141845330846e-5],
        [2, 17, -0.72694996297594e-15],
        [3, -4, -0.31679644845054e-4],
        [3, 0, -0.28270797985312e-5],
        [3, 6, -0.85205128120103e-9],
        [4, -5, -0.22425281908000e-5],
        [4, -2, -0.65171222895601e-6],
        [4, 10, -0.14341729937924e-12],
        [5, -8, -0.40516996860117e-6],
        [8, -11, -0.12734301741641e-8],
        [8, -6, -0.17424871230634e-9],
        [21, -29, -0.68762131295531e-18],
        [23, -31, 0.14478307828521e-19],
        [29, -38, 0.26335781662795e-22],
        [30, -39, -0.11947622640071e-22],
        [31, -40, 0.18228094581404e-23],
        [32, -41, -0.93537087292458e-25],
    ];

    /**
     * Properties at pressure (MPa) and temperature (K).
     */
    public static function state(float $pressure, float $temperature): State
    {
        return self::gibbs($pressure, $temperature)->toState(Region::CompressedLiquid, $pressure, $temperature);
    }

    public static function gibbs(float $pressure, float $temperature): GibbsDerivatives
    {
        $pi = $pressure / self::REFERENCE_PRESSURE;
        $tau = self::REFERENCE_TEMPERATURE / $temperature;
        $a = 7.1 - $pi;
        $b = $tau - 1.222;

        $gamma = $gammaPi = $gammaPiPi = $gammaTau = $gammaTauTau = $gammaPiTau = 0.0;

        foreach (self::TERMS as [$i, $j, $n]) {
            $aI = $a ** $i;
            $bJ = $b ** $j;
            $aI1 = $i >= 1 ? $a ** ($i - 1) : 0.0;
            $bJ1 = $b ** ($j - 1);

            $gamma += $n * $aI * $bJ;
            $gammaPi -= $n * $i * $aI1 * $bJ;
            $gammaPiPi += $i >= 2 ? $n * $i * ($i - 1) * $a ** ($i - 2) * $bJ : 0.0;
            $gammaTau += $n * $aI * $j * $bJ1;
            $gammaTauTau += $n * $aI * $j * ($j - 1) * $b ** ($j - 2);
            $gammaPiTau -= $n * $i * $aI1 * $j * $bJ1;
        }

        return new GibbsDerivatives($pi, $tau, $gamma, $gammaPi, $gammaPiPi, $gammaTau, $gammaTauTau, $gammaPiTau);
    }
}
