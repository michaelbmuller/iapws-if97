<?php

namespace IapwsIf97\Support;

use IapwsIf97\Constants;
use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region3;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Equations\Region5;
use IapwsIf97\Exceptions\ConvergenceException;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\State;

/**
 * Solves the basic equations for states given by two properties other than pressure and
 * temperature.
 *
 * Where several states share the two properties, the state at the lowest pressure is returned
 * for searches along an isotherm, and the state at the lowest temperature for searches along an
 * isobar or the saturation line.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class StateSolver
{
    /** Temperature tolerance of the solvers, K. */
    private const float TEMPERATURE_TOLERANCE = 1e-9;

    /** Tolerance of the solvers in the natural logarithm of pressure, so a relative tolerance. */
    private const float LOG_PRESSURE_TOLERANCE = 1e-12;

    /** Grid points per segment when looking for the first of several roots. */
    private const int GRID_POINTS = 80;

    private const int MAXIMUM_ITERATIONS = 200;

    /**
     * The single-phase state at pressure (MPa) and temperature (K) on the liquid or vapor side
     * of the saturation line, or chosen by pressure and temperature when no side is given.
     *
     * Eqs. (30) and (31) are not exact inverses, so near the saturation temperature choosing the
     * phase from pressure and temperature can pick the wrong side of the line.
     */
    public static function stateOnSide(float $pressure, float $temperature, ?bool $liquidSide): State
    {
        if ($liquidSide === null) {
            return self::singlePhaseState($pressure, $temperature);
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

    /**
     * The single-phase state at pressure (MPa) and temperature (K), with the region chosen as in
     * Steam::region(), without checking the range.
     */
    public static function singlePhaseState(float $pressure, float $temperature): State
    {
        if ($temperature > Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3) {
            return Region5::state($pressure, $temperature);
        }

        if ($temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE) {
            return $pressure >= Region4::saturationPressure($temperature)
                ? Region1::state($pressure, $temperature)
                : Region2::state($pressure, $temperature);
        }

        return $pressure > Boundary23::pressure($temperature)
            ? Region3::state($pressure, $temperature)
            : Region2::state($pressure, $temperature);
    }

    /**
     * The saturated liquid and saturated vapor at a saturation pressure (MPa) and temperature (K).
     *
     * @return array{State, State}
     */
    public static function saturatedStates(float $pressure, float $temperature): array
    {
        if ($temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE) {
            return [Region1::state($pressure, $temperature), Region2::state($pressure, $temperature)];
        }

        return [Region3::state($pressure, $temperature, liquid: true), Region3::state($pressure, $temperature, liquid: false)];
    }

    /**
     * The saturated liquid and saturated vapor at temperature (K).
     *
     * @return array{State, State}
     */
    public static function saturatedStatesAtTemperature(float $temperature): array
    {
        return self::saturatedStates(Region4::saturationPressure($temperature), $temperature);
    }

    /**
     * The state at pressure (MPa) where a property increasing with temperature matches its
     * target, or the two-phase mixture when the target lies between its saturated liquid and
     * saturated vapor values.
     *
     * @param  callable(State): float  $property
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function alongIsobarIncreasing(float $pressure, float $target, callable $property, string $propertyName): State
    {
        self::assertPressure($pressure);
        self::assertFinite($target, $propertyName);

        $lower = Constants::MINIMUM_TEMPERATURE;
        $upper = self::highestTemperature($pressure);
        $lowerValue = null;
        $upperValue = null;
        $liquidSide = null;

        if (self::hasSaturation($pressure)) {
            $temperature = Region4::saturationTemperature($pressure);
            [$liquid, $vapor] = self::saturatedStates($pressure, $temperature);
            $liquidValue = $property($liquid);
            $vaporValue = $property($vapor);

            if ($target >= $liquidValue && $target <= $vaporValue) {
                return self::mixture($liquid, $vapor, $liquidValue, $vaporValue, $target);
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

        $slack = self::slack($target, $propertyName);

        if ($lowerValue > 0.0 || $upperValue < 0.0) {
            // A target on the range limit can land just outside it by round-off.
            return match (true) {
                $lowerValue > 0.0 && $lowerValue <= $slack => $stateAt($lower),
                $upperValue < 0.0 && $upperValue >= -$slack => $stateAt($upper),
                default => throw self::outOfRange($propertyName, $target, "{$pressure} MPa"),
            };
        }

        return $stateAt(RootFinder::brent($valueAt, $lower, $upper, $lowerValue, $upperValue, self::TEMPERATURE_TOLERANCE));
    }

    /**
     * The state at pressure (MPa) where a property matches its target, searching from the lowest
     * temperature up: compressed liquid, then the two-phase mixture, then vapor. The first match
     * is returned.
     *
     * @param  callable(State): float  $property  a property that mixes linearly with quality
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function alongIsobar(float $pressure, float $target, callable $property, string $propertyName, string $targetDescription): State
    {
        self::assertPressure($pressure);

        $slack = self::slack($target, $propertyName);

        $lowest = Constants::MINIMUM_TEMPERATURE;
        $highest = self::highestTemperature($pressure);
        $valueOnSide = fn (?bool $liquidSide): \Closure => fn (float $temperature): float => $property(self::stateOnSide($pressure, $temperature, $liquidSide)) - $target;

        if (self::hasSaturation($pressure)) {
            $saturationTemperature = Region4::saturationTemperature($pressure);

            if ($saturationTemperature > $lowest) {
                $temperature = self::firstRoot(self::linearGrid($lowest, $saturationTemperature), $valueOnSide(true), self::TEMPERATURE_TOLERANCE, $slack);

                if ($temperature !== null) {
                    return self::stateOnSide($pressure, $temperature, true);
                }
            }

            [$liquid, $vapor] = self::saturatedStates($pressure, $saturationTemperature);
            $mixture = self::mixtureIfBetween($liquid, $vapor, $property, $target, $slack);

            if ($mixture !== null) {
                return $mixture;
            }

            $temperature = self::firstRoot(self::linearGrid($saturationTemperature, $highest), $valueOnSide(false), self::TEMPERATURE_TOLERANCE, $slack);

            if ($temperature !== null) {
                return self::stateOnSide($pressure, $temperature, false);
            }
        } else {
            $temperature = self::firstRoot(self::linearGrid($lowest, $highest, 2 * self::GRID_POINTS), $valueOnSide(null), self::TEMPERATURE_TOLERANCE, $slack);

            if ($temperature !== null) {
                return self::stateOnSide($pressure, $temperature, null);
            }
        }

        throw new OutOfRangeException("No state at {$pressure} MPa has {$targetDescription} within the range of IAPWS-IF97.");
    }

    /**
     * The state at temperature (K) where a property matches its target, searching from the
     * lowest pressure up: vapor, then the two-phase mixture, then compressed liquid. The first
     * match is returned.
     *
     * @param  callable(State): float  $property  a property that mixes linearly with quality
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function alongIsotherm(float $temperature, float $target, callable $property, string $propertyName): State
    {
        self::assertTemperature($temperature);
        self::assertFinite($target, $propertyName);

        $highest = log(self::highestPressure($temperature));
        $lowest = log(Constants::MINIMUM_PRESSURE);
        $slack = self::slack($target, $propertyName);
        $valueOnSide = fn (?bool $liquidSide): \Closure => fn (float $logPressure): float => $property(self::stateOnSide(self::pressureAt($logPressure), $temperature, $liquidSide)) - $target;

        if ($temperature < Constants::CRITICAL_TEMPERATURE) {
            $saturationPressure = Region4::saturationPressure($temperature);
            $logSaturationPressure = log($saturationPressure);
            $grid = self::pressureGrid($lowest, $logSaturationPressure);
            $logPressure = self::firstRoot($grid, $valueOnSide(false), self::LOG_PRESSURE_TOLERANCE, $slack);

            if ($logPressure !== null) {
                return self::stateOnSide(self::pressureAt($logPressure), $temperature, false);
            }

            [$liquid, $vapor] = self::saturatedStates($saturationPressure, $temperature);
            $mixture = self::mixtureIfBetween($liquid, $vapor, $property, $target, $slack);

            if ($mixture !== null) {
                return $mixture;
            }

            $grid = array_map(log(...), self::linearGrid($saturationPressure, exp($highest)));
            $logPressure = self::firstRoot($grid, $valueOnSide(true), self::LOG_PRESSURE_TOLERANCE, $slack);

            if ($logPressure !== null) {
                return self::stateOnSide(self::pressureAt($logPressure), $temperature, true);
            }
        } else {
            $logPressure = self::firstRoot(self::pressureGrid($lowest, $highest), $valueOnSide(null), self::LOG_PRESSURE_TOLERANCE, $slack);

            if ($logPressure !== null) {
                return self::stateOnSide(self::pressureAt($logPressure), $temperature, null);
            }
        }

        throw self::outOfRange($propertyName, $target, "{$temperature} K");
    }

    /**
     * The two-phase state of vapor quality (0 to 1) where a property of the mixture matches its
     * target, searching from the lowest saturation temperature up. The first match is returned.
     *
     * @param  callable(State): float  $property
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function alongSaturation(float $quality, float $target, callable $property, string $propertyName, string $targetDescription): State
    {
        $mixtureAt = function (float $temperature) use ($quality): State {
            [$liquid, $vapor] = self::saturatedStatesAtTemperature($temperature);

            return State::mixture($liquid, $vapor, $quality);
        };

        // Properties change fastest near the critical point, so the grid is finer there.
        $span = Constants::CRITICAL_TEMPERATURE - Constants::MINIMUM_TEMPERATURE;
        $grid = [];

        for ($i = 0; $i <= 2 * self::GRID_POINTS; $i++) {
            $grid[] = Constants::CRITICAL_TEMPERATURE - $span * (1.0 - $i / (2 * self::GRID_POINTS)) ** 2;
        }

        $temperature = self::firstRoot($grid, fn (float $temperature): float => $property($mixtureAt($temperature)) - $target, self::TEMPERATURE_TOLERANCE, self::slack($target, $propertyName));

        if ($temperature === null) {
            throw new OutOfRangeException("No two-phase state of vapor quality {$quality} has {$targetDescription}.");
        }

        return $mixtureAt($temperature);
    }

    /**
     * The state at temperature (K) and density (kg/m³). The state is unique: the density
     * increases with pressure along every isotherm, through the two-phase region.
     *
     * In region 3 the state is evaluated directly from Eq. (28), which is explicit in density.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromTemperatureAndDensity(float $temperature, float $density): State
    {
        self::assertTemperature($temperature);
        self::assertDensity($density);

        $liquidSide = null;

        if ($temperature < Constants::CRITICAL_TEMPERATURE) {
            [$liquid, $vapor] = self::saturatedStatesAtTemperature($temperature);

            if ($density <= $liquid->density && $density >= $vapor->density) {
                return self::mixture($liquid, $vapor, $liquid->specificVolume, $vapor->specificVolume, 1.0 / $density);
            }

            $liquidSide = $density > $liquid->density;
        }

        if ($temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE) {
            return $liquidSide === true
                ? self::isothermPressure($temperature, $density, Region4::saturationPressure($temperature), Constants::MAXIMUM_PRESSURE, true)
                : self::isothermPressure($temperature, $density, null, Region4::saturationPressure($temperature), false);
        }

        if ($temperature > Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3) {
            return self::isothermPressure($temperature, $density, null, Constants::MAXIMUM_PRESSURE_REGION_5, null);
        }

        // Eq. (6) gives 863.149 999 999 99 K at 100 MPa, so allow for round-off.
        $highestRegion3Temperature = Boundary23::temperature(Constants::MAXIMUM_PRESSURE) * (1.0 + 1e-9);

        if ($temperature > $highestRegion3Temperature) {
            return self::isothermPressure($temperature, $density, null, Constants::MAXIMUM_PRESSURE, null);
        }

        $boundaryPressure = Boundary23::pressure($temperature);

        if ($liquidSide !== true && $density <= Region2::state($boundaryPressure, $temperature)->density) {
            return self::isothermPressure($temperature, $density, null, $boundaryPressure, false);
        }

        // Above the region 2 density on the B23 line, so in region 3 or above 100 MPa. Regions 2
        // and 3 differ slightly on the B23 line, so a density in the gap is given to region 3.
        // The limit is checked on density, since far beyond it Eq. (28) can give any pressure.
        $highestDensity = Region3::density(Constants::MAXIMUM_PRESSURE, $temperature, liquid: true);

        if ($density > $highestDensity * (1.0 + self::slack(1.0, 'density'))) {
            throw self::densityOutOfRange($temperature, $density);
        }

        $state = Region3::stateAtDensity($density, $temperature);

        // A density within the slack of the 100 MPa density gives a pressure just above 100 MPa.
        return $state->pressure > Constants::MAXIMUM_PRESSURE ? self::withPressure($state, Constants::MAXIMUM_PRESSURE) : $state;
    }

    /**
     * The state with its pressure replaced, for round-off at the range limit.
     */
    public static function withPressure(State $state, float $pressure): State
    {
        return new State(
            region: $state->region,
            pressure: $pressure,
            temperature: $state->temperature,
            specificVolume: $state->specificVolume,
            specificInternalEnergy: $state->specificInternalEnergy,
            specificEnthalpy: $state->specificEnthalpy,
            specificEntropy: $state->specificEntropy,
            isobaricHeatCapacity: $state->isobaricHeatCapacity,
            isochoricHeatCapacity: $state->isochoricHeatCapacity,
            speedOfSound: $state->speedOfSound,
            quality: $state->quality,
        );
    }

    /**
     * The state at density (kg/m³) where a property increasing with temperature at constant
     * density matches its target.
     *
     * @param  callable(State): float  $property
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function alongIsochore(float $density, float $target, callable $property, string $propertyName): State
    {
        self::assertDensity($density);
        self::assertFinite($target, $propertyName);

        $stateAt = fn (float $temperature): State => self::fromTemperatureAndDensity($temperature, $density);
        $valueAt = fn (float $temperature): float => $property($stateAt($temperature)) - $target;
        $lower = Constants::MINIMUM_TEMPERATURE;
        $lowerValue = $valueAt($lower);
        $slack = self::slack($target, $propertyName);

        if ($lowerValue > 0.0) {
            return $lowerValue <= $slack ? $stateAt($lower) : throw self::outOfRange($propertyName, $target, "{$density} kg/m³");
        }

        // At high densities the pressure leaves the range below the highest temperature, so
        // bisect between the last valid and first invalid temperatures until the target is
        // bracketed.
        $upper = Constants::MAXIMUM_TEMPERATURE;
        $invalid = null;

        for ($i = 0; $i < self::MAXIMUM_ITERATIONS; $i++) {
            try {
                $upperValue = $valueAt($upper);
            } catch (OutOfRangeException) {
                $invalid = $upper;
                $upper = ($lower + $upper) / 2.0;

                continue;
            }

            if ($upperValue >= 0.0) {
                return $stateAt(RootFinder::brent($valueAt, $lower, $upper, $lowerValue, $upperValue, self::TEMPERATURE_TOLERANCE));
            }

            if ($invalid === null || $invalid - $upper <= self::TEMPERATURE_TOLERANCE) {
                // A target on the range limit can land just outside it by round-off.
                return $upperValue >= -$slack ? $stateAt($upper) : throw self::outOfRange($propertyName, $target, "{$density} kg/m³");
            }

            [$lower, $lowerValue] = [$upper, $upperValue];
            $upper = ($upper + $invalid) / 2.0;
        }

        throw self::outOfRange($propertyName, $target, "{$density} kg/m³");
    }

    /**
     * The state at specific enthalpy (kJ/kg) and specific entropy (kJ/(kg·K)). The state is
     * unique: at constant enthalpy the entropy falls as the pressure rises.
     *
     * @throws OutOfRangeException
     * @throws ConvergenceException
     */
    public static function fromEnthalpyAndEntropy(float $enthalpy, float $entropy): State
    {
        self::assertFinite($enthalpy, 'enthalpy');
        self::assertFinite($entropy, 'entropy');

        $stateAt = fn (float $logPressure): State => self::alongIsobarIncreasing(self::pressureAt($logPressure), $enthalpy, fn (State $state): float => $state->specificEnthalpy, 'enthalpy');
        [$lower, $upper] = self::enthalpyPressureRange($enthalpy);
        $valueAt = fn (float $logPressure): float => $stateAt($logPressure)->specificEntropy - $entropy;
        $lowerValue = $valueAt($lower);
        $upperValue = $valueAt($upper);

        $slack = self::slack($entropy, 'entropy');

        if ($lowerValue < 0.0 && $lowerValue >= -$slack) {
            return $stateAt($lower);
        }

        if ($upperValue > 0.0 && $upperValue <= $slack) {
            return $stateAt($upper);
        }

        if ($lowerValue < 0.0 || $upperValue > 0.0) {
            throw new OutOfRangeException("Specific enthalpy {$enthalpy} kJ/kg and specific entropy {$entropy} kJ/(kg·K) are outside the range of IAPWS-IF97.");
        }

        return $stateAt(RootFinder::brent($valueAt, $lower, $upper, $lowerValue, $upperValue, self::LOG_PRESSURE_TOLERANCE));
    }

    /**
     * The range of the natural logarithm of pressure over which a specific enthalpy (kJ/kg)
     * lies between the enthalpies at the lowest and highest temperatures.
     *
     * @return array{float, float}
     */
    private static function enthalpyPressureRange(float $enthalpy): array
    {
        $lowestLog = log(Constants::MINIMUM_PRESSURE);
        $highestLog = log(Constants::MAXIMUM_PRESSURE);
        $saturationLog = log(Constants::MINIMUM_SATURATION_PRESSURE);
        // From the lowest saturation pressure up, the lowest enthalpy is that of liquid at
        // 273.15 K, as in alongIsobarIncreasing(); Eq. (30) at 273.15 K rounds slightly above
        // that pressure, so the region is not chosen from pressure and temperature.
        $aboveLowest = function (float $logPressure) use ($enthalpy): bool {
            $pressure = self::pressureAt($logPressure);
            $state = $pressure >= Constants::MINIMUM_SATURATION_PRESSURE
                ? Region1::state($pressure, Constants::MINIMUM_TEMPERATURE)
                : Region2::state($pressure, Constants::MINIMUM_TEMPERATURE);

            return $enthalpy >= $state->specificEnthalpy;
        };
        $belowHighest = fn (float $logPressure): bool => $enthalpy <= self::singlePhaseState(self::pressureAt($logPressure), self::highestTemperature(self::pressureAt($logPressure)))->specificEnthalpy;

        // The enthalpy at 273.15 K is that of vapor, about 2501 kJ/kg, below the lowest
        // saturation pressure, and of liquid, from about 0 to 95 kJ/kg, above it.
        if ($aboveLowest($lowestLog)) {
            $lower = $lowestLog;
        } elseif ($aboveLowest(self::below($saturationLog))) {
            $lower = self::boundary(fn (float $logPressure): bool => ! $aboveLowest($logPressure), $lowestLog, self::below($saturationLog))[1];
        } else {
            $lower = $saturationLog;
        }

        if (! $aboveLowest($lower) || ! $belowHighest($lower)) {
            throw new OutOfRangeException("Specific enthalpy {$enthalpy} kJ/kg is outside the range of IAPWS-IF97.");
        }

        $upper = $highestLog;

        if (! $aboveLowest($upper)) {
            $upper = self::boundary($aboveLowest, max($lower, $saturationLog), $upper)[0];
        }

        if (! $belowHighest($upper)) {
            $upper = self::boundary($belowHighest, $lower, $upper)[0];
        }

        return [$lower, $upper];
    }

    /**
     * The last point where a condition holds and the first where it does not, given that it
     * holds at the lower end and not at the upper end, by bisection.
     *
     * @param  callable(float): bool  $condition
     * @return array{float, float}
     */
    private static function boundary(callable $condition, float $lower, float $upper): array
    {
        for ($i = 0; $i < self::MAXIMUM_ITERATIONS && $upper - $lower > self::LOG_PRESSURE_TOLERANCE; $i++) {
            $middle = ($lower + $upper) / 2.0;

            if ($condition($middle)) {
                $lower = $middle;
            } else {
                $upper = $middle;
            }
        }

        return [$lower, $upper];
    }

    /**
     * The pressure (MPa) at a natural logarithm of pressure, kept within the range, which
     * exp(log()) of a limit can pass by round-off.
     */
    private static function pressureAt(float $logPressure): float
    {
        return max(min(exp($logPressure), Constants::MAXIMUM_PRESSURE), Constants::MINIMUM_PRESSURE);
    }

    private static function below(float $logPressure): float
    {
        return $logPressure - self::LOG_PRESSURE_TOLERANCE;
    }

    /**
     * The state along an isotherm where the density matches, from the basic equation of one
     * phase, searching the pressure between the bounds.
     */
    private static function isothermPressure(float $temperature, float $density, ?float $lowerPressure, float $upperPressure, ?bool $liquidSide): State
    {
        // Kept within the bounds, which exp(log()) can pass by round-off; past the B23 pressure
        // the vapor side would switch to region 3.
        $stateAt = fn (float $logPressure): State => self::stateOnSide(
            max(min(exp($logPressure), $upperPressure), $lowerPressure ?? Constants::MINIMUM_PRESSURE),
            $temperature,
            $liquidSide,
        );
        $valueAt = fn (float $logPressure): float => $stateAt($logPressure)->density - $density;
        $upper = log($upperPressure);
        $upperValue = $valueAt($upper);
        $slack = self::slack($density, 'density');

        if ($upperValue < 0.0) {
            return $upperValue >= -$slack ? $stateAt($upper) : throw self::densityOutOfRange($temperature, $density);
        }

        if ($lowerPressure !== null) {
            $lower = log($lowerPressure);
            $lowerValue = $valueAt($lower);
        } else {
            // Start from the ideal-gas pressure, which is close at low density, and lower it
            // until the density is bracketed.
            $lowest = log(Constants::MINIMUM_PRESSURE);
            $lower = max(min(log($density * Constants::GAS_CONSTANT * $temperature / 1000.0 / 10.0), $upper - 1.0), $lowest);
            $lowerValue = $valueAt($lower);

            for ($i = 0; $lowerValue > 0.0 && $lower > $lowest && $i < self::MAXIMUM_ITERATIONS; $i++) {
                $lower = max($lower - 2.0, $lowest);
                $lowerValue = $valueAt($lower);
            }
        }

        if ($lowerValue > 0.0) {
            return $lowerValue <= $slack ? $stateAt($lower) : throw self::densityOutOfRange($temperature, $density);
        }

        return $stateAt(RootFinder::brent($valueAt, $lower, $upper, $lowerValue, $upperValue, self::LOG_PRESSURE_TOLERANCE));
    }

    /**
     * The first root along a grid of increasing points, or null.
     *
     * A local extremum between grid points is refined, so that two roots between neighboring
     * points are not missed: around an interior grid point closer to zero than its neighbors,
     * and in the first and last intervals when the function moves away from zero from the
     * first point or towards it at the last. A value within the slack of zero counts as a root.
     *
     * @param  list<float>  $grid
     * @param  callable(float): float  $function
     */
    private static function firstRoot(array $grid, callable $function, float $tolerance, float $slack): ?float
    {
        $values = [];
        $last = count($grid) - 1;

        foreach ($grid as $i => $point) {
            $value = $function($point);
            $values[$i] = $value;

            if (abs($value) <= $slack) {
                return $point;
            }

            if ($i === 0) {
                continue;
            }

            $previous = $values[$i - 1];

            if (($previous < 0.0) !== ($value < 0.0)) {
                return RootFinder::brent($function, $grid[$i - 1], $point, $previous, $value, $tolerance);
            }

            if ($i === 1 && abs($value) > abs($previous)) {
                $root = self::rootBeforeExtremum($function, $grid[0], $point, $previous, $tolerance, $slack);
            } elseif ($i >= 2 && abs($previous) < abs($values[$i - 2]) && abs($previous) < abs($value)) {
                $root = self::rootBeforeExtremum($function, $grid[$i - 2], $point, $values[$i - 2], $tolerance, $slack);
            } else {
                $root = null;
            }

            if ($root === null && $i === $last && abs($value) < abs($previous)) {
                $root = self::rootBeforeExtremum($function, $grid[$i - 1], $point, $previous, $tolerance, $slack);
            }

            if ($root !== null) {
                return $root;
            }
        }

        return null;
    }

    /**
     * The root between the lower point and the extremum closest to zero between two points, or
     * null if the function does not reach zero there.
     *
     * @param  callable(float): float  $function
     */
    private static function rootBeforeExtremum(callable $function, float $lower, float $upper, float $lowerValue, float $tolerance, float $slack): ?float
    {
        [$extremum, $extremumValue] = self::extremum($function, $lower, $upper, $lowerValue < 0.0, $tolerance);

        if (abs($extremumValue) <= $slack) {
            return $extremum;
        }

        if (($extremumValue < 0.0) !== ($lowerValue < 0.0)) {
            return RootFinder::brent($function, $lower, $extremum, $lowerValue, $extremumValue, $tolerance);
        }

        return null;
    }

    /**
     * A local maximum or minimum of a function between two points, by golden-section search.
     *
     * @param  callable(float): float  $function
     * @return array{float, float}
     */
    private static function extremum(callable $function, float $lower, float $upper, bool $maximum, float $tolerance): array
    {
        $ratio = (sqrt(5.0) - 1.0) / 2.0;
        $sign = $maximum ? -1.0 : 1.0;
        $left = $upper - $ratio * ($upper - $lower);
        $right = $lower + $ratio * ($upper - $lower);
        $leftValue = $function($left);
        $rightValue = $function($right);

        for ($i = 0; $i < self::MAXIMUM_ITERATIONS && $upper - $lower > $tolerance; $i++) {
            if ($sign * $leftValue < $sign * $rightValue) {
                [$upper, $right, $rightValue] = [$right, $left, $leftValue];
                $left = $upper - $ratio * ($upper - $lower);
                $leftValue = $function($left);
            } else {
                [$lower, $left, $leftValue] = [$left, $right, $rightValue];
                $right = $lower + $ratio * ($upper - $lower);
                $rightValue = $function($right);
            }
        }

        return $sign * $leftValue < $sign * $rightValue ? [$left, $leftValue] : [$right, $rightValue];
    }

    /**
     * @return list<float>
     */
    private static function linearGrid(float $lower, float $upper, int $points = self::GRID_POINTS): array
    {
        $grid = [];

        for ($i = 0; $i <= $points; $i++) {
            $grid[] = $i === $points ? $upper : $lower + ($upper - $lower) * $i / $points;
        }

        return $grid;
    }

    /**
     * Grid in the natural logarithm of pressure: even in the logarithm up to 1 MPa, where vapor
     * is close to an ideal gas, and even in pressure above it.
     *
     * @return list<float>
     */
    private static function pressureGrid(float $lowerLog, float $upperLog): array
    {
        $splitLog = min(0.0, $upperLog);
        $grid = $splitLog > $lowerLog ? self::linearGrid($lowerLog, $splitLog, intdiv(self::GRID_POINTS, 2)) : [$lowerLog];

        if ($upperLog > $splitLog) {
            $highGrid = array_map(log(...), self::linearGrid(exp($splitLog), exp($upperLog), 2 * self::GRID_POINTS));
            array_shift($highGrid);
            $grid = [...$grid, ...$highGrid];
        }

        return $grid;
    }

    /**
     * The mixture where the target lies between the saturated liquid and vapor values of a
     * property that mixes linearly with quality, or null.
     *
     * @param  callable(State): float  $property
     */
    private static function mixtureIfBetween(State $liquid, State $vapor, callable $property, float $target, float $slack): ?State
    {
        $liquidValue = $property($liquid);
        $vaporValue = $property($vapor);

        if ($target >= min($liquidValue, $vaporValue) - $slack && $target <= max($liquidValue, $vaporValue) + $slack) {
            return self::mixture($liquid, $vapor, $liquidValue, $vaporValue, $target);
        }

        return null;
    }

    private static function mixture(State $liquid, State $vapor, float $liquidValue, float $vaporValue, float $target): State
    {
        // Within about 3e-5 K of the critical point the two phases can coincide.
        $quality = $vaporValue !== $liquidValue ? ($target - $liquidValue) / ($vaporValue - $liquidValue) : 0.0;

        return State::mixture($liquid, $vapor, max(0.0, min(1.0, $quality)));
    }

    /**
     * How far from its target a property may be at the limit of the range, for round-off: a
     * relative 1e-9, with a floor of 1e-9 kJ/kg for enthalpy and 1e-11 kJ/(kg·K) for entropy,
     * whose values pass through zero.
     */
    private static function slack(float $target, string $propertyName): float
    {
        $floor = match ($propertyName) {
            'enthalpy' => 1.0,
            'entropy' => 0.01,
            default => 0.0,
        };

        return 1e-9 * (abs($target) + $floor);
    }

    private static function hasSaturation(float $pressure): bool
    {
        return $pressure >= Constants::MINIMUM_SATURATION_PRESSURE && $pressure < Constants::CRITICAL_PRESSURE;
    }

    private static function highestTemperature(float $pressure): float
    {
        return $pressure > Constants::MAXIMUM_PRESSURE_REGION_5
            ? Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3
            : Constants::MAXIMUM_TEMPERATURE;
    }

    private static function highestPressure(float $temperature): float
    {
        return $temperature > Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3
            ? Constants::MAXIMUM_PRESSURE_REGION_5
            : Constants::MAXIMUM_PRESSURE;
    }

    public static function assertPressure(float $pressure): void
    {
        if (! ($pressure >= Constants::MINIMUM_PRESSURE && $pressure <= Constants::MAXIMUM_PRESSURE)) {
            throw new OutOfRangeException('Pressure '.var_export($pressure, true).' MPa is outside 1e-100 MPa to 100 MPa.');
        }
    }

    public static function assertTemperature(float $temperature): void
    {
        if (! ($temperature >= Constants::MINIMUM_TEMPERATURE && $temperature <= Constants::MAXIMUM_TEMPERATURE)) {
            throw new OutOfRangeException('Temperature '.var_export($temperature, true).' K is outside 273.15 K to 2273.15 K.');
        }
    }

    public static function assertDensity(float $density): void
    {
        if (! (is_finite($density) && $density > 0.0)) {
            throw new OutOfRangeException('Density '.var_export($density, true).' kg/m³ is not a positive number.');
        }
    }

    public static function assertFinite(float $value, string $propertyName): void
    {
        if (! is_finite($value)) {
            throw new OutOfRangeException("Specific {$propertyName} ".var_export($value, true).' is not a finite number.');
        }
    }

    private static function outOfRange(string $propertyName, float $target, string $at): OutOfRangeException
    {
        return new OutOfRangeException("Specific {$propertyName} {$target} at {$at} is outside the range of IAPWS-IF97.");
    }

    private static function densityOutOfRange(float $temperature, float $density): OutOfRangeException
    {
        return new OutOfRangeException("Density {$density} kg/m³ at {$temperature} K is outside the range of IAPWS-IF97.");
    }
}
