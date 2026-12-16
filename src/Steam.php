<?php

namespace IapwsIf97;

use IapwsIf97\Equations\BackwardEquations;
use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region3;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Equations\Region5;
use IapwsIf97\Exceptions\AmbiguousStateException;
use IapwsIf97\Exceptions\ConvergenceException;
use IapwsIf97\Exceptions\InvalidArgumentException;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\Support\StateSolver;

/**
 * Water and steam properties from IAPWS-IF97.
 *
 * Units: pressure MPa, temperature K, specific enthalpy kJ/kg, specific entropy kJ/(kg·K).
 *
 * A state can be given by any two of pressure, temperature, specific enthalpy, specific
 * entropy, vapor quality, and density, through from() or the from*And*() methods. States not
 * given by pressure and temperature are solved from the basic equations rather than the IF97
 * backward equations, so they are consistent with the basic equations to within the solver
 * tolerance everywhere, including region 3. The backward*() methods give the IF97 backward
 * equations instead.
 *
 * Some pairs can belong to more than one state, such as a temperature and an enthalpy shared by
 * compressed liquid and a wet mixture. Where they do, the method throws AmbiguousStateException,
 * whose $states lists every matching state, rather than choose one.
 */
final class Steam
{
    /** Highest pressure of the metastable-vapor equation, MPa. */
    private const float METASTABLE_VAPOR_MAXIMUM_PRESSURE = 10.0;

    /** Equilibrium vapor quality of the low-temperature limit of the metastable-vapor equation. */
    private const float METASTABLE_VAPOR_MINIMUM_QUALITY = 0.95;

    /**
     * Properties at any two of pressure (MPa), temperature (K), specific enthalpy (kJ/kg),
     * specific entropy (kJ/(kg·K)), vapor quality (0 to 1), and density (kg/m³), given as named
     * arguments: Steam::from(pressure: 1.0, enthalpy: 2800.0).
     *
     * Calls the from*And*() method for the pair.
     *
     * @throws InvalidArgumentException unless exactly two properties are given, or for a vapor quality outside 0 to 1
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function from(
        ?float $pressure = null,
        ?float $temperature = null,
        ?float $enthalpy = null,
        ?float $entropy = null,
        ?float $quality = null,
        ?float $density = null,
    ): State {
        $given = array_filter(
            compact('pressure', 'temperature', 'enthalpy', 'entropy', 'quality', 'density'),
            fn (?float $value): bool => $value !== null,
        );

        if (count($given) !== 2) {
            throw new InvalidArgumentException('Give exactly two of pressure, temperature, enthalpy, entropy, quality, and density; got '.(count($given) === 0 ? 'none' : implode(', ', array_keys($given))).'.');
        }

        [$first, $second] = array_values($given) + [0.0, 0.0];

        return match (implode(',', array_keys($given))) {
            'pressure,temperature' => self::fromPressureAndTemperature($first, $second),
            'pressure,enthalpy' => self::fromPressureAndEnthalpy($first, $second),
            'pressure,entropy' => self::fromPressureAndEntropy($first, $second),
            'pressure,quality' => self::fromPressureAndQuality($first, $second),
            'pressure,density' => self::fromPressureAndDensity($first, $second),
            'temperature,enthalpy' => self::fromTemperatureAndEnthalpy($first, $second),
            'temperature,entropy' => self::fromTemperatureAndEntropy($first, $second),
            'temperature,quality' => self::fromTemperatureAndQuality($first, $second),
            'temperature,density' => self::fromTemperatureAndDensity($first, $second),
            'enthalpy,entropy' => self::fromEnthalpyAndEntropy($first, $second),
            'enthalpy,quality' => self::fromEnthalpyAndQuality($first, $second),
            'enthalpy,density' => self::fromEnthalpyAndDensity($first, $second),
            'entropy,quality' => self::fromEntropyAndQuality($first, $second),
            'entropy,density' => self::fromEntropyAndDensity($first, $second),
            default => self::fromQualityAndDensity($first, $second),
        };
    }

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
        return StateSolver::alongIsobarIncreasing($pressure, $enthalpy, fn (State $state): float => $state->specificEnthalpy, 'enthalpy');
    }

    /**
     * Properties at pressure (MPa) and specific entropy (kJ/(kg·K)).
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromPressureAndEntropy(float $pressure, float $entropy): State
    {
        return StateSolver::alongIsobarIncreasing($pressure, $entropy, fn (State $state): float => $state->specificEntropy, 'entropy');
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

        // Adding 0.0 turns a quality of -0.0 into 0.0.
        return State::mixture($liquid, $vapor, $quality + 0.0);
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

        // Adding 0.0 turns a quality of -0.0 into 0.0.
        return State::mixture($liquid, $vapor, $quality + 0.0);
    }

    /**
     * Properties at pressure (MPa) and density (kg/m³).
     *
     * Liquid water near its density maximum, about 277 K at low pressures, has the same density
     * at two temperatures, so such a pair does not fix the state.
     *
     * @throws OutOfRangeException
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws ConvergenceException
     */
    public static function fromPressureAndDensity(float $pressure, float $density): State
    {
        StateSolver::assertDensity($density);

        return StateSolver::alongIsobar($pressure, 1.0 / $density, fn (State $state): float => $state->specificVolume, 'volume', 'Pressure '.self::number($pressure).' MPa and density '.self::number($density).' kg/m³');
    }

