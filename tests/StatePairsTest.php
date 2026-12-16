<?php

namespace IapwsIf97\Tests;

use IapwsIf97\Exceptions\AmbiguousStateException;
use IapwsIf97\Exceptions\InvalidArgumentException;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\Region;
use IapwsIf97\State;
use IapwsIf97\Steam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * States given by two of pressure, temperature, enthalpy, entropy, quality, and density.
 */
final class StatePairsTest extends TestCase
{
    private const array PROPERTIES = ['pressure', 'temperature', 'enthalpy', 'entropy', 'quality', 'density'];

    /**
     * States across every region, the saturation line, and the range limits.
     *
     * @return array<string, array{State}>
     */
    public static function states(): array
    {
        return [
            'region 1, cold' => [Steam::fromPressureAndTemperature(0.1, 280.0)],
            'region 1, 273.15 K' => [Steam::fromPressureAndTemperature(5.0, 273.15)],
            'region 1, 100 MPa' => [Steam::fromPressureAndTemperature(100.0, 300.0)],
            'region 1, hot' => [Steam::fromPressureAndTemperature(30.0, 600.0)],
            'region 2, low pressure' => [Steam::fromPressureAndTemperature(0.001, 300.0)],
            'region 2, superheated' => [Steam::fromPressureAndTemperature(3.0, 600.0)],
            'region 2, supercritical' => [Steam::fromPressureAndTemperature(80.0, 1000.0)],
            'region 3, liquid' => [Steam::fromPressureAndTemperature(25.0, 640.0)],
            'region 3, vapor' => [Steam::fromPressureAndTemperature(20.0, 640.0)],
            'region 3, supercritical' => [Steam::fromPressureAndTemperature(30.0, 700.0)],
            'region 3, 100 MPa' => [Steam::fromPressureAndTemperature(100.0, 700.0)],
            'region 5' => [Steam::fromPressureAndTemperature(30.0, 1500.0)],
            'region 5, 50 MPa' => [Steam::fromPressureAndTemperature(50.0, 2000.0)],
            'two-phase, low temperature' => [Steam::fromTemperatureAndQuality(300.0, 0.3)],
            'two-phase, region 3' => [Steam::fromTemperatureAndQuality(640.0, 0.7)],
            'saturated liquid' => [Steam::fromTemperatureAndQuality(450.0, 0.0)],
            'saturated vapor' => [Steam::fromTemperatureAndQuality(450.0, 1.0)],
            'triple point liquid' => [Steam::fromTemperatureAndQuality(273.16, 0.0)],
        ];
    }

    /**
     * Every pair gives a state with the two given properties, or, where they do not fix the
     * state, lists every matching state, the original among them.
     */
    #[DataProvider('states')]
    public function test_every_pair_gives_a_state_with_both_properties(State $state): void
    {
        foreach (self::pairs($state) as [$first, $second]) {
            $values = [$first => self::property($state, $first), $second => self::property($state, $second)];

            try {
                $results = [Steam::from(...$values)];
            } catch (AmbiguousStateException $exception) {
                $results = $exception->states;
                $this->assertGreaterThan(1, count($results));
                $this->assertTrue(self::includes($results, $state), "{$first} and {$second}: the original state is among the matches");
            }

            foreach ($results as $result) {
                foreach ($values as $name => $value) {
                    $this->assertEqualsWithDelta($value, self::property($result, $name), self::tolerance($name, $value), "{$first} and {$second}: {$name}");
                }
            }
        }
    }

    /**
     * Pairs that fix a single state recover the original state.
     */
    #[DataProvider('states')]
    public function test_unique_pairs_recover_the_state(State $state): void
    {
        foreach ([['temperature', 'density'], ['enthalpy', 'entropy'], ['enthalpy', 'density'], ['entropy', 'density']] as [$first, $second]) {
            $result = Steam::from(...[$first => self::property($state, $first), $second => self::property($state, $second)]);

            $this->assertEqualsWithDelta($state->pressure, $result->pressure, 1e-6 * $state->pressure, "{$first} and {$second}: pressure");
            $this->assertEqualsWithDelta($state->temperature, $result->temperature, 1e-6, "{$first} and {$second}: temperature");
            // On the saturation line a saturated phase and a mixture of quality 0 or 1 are the same state.
            $this->assertEqualsWithDelta(self::wetness($state), self::wetness($result), 1e-7, "{$first} and {$second}: quality");
        }
    }

    public function test_from_matches_the_named_method(): void
    {
        $this->assertEquals(Steam::fromEnthalpyAndEntropy(2800.0, 6.5), Steam::from(entropy: 6.5, enthalpy: 2800.0));
        $this->assertEquals(Steam::fromPressureAndTemperature(1.0, 400.0), Steam::from(temperature: 400.0, pressure: 1.0));
        $this->assertEquals(Steam::fromQualityAndDensity(0.5, 10.0), Steam::from(density: 10.0, quality: 0.5));
    }

