<?php

namespace IapwsIf97;

/**
 * The physical phase of a state, independent of the IF97 region that computes it.
 *
 * Below the critical temperature a single-phase state is liquid when it is denser than the
 * critical density, 322 kg/m³, and vapor otherwise; the saturated liquid and vapor densities
 * always lie on either side of it. At or above the critical temperature a state is supercritical
 * at or above the critical pressure and vapor below it.
 */
enum Phase: string
{
    case Liquid = 'liquid';
    case Vapor = 'vapor';
    case Supercritical = 'supercritical';
    case TwoPhase = 'two-phase';
}
