<?php

namespace IapwsIf97\Support;

use IapwsIf97\Exceptions\ConvergenceException;

/**
 * Bracketed root finding with Brent's method.
 *
 * @internal Not part of the public API; it may change in any release.
 */
final class RootFinder
{
    private const int MAXIMUM_ITERATIONS = 200;

    /**
     * Find x in [lower, upper] where f(x) = 0, given f(lower) and f(upper) of opposite sign.
     *
     * @param  callable(float): float  $function
     *
     * @throws ConvergenceException
     */
    public static function brent(
        callable $function,
        float $lower,
        float $upper,
        float $lowerValue,
        float $upperValue,
        float $tolerance,
    ): float {
        if ($lowerValue == 0.0) {
            return $lower;
        }

        if ($upperValue == 0.0) {
            return $upper;
        }

        if (($lowerValue > 0.0) === ($upperValue > 0.0)) {
            // Callers always bracket the root, so this is a bug in the package, not bad input.
            throw new \LogicException('The root is not bracketed.');
        }

        $a = $lower;
        $b = $upper;
        $fa = $lowerValue;
        $fb = $upperValue;
        $c = $a;
        $fc = $fa;
        $d = $e = $b - $a;

        for ($iteration = 0; $iteration < self::MAXIMUM_ITERATIONS; $iteration++) {
            if (($fb > 0.0) === ($fc > 0.0)) {
                $c = $a;
                $fc = $fa;
                $d = $e = $b - $a;
            }

            if (abs($fc) < abs($fb)) {
                [$a, $b, $c] = [$b, $c, $b];
                [$fa, $fb, $fc] = [$fb, $fc, $fb];
            }

            $toleranceHere = 2.0 * PHP_FLOAT_EPSILON * abs($b) + 0.5 * $tolerance;
            $midpoint = 0.5 * ($c - $b);

            if (abs($midpoint) <= $toleranceHere || $fb == 0.0) {
                return $b;
            }

            if (abs($e) >= $toleranceHere && abs($fa) > abs($fb)) {
                $s = $fb / $fa;

                if ($a == $c) {
                    $p = 2.0 * $midpoint * $s;
                    $q = 1.0 - $s;
                } else {
                    $q = $fa / $fc;
                    $r = $fb / $fc;
                    $p = $s * (2.0 * $midpoint * $q * ($q - $r) - ($b - $a) * ($r - 1.0));
                    $q = ($q - 1.0) * ($r - 1.0) * ($s - 1.0);
                }

                if ($p > 0.0) {
                    $q = -$q;
                } else {
                    $p = -$p;
                }

                if (2.0 * $p < min(3.0 * $midpoint * $q - abs($toleranceHere * $q), abs($e * $q))) {
                    $e = $d;
                    $d = $p / $q;
                } else {
                    $d = $midpoint;
                    $e = $d;
                }
            } else {
                $d = $midpoint;
                $e = $d;
            }

            $a = $b;
            $fa = $fb;
            $b += abs($d) > $toleranceHere ? $d : ($midpoint > 0.0 ? $toleranceHere : -$toleranceHere);
            $fb = $function($b);
        }

        throw new ConvergenceException('Brent\'s method did not converge within '.self::MAXIMUM_ITERATIONS.' iterations.');
    }
}