    /**
     * Properties at temperature (K) and specific enthalpy (kJ/kg).
     *
     * The enthalpy of liquid changes little with pressure, so this pair often does not fix the
     * state of liquid water: compressed liquid often has an enthalpy within the range of the
     * two-phase mixture at the same temperature, and above about 500 K the liquid enthalpy falls
     * to a minimum and rises again with pressure. Use pressure and temperature or pressure and
     * enthalpy for compressed liquid. Vapor and supercritical states are fixed, except at very
     * low pressures, where the enthalpy hardly depends on pressure: then the exception's states
     * are the lowest and highest pressures that match within round-off.
     *
     * @throws OutOfRangeException
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws ConvergenceException
     */
    public static function fromTemperatureAndEnthalpy(float $temperature, float $enthalpy): State
    {
        return StateSolver::alongIsotherm($temperature, $enthalpy, fn (State $state): float => $state->specificEnthalpy, 'enthalpy', 'Temperature '.self::number($temperature).' K and specific enthalpy '.self::number($enthalpy).' kJ/kg');
    }

    /**
     * Properties at temperature (K) and specific entropy (kJ/(kg·K)).
     *
     * The pair fixes the state except for liquid below about 277 K, where the entropy rises with
     * pressure.
     *
     * @throws OutOfRangeException
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws ConvergenceException
     */
    public static function fromTemperatureAndEntropy(float $temperature, float $entropy): State
    {
        return StateSolver::alongIsotherm($temperature, $entropy, fn (State $state): float => $state->specificEntropy, 'entropy', 'Temperature '.self::number($temperature).' K and specific entropy '.self::number($entropy).' kJ/(kg·K)');
    }

    /**
     * Properties at temperature (K) and density (kg/m³). Every pair gives a single state.
     *
     * Between the saturated liquid and vapor densities the state is the two-phase mixture. In
     * region 3 the state comes straight from the basic equation, Eq. (28), which is explicit in
     * density.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromTemperatureAndDensity(float $temperature, float $density): State
    {
        return StateSolver::fromTemperatureAndDensity($temperature, $density);
    }

    /**
     * Properties at specific enthalpy (kJ/kg) and specific entropy (kJ/(kg·K)). Every pair
     * gives a single state, as in a Mollier diagram.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromEnthalpyAndEntropy(float $enthalpy, float $entropy): State
    {
        return StateSolver::fromEnthalpyAndEntropy($enthalpy, $entropy);
    }

    /**
     * Two-phase properties at specific enthalpy (kJ/kg) and vapor quality (0 to 1).
     *
     * For vapor qualities above about 0.45 the mixture enthalpy rises along the saturation line
     * to a maximum, at 509 K for saturated vapor and nearer the critical point at lower
     * qualities, and falls again, so two saturation temperatures can match, and then the pair
     * does not fix the state.
     *
     * @throws OutOfRangeException
     * @throws InvalidArgumentException for a vapor quality outside 0 to 1
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws ConvergenceException
     */
    public static function fromEnthalpyAndQuality(float $enthalpy, float $quality): State
    {
        self::assertQuality($quality);
        StateSolver::assertFinite($enthalpy, 'enthalpy');

        return StateSolver::alongSaturation($quality, $enthalpy, fn (State $state): float => $state->specificEnthalpy, 'enthalpy', 'Specific enthalpy '.self::number($enthalpy).' kJ/kg and vapor quality '.self::number($quality));
    }

