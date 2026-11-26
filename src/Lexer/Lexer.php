<?php

declare(strict_types=1);

namespace RuleWire\Lexer;

use RuleWire\Exceptions\ComplexityLimitException;
use RuleWire\Exceptions\LexerException;

/**
 * Zero-dependency lexical analyzer for RuleWire expression syntax.
 */
final class Lexer
{
    private const int DEFAULT_MAX_LENGTH = 4096;

    public function __construct(
        private readonly int $maxLength = self::DEFAULT_MAX_LENGTH,
    ) {
    }

    /**
     * @return list<Token>
     */
    public function tokenize(string $source): array
    {
        $length = strlen($source);
        if ($length > $this->maxLength) {
            throw new ComplexityLimitException(
                sprintf('Expression length (%d bytes) exceeds maximum allowed limit (%d bytes).', $length, $this->maxLength)
            );
        }

        $tokens = [];
        $pos = 0;

        while ($pos < $length) {
            $ch = $source[$pos];

            if ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r") {
                $pos++;
                continue;
            }

            $start = $pos;

            // Single-character punctuation & arithmetic
            $simple = match ($ch) {
                '(' => TokenType::LeftParen,
                ')' => TokenType::RightParen,
                '[' => TokenType::LeftBracket,
                ']' => TokenType::RightBracket,
                ',' => TokenType::Comma,
                '.' => TokenType::Dot,
                ':' => TokenType::Colon,
                '+' => TokenType::Plus,
                '-' => TokenType::Minus,
                '*' => TokenType::Star,
                '/' => TokenType::Slash,
                '%' => TokenType::Percent,
                '~' => TokenType::Tilde,
                default => null,
            };

            if ($simple !== null) {
                $tokens[] = new Token($simple, $ch, $start, $ch);
                $pos++;
                continue;
            }

            // Multi-character operators
            if ($ch === '?') {
                $next = $source[$pos + 1] ?? '';
                if ($next === '.') {
                    $tokens[] = new Token(TokenType::OptionalDot, '?.', $start, '?.');
                    $pos += 2;
                    continue;
                }
                if ($next === '?') {
                    $tokens[] = new Token(TokenType::NullCoalesce, '??', $start, '??');
                    $pos += 2;
                    continue;
                }
                $tokens[] = new Token(TokenType::Question, '?', $start, '?');
                $pos++;
                continue;
            }

            if ($ch === '=') {
                if (($source[$pos + 1] ?? '') === '=') {
                    if (($source[$pos + 2] ?? '') === '=') {
                        $tokens[] = new Token(TokenType::StrictEqual, '===', $start, '===');
                        $pos += 3;
                        continue;
                    }
                    $tokens[] = new Token(TokenType::Equal, '==', $start, '==');
                    $pos += 2;
                    continue;
                }
                throw new LexerException("Unexpected single '='; use '==' or '===' for equality comparison.", $start);
            }

            if ($ch === '!') {
                if (($source[$pos + 1] ?? '') === '=') {
                    if (($source[$pos + 2] ?? '') === '=') {
                        $tokens[] = new Token(TokenType::StrictNotEqual, '!==', $start, '!==');
                        $pos += 3;
                        continue;
                    }
                    $tokens[] = new Token(TokenType::NotEqual, '!=', $start, '!=');
                    $pos += 2;
                    continue;
                }
                $tokens[] = new Token(TokenType::Not, '!', $start, '!');
                $pos++;
                continue;
            }

            if ($ch === '<') {
                if (($source[$pos + 1] ?? '') === '=') {
                    $tokens[] = new Token(TokenType::LessEqual, '<=', $start, '<=');
                    $pos += 2;
                    continue;
                }
                $tokens[] = new Token(TokenType::Less, '<', $start, '<');
                $pos++;
                continue;
            }

            if ($ch === '>') {
                if (($source[$pos + 1] ?? '') === '=') {
                    $tokens[] = new Token(TokenType::GreaterEqual, '>=', $start, '>=');
                    $pos += 2;
                    continue;
                }
                $tokens[] = new Token(TokenType::Greater, '>', $start, '>');
                $pos++;
                continue;
            }

            if ($ch === '&' && ($source[$pos + 1] ?? '') === '&') {
                $tokens[] = new Token(TokenType::And, '&&', $start, '&&');
                $pos += 2;
                continue;
            }

            if ($ch === '|' && ($source[$pos + 1] ?? '') === '|') {
                $tokens[] = new Token(TokenType::Or, '||', $start, '||');
                $pos += 2;
                continue;
            }

            // String literals ('...' or "...")
            if ($ch === "'" || $ch === '"') {
                [$strVal, $newPos] = $this->readString($source, $pos, $length);
                $tokens[] = new Token(TokenType::String, $strVal, $start, substr($source, $start, $newPos - $start));
                $pos = $newPos;
                continue;
            }

            // Numeric literals (integers with optional _, floats, scientific notation)
            if (ctype_digit($ch)) {
                [$numVal, $newPos] = $this->readNumber($source, $pos, $length);
                $tokens[] = new Token(TokenType::Number, $numVal, $start, substr($source, $start, $newPos - $start));
                $pos = $newPos;
                continue;
            }

            // Identifiers & Keywords
            if (ctype_alpha($ch) || $ch === '_') {
                [$word, $newPos] = $this->readIdentifier($source, $pos, $length);
                $tokens[] = $this->classifyWord($word, $start);
                $pos = $newPos;
                continue;
            }

            throw new LexerException(sprintf("Unexpected character '%s'.", $ch), $start);
        }

