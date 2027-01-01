# IAPWS-IF97 for PHP

[![Tests](https://github.com/michaelbmuller/iapws-if97-php/actions/workflows/ci.yml/badge.svg)](https://github.com/michaelbmuller/iapws-if97-php/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/michaelbmuller/iapws-if97)](https://packagist.org/packages/michaelbmuller/iapws-if97)
[![PHP version](https://img.shields.io/packagist/dependency-v/michaelbmuller/iapws-if97/php)](https://packagist.org/packages/michaelbmuller/iapws-if97)
[![License](https://img.shields.io/packagist/l/michaelbmuller/iapws-if97)](LICENSE)

Thermodynamic properties of water and steam from the IAPWS Industrial Formulation 1997
([R7-97(2012)](https://iapws.org/technical-guidance/release/IF97-Rev)), with no dependencies.

```bash
composer require michaelbmuller/iapws-if97
```

## Usage

```php
use IapwsIf97\Steam;

$state = Steam::fromPressureAndTemperature(pressure: 3.0, temperature: 500.0);

$state->region;               // Region::CompressedLiquid
$state->specificEnthalpy;     // 975.542 kJ/kg
$state->density;              // 831.66 kg/m³

Steam::fromPressureAndEnthalpy(1.0, 2500.0)->quality; // 0.862 (two-phase)
Steam::fromPressureAndEntropy(10.0, 6.5);
Steam::fromPressureAndQuality(0.101325, 1.0);
Steam::fromTemperatureAndQuality(373.15, 0.0);
[$liquid, $vapor] = Steam::saturatedStatesAtPressure(20.0);
Steam::saturationPressure(373.15);
Steam::saturationTemperature(0.101325);
Steam::metastableVaporFromPressureAndTemperature(1.0, 440.0); // supercooled vapor, Eq. (18)

Steam::backwardTemperatureFromPressureAndEnthalpy(3.0, 500.0); // 391.799 K, Eq. (11)
Steam::backwardStateFromPressureAndEntropy(8.0, 6.0); // region 2 at the Eq. (26) temperature
```

### Any two properties

A state can be given by any two of pressure, temperature, specific enthalpy, specific entropy,
vapor quality, and density, with `Steam::from()` and named arguments or with the matching
`from*And*()` method:

```php
Steam::from(enthalpy: 3000.0, entropy: 6.5);     // 3.384 MPa, 579.97 K
Steam::from(temperature: 650.0, density: 500.0); // 25.58 MPa, region 3, Eq. (28)
Steam::fromTemperatureAndDensity(373.15, 1.0)->quality; // 0.598
Steam::fromEntropyAndQuality(6.0, 0.8);          // 394.56 K
```

Nine pairs always fix a single state: pressure with temperature, enthalpy, entropy, or quality;
temperature with quality or density; and enthalpy and entropy, enthalpy and density, and entropy and
density. The other six, pressure and density, temperature with enthalpy or entropy, and quality with
enthalpy, entropy, or density, can match more than one state, and then the method throws
`IapwsIf97\Exceptions\AmbiguousStateException` rather than choose one; its `states` property lists
every match. For example, at 300 K an enthalpy of 120 kJ/kg belongs both to a wet mixture at
3.54 kPa and to compressed liquid at 8.09 MPa:

```php
use IapwsIf97\Exceptions\AmbiguousStateException;

try {
    $state = Steam::from(temperature: 300.0, enthalpy: 120.0);
} catch (AmbiguousStateException $e) {
    $e->states; // [two-phase at 0.00354 MPa, compressed liquid at 8.09 MPa]
}
```

Each method's docblock says where its pair can be ambiguous. States that differ by less than IF97
permits between its own equations (Tables 43 and 44) count as one. Where a property barely changes
with pressure, such as the enthalpy of vapor below about 1e-7 MPa, a whole range of pressures
matches; then `states` holds the lowest and highest of them.

Units are MPa, K, kJ/kg, kJ/(kg·K), m³/kg, kg/m³, and m/s. Each `State` has the pressure,
temperature, specific volume, density, specific internal energy, enthalpy, entropy, isobaric and
isochoric heat capacities, speed of sound, region, phase, and vapor quality, with
`specificGibbsEnergy()`. Two-phase states have no heat capacities or speed of sound.

The region is the IF97 region whose equation gives the state, and the phase is the physical phase:
`Phase::Liquid`, `Vapor`, `Supercritical`, or `TwoPhase`. They differ where a region spans phases,
so test the phase, not the region, for liquid or vapor: region 2 (`Region::SuperheatedVapor`) also
covers supercritical states, and region 3 (`Region::NearCritical`) covers liquid, vapor, and
supercritical states.

### Other units

For inputs and results in other units, such as psia, °F, and Btu/lb, use
[iapws-units](https://github.com/michaelbmuller/iapws-units-php). It wraps this package with
the same methods, taking and returning
[unit values](https://github.com/michaelbmuller/unit-values) in any supported units:

```php
use IapwsUnits\SteamProperties;
use UnitValues\UnitSystem;
use UnitValues\UnitValue;

$steam = new SteamProperties(UnitSystem::usCustomary());

$steam->fromPressureAndTemperature(new UnitValue(435, 'psia'), new UnitValue(440, '°F'))->specificEnthalpy; // 419.04 Btu/lb
$steam->from(pressure: new UnitValue(150, 'psig'), enthalpy: new UnitValue(1200, 'Btu/lb'))->temperature;  // 372.04 °F
```

### Reference values and temperatures below 0 °C

[iapws-95](https://github.com/michaelbmuller/iapws-95-php) has the same `from*And*()` methods for
IAPWS-95, the scientific equation that IF97 was fitted to. It's slower, and covers vapor below 0 °C
and pressures up to 1000 MPa.

## Coverage

- Every equation in the release: the basic equations for regions 1, 2, 3, and 5, the saturation
  line (region 4), the B23 boundary, the supplementary equation for metastable vapor, and the
  backward equations T(p,h) and T(p,s) for regions 1 and 2 with the B2bc boundary.
- Checked against every computer-program verification table in the release (Tables 5, 7, 9, 15,
  18, 24, 29, 33, 35, 36, and 42, and the B23 and B2bc check points), against the published
  inconsistency limits where the basic equations meet (Tables 43 and 44), and against the
  tolerated differences between the backward and basic equations (Eqs. (12) and (14) and
  Tables 23 and 28).
- 273.15 K to 1073.15 K up to 100 MPa, and 1073.15 K to 2273.15 K up to 50 MPa, from a floor of
  1e-100 MPa (`Constants::MINIMUM_PRESSURE`), below which the equations underflow. States outside
  this range, including NaN or infinite inputs, throw `IapwsIf97\Exceptions\OutOfRangeException`;
  a vapor quality outside 0 to 1, or NaN, throws `IapwsIf97\Exceptions\InvalidArgumentException`;
  two properties that match more than one state throw
  `IapwsIf97\Exceptions\AmbiguousStateException`, a subclass of `InvalidArgumentException`; and a
  solver that fails to converge throws `IapwsIf97\Exceptions\ConvergenceException`. All of them
  implement `IapwsIf97\Exceptions\ExceptionInterface`, so one `catch` handles any of them.
  `OutOfRangeException` extends PHP's `\OutOfRangeException` and `InvalidArgumentException` (with
  `AmbiguousStateException`) extends `\InvalidArgumentException`, both `\LogicException`s;
  `ConvergenceException` extends `\RuntimeException`.
- States not given by pressure and temperature are solved from the basic equations, so they're
  consistent with them everywhere, including regions 3 and 5 and two-phase states. Within about
  3 Pa of the critical pressure, where the saturation equations and region 3 disagree slightly, the
  results can miss the given enthalpy by up to about 0.5 kJ/kg. Where regions meet, the basic
  equations differ slightly (Tables 43 and 44), so a target that falls in that small step, such as
  an entropy on the saturation line at 623.15 K, gives the state on the boundary, missing the
  target by the size of the step. The `Steam::backward*()` methods give the IF97 backward-equation
  results for regions 1 and 2, to match other IF97 software that uses them; they differ from the
  basic equations by at most 25 mK.
- The metastable-vapor equation covers the triple-point pressure to 10 MPa, from the
  saturated-vapor line to the 5 % equilibrium moisture line.

Not included: the supplementary releases, which are separate IAPWS documents: backward equations
for region 3, p(h,s), v(p,T) for region 3, and transport properties.

## Public API

`Steam`, `State`, `Region`, `Phase`, `Constants`, and the exceptions are the public API and follow
semantic versioning; every calculation starts from a `Steam` method. Everything marked
`@internal`, including the classes in `IapwsIf97\Equations` and `IapwsIf97\Support` and the
`State` constructor, may change in any release.

## Testing

```bash
composer test
composer analyse
composer format
```

## Contributing

Bug reports and pull requests are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md), and report
incorrect results or security problems as described in [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
