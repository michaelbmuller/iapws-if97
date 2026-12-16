<?php

namespace IapwsIf97\Tests;

use IapwsIf97\BackwardEquations;
use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region2Backward;
use IapwsIf97\Equations\Region3;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Equations\Region5;
use IapwsIf97\State;
use IapwsIf97\Steam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Computer-program verification values from the IAPWS-IF97 release (R7-97(2012)).
 */
class VerificationTest extends TestCase
{
    /** The release tables give nine significant digits. */
    private const float RELATIVE_TOLERANCE = 1e-8;

    /**
     * @return array<string, array{float, float, array{v: float, h: float, u: float, s: float, cp: float, w: float}}>
     */
    public static function region1Values(): array
    {
        return [
            '300 K, 3 MPa' => [3.0, 300.0, ['v' => 0.100215168e-2, 'h' => 0.115331273e3, 'u' => 0.112324818e3, 's' => 0.392294792, 'cp' => 0.417301218e1, 'w' => 0.150773921e4]],
            '300 K, 80 MPa' => [80.0, 300.0, ['v' => 0.971180894e-3, 'h' => 0.184142828e3, 'u' => 0.106448356e3, 's' => 0.368563852, 'cp' => 0.401008987e1, 'w' => 0.163469054e4]],
            '500 K, 3 MPa' => [3.0, 500.0, ['v' => 0.120241800e-2, 'h' => 0.975542239e3, 'u' => 0.971934985e3, 's' => 0.258041912e1, 'cp' => 0.465580682e1, 'w' => 0.124071337e4]],
        ];
    }

    /**
     * @return array<string, array{float, float, array{v: float, h: float, u: float, s: float, cp: float, w: float}}>
     */
    public static function region2Values(): array
    {
        return [
            '300 K, 0.0035 MPa' => [0.0035, 300.0, ['v' => 0.394913866e2, 'h' => 0.254991145e4, 'u' => 0.241169160e4, 's' => 0.852238967e1, 'cp' => 0.191300162e1, 'w' => 0.427920172e3]],
            '700 K, 0.0035 MPa' => [0.0035, 700.0, ['v' => 0.923015898e2, 'h' => 0.333568375e4, 'u' => 0.301262819e4, 's' => 0.101749996e2, 'cp' => 0.208141274e1, 'w' => 0.644289068e3]],
            '700 K, 30 MPa' => [30.0, 700.0, ['v' => 0.542946619e-2, 'h' => 0.263149474e4, 'u' => 0.246861076e4, 's' => 0.517540298e1, 'cp' => 0.103505092e2, 'w' => 0.480386523e3]],
        ];
    }