        $tokens[] = new Token(TokenType::Eof, null, $pos, '');

        return $tokens;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readString(string $source, int $start, int $length): array
    {
        $quote = $source[$start];
        $pos = $start + 1;
        $buffer = '';

        while ($pos < $length) {
            $ch = $source[$pos];

            if ($ch === '\\') {
                $pos++;
                if ($pos >= $length) {
                    throw new LexerException('Unterminated escape sequence in string literal.', $pos);
                }
                $esc = $source[$pos];
                $buffer .= match ($esc) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    '\\' => '\\',
                    "'" => "'",
                    '"' => '"',
                    default => '\\' . $esc,
                };
                $pos++;
                continue;
            }

            if ($ch === $quote) {
                return [$buffer, $pos + 1];
            }

            $buffer .= $ch;
            $pos++;
        }

        throw new LexerException('Unterminated string literal.', $start);
    }

    /**
     * @return array{0: int|float, 1: int}
     */
    private function readNumber(string $source, int $start, int $length): array
    {
        $pos = $start;
        $hasDot = false;
        $hasExp = false;
        $raw = '';

        while ($pos < $length) {
            $ch = $source[$pos];

            if (ctype_digit($ch)) {
                $raw .= $ch;
                $pos++;
                continue;
            }

            if ($ch === '_') {
                $prev = $source[$pos - 1] ?? '';
                $next = $source[$pos + 1] ?? '';
                if (!ctype_digit($prev) || !ctype_digit($next)) {
                    throw new LexerException('Invalid numeric underscore separator placement.', $pos);
                }
                $pos++;
                continue;
            }

            if ($ch === '.' && !$hasDot && !$hasExp && isset($source[$pos + 1]) && ctype_digit($source[$pos + 1])) {
                $hasDot = true;
                $raw .= '.';
                $pos++;
                continue;
            }

            if (($ch === 'e' || $ch === 'E') && !$hasExp) {
                $hasExp = true;
                $raw .= $ch;
                $pos++;
                if (isset($source[$pos]) && ($source[$pos] === '+' || $source[$pos] === '-')) {
                    $raw .= $source[$pos];
                    $pos++;
                }
                if ($pos >= $length || !ctype_digit($source[$pos])) {
                    throw new LexerException('Malformed scientific exponent in number literal.', $start);
                }
                continue;
            }

            break;
        }

        $value = ($hasDot || $hasExp) ? (float) $raw : (int) $raw;

        return [$value, $pos];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readIdentifier(string $source, int $start, int $length): array
    {
        $pos = $start;
        while ($pos < $length && (ctype_alnum($source[$pos]) || $source[$pos] === '_')) {
            $pos++;
        }
        return [substr($source, $start, $pos - $start), $pos];
    }

    private function classifyWord(string $word, int $offset): Token
    {
        return match (strtolower($word)) {
            'true' => new Token(TokenType::Boolean, true, $offset, $word),
            'false' => new Token(TokenType::Boolean, false, $offset, $word),
            'null' => new Token(TokenType::Null, null, $offset, $word),
            'and' => new Token(TokenType::And, 'and', $offset, $word),
            'or' => new Token(TokenType::Or, 'or', $offset, $word),
            'not' => new Token(TokenType::Not, 'not', $offset, $word),
            'in' => new Token(TokenType::In, 'in', $offset, $word),
            'contains' => new Token(TokenType::Contains, 'contains', $offset, $word),
            'starts_with' => new Token(TokenType::StartsWith, 'starts_with', $offset, $word),
            'ends_with' => new Token(TokenType::EndsWith, 'ends_with', $offset, $word),
            'matches' => new Token(TokenType::Matches, 'matches', $offset, $word),
            default => new Token(TokenType::Identifier, $word, $offset, $word),
        };
    }
}
