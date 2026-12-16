<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Constants;
use IapwsIf97\Exceptions\ConvergenceException;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\Region;
use IapwsIf97\State;

/**
 * Basic equation for region 3 (near-critical), IAPWS-IF97 Eq. (28) and Tables 30 and 31.
 *
 * Region 3 is density based, so states at pressure and temperature are found by solving
 * p(ρ, T) = p on the liquid or the vapor branch of the isotherm.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class Region3
{
    private const float N1 = 0.10658070028513e1;

    /** @var list<array{int, int, float}> [I, J, n] */
    private const array TERMS = [
        [0, 0, -0.15732845290239e2],
        [0, 1, 0.20944396974307e2],
        [0, 2, -0.76867707878716e1],
        [0, 7, 0.26185947787954e1],
        [0, 10, -0.28080781148620e1],
        [0, 12, 0.12053369696517e1],
        [0, 23, -0.84566812812502e-2],
        [1, 2, -0.12654315477714e1],
        [1, 6, -0.11524407806681e1],
        [1, 15, 0.88521043984318],
        [1, 17, -0.64207765181607],
        [2, 0, 0.38493460186671],
        [2, 2, -0.85214708824206],
        [2, 6, 0.48972281541877e1],
        [2, 7, -0.30502617256965e1],
        [2, 22, 0.39420536879154e-1],
        [2, 26, 0.12558408424308],
        [3, 0, -0.27999329698710],
        [3, 2, 0.13899799569460e1],
        [3, 4, -0.20189915023570e1],
        [3, 16, -0.82147637173963e-2],
        [3, 26, -0.47596035734923],
        [4, 0, 0.43984074473500e-1],
        [4, 2, -0.44476435428739],
        [4, 4, 0.90572070719733],
        [4, 26, 0.70522450087967],
        [5, 1, 0.10770512626332],
        [5, 3, -0.32913623258954],
        [5, 26, -0.50871062041158],
        [6, 0, -0.22175400873096e-1],
        [6, 2, 0.94260751665092e-1],
        [6, 26, 0.16436278447961],
        [7, 2, -0.13503372241348e-1],
        [8, 26, -0.14834345352472e-1],
        [9, 2, 0.57922953628084e-3],
        [9, 26, 0.32308904703711e-2],
        [10, 0, 0.80964802996215e-4],
        [10, 1, -0.16557679795037e-3],
        [11, 26, -0.44923899061815e-4],
    ];

    /**
     * Highest density searched, kg/m³: above the densest region 3 state (about 762 kg/m³ at
     * 623.15 K and 100 MPa) and below where Eq. (28) turns over, near 900 kg/m³.
     */
    private const float MAXIMUM_DENSITY = 800.0;

    /** Relative density step used to bracket a root along an isotherm. */
    private const float SCAN_STEP = 1.02;

    private const int MAXIMUM_ITERATIONS = 200;

    /** Relative tolerance on the region 3 pressure limits, for states solved on a boundary. */
    private const float BOUNDARY_TOLERANCE = 1e-9;

    /**
     * Properties at density (kg/m³) and temperature (K).
     *
     * The state must lie in region 3: at least 623.15 K, at or above the B23 boundary pressure,
     * and at most 100 MPa. Below the critical temperature, a density between the saturated
     * liquid and vapor densities gives the metastable or unstable single-phase values of
     * Eq. (28), not a two-phase mixture.
     *
     * @internal Use Steam::nearCriticalFromDensityAndTemperature().
     *
     * @throws OutOfRangeException
     */
    public static function stateAtDensity(float $density, float $temperature): State
    {
        if (! (is_finite($density) && $density > 0.0)) {
            throw new OutOfRangeException('Density '.var_export($density, true).' kg/m³ is not a positive number.');
        }

        // Eq. (6) gives 863.149 999 999 99 K at 100 MPa, so allow the boundary tolerance.
        $highestTemperature = Boundary23::temperature(Constants::MAXIMUM_PRESSURE) * (1.0 + self::BOUNDARY_TOLERANCE);

        if (! ($temperature >= Constants::REGION_1_MAXIMUM_TEMPERATURE && $temperature <= $highestTemperature)) {
            throw new OutOfRangeException('Temperature '.var_export($temperature, true).' K is outside region 3, 623.15 K to 863.15 K.');
        }

        $state = self::evaluate($density, $temperature);
        $lowestPressure = Boundary23::pressure($temperature) * (1.0 - self::BOUNDARY_TOLERANCE);
        $highestPressure = Constants::MAXIMUM_PRESSURE * (1.0 + self::BOUNDARY_TOLERANCE);

        if (! ($state->pressure >= $lowestPressure && $state->pressure <= $highestPressure)) {
            throw new OutOfRangeException("Density {$density} kg/m³ at {$temperature} K gives ".var_export($state->pressure, true).' MPa, outside region 3.');
        }

        return $state;
    }

    /**
     * Properties at density (kg/m³) and temperature (K), without checking the range.
     */
    private static function evaluate(float $density, float $temperature): State
    {
        $helmholtz = self::helmholtz($density, $temperature);
        $gasConstant = Constants::GAS_CONSTANT;
        $delta = $helmholtz->delta;
        $tau = $helmholtz->tau;
        $compressibilityTerm = 2.0 * $delta * $helmholtz->phiDelta + $delta * $delta * $helmholtz->phiDeltaDelta;
        $couplingTerm = $delta * $helmholtz->phiDelta - $delta * $tau * $helmholtz->phiDeltaTau;
        $isochoricTerm = -$tau * $tau * $helmholtz->phiTauTau;

        return new State(
            region: Region::NearCritical,
            pressure: $density * $gasConstant * $temperature * $delta * $helmholtz->phiDelta / 1000.0,
            temperature: $temperature,
            specificVolume: 1.0 / $density,
            specificInternalEnergy: $gasConstant * $temperature * $tau * $helmholtz->phiTau,
            specificEnthalpy: $gasConstant * $temperature * ($tau * $helmholtz->phiTau + $delta * $helmholtz->phiDelta),
            specificEntropy: $gasConstant * ($tau * $helmholtz->phiTau - $helmholtz->phi),
            isobaricHeatCapacity: $gasConstant * ($isochoricTerm + $couplingTerm * $couplingTerm / $compressibilityTerm),
            isochoricHeatCapacity: $gasConstant * $isochoricTerm,
            speedOfSound: sqrt($gasConstant * 1000.0 * $temperature * ($compressibilityTerm + $couplingTerm * $couplingTerm / $isochoricTerm)),
        );
    }

    /**
     * Properties at pressure (MPa) and temperature (K).
     *
     * Below the critical temperature the liquid branch is used at or above the saturation
     * pressure and the vapor branch below it, unless a branch is requested.
     *
     * @internal Use Steam::fromPressureAndTemperature().
     */
    public static function state(float $pressure, float $temperature, ?bool $liquid = null): State
    {
        return self::evaluate(self::density($pressure, $temperature, $liquid), $temperature);
    }

    /**
     * Density (kg/m³) at pressure (MPa) and temperature (K).
     *
     * @internal
     */
    public static function density(float $pressure, float $temperature, ?bool $liquid = null): float
    {
        $liquid ??= $temperature < Constants::CRITICAL_TEMPERATURE
            && $pressure >= Region4::saturationPressure($temperature);

        return $liquid
            ? self::liquidDensity($pressure, $temperature)
            : self::vaporDensity($pressure, $temperature);
    }

    /**
     * The dimensionless Helmholtz free energy and its derivatives at density (kg/m³) and temperature (K).
     *
     * @internal
     */
    public static function helmholtz(float $density, float $temperature): HelmholtzDerivatives
    {
        $delta = $density / Constants::CRITICAL_DENSITY;
        $tau = Constants::CRITICAL_TEMPERATURE / $temperature;

        $phi = self::N1 * log($delta);
        $phiDelta = self::N1 / $delta;
        $phiDeltaDelta = -self::N1 / ($delta * $delta);
        $phiTau = $phiTauTau = $phiDeltaTau = 0.0;

        foreach (self::TERMS as [$i, $j, $n]) {
            $deltaI = $delta ** $i;
            $deltaI1 = $i >= 1 ? $delta ** ($i - 1) : 0.0;
            $tauJ = $tau ** $j;
            $tauJ1 = $j >= 1 ? $tau ** ($j - 1) : 0.0;

            $phi += $n * $deltaI * $tauJ;
            $phiDelta += $n * $i * $deltaI1 * $tauJ;
            $phiDeltaDelta += $i >= 2 ? $n * $i * ($i - 1) * $delta ** ($i - 2) * $tauJ : 0.0;
            $phiTau += $n * $deltaI * $j * $tauJ1;
            $phiTauTau += $j >= 2 ? $n * $deltaI * $j * ($j - 1) * $tau ** ($j - 2) : 0.0;
            $phiDeltaTau += $n * $i * $deltaI1 * $j * $tauJ1;
        }

        return new HelmholtzDerivatives($delta, $tau, $phi, $phiDelta, $phiDeltaDelta, $phiTau, $phiTauTau, $phiDeltaTau);
    }

    /**
     * The largest density where p(ρ, T) = p: step down from a dense liquid until the
     * pressure drops below the target, then refine with Newton's method from the dense side.
     *
     * Below the critical temperature the critical density lies between the spinodals, so the
     * search stops there and never reaches the vapor branch. A step that lands between the
     * spinodals is resolved by finding the liquid spinodal, the lowest pressure on the branch.
     *
     * Within about 3e-5 K (1e-5 MPa) of the critical point the saturation line, Eqs. (30) and
     * (31), and Eq. (28) disagree slightly, so the pressure can fall below the liquid spinodal.
     * The isotherm then has a single root, on the vapor side, and that root is returned.
     */
    private static function liquidDensity(float $pressure, float $temperature, bool $fallBack = true): float
    {
        $upper = self::MAXIMUM_DENSITY;
        [$upperPressure, $upperSlope] = self::pressureAndSlope($upper, $temperature);

        if ($upperPressure < $pressure) {
            throw new OutOfRangeException("No region 3 liquid state at {$pressure} MPa and {$temperature} K.");
        }

        $floor = $temperature < Constants::CRITICAL_TEMPERATURE ? Constants::CRITICAL_DENSITY : 0.0;

        while (true) {
            $lower = max($upper / self::SCAN_STEP, $floor);
            [$lowerPressure, $lowerSlope] = self::pressureAndSlope($lower, $temperature);

            if ($lowerSlope <= 0.0) {
                $lower = self::spinodalDensity($lower, $upper, $temperature);
                [$lowerPressure] = self::pressureAndSlope($lower, $temperature);

                if ($lowerPressure > $pressure) {
                    if ($fallBack) {
                        return self::vaporDensity($pressure, $temperature, fallBack: false);
                    }

                    throw new OutOfRangeException("No region 3 liquid state at {$pressure} MPa and {$temperature} K.");
                }

                return self::refineDensity($pressure, $temperature, $lower, $upper, $upper, $upperPressure, $upperSlope);
            }

            if ($lowerPressure <= $pressure) {
                return self::refineDensity($pressure, $temperature, $lower, $upper, $upper, $upperPressure, $upperSlope);
            }

            if ($lower <= $floor) {
                $floor = 0.0;
            }

            $upper = $lower;
            $upperPressure = $lowerPressure;
            $upperSlope = $lowerSlope;
        }
    }

    /**
     * The smallest density where p(ρ, T) = p: step up from a dilute gas until the pressure
     * rises above the target, then refine with Newton's method from the dilute side.
     *
     * Below the critical temperature the search stops at the critical density, and a step that
     * lands between the spinodals is resolved by finding the vapor spinodal, the highest
     * pressure on the branch. If the pressure is above the vapor spinodal, which happens only
     * within about 3e-5 K of the critical point, the single root on the liquid side is returned.
     */
    private static function vaporDensity(float $pressure, float $temperature, bool $fallBack = true): float
    {
        $lower = 0.5 * $pressure * 1000.0 / (Constants::GAS_CONSTANT * $temperature);
        [$lowerPressure, $lowerSlope] = self::pressureAndSlope($lower, $temperature);

        while ($lowerPressure >= $pressure) {
            $lower *= 0.5;
            [$lowerPressure, $lowerSlope] = self::pressureAndSlope($lower, $temperature);
        }

        $ceiling = $temperature < Constants::CRITICAL_TEMPERATURE ? Constants::CRITICAL_DENSITY : self::MAXIMUM_DENSITY;

        while (true) {
            if ($lower >= self::MAXIMUM_DENSITY) {
                throw new OutOfRangeException("No region 3 vapor state at {$pressure} MPa and {$temperature} K.");
            }

            $upper = min($lower * self::SCAN_STEP, $ceiling);
            [$upperPressure, $upperSlope] = self::pressureAndSlope($upper, $temperature);

            if ($upperSlope <= 0.0) {
                $upper = self::spinodalDensity($upper, $lower, $temperature);
                [$upperPressure] = self::pressureAndSlope($upper, $temperature);

                if ($upperPressure < $pressure) {
                    if ($fallBack) {
                        return self::liquidDensity($pressure, $temperature, fallBack: false);
                    }

                    throw new OutOfRangeException("No region 3 vapor state at {$pressure} MPa and {$temperature} K.");
                }

                return self::refineDensity($pressure, $temperature, $lower, $upper, $lower, $lowerPressure, $lowerSlope);
            }

            if ($upperPressure >= $pressure) {
                return self::refineDensity($pressure, $temperature, $lower, $upper, $lower, $lowerPressure, $lowerSlope);
            }

            if ($upper >= $ceiling) {
                $ceiling = self::MAXIMUM_DENSITY;
            }

            $lower = $upper;
            $lowerPressure = $upperPressure;
            $lowerSlope = $upperSlope;
        }
    }

    /**
     * Bisect for the spinodal, where ∂p/∂ρ = 0, between a density where the slope is not
     * positive and one where it is, returning the side with positive slope.
     */
    private static function spinodalDensity(float $unstable, float $stable, float $temperature): float
    {
        for ($iteration = 0; $iteration < self::MAXIMUM_ITERATIONS; $iteration++) {
            if (abs($stable - $unstable) <= 1e-13 * $stable) {
                break;
            }

            $middle = 0.5 * ($unstable + $stable);

            if (self::pressureAndSlope($middle, $temperature)[1] > 0.0) {
                $stable = $middle;
            } else {
                $unstable = $middle;
            }
        }

        return $stable;
    }

    /**
     * Newton's method from the outer end of the bracket, which converges monotonically to the
     * root nearest that end; bisect whenever a step would leave the bracket.
     */
    private static function refineDensity(
        float $pressure,
        float $temperature,
        float $lower,
        float $upper,
        float $density,
        float $densityPressure,
        float $densitySlope,
    ): float {
        for ($iteration = 0; $iteration < self::MAXIMUM_ITERATIONS; $iteration++) {
            $residual = $densityPressure - $pressure;

            if ($residual == 0.0) {
                return $density;
            }

            if ($residual > 0.0) {
                $upper = min($upper, $density);
            } else {
                $lower = max($lower, $density);
            }

            $next = $densitySlope > 0.0 ? $density - $residual / $densitySlope : NAN;

            if (is_nan($next) || $next <= $lower || $next >= $upper) {
                $next = 0.5 * ($lower + $upper);
            }

            if (abs($next - $density) <= 1e-13 * $density) {
                return $next;
            }

            $density = $next;
            [$densityPressure, $densitySlope] = self::pressureAndSlope($density, $temperature);
        }

        throw new ConvergenceException("Region 3 density did not converge at {$pressure} MPa and {$temperature} K.");
    }

    /**
     * Pressure (MPa) and its density derivative (MPa per kg/m³) at density (kg/m³) and temperature (K).
     *
     * @return array{float, float}
     */
    private static function pressureAndSlope(float $density, float $temperature): array
    {
        $helmholtz = self::helmholtz($density, $temperature);
        $delta = $helmholtz->delta;
        $factor = Constants::GAS_CONSTANT * $temperature / 1000.0;

        return [
            $density * $factor * $delta * $helmholtz->phiDelta,
            $factor * (2.0 * $delta * $helmholtz->phiDelta + $delta * $delta * $helmholtz->phiDeltaDelta),
        ];
    }
}
