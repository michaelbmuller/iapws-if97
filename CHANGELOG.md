# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2026-12-16

First release.

### Added

- Basic equations for regions 1, 2, 3, and 5, the saturation line (region 4), and the B23 boundary,
  verified against the computer-program verification values in IAPWS R7-97(2012) for those
  equations (Tables 5, 15, 33, 35, 36, and 42, and the B23 check point).
- `Steam` states from pressure and temperature, enthalpy, entropy, or vapor quality, and from
  temperature and vapor quality; saturated liquid and vapor states; saturation pressure and
  temperature.
- States from any two of pressure, temperature, specific enthalpy, specific entropy, vapor
  quality, and density, through `Steam::from()` and a `from*And*()` method for each pair, solved
  from the basic equations; region 3 states at temperature and density come straight from
  Eq. (28). Pairs that match more than one state throw `AmbiguousStateException`, which lists the
  matching states.
- The supplementary equation for metastable vapor, Eq. (18), through
  `Steam::metastableVaporFromPressureAndTemperature()`, verified against Table 18.
- The backward equations T(p,h) and T(p,s) for regions 1 and 2 and the B2bc boundary, through
  the `Steam::backward*()` methods, verified against Tables 7, 9, 24, and 29 and the B2bc check
  point and within the tolerated differences from the basic equations.
- Pressure-enthalpy and pressure-entropy states solved from the basic equations, including region 3
  and two-phase mixtures.
- `OutOfRangeException` for states outside the range of validity, including NaN and infinite inputs
  and pressures below 1e-100 MPa (`Constants::MINIMUM_PRESSURE`), where the equations underflow,
  `InvalidArgumentException` for a vapor quality outside 0 to 1, `AmbiguousStateException` for two
  properties that match more than one state, and `ConvergenceException` when a solver fails to
  converge, all implementing `ExceptionInterface`.
- PHPStan at the maximum level in CI.

[Unreleased]: https://github.com/michaelbmuller/iapws-if97/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/michaelbmuller/iapws-if97/releases/tag/v1.0.0
