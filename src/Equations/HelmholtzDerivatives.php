<?php

namespace IapwsIf97\Equations;

/**
 * The dimensionless Helmholtz free energy φ(δ, τ) of region 3 and its derivatives.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final readonly class HelmholtzDerivatives
{
    public function __construct(
        public float $delta,
        public float $tau,
        public float $phi,
        public float $phiDelta,
        public float $phiDeltaDelta,
        public float $phiTau,
        public float $phiTauTau,
        public float $phiDeltaTau,
    ) {}
}