    /**
     * Properties at specific enthalpy (kJ/kg) and density (kg/m³). Every pair gives a single
     * state, since at constant density the enthalpy rises with temperature.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromEnthalpyAndDensity(float $enthalpy, float $density): State
    {
        return StateSolver::alongIsochore($density, $enthalpy, fn (State $state): float => $state->specificEnthalpy, 'enthalpy');
    }

    /**
     * Two-phase properties at specific entropy (kJ/(kg·K)) and vapor quality (0 to 1).
     *
     * For vapor qualities around 0.4 to 0.5 the mixture entropy rises and falls along the
     * saturation line, so two or three saturation temperatures, possibly far apart, can match,
     * and then the pair does not fix the state.
     *
     * @throws OutOfRangeException
     * @throws InvalidArgumentException for a vapor quality outside 0 to 1
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws ConvergenceException
     */
    public static function fromEntropyAndQuality(float $entropy, float $quality): State
    {
        self::assertQuality($quality);
        StateSolver::assertFinite($entropy, 'entropy');

        return StateSolver::alongSaturation($quality, $entropy, fn (State $state): float => $state->specificEntropy, 'entropy', 'Specific entropy '.self::number($entropy).' kJ/(kg·K) and vapor quality '.self::number($quality));
    }

    /**
     * Properties at specific entropy (kJ/(kg·K)) and density (kg/m³). Every pair gives a single
     * state, since at constant density the entropy rises with temperature.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromEntropyAndDensity(float $entropy, float $density): State
    {
        return StateSolver::alongIsochore($density, $entropy, fn (State $state): float => $state->specificEntropy, 'entropy');
    }

    /**
     * Two-phase properties at vapor quality (0 to 1) and density (kg/m³).
     *
     * For vapor qualities up to about 0.3 the mixture density has a maximum along the saturation
     * line: at 277 K for saturated liquid, and at a temperature rising from about 490 K at
     * quality 0.001 towards the critical point at higher qualities. Two saturation temperatures,
     * possibly far apart, can then match, and the pair does not fix the state.
     *
     * @throws OutOfRangeException
     * @throws InvalidArgumentException for a vapor quality outside 0 to 1
     * @throws AmbiguousStateException when more than one state has both properties; its \$states lists them
     * @throws ConvergenceException
     */
    public static function fromQualityAndDensity(float $quality, float $density): State
    {
        self::assertQuality($quality);
        StateSolver::assertDensity($density);

        return StateSolver::alongSaturation($quality, 1.0 / $density, fn (State $state): float => $state->specificVolume, 'volume', 'Vapor quality '.self::number($quality).' and density '.self::number($density).' kg/m³');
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
        // pressures it lies tens of kelvins below 273.15 K. Eq. (31) can round a hair below the
        // saturation temperature, such as 273.159 999 999 76 K at the triple point, so allow for it.
        if (! ($temperature > 0.0 && $temperature <= $saturationTemperature * (1.0 + 1e-12))) {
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
     * They are single-phase states of their regions with a null quality; for the same states
     * as two-phase mixtures of quality 0 and 1, use fromPressureAndQuality().
     *
     * @return array{State, State}
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function saturatedStatesAtPressure(float $pressure): array
    {
        return StateSolver::saturatedStates($pressure, Region4::saturationTemperature($pressure));
    }

    /**
     * The saturated liquid and saturated vapor at temperature (K).
     *
     * They are single-phase states of their regions with a null quality; for the same states
     * as two-phase mixtures of quality 0 and 1, use fromTemperatureAndQuality().
     *
     * @return array{State, State}
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function saturatedStatesAtTemperature(float $temperature): array
    {
        return StateSolver::saturatedStatesAtTemperature($temperature);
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
        StateSolver::assertPressure($pressure);
        StateSolver::assertTemperature($temperature);

        if ($temperature > Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3) {
            if ($pressure > Constants::MAXIMUM_PRESSURE_REGION_5) {
                throw new OutOfRangeException('Pressure '.self::number($pressure).' MPa is above 50 MPa, the limit above 1073.15 K.');
            }

            return Region::HighTemperature;
        }

        if ($temperature <= Constants::MAXIMUM_TEMPERATURE_REGION_1) {
            return $pressure >= Region4::saturationPressure($temperature)
                ? Region::CompressedLiquid
                : Region::SuperheatedVapor;
        }

        return $pressure > Boundary23::pressure($temperature)
            ? Region::NearCritical
            : Region::SuperheatedVapor;
    }

    /**
     * A number for a message; var_export() keeps NaN from raising a warning on PHP 8.5.
     */
    private static function number(float $value): string
    {
        return var_export($value, true);
    }

    private static function assertQuality(float $quality): void
    {
        if (! ($quality >= 0.0 && $quality <= 1.0)) {
            throw new InvalidArgumentException('Vapor quality '.var_export($quality, true).' is outside 0 to 1.');
        }
    }
}
