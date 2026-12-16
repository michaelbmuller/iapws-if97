<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Region;
use IapwsIf97\State;

/**
 * Basic equation for region 2 (vapor), IAPWS-IF97 Eqs. (15) to (17) and Tables 10 and 11, and
 * the supplementary equation for the metastable-vapor region, Eqs. (18) and (19) and Table 16.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class Region2
{
    private const float REFERENCE_TEMPERATURE = 540.0;

    /** @var list<array{int, float}> [J°, n°] */
    private const array IDEAL_GAS_TERMS = [
        [0, -0.96927686500217e1],
        [1, 0.10086655968018e2],
        [-5, -0.56087911283020e-2],
        [-4, 0.71452738081455e-1],
        [-3, -0.40710498223928],
        [-2, 0.14240819171444e1],
        [-1, -0.43839511319450e1],
        [2, -0.28408632460772],
        [3, 0.21268463753307e-1],
    ];

    /**
     * The ideal-gas coefficients n°1 and n°2 used in the metastable-vapor equation instead of
     * those in Table 10, footnote to Table 10.
     */
    private const float METASTABLE_IDEAL_GAS_N1 = -0.96937268393049e1;

    private const float METASTABLE_IDEAL_GAS_N2 = 0.10087275970006e2;

    /** @var list<array{int, int, float}> [I, J, n], Table 16 */
    private const array METASTABLE_RESIDUAL_TERMS = [
        [1, 0, -0.73362260186506e-2],
        [1, 2, -0.88223831943146e-1],
        [1, 5, -0.72334555213245e-1],
        [1, 11, -0.40813178534455e-2],
        [2, 1, 0.20097803380207e-2],
        [2, 7, -0.53045921898642e-1],
        [2, 16, -0.76190409086970e-2],
        [3, 4, -0.63498037657313e-2],
        [3, 16, -0.86043093028588e-1],
        [4, 7, 0.75321581522770e-2],
        [4, 10, -0.79238375446139e-2],
        [5, 9, -0.22888160778447e-3],
        [5, 10, -0.26456501482810e-2],
    ];

    /** @var list<array{int, int, float}> [I, J, n] */
    private const array RESIDUAL_TERMS = [
        [1, 0, -0.17731742473213e-2],
        [1, 1, -0.17834862292358e-1],
        [1, 2, -0.45996013696365e-1],
        [1, 3, -0.57581259083432e-1],
        [1, 6, -0.50325278727930e-1],
        [2, 1, -0.33032641670203e-4],
        [2, 2, -0.18948987516315e-3],
        [2, 4, -0.39392777243355e-2],
        [2, 7, -0.43797295650573e-1],
        [2, 36, -0.26674547914087e-4],
        [3, 0, 0.20481737692309e-7],
        [3, 1, 0.43870667284435e-6],
        [3, 3, -0.32277677238570e-4],
        [3, 6, -0.15033924542148e-2],
        [3, 35, -0.40668253562649e-1],
        [4, 1, -0.78847309559367e-9],
        [4, 2, 0.12790717852285e-7],
        [4, 3, 0.48225372718507e-6],
        [5, 7, 0.22922076337661e-5],
        [6, 3, -0.16714766451061e-10],
        [6, 16, -0.21171472321355e-2],
        [6, 35, -0.23895741934104e2],
        [7, 0, -0.59059564324270e-17],
        [7, 11, -0.12621808899101e-5],
        [7, 25, -0.38946842435739e-1],
        [8, 8, 0.11256211360459e-10],
        [8, 36, -0.82311340897998e1],
        [9, 13, 0.19809712802088e-7],
        [10, 4, 0.10406965210174e-18],
        [10, 10, -0.10234747095929e-12],
        [10, 14, -0.10018179379511e-8],
        [16, 29, -0.80882908646985e-10],
        [16, 50, 0.10693031879409],
        [18, 57, -0.33662250574171],
        [20, 20, 0.89185845355421e-24],
        [20, 35, 0.30629316876232e-12],
        [20, 48, -0.42002467698208e-5],
        [21, 21, -0.59056029685639e-25],
        [22, 53, 0.37826947613457e-5],
        [23, 39, -0.12768608934681e-14],
        [24, 26, 0.73087610595061e-28],
        [24, 40, 0.55414715350778e-16],
        [24, 58, -0.94369707241210e-6],
    ];

    /**
     * Properties at pressure (MPa) and temperature (K).
     */
    public static function state(float $pressure, float $temperature): State
    {
        return self::gibbs($pressure, $temperature)->toState(Region::SuperheatedVapor, $pressure, $temperature);
    }

    /**
     * Properties of metastable (supercooled) vapor at pressure (MPa) and temperature (K), Eq. (18).
     */
    public static function metastableState(float $pressure, float $temperature): State
    {
        return self::metastableGibbs($pressure, $temperature)->toState(Region::SuperheatedVapor, $pressure, $temperature);
    }

    public static function gibbs(float $pressure, float $temperature): GibbsDerivatives
    {
        return self::gibbsFrom(self::IDEAL_GAS_TERMS, self::RESIDUAL_TERMS, $pressure, $temperature);
    }

    public static function metastableGibbs(float $pressure, float $temperature): GibbsDerivatives
    {
        $idealGasTerms = self::IDEAL_GAS_TERMS;
        $idealGasTerms[0][1] = self::METASTABLE_IDEAL_GAS_N1;
        $idealGasTerms[1][1] = self::METASTABLE_IDEAL_GAS_N2;

        return self::gibbsFrom($idealGasTerms, self::METASTABLE_RESIDUAL_TERMS, $pressure, $temperature);
    }

    /**
     * @param  list<array{int, float}>  $idealGasTerms
     * @param  list<array{int, int, float}>  $residualTerms
     */
    private static function gibbsFrom(array $idealGasTerms, array $residualTerms, float $pressure, float $temperature): GibbsDerivatives
    {
        $pi = $pressure;
        $tau = self::REFERENCE_TEMPERATURE / $temperature;

        $gamma = log($pi);
        $gammaPi = 1.0 / $pi;
        $gammaPiPi = -1.0 / ($pi * $pi);
        $gammaTau = $gammaTauTau = $gammaPiTau = 0.0;

        foreach ($idealGasTerms as [$j, $n]) {
            $gamma += $n * $tau ** $j;
            $gammaTau += $n * $j * $tau ** ($j - 1);
            $gammaTauTau += $n * $j * ($j - 1) * $tau ** ($j - 2);
        }

        $b = $tau - 0.5;

        foreach ($residualTerms as [$i, $j, $n]) {
            $piI1 = $pi ** ($i - 1);
            $bJ = $b ** $j;
            $bJ1 = $j >= 1 ? $b ** ($j - 1) : 0.0;

            $gamma += $n * $piI1 * $pi * $bJ;
            $gammaPi += $n * $i * $piI1 * $bJ;
            $gammaPiPi += $n * $i * ($i - 1) * $pi ** ($i - 2) * $bJ;
            $gammaTau += $n * $piI1 * $pi * $j * $bJ1;
            $gammaTauTau += $j >= 2 ? $n * $piI1 * $pi * $j * ($j - 1) * $b ** ($j - 2) : 0.0;
            $gammaPiTau += $n * $i * $piI1 * $j * $bJ1;
        }

        return new GibbsDerivatives($pi, $tau, $gamma, $gammaPi, $gammaPiPi, $gammaTau, $gammaTauTau, $gammaPiTau);
    }
}
