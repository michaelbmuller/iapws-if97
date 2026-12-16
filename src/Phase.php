<?php

namespace IapwsIf97;

/**
 * The physical phase of a state, independent of the IF97 region that computes it.
 *
 * Below the critical temperature a single-phase state is liquid when it is denser than the
 * critical density, 322 kg/m³, and vapor otherwise; the saturated liquid and vapor densities lie
 * on either side of it, except within about 3e-5 K of the critical point, where IF97's saturation
 * and region 3 equations disagree slightly. The saturated states from Steam are labelled liquid
 * and vapor there too, but other states that close to the critical point can be labelled either
 * way. At or above the critical temperature a state is supercritical at or above the critical
 * pressure and vapor below it.
 */
enum Phase: string
{
    case Liquid = 'liquid';
    case Vapor = 'vapor';
    case Supercritical = 'supercritical';
    case TwoPhase = 'two-phase';
}