    /**
     * @return array<string, array{array<string, float>}>
     */
    public static function wrongNumbersOfProperties(): array
    {
        return [
            'none' => [[]],
            'one' => [['pressure' => 1.0]],
            'three' => [['pressure' => 1.0, 'temperature' => 400.0, 'enthalpy' => 2800.0]],
        ];
    }

    /**
     * @param  array<string, float>  $properties
     */
    #[DataProvider('wrongNumbersOfProperties')]
    public function test_from_needs_exactly_two_properties(array $properties): void
    {
        $this->expectException(InvalidArgumentException::class);

        Steam::from(...$properties);
    }

    public function test_temperature_and_density_between_the_saturated_densities_give_the_mixture(): void
    {
        $mixture = Steam::fromTemperatureAndQuality(400.0, 0.25);

        $state = Steam::fromTemperatureAndDensity(400.0, $mixture->density);

        $this->assertSame(Region::TwoPhase, $state->region);
        $this->assertEqualsWithDelta(0.25, $state->quality, 1e-12);
    }

    public function test_temperature_and_enthalpy_of_compressed_liquid_do_not_fix_the_state(): void
    {
        // Compressed liquid at 300 K and 10 MPa has an enthalpy that a wet mixture at the
        // saturation pressure also has.
        $liquid = Steam::fromPressureAndTemperature(10.0, 300.0);

        $states = $this->ambiguousStates(fn () => Steam::fromTemperatureAndEnthalpy(300.0, $liquid->specificEnthalpy));

        $this->assertCount(2, $states);
        $this->assertSame(Region::TwoPhase, $states[0]->region);
        $this->assertEqualsWithDelta(10.0, $states[1]->pressure, 1e-9);
    }

    public function test_temperature_and_enthalpy_find_both_sides_of_a_liquid_enthalpy_minimum(): void
    {
        // Along the 550 K isotherm the liquid enthalpy falls to a minimum near 35.6 MPa and
        // rises again, staying below the saturated-liquid enthalpy at 50 MPa.
        $high = Steam::fromPressureAndTemperature(50.0, 550.0);

        $states = $this->ambiguousStates(fn () => Steam::fromTemperatureAndEnthalpy(550.0, $high->specificEnthalpy));

        $this->assertCount(2, $states);
        $this->assertLessThan(35.6, $states[0]->pressure);
        $this->assertEqualsWithDelta(50.0, $states[1]->pressure, 1e-9);
    }

    public function test_pressure_and_density_near_the_density_maximum_do_not_fix_the_state(): void
    {
        // At 0.1 MPa liquid water is densest near 277 K, so 280 K and a temperature below 277 K
        // share a density.
        $warm = Steam::fromPressureAndTemperature(0.1, 280.0);

        $states = $this->ambiguousStates(fn () => Steam::fromPressureAndDensity(0.1, $warm->density));

        $this->assertCount(2, $states);
        $this->assertLessThan(277.0, $states[0]->temperature);
        $this->assertEqualsWithDelta(280.0, $states[1]->temperature, 1e-6);
    }

    public function test_enthalpy_and_quality_near_the_saturated_vapor_enthalpy_peak_do_not_fix_the_state(): void
    {
        // The saturated-vapor enthalpy peaks near 3 MPa, so 2750 kJ/kg is saturated vapor at two
        // temperatures.
        $states = $this->ambiguousStates(fn () => Steam::fromEnthalpyAndQuality(2750.0, 1.0));

        $this->assertCount(2, $states);
        $this->assertLessThan(450.0, $states[0]->temperature);
        $this->assertGreaterThan(550.0, $states[1]->temperature);
    }

    public function test_temperature_and_enthalpy_of_vapor_at_very_low_pressure_do_not_fix_the_pressure(): void
    {
        // Below about 8e-8 MPa at 500 K the vapor enthalpy changes with pressure by less than
        // round-off.
        $vapor = Steam::fromPressureAndTemperature(1e-9, 500.0);

        $states = $this->ambiguousStates(fn () => Steam::fromTemperatureAndEnthalpy(500.0, $vapor->specificEnthalpy));

        $this->assertCount(2, $states);
        $this->assertEqualsWithDelta(1e-100, $states[0]->pressure, 1e-106);
        $this->assertGreaterThan(1e-9, $states[1]->pressure);
        $this->assertLessThan(1e-6, $states[1]->pressure);
    }

