<?php

namespace IapwsIf97;

use IapwsIf97\Equations\BackwardEquations;
use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region3;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Equations\Region5;
use IapwsIf97\Exceptions\ConvergenceException;
use IapwsIf97\Exceptions\InvalidArgumentException;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\Support\RootFinder;

/**
 * Water and steam properties from IAPWS-IF97.
 *
 * Units: pressure MPa, temperature K, specific enthalpy kJ/kg, specific entropy kJ/(kg·K).
 *
 * States at pressure and enthalpy or entropy are solved from the basic equations rather than
 * the IF97 backward equations, so they are consistent with the basic equations to within the
 * solver tolerance everywhere, including region 3. The backward*() methods give the IF97
 * backward equations instead.
 */
final class Steam
{
    /** Temperature tolerance of the pressure-enthalpy and pressure-entropy solvers, K. */
    private const float TEMPERATURE_TOLERANCE = 1e-9;

    /** Highest pressure of the metastable-vapor equation, MPa. */
    private const float METASTABLE_VAPOR_MAXIMUM_PRESSURE = 10.0;

    /** Equilibrium vapor quality of the low-temperature limit of the metastable-vapor equation. */
    private const float METASTABLE_VAPOR_MINIMUM_QUALITY = 0.95;

    /**
     * Properties at pressure (MPa) and temperature (K).
     *
     * Where the pressure equals the saturation pressure of Eq. (30) at the temperature, the
     * saturated liquid is returned.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromPressureAndTemperature(float $pressure, float $temperature): State
    {
        return match (self::region($pressure, $temperature)) {
            Region::CompressedLiquid => Region1::state($pressure, $temperature),
            Region::SuperheatedVapor => Region2::state($pressure, $temperature),
            Region::NearCritical => Region3::state($pressure, $temperature),
            Region::HighTemperature => Region5::state($pressure, $temperature),
            Region::TwoPhase => throw new \LogicException('A pressure and temperature always select a single-phase region.'),
        };
    }

    /**
     * Properties at pressure (MPa) and specific enthalpy (kJ/kg).
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromPressureAndEnthalpy(float $pressure, float $enthalpy): State
    {
        return self::solveTemperature($pressure, $enthalpy, fn (State $state): float => $state->specificEnthalpy, 'enthalpy');
    }

    /**
     * Properties at pressure (MPa) and specific entropy (kJ/(kg·K)).
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromPressureAndEntropy(float $pressure, float $entropy): State
    {
        return self::solveTemperature($pressure, $entropy, fn (State $state): float => $state->specificEntropy, 'entropy');
    }

    /**
     * Two-phase properties at saturation pressure (MPa) and vapor quality (0 to 1).
     *
     * @throws OutOfRangeException
     * @throws InvalidArgumentException
     * @throws ConvergenceException
     */
    public static function fromPressureAndQuality(float $pressure, float $quality): State
    {
        self::assertQuality($quality);

        [$liquid, $vapor] = self::saturatedStatesAtPressure($pressure);

        return State::mixture($liquid, $vapor, $quality);
    }

    /**
     * Two-phase properties at saturation temperature (K) and vapor quality (0 to 1).
     *
     * @throws OutOfRangeException
     * @throws InvalidArgumentException
     * @throws ConvergenceException
     */
    public static function fromTemperatureAndQuality(float $temperature, float $quality): State
    {
        self::assertQuality($quality);

        [$liquid, $vapor] = self::saturatedStatesAtTemperature($temperature);

        return State::mixture($liquid, $vapor, $quality);
    }

    /**
     * Properties of metastable (supercooled) vapor at pressure (MPa) and temperature (K), from the
     * supplementary equation for the metastable-vapor region, Eq. (18).
     *
     * The equation is valid from the triple-point pressure to 10 MPa, between the saturated-vapor
     * line and the 5 % equilibrium moisture line, where the enthalpy equals that of an
     * equilibrium mixture of vapor quality 0.95 at the same pressure. The state's region is
     * Region::SuperheatedVapor, since the equation belongs to region 2.
     *
     * @throws OutOfRangeException
     */
    public static function metastableVaporFromPressureAndTemperature(float $pressure, float $temperature): State
    {
        if (! ($pressure >= Constants::TRIPLE_POINT_PRESSURE && $pressure <= self::METASTABLE_VAPOR_MAXIMUM_PRESSURE)) {
            throw new OutOfRangeException('Pressure '.var_export($pressure, true).' MPa is outside 611.657 Pa to 10 MPa, the range of the metastable-vapor equation.');
        }

        $saturationTemperature = Region4::saturationTemperature($pressure);

        // The 5 % moisture line below, not 273.15 K, is the low-temperature limit: at low
        // pressures it lies tens of kelvins below 273.15 K.
        if (! ($temperature > 0.0 && $temperature <= $saturationTemperature)) {
            throw new OutOfRangeException('Temperature '.var_export($temperature, true)." K is above the saturation temperature, {$saturationTemperature} K, at {$pressure} MPa, or not positive.");
        }

        [$liquid, $vapor] = self::saturatedStatesAtPressure($pressure);
        $state = Region2::metastableState($pressure, $temperature);
        $lowestEnthalpy = $liquid->specificEnthalpy + self::METASTABLE_VAPOR_MINIMUM_QUALITY * ($vapor->specificEnthalpy - $liquid->specificEnthalpy);

        if ($state->specificEnthalpy < $lowestEnthalpy) {
            throw new OutOfRangeException("Metastable vapor at {$pressure} MPa and {$temperature} K is beyond the 5 % equilibrium moisture line.");
        }

        return $state;
    }