    /**
     * @return array<string, array{float, float, array{p: float, h: float, u: float, s: float, cp: float, w: float}}>
     */
    public static function region3Values(): array
    {
        return [
            '650 K, 500 kg/m3' => [500.0, 650.0, ['p' => 0.255837018e2, 'h' => 0.186343019e4, 'u' => 0.181226279e4, 's' => 0.405427273e1, 'cp' => 0.138935717e2, 'w' => 0.502005554e3]],
            '650 K, 200 kg/m3' => [200.0, 650.0, ['p' => 0.222930643e2, 'h' => 0.237512401e4, 'u' => 0.226365868e4, 's' => 0.485438792e1, 'cp' => 0.446579342e2, 'w' => 0.383444594e3]],
            '750 K, 500 kg/m3' => [500.0, 750.0, ['p' => 0.783095639e2, 'h' => 0.225868845e4, 'u' => 0.210206932e4, 's' => 0.446971906e1, 'cp' => 0.634165359e1, 'w' => 0.760696041e3]],
        ];
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function region3Points(): array
    {
        return array_map(fn (array $values): array => [$values[0], $values[1]], self::region3Values());
    }

    /**
     * @return array<string, array{float, float, array{v: float, h: float, u: float, s: float, cp: float, w: float}}>
     */
    public static function region5Values(): array
    {
        return [
            '1500 K, 0.5 MPa' => [0.5, 1500.0, ['v' => 0.138455090e1, 'h' => 0.521976855e4, 'u' => 0.452749310e4, 's' => 0.965408875e1, 'cp' => 0.261609445e1, 'w' => 0.917068690e3]],
            '1500 K, 30 MPa' => [30.0, 1500.0, ['v' => 0.230761299e-1, 'h' => 0.516723514e4, 'u' => 0.447495124e4, 's' => 0.772970133e1, 'cp' => 0.272724317e1, 'w' => 0.928548002e3]],
            '2000 K, 30 MPa' => [30.0, 2000.0, ['v' => 0.311385219e-1, 'h' => 0.657122604e4, 'u' => 0.563707038e4, 's' => 0.853640523e1, 'cp' => 0.288569882e1, 'w' => 0.106736948e4]],
        ];
    }

    /**
     * @param  array{v: float, h: float, u: float, s: float, cp: float, w: float}  $expected
     */
    #[DataProvider('region1Values')]
    public function test_region_1_matches_table_5(float $pressure, float $temperature, array $expected): void
    {
        $this->assertGibbsState($expected, Region1::state($pressure, $temperature));
    }

    /**
     * @param  array{v: float, h: float, u: float, s: float, cp: float, w: float}  $expected
     */
    #[DataProvider('region2Values')]
    public function test_region_2_matches_table_15(float $pressure, float $temperature, array $expected): void
    {
        $this->assertGibbsState($expected, Region2::state($pressure, $temperature));
    }

    /**
     * @param  array{p: float, h: float, u: float, s: float, cp: float, w: float}  $expected
     */
    #[DataProvider('region3Values')]
    public function test_region_3_matches_table_33(float $density, float $temperature, array $expected): void
    {
        $state = Region3::stateAtDensity($density, $temperature);

        $this->assertRelativelyEquals($expected['p'], $state->pressure, 'p');
        $this->assertRelativelyEquals($expected['h'], $state->specificEnthalpy, 'h');
        $this->assertRelativelyEquals($expected['u'], $state->specificInternalEnergy, 'u');
        $this->assertRelativelyEquals($expected['s'], $state->specificEntropy, 's');
        $this->assertRelativelyEquals($expected['cp'], $state->isobaricHeatCapacity, 'cp');
        $this->assertRelativelyEquals($expected['w'], $state->speedOfSound, 'w');
    }

    /**
     * Near the critical point the density is too sensitive to pressure to start from the
     * rounded table pressures, so this starts from the computed pressure.
     */
    #[DataProvider('region3Points')]
    public function test_region_3_density_solver_recovers_table_33_densities(float $density, float $temperature): void
    {
        $pressure = Region3::stateAtDensity($density, $temperature)->pressure;

        $this->assertEqualsWithDelta($density, Region3::density($pressure, $temperature), $density * 1e-10);
    }

    /**
     * @param  array{v: float, h: float, u: float, s: float, cp: float, w: float}  $expected
     */
    #[DataProvider('region5Values')]
    public function test_region_5_matches_table_42(float $pressure, float $temperature, array $expected): void
    {
        $this->assertGibbsState($expected, Region5::state($pressure, $temperature));
    }

    public function test_saturation_pressure_matches_table_35(): void
    {
        $this->assertRelativelyEquals(0.353658941e-2, Region4::saturationPressure(300.0), '300 K');
        $this->assertRelativelyEquals(0.263889776e1, Region4::saturationPressure(500.0), '500 K');
        $this->assertRelativelyEquals(0.123443146e2, Region4::saturationPressure(600.0), '600 K');
    }

    public function test_saturation_temperature_matches_table_36(): void
    {
        $this->assertRelativelyEquals(0.372755919e3, Region4::saturationTemperature(0.1), '0.1 MPa');
        $this->assertRelativelyEquals(0.453035632e3, Region4::saturationTemperature(1.0), '1 MPa');
        $this->assertRelativelyEquals(0.584149488e3, Region4::saturationTemperature(10.0), '10 MPa');
    }

    /**
     * @param  array{v: float, h: float, u: float, s: float, cp: float, w: float}  $expected
     */
    #[DataProvider('metastableVaporValues')]
    public function test_metastable_vapor_matches_table_18(float $pressure, float $temperature, array $expected): void
    {
        $this->assertGibbsState($expected, Steam::metastableVaporFromPressureAndTemperature($pressure, $temperature));
    }

    /**
     * @return array<string, array{float, float, array{v: float, h: float, u: float, s: float, cp: float, w: float}}>
     */
    public static function metastableVaporValues(): array
    {
        return [
            '450 K, 1 MPa' => [1.0, 450.0, ['v' => 0.192516540, 'h' => 0.276881115e4, 'u' => 0.257629461e4, 's' => 0.656660377e1, 'cp' => 0.276349265e1, 'w' => 0.498408101e3]],
            '440 K, 1 MPa' => [1.0, 440.0, ['v' => 0.186212297, 'h' => 0.274015123e4, 'u' => 0.255393894e4, 's' => 0.650218759e1, 'cp' => 0.298166443e1, 'w' => 0.489363295e3]],
            '450 K, 1.5 MPa' => [1.5, 450.0, ['v' => 0.121685206, 'h' => 0.272134539e4, 'u' => 0.253881758e4, 's' => 0.629170440e1, 'cp' => 0.362795578e1, 'w' => 0.481941819e3]],
        ];
    }

    /**
     * Tables 7 and 24.
     *
     * @return array<string, array{float, float, float}>
     */
    public static function backwardEnthalpyValues(): array
    {
        return [
            'Table 7: 3 MPa, 500 kJ/kg' => [3.0, 500.0, 0.391798509e3],
            'Table 7: 80 MPa, 500 kJ/kg' => [80.0, 500.0, 0.378108626e3],
            'Table 7: 80 MPa, 1500 kJ/kg' => [80.0, 1500.0, 0.611041229e3],
            'Table 24, 2a: 0.001 MPa, 3000 kJ/kg' => [0.001, 3000.0, 0.534433241e3],
            'Table 24, 2a: 3 MPa, 3000 kJ/kg' => [3.0, 3000.0, 0.575373370e3],
            'Table 24, 2a: 3 MPa, 4000 kJ/kg' => [3.0, 4000.0, 0.101077577e4],
            'Table 24, 2b: 5 MPa, 3500 kJ/kg' => [5.0, 3500.0, 0.801299102e3],
            'Table 24, 2b: 5 MPa, 4000 kJ/kg' => [5.0, 4000.0, 0.101531583e4],
            'Table 24, 2b: 25 MPa, 3500 kJ/kg' => [25.0, 3500.0, 0.875279054e3],
            'Table 24, 2c: 40 MPa, 2700 kJ/kg' => [40.0, 2700.0, 0.743056411e3],
            'Table 24, 2c: 60 MPa, 2700 kJ/kg' => [60.0, 2700.0, 0.791137067e3],
            'Table 24, 2c: 60 MPa, 3200 kJ/kg' => [60.0, 3200.0, 0.882756860e3],
        ];
    }

    #[DataProvider('backwardEnthalpyValues')]
    public function test_backward_temperatures_from_enthalpy_match_tables_7_and_24(float $pressure, float $enthalpy, float $temperature): void
    {
        $this->assertRelativelyEquals($temperature, BackwardEquations::temperatureFromPressureAndEnthalpy($pressure, $enthalpy), 'T');
    }

    /**
     * Tables 9 and 29.
     *
     * @return array<string, array{float, float, float}>
     */
    public static function backwardEntropyValues(): array
    {
        return [
            'Table 9: 3 MPa, 0.5 kJ/(kg K)' => [3.0, 0.5, 0.307842258e3],
            'Table 9: 80 MPa, 0.5 kJ/(kg K)' => [80.0, 0.5, 0.309979785e3],
            'Table 9: 80 MPa, 3 kJ/(kg K)' => [80.0, 3.0, 0.565899909e3],
            'Table 29, 2a: 0.1 MPa, 7.5 kJ/(kg K)' => [0.1, 7.5, 0.399517097e3],
            'Table 29, 2a: 0.1 MPa, 8 kJ/(kg K)' => [0.1, 8.0, 0.514127081e3],
            'Table 29, 2a: 2.5 MPa, 8 kJ/(kg K)' => [2.5, 8.0, 0.103984917e4],
            'Table 29, 2b: 8 MPa, 6 kJ/(kg K)' => [8.0, 6.0, 0.600484040e3],
            'Table 29, 2b: 8 MPa, 7.5 kJ/(kg K)' => [8.0, 7.5, 0.106495556e4],
            'Table 29, 2b: 90 MPa, 6 kJ/(kg K)' => [90.0, 6.0, 0.103801126e4],
            'Table 29, 2c: 20 MPa, 5.75 kJ/(kg K)' => [20.0, 5.75, 0.697992849e3],
            'Table 29, 2c: 80 MPa, 5.25 kJ/(kg K)' => [80.0, 5.25, 0.854011484e3],
            'Table 29, 2c: 80 MPa, 5.75 kJ/(kg K)' => [80.0, 5.75, 0.949017998e3],
        ];
    }

    #[DataProvider('backwardEntropyValues')]
    public function test_backward_temperatures_from_entropy_match_tables_9_and_29(float $pressure, float $entropy, float $temperature): void
    {
        $this->assertRelativelyEquals($temperature, BackwardEquations::temperatureFromPressureAndEntropy($pressure, $entropy), 'T');
    }

    public function test_boundary_2bc_matches_its_verification_point(): void
    {
        $this->assertRelativelyEquals(0.100000000e3, Region2Backward::boundary2bcPressure(0.3516004323e4), 'pressure');
        $this->assertRelativelyEquals(0.3516004323e4, Region2Backward::boundary2bcEnthalpy(0.100000000e3), 'enthalpy');
    }

    public function test_boundary_23_matches_its_verification_point(): void
    {
        $this->assertRelativelyEquals(0.165291643e2, Boundary23::pressure(623.15), 'pressure');
        $this->assertRelativelyEquals(0.623150000e3, Boundary23::temperature(0.165291643e2), 'temperature');
    }

    /**
     * @param  array{v: float, h: float, u: float, s: float, cp: float, w: float}  $expected
     */
    private function assertGibbsState(array $expected, State $state): void
    {
        $this->assertRelativelyEquals($expected['v'], $state->specificVolume, 'v');
        $this->assertRelativelyEquals($expected['h'], $state->specificEnthalpy, 'h');
        $this->assertRelativelyEquals($expected['u'], $state->specificInternalEnergy, 'u');
        $this->assertRelativelyEquals($expected['s'], $state->specificEntropy, 's');
        $this->assertRelativelyEquals($expected['cp'], $state->isobaricHeatCapacity, 'cp');
        $this->assertRelativelyEquals($expected['w'], $state->speedOfSound, 'w');
    }

    private function assertRelativelyEquals(float $expected, ?float $actual, string $property): void
    {
        $this->assertNotNull($actual, $property);
        $this->assertEqualsWithDelta($expected, $actual, abs($expected) * self::RELATIVE_TOLERANCE, $property);
    }
}
