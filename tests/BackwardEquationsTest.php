<?php

namespace IapwsIf97\Tests;

use IapwsIf97\Constants;
use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region2Backward;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Exceptions\OutOfRangeException;
use IapwsIf97\Region;
use IapwsIf97\Steam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The numerical consistency of the backward equations with the basic equations, IAPWS-IF97
 * Eqs. (12) and (14) and Tables 23 and 28, and the range of the backward and metastable-vapor
 * equations.
 */
class BackwardEquationsTest extends TestCase
{
    private const int SAMPLES = 2000;

    /** Tolerated temperature differences, K. */
    private const float REGION_1_TOLERANCE = 0.025;

    private const float SUBREGION_2A_2B_TOLERANCE = 0.010;

    private const float SUBREGION_2C_TOLERANCE = 0.025;

    public function test_region_1_backward_equations_agree_with_the_basic_equation(): void
    {
        mt_srand(11);
        $largest = ['enthalpy' => 0.0, 'entropy' => 0.0];

        for ($sample = 0; $sample < self::SAMPLES; $sample++) {
            $temperature = $this->random(Constants::MINIMUM_TEMPERATURE, Constants::MAXIMUM_TEMPERATURE_REGION_1);
            $pressure = $this->random(Region4::saturationPressure($temperature), Constants::MAXIMUM_PRESSURE);
            $state = Region1::state($pressure, $temperature);

            $largest['enthalpy'] = max($largest['enthalpy'], abs(Steam::backwardTemperatureFromPressureAndEnthalpy($pressure, $state->specificEnthalpy) - $temperature));
            $largest['entropy'] = max($largest['entropy'], abs(Steam::backwardTemperatureFromPressureAndEntropy($pressure, $state->specificEntropy) - $temperature));
        }

        $this->assertLessThanOrEqual(self::REGION_1_TOLERANCE, $largest['enthalpy']);
        $this->assertLessThanOrEqual(self::REGION_1_TOLERANCE, $largest['entropy']);
    }

    public function test_region_2_backward_equations_agree_with_the_basic_equation(): void
    {
        mt_srand(12);
        $largest = ['2a' => 0.0, '2b' => 0.0, '2c' => 0.0];

        for ($sample = 0; $sample < 3 * self::SAMPLES; $sample++) {
            $pressure = exp($this->random(log(Constants::MINIMUM_SATURATION_PRESSURE), log(Constants::MAXIMUM_PRESSURE)));
            $lowestTemperature = $pressure <= Region4::saturationPressure(Constants::MAXIMUM_TEMPERATURE_REGION_1)
                ? Region4::saturationTemperature($pressure)
                : Boundary23::temperature($pressure);
            $temperature = $this->random($lowestTemperature, Constants::MAXIMUM_TEMPERATURE_REGIONS_1_TO_3);
            $state = Region2::state($pressure, $temperature);

            $fromEnthalpy = abs(Steam::backwardTemperatureFromPressureAndEnthalpy($pressure, $state->specificEnthalpy) - $temperature);
            $fromEntropy = abs(Steam::backwardTemperatureFromPressureAndEntropy($pressure, $state->specificEntropy) - $temperature);

            $enthalpySubregion = match (true) {
                $pressure <= 4.0 => '2a',
                $pressure <= Region2Backward::boundary2bcPressure($state->specificEnthalpy) => '2b',
                default => '2c',
            };
            $entropySubregion = match (true) {
                $pressure <= 4.0 => '2a',
                $state->specificEntropy >= 5.85 => '2b',
                default => '2c',
            };

            $largest[$enthalpySubregion] = max($largest[$enthalpySubregion], $fromEnthalpy);
            $largest[$entropySubregion] = max($largest[$entropySubregion], $fromEntropy);
        }

        $this->assertLessThanOrEqual(self::SUBREGION_2A_2B_TOLERANCE, $largest['2a']);
        $this->assertLessThanOrEqual(self::SUBREGION_2A_2B_TOLERANCE, $largest['2b']);
        $this->assertLessThanOrEqual(self::SUBREGION_2C_TOLERANCE, $largest['2c']);
    }

    public function test_backward_states_use_the_basic_equation_of_the_region(): void
    {
        $liquid = Steam::backwardStateFromPressureAndEnthalpy(3.0, 500.0);
        $vapor = Steam::backwardStateFromPressureAndEntropy(8.0, 6.0);

        $this->assertSame(Region::CompressedLiquid, $liquid->region);
        $this->assertEqualsWithDelta(0.391798509e3, $liquid->temperature, 1e-6);
        $this->assertEqualsWithDelta(500.0, $liquid->specificEnthalpy, 0.1);
        $this->assertSame(Region::SuperheatedVapor, $vapor->region);
        $this->assertEqualsWithDelta(0.600484040e3, $vapor->temperature, 1e-6);
        $this->assertEqualsWithDelta(6.0, $vapor->specificEntropy, 1e-4);
    }

