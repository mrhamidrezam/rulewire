<?php

declare(strict_types=1);

namespace RuleWire\Exceptions;

/**
 * Thrown when an expression invokes a function not explicitly registered in FunctionRegistry.
 */
final class UnknownFunctionException extends RuleWireException
{
}
