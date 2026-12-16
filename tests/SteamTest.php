<?php

namespace IapwsIf97\Tests;

use IapwsIf97\Constants;
use IapwsIf97\Equations\Region3;
use IapwsIf97\Exceptions\ExceptionInterface;
use IapwsIf97\Exceptions\InvalidArgumentException;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\Region;
use IapwsIf97\Steam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SteamTest extends TestCase
{
    /**
     * @return array<string, array{float, float, Region}>
     */
    public static function regionPoints(): array
    {
        return [
            'cold liquid' => [3.0, 300.0, Region::CompressedLiquid],
            'liquid just below 623.15 K' => [20.0, 623.15, Region::CompressedLiquid],
            'low pressure vapor' => [0.0035, 300.0, Region::SuperheatedVapor],
            'vapor below the B23 line' => [20.0, 700.0, Region::SuperheatedVapor],
            'near critical above the B23 line' => [25.0, 650.0, Region::NearCritical],
            'hot vapor at 100 MPa' => [100.0, 1000.0, Region::SuperheatedVapor],
            'high temperature' => [30.0, 1500.0, Region::HighTemperature],
        ];
    }

    #[DataProvider('regionPoints')]
    public function test_it_selects_the_region_of_pressure_and_temperature(float $pressure, float $temperature, Region $region): void
    {
        $this->assertSame($region, Steam::region($pressure, $temperature));
        $this->assertSame($region, Steam::fromPressureAndTemperature($pressure, $temperature)->region);
    }

    public function test_region_3_states_at_pressure_and_temperature_match_table_33(): void
    {
        $state = Steam::fromPressureAndTemperature(0.783095639e2, 750.0);

        $this->assertEqualsWithDelta(500.0, $state->density, 1e-5);
        $this->assertEqualsWithDelta(0.225868845e4, $state->specificEnthalpy, 1e-4);
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function outOfRangePoints(): array
    {
        return [
            'pressure above 100 MPa' => [100.1, 500.0],
            'zero pressure' => [0.0, 500.0],
            'temperature below 273.15 K' => [1.0, 273.0],
            'temperature above 2273.15 K' => [1.0, 2300.0],
            'pressure above 50 MPa above 1073.15 K' => [60.0, 1200.0],
        ];
    }

    #[DataProvider('outOfRangePoints')]
    public function test_it_rejects_states_outside_the_range_of_validity(float $pressure, float $temperature): void
    {
        $this->expectException(OutOfRangeException::class);

        Steam::fromPressureAndTemperature($pressure, $temperature);
    }

    /**
     * Temperatures from the backward equations, IF97 Tables 7 and 9, which may differ from
     * the basic equations by up to 25 mK.
     *
     * @return array<string, array{string, float, float, float}>
     */
    public static function backwardEquationPoints(): array
    {
        return [
            'h: 3 MPa, 500 kJ/kg' => ['enthalpy', 3.0, 500.0, 0.391798509e3],
            'h: 80 MPa, 500 kJ/kg' => ['enthalpy', 80.0, 500.0, 0.378108626e3],
            'h: 80 MPa, 1500 kJ/kg' => ['enthalpy', 80.0, 1500.0, 0.611041229e3],
            's: 3 MPa, 0.5 kJ/kg/K' => ['entropy', 3.0, 0.5, 0.307842258e3],
            's: 80 MPa, 0.5 kJ/kg/K' => ['entropy', 80.0, 0.5, 0.309979785e3],
            's: 80 MPa, 3 kJ/kg/K' => ['entropy', 80.0, 3.0, 0.565899909e3],
        ];
    }

    #[DataProvider('backwardEquationPoints')]
    public function test_pressure_enthalpy_and_pressure_entropy_agree_with_the_backward_equations(string $property, float $pressure, float $value, float $temperature): void
    {
        $state = $property === 'enthalpy'
            ? Steam::fromPressureAndEnthalpy($pressure, $value)
            : Steam::fromPressureAndEntropy($pressure, $value);

        $this->assertEqualsWithDelta($temperature, $state->temperature, 0.025);
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function singlePhasePoints(): array
    {
        return [
            'region 1' => [30.0, 500.0],
            'region 2' => [1.0, 550.0],
            'region 2 below the triple point pressure' => [0.0005, 300.0],
            'region 3 supercritical' => [25.0, 660.0],
            'region 3 liquid' => [21.0, 640.0],
            'region 3 vapor' => [21.0, 645.0],
            'region 5' => [10.0, 1800.0],
        ];
    }

    #[DataProvider('singlePhasePoints')]
    public function test_pressure_enthalpy_and_pressure_entropy_invert_pressure_temperature(float $pressure, float $temperature): void
    {
        $state = Steam::fromPressureAndTemperature($pressure, $temperature);

        $fromEnthalpy = Steam::fromPressureAndEnthalpy($pressure, $state->specificEnthalpy);
        $fromEntropy = Steam::fromPressureAndEntropy($pressure, $state->specificEntropy);

        $this->assertSame($state->region, $fromEnthalpy->region);
        $this->assertEqualsWithDelta($temperature, $fromEnthalpy->temperature, 1e-6);
        $this->assertEqualsWithDelta($temperature, $fromEntropy->temperature, 1e-6);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function saturationPressures(): array
    {
        return [
            'region 1 and 2' => [1.0],
            'region 3' => [20.0],
        ];
    }

    #[DataProvider('saturationPressures')]
    public function test_two_phase_states_mix_the_saturated_liquid_and_vapor(float $pressure): void
    {
        [$liquid, $vapor] = Steam::saturatedStatesAtPressure($pressure);
        $enthalpy = $liquid->specificEnthalpy + 0.25 * ($vapor->specificEnthalpy - $liquid->specificEnthalpy);

        $state = Steam::fromPressureAndEnthalpy($pressure, $enthalpy);

        $this->assertSame(Region::TwoPhase, $state->region);
        $this->assertEqualsWithDelta(0.25, $state->quality, 1e-12);
        $this->assertEqualsWithDelta(Steam::saturationTemperature($pressure), $state->temperature, 1e-12);
        $this->assertNull($state->isobaricHeatCapacity);
        $this->assertNull($state->speedOfSound);
        $this->assertEqualsWithDelta(
            1.0 / (1.0 / $liquid->density + 0.25 * (1.0 / $vapor->density - 1.0 / $liquid->density)),
            $state->density,
            1e-9 * $state->density,
        );
        $this->assertEqualsWithDelta($state->specificEntropy, Steam::fromPressureAndQuality($pressure, 0.25)->specificEntropy, 1e-12);
    }

    public function test_region_3_saturated_states_are_in_phase_equilibrium(): void
    {
        [$liquid, $vapor] = Steam::saturatedStatesAtTemperature(640.0);

        $this->assertSame(Region::NearCritical, $liquid->region);
        $this->assertGreaterThan($vapor->density, $liquid->density);
        $this->assertEqualsWithDelta($liquid->specificGibbsEnergy(), $vapor->specificGibbsEnergy(), 0.01);
    }

    /**
     * The critical isotherm is flat, p − pc ∝ (ρ − ρc)³, so the branches meet only to about 1e-5.
     */
    public function test_saturated_states_meet_at_the_critical_point(): void
    {
        [$liquid, $vapor] = Steam::saturatedStatesAtPressure(Constants::CRITICAL_PRESSURE);

        $this->assertEqualsWithDelta(Constants::CRITICAL_DENSITY, $liquid->density, 1.0);
        $this->assertEqualsWithDelta($liquid->density, $vapor->density, 0.01);
    }

    /**
     * Near the critical point the unstable part of the isotherm is narrower than the density
     * search step, which used to make the liquid or vapor branch search fail.
     *
     * @return array<string, array{float}>
     */
    public static function nearCriticalPressures(): array
    {
        return [
            '1e-3 MPa below the critical pressure' => [22.063],
            '1e-4 MPa below the critical pressure' => [22.0639],
            '3e-5 MPa below the critical pressure' => [22.06397],
        ];
    }

    /**
     * Targets just outside the saturated values, where the solved temperature is within
     * round-off of the saturation temperature.
     *
     * @return array<string, array{float, bool, float}>
     */
    public static function targetsBesideTheSaturationLine(): array
    {
        $points = [];

        foreach ([0.001, 0.1, 1.0, 10.0, 20.0, 22.06] as $pressure) {
            foreach ([1e-14, 1e-12, 1e-10, 1e-8] as $offset) {
                $points["{$pressure} MPa, liquid side, {$offset}"] = [$pressure, true, $offset];
                $points["{$pressure} MPa, vapor side, {$offset}"] = [$pressure, false, $offset];
            }
        }

        return $points;
    }

    #[DataProvider('targetsBesideTheSaturationLine')]
    public function test_targets_beside_the_saturation_line_stay_on_their_side(float $pressure, bool $liquidSide, float $offset): void
    {
        [$liquid, $vapor] = Steam::saturatedStatesAtPressure($pressure);
        $saturated = $liquidSide ? $liquid : $vapor;
        $factor = $liquidSide ? 1.0 - $offset : 1.0 + $offset;

        $fromEnthalpy = Steam::fromPressureAndEnthalpy($pressure, $saturated->specificEnthalpy * $factor);
        $fromEntropy = Steam::fromPressureAndEntropy($pressure, $saturated->specificEntropy * $factor);

        $this->assertEqualsWithDelta($saturated->specificEnthalpy * $factor, $fromEnthalpy->specificEnthalpy, 1e-6 * abs($saturated->specificEnthalpy));
        $this->assertEqualsWithDelta($saturated->specificEntropy * $factor, $fromEntropy->specificEntropy, 1e-6 * abs($saturated->specificEntropy));
        $this->assertEqualsWithDelta($saturated->density, $fromEnthalpy->density, 1e-3 * $saturated->density);
    }

    public function test_pressure_enthalpy_and_pressure_entropy_states_where_the_phases_coincide(): void
    {
        $pressure = Constants::CRITICAL_PRESSURE - 1e-6;
        [$liquid, $vapor] = Steam::saturatedStatesAtPressure($pressure);

        $this->assertSame($liquid->density, $vapor->density);
        $this->assertSame(0.0, Steam::fromPressureAndEnthalpy($pressure, $liquid->specificEnthalpy)->quality);
        $this->assertSame(0.0, Steam::fromPressureAndEntropy($pressure, $liquid->specificEntropy)->quality);
    }

    #[DataProvider('nearCriticalPressures')]
    public function test_saturated_states_near_the_critical_point_are_on_their_own_branches(float $pressure): void
    {
        [$liquid, $vapor] = Steam::saturatedStatesAtPressure($pressure);

        $this->assertGreaterThan(Constants::CRITICAL_DENSITY, $liquid->density);
        $this->assertLessThan(Constants::CRITICAL_DENSITY, $vapor->density);
        $this->assertEqualsWithDelta($liquid->specificGibbsEnergy(), $vapor->specificGibbsEnergy(), 0.01);

        $mixture = Steam::fromPressureAndEnthalpy($pressure, 0.5 * ($liquid->specificEnthalpy + $vapor->specificEnthalpy));
        $this->assertSame(Region::TwoPhase, $mixture->region);
        $this->assertEqualsWithDelta(0.5, $mixture->quality, 1e-9);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function nearCriticalTemperatures(): array
    {
        return [
            '3e-3 K below the critical temperature' => [647.093],
            '1e-3 K below the critical temperature' => [647.095],
            '1e-4 K below the critical temperature' => [647.0959],
        ];
    }

    #[DataProvider('nearCriticalTemperatures')]
    public function test_states_beside_the_saturation_line_near_the_critical_point_are_on_their_own_branches(float $temperature): void
    {
        $pressure = Steam::saturationPressure($temperature);

        $this->assertGreaterThan(Constants::CRITICAL_DENSITY, Steam::fromPressureAndTemperature($pressure * (1.0 + 1e-9), $temperature)->density);
        $this->assertLessThan(Constants::CRITICAL_DENSITY, Steam::fromPressureAndTemperature($pressure * (1.0 - 1e-9), $temperature)->density);
    }

    /**
     * @return array<string, array{float}>
     */
    public static function saturationLineTemperatures(): array
    {
        return [
            'region 1' => [500.0],
            'region 3' => [640.0],
        ];
    }

    #[DataProvider('saturationLineTemperatures')]
    public function test_states_on_the_saturation_line_are_saturated_liquid(float $temperature): void
    {
        [$liquid] = Steam::saturatedStatesAtTemperature($temperature);

        $state = Steam::fromPressureAndTemperature(Steam::saturationPressure($temperature), $temperature);

        $this->assertEqualsWithDelta($liquid->density, $state->density, 1e-9 * $liquid->density);
    }

    public function test_states_at_temperature_and_density_accept_states_at_100_mpa(): void
    {
        // At 863.15 K region 3 narrows to the single point at 100 MPa on the B23 line.
        $this->assertEqualsWithDelta(100.0, Steam::fromTemperatureAndDensity(863.15, Region3::density(100.0, 863.15))->pressure, 1e-9);

        $state = Steam::fromPressureAndTemperature(Constants::MAXIMUM_PRESSURE, 700.0);

        $this->assertEqualsWithDelta(Constants::MAXIMUM_PRESSURE, Steam::fromTemperatureAndDensity(700.0, $state->density)->pressure, 1e-9);
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function invalidTemperaturesAndDensities(): array
    {
        return [
            'negative density' => [650.0, -1.0],
            'zero density' => [650.0, 0.0],
            'NaN density' => [650.0, NAN],
            'infinite density' => [650.0, INF],
            'temperature below 273.15 K' => [270.0, 500.0],
            'NaN temperature' => [NAN, 500.0],
            'region 1 above 100 MPa' => [300.0, 1100.0],
            'region 3 above 100 MPa' => [700.0, 900.0],
            'region 2 above 100 MPa' => [1000.0, 300.0],
            'region 5 above 50 MPa' => [2000.0, 100.0],
        ];
    }

    #[DataProvider('invalidTemperaturesAndDensities')]
    public function test_states_at_temperature_and_density_reject_states_outside_the_range(float $temperature, float $density): void
    {
        $this->expectException(OutOfRangeException::class);

        Steam::fromTemperatureAndDensity($temperature, $density);
    }

    public function test_it_rejects_enthalpy_beyond_the_range_of_validity(): void
    {
        $this->expectException(OutOfRangeException::class);

        Steam::fromPressureAndEnthalpy(100.0, 4000.0);
    }

    public function test_it_rejects_vapor_quality_outside_zero_to_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Steam::fromTemperatureAndQuality(400.0, 1.5);
    }

    /**
     * @return array<string, array{callable(): mixed}>
     */
    public static function invalidCalls(): array
    {
        return [
            'out of range' => [fn () => Steam::fromPressureAndTemperature(1.0, 200.0)],
            'invalid argument' => [fn () => Steam::fromPressureAndQuality(1.0, 2.0)],
        ];
    }

    /**
     * @param  callable(): mixed  $call
     */
    #[DataProvider('invalidCalls')]
    public function test_package_exceptions_share_an_interface(callable $call): void
    {
        $this->expectException(ExceptionInterface::class);

        $call();
    }

    /**
     * @return array<string, array{callable(): mixed, class-string<\Throwable>}>
     */
    public static function nonFiniteInputs(): array
    {
        return [
            'NaN pressure' => [fn () => Steam::fromPressureAndTemperature(NAN, 300.0), OutOfRangeException::class],
            'NaN temperature' => [fn () => Steam::fromPressureAndTemperature(1.0, NAN), OutOfRangeException::class],
            'NaN enthalpy' => [fn () => Steam::fromPressureAndEnthalpy(1.0, NAN), OutOfRangeException::class],
            'infinite entropy' => [fn () => Steam::fromPressureAndEntropy(1.0, INF), OutOfRangeException::class],
            'NaN quality' => [fn () => Steam::fromPressureAndQuality(1.0, NAN), InvalidArgumentException::class],
            'NaN saturation temperature' => [fn () => Steam::saturationPressure(NAN), OutOfRangeException::class],
            'NaN saturation pressure' => [fn () => Steam::saturationTemperature(NAN), OutOfRangeException::class],
        ];
    }

    /**
     * @param  callable(): mixed  $call
     * @param  class-string<\Throwable>  $exception
     */
    #[DataProvider('nonFiniteInputs')]
    public function test_it_rejects_non_finite_inputs(callable $call, string $exception): void
    {
        $this->expectException($exception);

        $call();
    }

    public function test_saturation_pressure_at_the_critical_temperature_is_the_critical_pressure(): void
    {
        $pressure = Steam::saturationPressure(Constants::CRITICAL_TEMPERATURE);

        $this->assertSame(Constants::CRITICAL_PRESSURE, $pressure);
        $this->assertEqualsWithDelta(Constants::CRITICAL_TEMPERATURE, Steam::saturationTemperature($pressure), 1e-8);
    }
}
