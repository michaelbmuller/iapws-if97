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
```

Units are MPa, K, kJ/kg, kJ/(kg·K), m³/kg, kg/m³, and m/s. Each `State` has the pressure,
temperature, specific volume, density, specific internal energy, enthalpy, entropy, isobaric and
isochoric heat capacities, speed of sound, region, and vapor quality. Two-phase states have no
heat capacities or speed of sound.

## Coverage

- Basic equations for regions 1, 2, 3, and 5, the saturation line (region 4), and the B23 boundary,
  checked against the release's computer-program verification values for these equations
  (Tables 5, 15, 33, 35, 36, and 42, and the B23 check point) and against the published
  inconsistency limits where the equations meet (Tables 43 and 44).
- 273.15 K to 1073.15 K up to 100 MPa, and 1073.15 K to 2273.15 K up to 50 MPa. States outside this
  range, including NaN or infinite inputs, throw `IapwsIf97\Exceptions\OutOfRangeException`; a vapor
  quality outside 0 to 1 throws `IapwsIf97\Exceptions\InvalidArgumentException`; and a solver that
  fails to converge throws `IapwsIf97\Exceptions\ConvergenceException`. All three implement
  `IapwsIf97\Exceptions\ExceptionInterface`, so one `catch` handles any of them.
- Pressure-enthalpy and pressure-entropy states are solved from the basic equations instead of
  the IF97 backward equations. They're consistent with the basic equations everywhere, including
  region 3, and differ from the backward equations by less than their 25 mK tolerance.

Not included: the metastable-vapor equation, the IF97 backward equations, and the supplementary
releases (transport properties, p(h,s), v(p,T) for region 3).

## Public API

`Steam`, `State`, `Region`, `Constants`, the exceptions, and `Region3::stateAtDensity()` are the
public API and follow semantic versioning. Everything marked `@internal`, including the other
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
