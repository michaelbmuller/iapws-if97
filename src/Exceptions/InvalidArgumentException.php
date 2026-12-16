<?php

namespace IapwsIf97\Exceptions;

/**
 * Thrown when an argument is invalid regardless of the range of IAPWS-IF97, such as a vapor
 * quality outside 0 to 1.
 */
class InvalidArgumentException extends \InvalidArgumentException implements ExceptionInterface {}
