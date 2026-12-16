<?php

namespace IapwsIf97;

/**
 * Reference constants of IAPWS-IF97, Eqs. (1) to (4) and (9), and the range of validity.
 */
final class Constants
{
    /** Specific gas constant of ordinary water, kJ/(kg·K). */
    public const float GAS_CONSTANT = 0.461526;

    /** Critical temperature, K. */
    public const float CRITICAL_TEMPERATURE = 647.096;

    /** Critical pressure, MPa. */
    public const float CRITICAL_PRESSURE = 22.064;

    /** Critical density, kg/m³. */
    public const float CRITICAL_DENSITY = 322.0;

    /** Triple point temperature, K. */
    public const float TRIPLE_POINT_TEMPERATURE = 273.16;

    /** Triple point pressure, MPa. */
    public const float TRIPLE_POINT_PRESSURE = 0.000611657;

    /** Lowest temperature covered by IAPWS-IF97, K. */
    public const float MINIMUM_TEMPERATURE = 273.15;

    /** Highest temperature covered by regions 1 to 3, K. */
    public const float MAXIMUM_TEMPERATURE_REGIONS_1_TO_3 = 1073.15;

    /** Highest temperature covered by region 5, K. */
    public const float MAXIMUM_TEMPERATURE = 2273.15;

    /**
     * Lowest pressure accepted, MPa. Regions 2 and 5 extend down to zero pressure, but below
     * about 1e-160 MPa their terms underflow, so pressures are taken from this floor up.
     */
    public const float MINIMUM_PRESSURE = 1e-100;

    /** Highest pressure covered by regions 1 to 3, MPa. */
    public const float MAXIMUM_PRESSURE = 100.0;

    /** Highest pressure covered by region 5, MPa. */
    public const float MAXIMUM_PRESSURE_REGION_5 = 50.0;

    /** Highest temperature of region 1 and lowest temperature of region 3, K. */
    public const float MAXIMUM_TEMPERATURE_REGION_1 = 623.15;

    /** Lowest saturation pressure, at 273.15 K, MPa. */
    public const float MINIMUM_SATURATION_PRESSURE = 0.000611212677;
}