    public function test_temperature_and_enthalpy_fix_vapor_above_the_flat_range(): void
    {
        $vapor = Steam::fromPressureAndTemperature(1e-6, 500.0);

        $this->assertEqualsWithDelta(1e-6, Steam::fromTemperatureAndEnthalpy(500.0, $vapor->specificEnthalpy)->pressure, 1e-12);
    }

    public function test_a_root_on_the_623_15_k_step_of_the_saturation_line_is_not_a_second_state(): void
    {
        // The mixture enthalpy at this quality peaks on the small step between the region 1/2
        // and region 3 saturated states at 623.15 K.
        $state = Steam::fromEnthalpyAndQuality(2158.754761, 0.5465);

        $this->assertEqualsWithDelta(2158.754761, $state->specificEnthalpy, 1e-6);
        $this->assertGreaterThan(623.15, $state->temperature);
    }

    public function test_quality_of_negative_zero_is_zero(): void
    {
        $this->assertSame('0.0', var_export(Steam::fromPressureAndQuality(1.0, -0.0)->quality, true));
        $this->assertSame('0.0', var_export(Steam::fromTemperatureAndQuality(400.0, -0.0)->quality, true));
        $this->assertSame('0.0', var_export(Steam::fromEnthalpyAndQuality(800.0, -0.0)->quality, true));
        $this->assertSame('0.0', var_export(Steam::fromQualityAndDensity(-0.0, 900.0)->quality, true));
    }

    public function test_ambiguous_pairs_say_which_states_match(): void
    {
        $this->expectException(AmbiguousStateException::class);
        $this->expectExceptionMessageMatches('/match 2 states.*two-phase.*liquid/');

        Steam::fromTemperatureAndEnthalpy(300.0, Steam::fromPressureAndTemperature(10.0, 300.0)->specificEnthalpy);
    }

    public function test_pairs_that_fix_vapor_states_return_them(): void
    {
        $vapor = Steam::fromPressureAndTemperature(1.0, 500.0);

        $this->assertEqualsWithDelta(1.0, Steam::fromTemperatureAndEnthalpy(500.0, $vapor->specificEnthalpy)->pressure, 1e-9);
        $this->assertEqualsWithDelta(1.0, Steam::fromTemperatureAndEntropy(500.0, $vapor->specificEntropy)->pressure, 1e-9);
        $this->assertEqualsWithDelta(500.0, Steam::fromPressureAndDensity(1.0, $vapor->density)->temperature, 1e-6);
    }

    public function test_quality_and_density_give_a_saturated_state(): void
    {
        [$liquid] = Steam::saturatedStatesAtTemperature(500.0);

        $state = Steam::fromQualityAndDensity(0.0, $liquid->density);

        $this->assertEqualsWithDelta(500.0, $state->temperature, 1e-6);
    }

    public function test_region_3_states_at_temperature_and_density_stay_within_100_mpa(): void
    {
        $density = Steam::fromPressureAndTemperature(100.0, 650.0)->density;

        $this->assertLessThanOrEqual(100.0, Steam::fromTemperatureAndDensity(650.0, $density)->pressure);
        $this->assertLessThanOrEqual(100.0, Steam::fromTemperatureAndDensity(650.0, $density * (1.0 + 9e-10))->pressure);
    }

    public function test_entropy_pairs_reach_very_low_pressures(): void
    {
        $state = Steam::fromPressureAndTemperature(1e-90, 500.0);

        $this->assertEqualsWithDelta(1e-90, Steam::fromTemperatureAndEntropy(500.0, $state->specificEntropy)->pressure, 1e-96);
        $this->assertEqualsWithDelta(1e-90, Steam::fromEnthalpyAndEntropy($state->specificEnthalpy, $state->specificEntropy)->pressure, 1e-96);
    }

    public function test_states_at_the_lowest_saturation_pressure_are_not_below_273_15_k(): void
    {
        $this->assertGreaterThanOrEqual(273.15, Steam::fromPressureAndEnthalpy(0.000611212677, 1000.0)->temperature);
    }

