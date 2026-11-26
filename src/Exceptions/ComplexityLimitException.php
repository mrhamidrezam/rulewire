<?php

declare(strict_types=1);

namespace RuleWire\Exceptions;

/**
 * Thrown when an untrusted expression exceeds safety thresholds (length, AST depth, or node budget).
 */
final class ComplexityLimitException extends RuleWireException
{
}
