<?php

namespace IapwsIf97\Tests;

use IapwsIf97\Constants;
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
 * Where two basic equations meet, they agree within the maximum inconsistencies reported in
 * IAPWS-IF97 Tables 43 and 44.
 */
class BoundaryConsistencyTest extends TestCase
{
    /**
     * Table 43 maximum inconsistencies: v, cp, and w in percent; h and g in kJ/kg; s in J/(kg·K).
     * They occur at the ends of the boundaries, which these tests include.
     *
     * @var array<string, array{v: float, h: float, cp: float, s: float, g: float, w: float}>
     */
    private const array MAXIMUM_INCONSISTENCIES = [
        'regions 1/3' => ['v' => 0.004, 'h' => 0.031, 'cp' => 0.195, 's' => 0.042, 'g' => 0.005, 'w' => 0.299],
        'regions 2/3' => ['v' => 0.018, 'h' => 0.134, 'cp' => 0.353, 's' => 0.177, 'g' => 0.005, 'w' => 0.403],
        'regions 2/5' => ['v' => 0.012, 'h' => 0.096, 'cp' => 0.074, 's' => 0.142, 'g' => 0.087, 'w' => 0.046],
    ];

    /** Tables 43 and 44 round to three decimals, so allow half a unit in the last place. */
    private const float ROUNDING = 0.0005;

    /**
     * @return array<string, array{float}>
     */
    public static function region1And3Pressures(): array
    {
        return self::cases([Region4::saturationPressure(623.15), 20.0, 30.0, 50.0, 75.0, 100.0], 'MPa');
    }

    #[DataProvider('region1And3Pressures')]
    public function test_regions_1_and_3_agree_along_623_15_k(float $pressure): void
    {
        $this->assertConsistent(
            self::MAXIMUM_INCONSISTENCIES['regions 1/3'],
            Region1::state($pressure, 623.15),
            Region3::state($pressure, 623.15, liquid: true),
        );
    }

    /**
     * @return array<string, array{float}>
     */
    public static function boundary23Temperatures(): array
    {
        return self::cases([623.15, 640.0, 660.0, 700.0, 750.0, 800.0, 863.15], 'K');
    }

    #[DataProvider('boundary23Temperatures')]
    public function test_regions_2_and_3_agree_along_the_b23_line(float $temperature): void
    {
        $pressure = Boundary23::pressure($temperature);

        $this->assertConsistent(
            self::MAXIMUM_INCONSISTENCIES['regions 2/3'],
            Region2::state($pressure, $temperature),
            Region3::state($pressure, $temperature, liquid: false),
        );
    }

    /**
     * @return array<string, array{float}>
     */
    public static function region2And5Pressures(): array
    {
        return self::cases([0.001, 0.1, 1.0, 10.0, 30.0, 50.0], 'MPa');
    }

    #[DataProvider('region2And5Pressures')]
    public function test_regions_2_and_5_agree_along_1073_15_k(float $pressure): void
    {
        $this->assertConsistent(
            self::MAXIMUM_INCONSISTENCIES['regions 2/5'],
            Region2::state($pressure, 1073.15),
            Region5::state($pressure, 1073.15),
        );
    }

    /**
     * Table 44: the Gibbs energies of regions 1 and 2 differ by at most 0.012 kJ/kg on the
     * saturation line up to 623.15 K, and those of the two region 3 phases by at most
     * 0.002 kJ/kg above it.
     *
     * @return array<string, array{float, float}>
     */
    public static function saturationTemperatures(): array
    {
        return [
            '273.16 K' => [273.16, 0.012],
            '300 K' => [300.0, 0.012],
            '373.15 K' => [373.15, 0.012],
            '450 K' => [450.0, 0.012],
            '550 K' => [550.0, 0.012],
            '623.15 K' => [623.15, 0.012],
            '630 K' => [630.0, 0.002],
            '640 K' => [640.0, 0.002],
            '646 K' => [646.0, 0.002],
        ];
    }

    #[DataProvider('saturationTemperatures')]
    public function test_saturated_phases_have_equal_gibbs_energy(float $temperature, float $maximumInconsistency): void
    {
        $pressure = Region4::saturationPressure($temperature);

        [$liquid, $vapor] = $temperature <= Constants::REGION_1_MAXIMUM_TEMPERATURE
            ? [Region1::state($pressure, $temperature), Region2::state($pressure, $temperature)]
            : [Region3::state($pressure, $temperature, liquid: true), Region3::state($pressure, $temperature, liquid: false)];

        $this->assertEqualsWithDelta($liquid->specificGibbsEnergy(), $vapor->specificGibbsEnergy(), $maximumInconsistency + self::ROUNDING);
    }

    /**
     * @param  array{v: float, h: float, cp: float, s: float, g: float, w: float}  $maximum
     */
    private function assertConsistent(array $maximum, State $first, State $second): void
    {
        $maximum = array_map(fn (float $value): float => $value + self::ROUNDING, $maximum);

        $this->assertEqualsWithDelta($first->specificVolume, $second->specificVolume, $first->specificVolume * $maximum['v'] / 100.0, 'v');
        $this->assertEqualsWithDelta($first->specificEnthalpy, $second->specificEnthalpy, $maximum['h'], 'h');
        $this->assertEqualsWithDelta($first->isobaricHeatCapacity, $second->isobaricHeatCapacity, $first->isobaricHeatCapacity * $maximum['cp'] / 100.0, 'cp');
        $this->assertEqualsWithDelta($first->specificEntropy, $second->specificEntropy, $maximum['s'] / 1000.0, 's');
        $this->assertEqualsWithDelta($first->specificGibbsEnergy(), $second->specificGibbsEnergy(), $maximum['g'], 'g');
        $this->assertEqualsWithDelta($first->speedOfSound, $second->speedOfSound, $first->speedOfSound * $maximum['w'] / 100.0, 'w');
    }

    /**
     * @param  list<float>  $values
     * @return array<string, array{float}>
     */
    private static function cases(array $values, string $unit): array
    {
        return array_combine(
            array_map(fn (float $value): string => round($value, 4)." {$unit}", $values),
            array_map(fn (float $value): array => [$value], $values),
        );
    }
}
