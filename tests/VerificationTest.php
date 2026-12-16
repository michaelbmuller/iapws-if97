<?php

namespace IapwsIf97\Tests;

use IapwsIf97\Equations\Boundary23;
use IapwsIf97\Equations\Region1;
use IapwsIf97\Equations\Region2;
use IapwsIf97\Equations\Region3;
use IapwsIf97\Equations\Region4;
use IapwsIf97\Equations\Region5;
use IapwsIf97\State;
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
