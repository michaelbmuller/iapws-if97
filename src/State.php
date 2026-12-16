<?php

namespace IapwsIf97;

/**
 * A thermodynamic state of water or steam.
 *
 * Units: pressure MPa, temperature K, specific volume m³/kg, density kg/m³, energies kJ/kg,
 * entropy and heat capacities kJ/(kg·K), speed of sound m/s. Two-phase states have a vapor
 * quality between 0 and 1 and no heat capacities or speed of sound.
 *
 * The region is the IF97 region whose equation gives the state; the phase is the physical phase.
 * They differ in name where a region spans phases: region 2 (Region::SuperheatedVapor) also covers
 * supercritical states, and region 3 (Region::NearCritical) covers liquid, vapor, and
 * supercritical states.
 */
final readonly class State
{
    public float $density;

    public Phase $phase;

    /**
     * @internal States come from Steam; constructing one directly is not part of the public API.
     */
    public function __construct(
        public Region $region,
        public float $pressure,
        public float $temperature,
        public float $specificVolume,
        public float $specificInternalEnergy,
        public float $specificEnthalpy,
        public float $specificEntropy,
        public ?float $isobaricHeatCapacity,
        public ?float $isochoricHeatCapacity,
        public ?float $speedOfSound,
        public ?float $quality = null,
        ?Phase $phase = null,
    ) {
        $this->density = 1.0 / $specificVolume;
        $this->phase = $phase ?? match (true) {
            $region === Region::TwoPhase => Phase::TwoPhase,
            $temperature < Constants::CRITICAL_TEMPERATURE => $this->density >= Constants::CRITICAL_DENSITY ? Phase::Liquid : Phase::Vapor,
            $pressure >= Constants::CRITICAL_PRESSURE => Phase::Supercritical,
            default => Phase::Vapor,
        };
    }

    /**
     * Mix a saturated liquid and a saturated vapor state at the given vapor quality.
     *
     * @internal Use Steam::fromPressureAndQuality() or Steam::fromTemperatureAndQuality().
     */
    public static function mixture(State $liquid, State $vapor, float $quality): self
    {
        // Adding 0.0 turns a quality of -0.0 into 0.0.
        $quality += 0.0;
        $mix = fn (float $liquidValue, float $vaporValue): float => $liquidValue + $quality * ($vaporValue - $liquidValue);

        return new self(
            region: Region::TwoPhase,
            pressure: $liquid->pressure,
            temperature: $liquid->temperature,
            specificVolume: $mix($liquid->specificVolume, $vapor->specificVolume),
            specificInternalEnergy: $mix($liquid->specificInternalEnergy, $vapor->specificInternalEnergy),
            specificEnthalpy: $mix($liquid->specificEnthalpy, $vapor->specificEnthalpy),
            specificEntropy: $mix($liquid->specificEntropy, $vapor->specificEntropy),
            isobaricHeatCapacity: null,
            isochoricHeatCapacity: null,
            speedOfSound: null,
            quality: $quality,
        );
    }

    /**
     * The specific Gibbs free energy g = h − Ts, kJ/kg.
     */
    public function specificGibbsEnergy(): float
    {
        return $this->specificEnthalpy - $this->temperature * $this->specificEntropy;
    }
}
