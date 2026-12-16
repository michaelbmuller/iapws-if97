<?php

namespace IapwsIf97;

/**
 * The regions of IAPWS-IF97; region 4 is the two-phase saturation region.
 */
enum Region: int
{
    case CompressedLiquid = 1;
    case SuperheatedVapor = 2;
    case NearCritical = 3;
    case TwoPhase = 4;
    case HighTemperature = 5;
}
