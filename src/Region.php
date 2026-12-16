<?php

namespace IapwsIf97;

/**
 * The regions of IAPWS-IF97; region 4 is the two-phase saturation region.
 *
 * SuperheatedVapor is region 2, which also covers supercritical states below the B23 boundary,
 * up to 100 MPa and 1073.15 K, and the metastable (supercooled) vapor of
 * Steam::metastableVaporFromPressureAndTemperature(). NearCritical is region 3, which includes
 * subcritical liquid and vapor between 623.15 K and the critical point. State::$phase gives the
 * physical phase.
 */
enum Region: int
{
    case CompressedLiquid = 1;
    case SuperheatedVapor = 2;
    case NearCritical = 3;
    case TwoPhase = 4;
    case HighTemperature = 5;
}