    /**
     * A backward temperature can be slightly above the saturation temperature for a liquid; the
     * state still comes from the region 1 equation.
     */
    public function test_backward_states_beside_the_saturation_line_keep_their_phase(): void
    {
        foreach ([0.1, 1.0, 10.0, 16.0] as $pressure) {
            [$liquid, $vapor] = Steam::saturatedStatesAtPressure($pressure);

            $this->assertSame(Region::CompressedLiquid, Steam::backwardStateFromPressureAndEnthalpy($pressure, $liquid->specificEnthalpy)->region);
            $this->assertSame(Region::SuperheatedVapor, Steam::backwardStateFromPressureAndEnthalpy($pressure, $vapor->specificEnthalpy)->region);
            $this->assertSame(Region::CompressedLiquid, Steam::backwardStateFromPressureAndEntropy($pressure, $liquid->specificEntropy)->region);
            $this->assertSame(Region::SuperheatedVapor, Steam::backwardStateFromPressureAndEntropy($pressure, $vapor->specificEntropy)->region);
        }
    }

    /**
     * At the lowest pressure Eq. (31) gives a saturation temperature a hair below 273.15 K.
     */
    public function test_backward_equations_accept_liquid_at_the_lowest_pressure(): void
    {
        $pressure = Constants::MINIMUM_SATURATION_PRESSURE;
        $liquid = Region1::state($pressure, Constants::MINIMUM_TEMPERATURE);

        $this->assertEqualsWithDelta(Constants::MINIMUM_TEMPERATURE, Steam::backwardTemperatureFromPressureAndEnthalpy($pressure, $liquid->specificEnthalpy), 0.025);
        $this->assertEqualsWithDelta(Constants::MINIMUM_TEMPERATURE, Steam::backwardTemperatureFromPressureAndEntropy($pressure, $liquid->specificEntropy), 0.025);
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function enthalpiesOutsideRegions1And2(): array
    {
        return [
            'two-phase' => [1.0, 1500.0],
            'region 3' => [25.0, 2000.0],
            'region 5' => [10.0, 4500.0],
            'below 273.15 K' => [10.0, 0.0],
            'pressure above 100 MPa' => [101.0, 2000.0],
            'pressure below 611.2127 Pa' => [0.0006, 2500.0],
            'NaN pressure' => [NAN, 2500.0],
            'NaN enthalpy' => [1.0, NAN],
        ];
    }

    #[DataProvider('enthalpiesOutsideRegions1And2')]
    public function test_backward_equations_reject_states_outside_regions_1_and_2(float $pressure, float $enthalpy): void
    {
        $this->expectException(OutOfRangeException::class);

        Steam::backwardTemperatureFromPressureAndEnthalpy($pressure, $enthalpy);
    }

    public function test_backward_equations_reject_entropies_outside_regions_1_and_2(): void
    {
        $this->expectException(OutOfRangeException::class);

        Steam::backwardTemperatureFromPressureAndEntropy(25.0, 4.4);
    }

    public function test_metastable_vapor_meets_the_basic_equation_on_the_saturated_vapor_line(): void
    {
        $temperature = Steam::saturationTemperature(1.0);

        $metastable = Steam::metastableVaporFromPressureAndTemperature(1.0, $temperature);
        $stable = Region2::state(1.0, $temperature);

        $this->assertEqualsWithDelta($stable->specificEnthalpy, $metastable->specificEnthalpy, 0.1);
        $this->assertEqualsWithDelta($stable->specificEntropy, $metastable->specificEntropy, 1e-4);
    }

    /**
     * At low pressures the 5 % equilibrium moisture line, the low-temperature limit, is below
     * 273.15 K: about 219 K at 0.001 MPa.
     */
    public function test_metastable_vapor_extends_below_273_15_k_at_low_pressure(): void
    {
        $state = Steam::metastableVaporFromPressureAndTemperature(0.001, 230.0);

        $this->assertSame(230.0, $state->temperature);
        $this->assertGreaterThan(0.0, $state->speedOfSound);
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function statesOutsideTheMetastableVaporRange(): array
    {
        return [
            'superheated vapor' => [1.0, 460.0],
            'beyond the 5 % moisture line' => [1.0, 380.0],
            'beyond the 5 % moisture line below 273.15 K' => [0.001, 210.0],
            'pressure above 10 MPa' => [12.0, 550.0],
            'pressure below the triple point' => [0.0006, 273.15],
            'NaN pressure' => [NAN, 400.0],
            'NaN temperature' => [1.0, NAN],
        ];
    }

    #[DataProvider('statesOutsideTheMetastableVaporRange')]
    public function test_metastable_vapor_rejects_states_outside_its_range(float $pressure, float $temperature): void
    {
        $this->expectException(OutOfRangeException::class);

        Steam::metastableVaporFromPressureAndTemperature($pressure, $temperature);
    }

    private function random(float $lowest, float $highest): float
    {
        return $lowest + ($highest - $lowest) * mt_rand() / mt_getrandmax();
    }

    public function test_metastable_vapor_accepts_the_triple_point(): void
    {
        // Eq. (31) gives 273.159 999 999 76 K at the triple-point pressure.
        $state = Steam::metastableVaporFromPressureAndTemperature(Constants::TRIPLE_POINT_PRESSURE, Constants::TRIPLE_POINT_TEMPERATURE);

        $this->assertEqualsWithDelta(Constants::TRIPLE_POINT_TEMPERATURE, $state->temperature, 1e-12);
    }
}
