<?php

declare(strict_types=1);

namespace RuleWire\Lexer;

/**
 * Immutable lexical token produced by Lexer.
 */
final readonly class Token
{
    public function __construct(
        public TokenType $type,
        public mixed $value,
        public int $offset,
        public string $lexeme = '',
    ) {
    }

    public function is(TokenType ...$types): bool
    {
        return array_any($types, fn(TokenType $t): bool => $this->type === $t);
    }
}