    /**
     * Properties in region 3 at density (kg/m³) and temperature (K), from the basic equation,
     * Eq. (28), which is explicit in density.
     *
     * The state must lie in region 3: at least 623.15 K, at or above the B23 boundary pressure,
     * and at most 100 MPa. Below the critical temperature, a density between the saturated
     * liquid and vapor densities gives the metastable or unstable single-phase values of
     * Eq. (28), not a two-phase mixture.
     *
     * @throws OutOfRangeException
     */
    public static function nearCriticalFromDensityAndTemperature(float $density, float $temperature): State
    {
        return Region3::stateAtDensity($density, $temperature);
    }

    /**
     * Temperature (K) at pressure (MPa) and specific enthalpy (kJ/kg) from the IF97 backward
     * equations, Eq. (11) in region 1 and Eqs. (22) to (24) in region 2.
     *
     * The backward equations give the temperature without iteration and agree with the basic
     * equations within 25 mK in region 1 and subregion 2c and 10 mK in subregions 2a and 2b.
     * Use them to match other IF97 software that uses them; fromPressureAndEnthalpy() solves
     * the basic equations instead and covers every region.
     *
     * @throws OutOfRangeException outside regions 1 and 2, or below 611.2127 Pa
     */
    public static function backwardTemperatureFromPressureAndEnthalpy(float $pressure, float $enthalpy): float
    {
        return BackwardEquations::temperatureFromPressureAndEnthalpy($pressure, $enthalpy);
    }

    /**
     * Temperature (K) at pressure (MPa) and specific entropy (kJ/(kg·K)) from the IF97 backward
     * equations, Eq. (13) in region 1 and Eqs. (25) to (27) in region 2.
     *
     * @throws OutOfRangeException outside regions 1 and 2, or below 611.153 Pa
     */
    public static function backwardTemperatureFromPressureAndEntropy(float $pressure, float $entropy): float
    {
        return BackwardEquations::temperatureFromPressureAndEntropy($pressure, $entropy);
    }

    /**
     * Properties at pressure (MPa) and specific enthalpy (kJ/kg) as IF97 intends the backward
     * equations to be used: the backward temperature, then the basic equation of the same region.
     *
     * The region's own equation is used even where the backward temperature lies up to its
     * tolerance beyond the saturation line, so a liquid stays a liquid.
     *
     * @throws OutOfRangeException outside regions 1 and 2, or below 611.2127 Pa
     */
    public static function backwardStateFromPressureAndEnthalpy(float $pressure, float $enthalpy): State
    {
        return BackwardEquations::stateFromPressureAndEnthalpy($pressure, $enthalpy);
    }

    /**
     * Properties at pressure (MPa) and specific entropy (kJ/(kg·K)) as IF97 intends the backward
     * equations to be used: the backward temperature, then the basic equation of the same region.
     *
     * @throws OutOfRangeException outside regions 1 and 2, or below 611.153 Pa
     */
    public static function backwardStateFromPressureAndEntropy(float $pressure, float $entropy): State
    {
        return BackwardEquations::stateFromPressureAndEntropy($pressure, $entropy);
    }

    /**
     * The saturated liquid and saturated vapor at pressure (MPa).
     *
     * @return array{State, State}
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function saturatedStatesAtPressure(float $pressure): array
    {
        return self::saturatedStates($pressure, Region4::saturationTemperature($pressure));
    }

    /**
     * The saturated liquid and saturated vapor at temperature (K).
     *
     * @return array{State, State}
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function saturatedStatesAtTemperature(float $temperature): array
    {
        return self::saturatedStates(Region4::saturationPressure($temperature), $temperature);
    }

    /**
     * Saturation pressure (MPa) at temperature (K).
     *
     * @throws OutOfRangeException
     */
    public static function saturationPressure(float $temperature): float
    {
        return Region4::saturationPressure($temperature);
    }

    /**
     * Saturation temperature (K) at pressure (MPa).
     *
     * @throws OutOfRangeException
     */
    public static function saturationTemperature(float $pressure): float
    {
        return Region4::saturationTemperature($pressure);
    }