    /**
     * @return array<string, array{array<string, float>, class-string<\Throwable>}>
     */
    public static function invalidPairs(): array
    {
        return [
            'enthalpy and entropy, enthalpy too high' => [['enthalpy' => 1e5, 'entropy' => 5.0], OutOfRangeException::class],
            'enthalpy and entropy, no such state' => [['enthalpy' => 100.0, 'entropy' => 8.0], OutOfRangeException::class],
            'enthalpy and entropy, NaN' => [['enthalpy' => NAN, 'entropy' => 5.0], OutOfRangeException::class],
            'temperature and enthalpy, too high' => [['temperature' => 300.0, 'enthalpy' => 9000.0], OutOfRangeException::class],
            'temperature and entropy, too low' => [['temperature' => 300.0, 'entropy' => -5.0], OutOfRangeException::class],
            'temperature and entropy, below 273.15 K' => [['temperature' => 270.0, 'entropy' => 5.0], OutOfRangeException::class],
            'pressure and density, too dense' => [['pressure' => 1.0, 'density' => 5000.0], OutOfRangeException::class],
            'pressure and density, zero density' => [['pressure' => 1.0, 'density' => 0.0], OutOfRangeException::class],
            'enthalpy and density, too dense' => [['enthalpy' => 100.0, 'density' => 2000.0], OutOfRangeException::class],
            'entropy and density, too high' => [['entropy' => 50.0, 'density' => 1.0], OutOfRangeException::class],
            'enthalpy and quality, too high' => [['enthalpy' => 9000.0, 'quality' => 0.5], OutOfRangeException::class],
            'enthalpy and quality, bad quality' => [['enthalpy' => 2000.0, 'quality' => 1.5], InvalidArgumentException::class],
            'entropy and quality, too high' => [['entropy' => 20.0, 'quality' => 0.5], OutOfRangeException::class],
            'quality and density, negative density' => [['quality' => 0.5, 'density' => -1.0], OutOfRangeException::class],
            'quality and density, too dense' => [['quality' => 0.5, 'density' => 2000.0], OutOfRangeException::class],
            'temperature and enthalpy, NaN temperature' => [['temperature' => NAN, 'enthalpy' => 100.0], OutOfRangeException::class],
            'pressure and density, NaN pressure' => [['pressure' => NAN, 'density' => 1.0], OutOfRangeException::class],
            'quality and density, NaN quality' => [['quality' => NAN, 'density' => 1.0], InvalidArgumentException::class],
            'temperature and density, below the pressure floor' => [['temperature' => 300.0, 'density' => 1e-160], OutOfRangeException::class],
            'enthalpy and density, below the pressure floor' => [['enthalpy' => 2500.0, 'density' => 1e-160], OutOfRangeException::class],
            'pressure and temperature, below the pressure floor' => [['pressure' => 1e-300, 'temperature' => 300.0], OutOfRangeException::class],
        ];
    }

    /**
     * @param  array<string, float>  $properties
     * @param  class-string<\Throwable>  $exception
     */
    #[DataProvider('invalidPairs')]
    public function test_it_rejects_pairs_outside_the_range(array $properties, string $exception): void
    {
        $this->expectException($exception);

        Steam::from(...$properties);
    }

    /**
     * The pairs of properties that the state has; quality only for two-phase states.
     *
     * @return list<array{string, string}>
     */
    private static function pairs(State $state): array
    {
        $names = array_values(array_filter(self::PROPERTIES, fn (string $name): bool => $name !== 'quality' || $state->quality !== null));
        $pairs = [];

        foreach ($names as $i => $first) {
            foreach (array_slice($names, $i + 1) as $second) {
                $pairs[] = [$first, $second];
            }
        }

        return $pairs;
    }

    private static function property(State $state, string $name): float
    {
        return match ($name) {
            'pressure' => $state->pressure,
            'temperature' => $state->temperature,
            'enthalpy' => $state->specificEnthalpy,
            'entropy' => $state->specificEntropy,
            'quality' => $state->quality ?? NAN,
            default => $state->density,
        };
    }

    /**
     * The states listed by the AmbiguousStateException the call throws.
     *
     * @param  callable(): State  $call
     * @return list<State>
     */
    private function ambiguousStates(callable $call): array
    {
        try {
            $call();
        } catch (AmbiguousStateException $exception) {
            return $exception->states;
        }

        $this->fail('Expected AmbiguousStateException.');
    }

    /**
     * Whether the state is among the states, by pressure, temperature, and quality.
     *
     * @param  list<State>  $states
     */
    private static function includes(array $states, State $state): bool
    {
        foreach ($states as $candidate) {
            if (abs($candidate->pressure - $state->pressure) <= 1e-6 * $state->pressure
                && abs($candidate->temperature - $state->temperature) <= 1e-6
                && abs(self::wetness($candidate) - self::wetness($state)) <= 1e-7) {
                return true;
            }
        }

        return false;
    }

    /**
     * The vapor quality of a two-phase state strictly between the saturated phases, or -1.
     */
    private static function wetness(State $state): float
    {
        $quality = $state->quality ?? -1.0;

        return $quality > 1e-7 && $quality < 1.0 - 1e-7 ? $quality : -1.0;
    }

    private static function tolerance(string $name, float $value): float
    {
        return match ($name) {
            'quality' => 1e-7,
            'enthalpy' => 1e-6 * max(abs($value), 100.0),
            'entropy' => 1e-7 * max(abs($value), 1.0),
            default => 1e-7 * abs($value),
        };
    }
}
