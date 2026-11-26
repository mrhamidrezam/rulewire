<?php

declare(strict_types=1);

namespace RuleWire\Exceptions;

/**
 * Thrown when the expression violates grammar syntax rules.
 */
final class ParseException extends RuleWireException
{
    public function __construct(
        string $message,
        public readonly int $position = 0,
    ) {
        parent::__construct(sprintf('%s (at offset %d)', $message, $position));
    }
}
