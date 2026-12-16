<?php

namespace IapwsIf97;

use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region1Backward;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region2Backward;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Exceptions\OutOfRangeException;

/**
 * The IAPWS-IF97 backward equations T(p, h) and T(p, s) for regions 1 and 2.
 *
 * The backward equations give the temperature without iteration. They agree with the basic
 * equations within 25 mK in region 1 and subregion 2c and 10 mK in subregions 2a and 2b, so use
 * them to match other IF97 software that uses them, or for speed. Steam::fromPressureAndEnthalpy()
 * and Steam::fromPressureAndEntropy() solve the basic equations instead, and cover regions 3, 4,
 * and 5 too.
 *
 * Units: pressure MPa, temperature K, specific enthalpy kJ/kg, specific entropy kJ/(kg·K).
 */
final class BackwardEquations
{
    /** Sublimation pressure at 273.15 K, the lowest pressure of Eq. (25), MPa. */
    private const float MINIMUM_ENTROPY_PRESSURE = 0.000611153;

    /**
     * Temperature (K) at pressure (MPa) and specific enthalpy (kJ/kg), Eq. (11) in region 1
     * and Eqs. (22) to (24) in region 2.
     *
     * @throws OutOfRangeException
     */
    public static function temperatureFromPressureAndEnthalpy(float $pressure, float $enthalpy): float
    {
        return self::solve($pressure, $enthalpy, 'enthalpy')[1];
    }

    /**
     * Temperature (K) at pressure (MPa) and specific entropy (kJ/(kg·K)), Eq. (13) in region 1
     * and Eqs. (25) to (27) in region 2.
     *
     * @throws OutOfRangeException
     */
    public static function temperatureFromPressureAndEntropy(float $pressure, float $entropy): float
    {
        return self::solve($pressure, $entropy, 'entropy')[1];
    }

    /**
     * Properties at pressure (MPa) and specific enthalpy (kJ/kg): the backward temperature,
     * then the basic equation of the same region at that temperature.
     *
     * @throws OutOfRangeException
     */
    public static function stateFromPressureAndEnthalpy(float $pressure, float $enthalpy): State
    {
        return self::state($pressure, ...self::solve($pressure, $enthalpy, 'enthalpy'));
    }

    /**
     * Properties at pressure (MPa) and specific entropy (kJ/(kg·K)): the backward temperature,
     * then the basic equation of the same region at that temperature.
     *
     * @throws OutOfRangeException
     */
    public static function stateFromPressureAndEntropy(float $pressure, float $entropy): State
    {
        return self::state($pressure, ...self::solve($pressure, $entropy, 'entropy'));
    }

    /**
     * The basic equation of the region, rather than the region of pressure and temperature: a
     * backward temperature can lie on the other side of the saturation line by up to the
     * backward equation's tolerance.
     */
    private static function state(float $pressure, Region $region, float $temperature): State
    {
        return $region === Region::CompressedLiquid
            ? Region1::state($pressure, $temperature)
            : Region2::state($pressure, $temperature);
    }

    /**
     * The region, 1 or 2, of pressure and specific enthalpy or entropy, found from the basic
     * equations at the region boundaries, and the backward temperature.
     *
     * @param  'enthalpy'|'entropy'  $propertyName
     * @return array{Region, float}
     */
    private static function solve(float $pressure, float $value, string $propertyName): array
    {
        $lowestPressure = $propertyName === 'enthalpy' ? Constants::MINIMUM_SATURATION_PRESSURE : self::MINIMUM_ENTROPY_PRESSURE;

        if (! ($pressure >= $lowestPressure && $pressure <= Constants::MAXIMUM_PRESSURE)) {
            throw new OutOfRangeException('Pressure '.var_export($pressure, true)." MPa is outside {$lowestPressure} MPa to 100 MPa, the range of the IF97 backward equations.");
        }

        $property = fn (State $state): float => $propertyName === 'enthalpy' ? $state->specificEnthalpy : $state->specificEntropy;
        $region1Boundary = Region4::saturationPressure(Constants::REGION_1_MAXIMUM_TEMPERATURE);

        if ($pressure >= Constants::MINIMUM_SATURATION_PRESSURE) {
            $highestTemperature = $pressure < $region1Boundary
                ? Region4::saturationTemperature($pressure)
                : Constants::REGION_1_MAXIMUM_TEMPERATURE;

            if ($value >= $property(Region1::state($pressure, Constants::MINIMUM_TEMPERATURE))
                && $value <= $property(Region1::state($pressure, $highestTemperature))) {
                return [Region::CompressedLiquid, $propertyName === 'enthalpy'
                    ? Region1Backward::temperatureFromEnthalpy($pressure, $value)
                    : Region1Backward::temperatureFromEntropy($pressure, $value)];
            }
        }

        $lowestTemperature = match (true) {
            $pressure < Constants::MINIMUM_SATURATION_PRESSURE => Constants::MINIMUM_TEMPERATURE,
            $pressure <= $region1Boundary => Region4::saturationTemperature($pressure),
            default => Boundary23::temperature($pressure),
        };

        if ($value >= $property(Region2::state($pressure, $lowestTemperature))
            && $value <= $property(Region2::state($pressure, Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3))) {
            return [Region::SuperheatedVapor, $propertyName === 'enthalpy'
                ? Region2Backward::temperatureFromEnthalpy($pressure, $value)
                : Region2Backward::temperatureFromEntropy($pressure, $value)];
        }

        throw new OutOfRangeException('Specific '.$propertyName.' '.var_export($value, true)." at {$pressure} MPa is outside regions 1 and 2, where the IF97 backward equations apply.");
    }
}