    /**
     * The single-phase region of pressure (MPa) and temperature (K).
     *
     * @throws OutOfRangeException
     */
    public static function region(float $pressure, float $temperature): Region
    {
        self::assertPressure($pressure);

        if (! ($temperature >= Constants::MINIMUM_TEMPERATURE && $temperature <= Constants::MAXIMUM_TEMPERATURE)) {
            throw new OutOfRangeException('Temperature '.var_export($temperature, true).' K is outside 273.15 K to 2273.15 K.');
        }

        if ($temperature > Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3) {
            if ($pressure > Constants::MAXIMUM_PRESSURE_REGION_5) {
                throw new OutOfRangeException("Pressure {$pressure} MPa is above 50 MPa, the limit above 1073.15 K.");
            }

            return Region::HighTemperature;
        }

        if ($temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE) {
            return $pressure >= Region4::saturationPressure($temperature)
                ? Region::CompressedLiquid
                : Region::SuperheatedVapor;
        }

        return $pressure > Boundary23::pressure($temperature)
            ? Region::NearCritical
            : Region::SuperheatedVapor;
    }

    /**
     * @return array{State, State}
     */
    private static function saturatedStates(float $pressure, float $temperature): array
    {
        if ($temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE) {
            return [Region1::state($pressure, $temperature), Region2::state($pressure, $temperature)];
        }

        return [Region3::state($pressure, $temperature, liquid: true), Region3::state($pressure, $temperature, liquid: false)];
    }

    /**
     * Find the temperature at pressure (MPa) where a property increasing with temperature
     * matches its target, or the two-phase mixture when the target lies between its
     * saturated liquid and saturated vapor values.
     *
     * @param  callable(State): float  $property
     */
    private static function solveTemperature(float $pressure, float $target, callable $property, string $propertyName): State
    {
        self::assertPressure($pressure);

        if (! is_finite($target)) {
            throw new OutOfRangeException("Specific {$propertyName} ".var_export($target, true)." at {$pressure} MPa is outside the range of IAPWS-IF97.");
        }

        $lower = Constants::MINIMUM_TEMPERATURE;
        $upper = $pressure > Constants::MAXIMUM_PRESSURE_REGION_5
            ? Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3
            : Constants::MAXIMUM_TEMPERATURE;
        $lowerValue = null;
        $upperValue = null;
        $liquidSide = null;

        if ($pressure >= Constants::MINIMUM_SATURATION_PRESSURE && $pressure < Constants::CRITICAL_PRESSURE) {
            [$liquid, $vapor] = self::saturatedStatesAtPressure($pressure);
            $liquidValue = $property($liquid);
            $vaporValue = $property($vapor);

            if ($target >= $liquidValue && $target <= $vaporValue) {
                // Within about 3e-5 K of the critical point the two phases can coincide.
                $quality = $vaporValue > $liquidValue ? ($target - $liquidValue) / ($vaporValue - $liquidValue) : 0.0;

                return State::mixture($liquid, $vapor, $quality);
            }

            $liquidSide = $target < $liquidValue;

            if ($liquidSide) {
                $upper = $liquid->temperature;
                $upperValue = $liquidValue;
            } else {
                $lower = $vapor->temperature;
                $lowerValue = $vaporValue;
            }
        }

        $stateAt = fn (float $temperature): State => self::stateOnSide($pressure, $temperature, $liquidSide);
        $valueAt = fn (float $temperature): float => $property($stateAt($temperature)) - $target;
        $lowerValue = $lowerValue === null ? $valueAt($lower) : $lowerValue - $target;
        $upperValue = $upperValue === null ? $valueAt($upper) : $upperValue - $target;

        if ($lowerValue > 0.0 || $upperValue < 0.0) {
            throw new OutOfRangeException("Specific {$propertyName} {$target} at {$pressure} MPa is outside the range of IAPWS-IF97.");
        }

        $temperature = RootFinder::brent($valueAt, $lower, $upper, $lowerValue, $upperValue, self::TEMPERATURE_TOLERANCE);

        return $stateAt($temperature);
    }

    /**
     * The single-phase state at pressure (MPa) and temperature (K) on the liquid or vapor side
     * of the saturation line, or chosen by pressure and temperature when no side is given.
     *
     * Eqs. (30) and (31) are not exact inverses, so near the saturation temperature choosing the
     * phase from pressure and temperature can pick the wrong side of the line.
     */
    private static function stateOnSide(float $pressure, float $temperature, ?bool $liquidSide): State
    {
        if ($liquidSide === null) {
            return self::fromPressureAndTemperature($pressure, $temperature);
        }

        if ($liquidSide) {
            return $temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE
                ? Region1::state($pressure, $temperature)
                : Region3::state($pressure, $temperature, liquid: true);
        }

        if ($temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE) {
            return Region2::state($pressure, $temperature);
        }

        if ($temperature > Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3) {
            return Region5::state($pressure, $temperature);
        }

        return $pressure > Boundary23::pressure($temperature)
            ? Region3::state($pressure, $temperature, liquid: false)
            : Region2::state($pressure, $temperature);
    }

    private static function assertPressure(float $pressure): void
    {
        if (! ($pressure > 0.0 && $pressure <= Constants::MAXIMUM_PRESSURE)) {
            throw new OutOfRangeException('Pressure '.var_export($pressure, true).' MPa is outside 0 MPa to 100 MPa.');
        }
    }

    private static function assertQuality(float $quality): void
    {
        if (! ($quality >= 0.0 && $quality <= 1.0)) {
            throw new InvalidArgumentException('Vapor quality '.var_export($quality, true).' is outside 0 to 1.');
        }
    }
}
