<?php

namespace IapwsIf97\Exceptions;

/**
 * Thrown when a state lies outside the range of validity of IAPWS-IF97.
 */
class OutOfRangeException extends \OutOfRangeException implements ExceptionInterface {}
