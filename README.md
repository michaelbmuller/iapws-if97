# IAPWS-IF97 for PHP

[![Tests](https://github.com/michaelbmuller/iapws-if97/actions/workflows/ci.yml/badge.svg)](https://github.com/michaelbmuller/iapws-if97/actions/workflows/ci.yml)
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
use IapwsIf97\BackwardEquations;
use IapwsIf97\Equations\Region3;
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
Region3::stateAtDensity(density: 500.0, temperature: 650.0); // region 3 at density and temperature
Steam::metastableVaporFromPressureAndTemperature(1.0, 440.0); // supercooled vapor, Eq. (18)

BackwardEquations::temperatureFromPressureAndEnthalpy(3.0, 500.0); // 391.799 K, Eq. (11)
BackwardEquations::stateFromPressureAndEntropy(8.0, 6.0); // region 2 at the Eq. (26) temperature
```

Units are MPa, K, kJ/kg, kJ/(kg·K), m³/kg, kg/m³, and m/s. Each `State` has the pressure,
temperature, specific volume, density, specific internal energy, enthalpy, entropy, isobaric and
isochoric heat capacities, speed of sound, region, and vapor quality. Two-phase states have no
heat capacities or speed of sound.

## Coverage

- Every equation in the release: the basic equations for regions 1, 2, 3, and 5, the saturation
  line (region 4), the B23 boundary, the supplementary equation for metastable vapor, and the
  backward equations T(p,h) and T(p,s) for regions 1 and 2 with the B2bc boundary.
- Checked against every computer-program verification table in the release (Tables 5, 7, 9, 15,
  18, 24, 29, 33, 35, 36, and 42, and the B23 and B2bc check points), against the published
  inconsistency limits where the basic equations meet (Tables 43 and 44), and against the
  tolerated differences between the backward and basic equations (Eqs. (12) and (14) and
  Tables 23 and 28).
- 273.15 K to 1073.15 K up to 100 MPa, and 1073.15 K to 2273.15 K up to 50 MPa. States outside this
  range, including NaN or infinite inputs, throw `IapwsIf97\Exceptions\OutOfRangeException`; a vapor
  quality outside 0 to 1 throws `IapwsIf97\Exceptions\InvalidArgumentException`; and a solver that
  fails to converge throws `IapwsIf97\Exceptions\ConvergenceException`. All three implement
  `IapwsIf97\Exceptions\ExceptionInterface`, so one `catch` handles any of them.
- `Steam::fromPressureAndEnthalpy()` and `Steam::fromPressureAndEntropy()` solve the basic
  equations, so they're consistent with them everywhere, including regions 3 and 5 and two-phase
  states. `BackwardEquations` gives the IF97 backward-equation results for regions 1 and 2, to
  match other IF97 software that uses them; they differ from the basic equations by at most 25 mK.
- The metastable-vapor equation covers the triple-point pressure to 10 MPa, from the
  saturated-vapor line to the 5 % equilibrium moisture line.

Not included: the supplementary releases, which are separate IAPWS documents: backward equations
for region 3, p(h,s), v(p,T) for region 3, and transport properties.

## Public API

`Steam`, `BackwardEquations`, `State`, `Region`, `Constants`, the exceptions, and
`Region3::stateAtDensity()` are the public API and follow semantic versioning. Everything marked `@internal`, including the other
equation classes and the `State` constructor, may change in any release.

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
