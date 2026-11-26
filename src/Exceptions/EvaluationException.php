<?php

declare(strict_types=1);

namespace RuleWire\Exceptions;

/**
 * Thrown during AST evaluation (e.g., division by zero, strict missing variable, invalid regex).
 */
final class EvaluationException extends RuleWireException
{
}
