<?php

namespace IapwsIf97\Exceptions;

use IapwsIf97\State;

/**
 * Thrown when the two given properties do not fix a single state because more than one state has
 * them. The matching states are in $states.
 */
final class AmbiguousStateException extends InvalidArgumentException
{
    /**
     * @param  list<State>  $states  the states that have both given properties, by increasing pressure and temperature
     */
    public function __construct(string $message, public readonly array $states)
    {
        parent::__construct($message);
    }
}
