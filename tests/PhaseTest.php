<?php

namespace IapwsIf97\Tests;

use IapwsIf97\Phase;
use IapwsIf97\Region;
use IapwsIf97\State;
use IapwsIf97\Steam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhaseTest extends TestCase
{
    /**
     * @return array<string, array{State, Phase, Region}>
     */
    public static function states(): array
    {
        return [
            'region 1 liquid' => [Steam::fromPressureAndTemperature(3.0, 300.0), Phase::Liquid, Region::CompressedLiquid],
            'region 1 above the critical pressure' => [Steam::fromPressureAndTemperature(50.0, 500.0), Phase::Liquid, Region::CompressedLiquid],
            'region 2 vapor' => [Steam::fromPressureAndTemperature(1.0, 500.0), Phase::Vapor, Region::SuperheatedVapor],
            'region 2 supercritical' => [Steam::fromPressureAndTemperature(30.0, 900.0), Phase::Supercritical, Region::SuperheatedVapor],
            'region 2 above the critical temperature, below the critical pressure' => [Steam::fromPressureAndTemperature(10.0, 700.0), Phase::Vapor, Region::SuperheatedVapor],
            'region 3 liquid' => [Steam::fromPressureAndTemperature(20.0, 630.0), Phase::Liquid, Region::NearCritical],
            'region 3 vapor' => [Steam::fromPressureAndTemperature(19.5, 640.0), Phase::Vapor, Region::NearCritical],
            'region 3 supercritical' => [Steam::fromPressureAndTemperature(40.0, 700.0), Phase::Supercritical, Region::NearCritical],
            'region 5 vapor' => [Steam::fromPressureAndTemperature(10.0, 1500.0), Phase::Vapor, Region::HighTemperature],
            'region 5 supercritical' => [Steam::fromPressureAndTemperature(30.0, 1500.0), Phase::Supercritical, Region::HighTemperature],
            'two-phase' => [Steam::fromTemperatureAndQuality(400.0, 0.5), Phase::TwoPhase, Region::TwoPhase],
            'metastable vapor' => [Steam::metastableVaporFromPressureAndTemperature(1.0, 440.0), Phase::Vapor, Region::SuperheatedVapor],
        ];
    }

    #[DataProvider('states')]
    public function test_states_report_their_physical_phase(State $state, Phase $phase, Region $region): void
    {
        $this->assertSame($phase, $state->phase);
        $this->assertSame($region, $state->region);
    }

    public function test_saturated_states_are_liquid_and_vapor_up_to_the_critical_point(): void
    {
        foreach ([273.16, 400.0, 600.0, 640.0, 647.0, 647.09, 647.096 - 3e-5, 647.096 - 1e-6, 647.096] as $temperature) {
            [$liquid, $vapor] = Steam::saturatedStatesAtTemperature($temperature);

            $this->assertSame(Phase::Liquid, $liquid->phase, "{$temperature} K");
            $this->assertSame(Phase::Vapor, $vapor->phase, "{$temperature} K");
        }

        [$liquid, $vapor] = Steam::saturatedStatesAtPressure(22.064 - 1e-6);

        $this->assertSame(Phase::Liquid, $liquid->phase);
        $this->assertSame(Phase::Vapor, $vapor->phase);
    }
}
