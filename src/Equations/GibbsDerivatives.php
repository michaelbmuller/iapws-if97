<?php

namespace IapwsIf97\Equations;

use IapwsIf97\Constants;
use IapwsIf97\Region;
use IapwsIf97\State;

/**
 * The dimensionless Gibbs free energy γ(π, τ) and its derivatives, with the property
 * relations of IAPWS-IF97 Tables 3, 12, and 39.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final readonly class GibbsDerivatives
{
    public function __construct(
        public float $pi,
        public float $tau,
        public float $gamma,
        public float $gammaPi,
        public float $gammaPiPi,
        public float $gammaTau,
        public float $gammaTauTau,
        public float $gammaPiTau,
    ) {}

    /**
     * Build the state at pressure (MPa) and temperature (K).
     */
    public function toState(Region $region, float $pressure, float $temperature): State
    {
        $gasConstant = Constants::GAS_CONSTANT;
        $pi = $this->pi;
        $tau = $this->tau;
        $volumeTerm = $this->gammaPi - $tau * $this->gammaPiTau;

        return new State(
            region: $region,
            pressure: $pressure,
            temperature: $temperature,
            specificVolume: $pi * $this->gammaPi * $gasConstant * $temperature / ($pressure * 1000.0),
            specificInternalEnergy: $gasConstant * $temperature * ($tau * $this->gammaTau - $pi * $this->gammaPi),
            specificEnthalpy: $gasConstant * $temperature * $tau * $this->gammaTau,
            specificEntropy: $gasConstant * ($tau * $this->gammaTau - $this->gamma),
            isobaricHeatCapacity: -$gasConstant * $tau * $tau * $this->gammaTauTau,
            isochoricHeatCapacity: $gasConstant * (-$tau * $tau * $this->gammaTauTau + $volumeTerm * $volumeTerm / $this->gammaPiPi),
            speedOfSound: sqrt(
                $gasConstant * 1000.0 * $temperature * $this->gammaPi * $this->gammaPi
                / ($volumeTerm * $volumeTerm / ($tau * $tau * $this->gammaTauTau) - $this->gammaPiPi)
            ),
        );
    }
}
