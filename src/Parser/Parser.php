<?php

declare(strict_types=1);

namespace RuleWire\Parser;

use RuleWire\Ast\ArrayNode;
use RuleWire\Ast\BinaryNode;
use RuleWire\Ast\FunctionCallNode;
use RuleWire\Ast\IdentifierNode;
use RuleWire\Ast\IndexAccessNode;
use RuleWire\Ast\LiteralNode;
use RuleWire\Ast\MemberAccessNode;
use RuleWire\Ast\NodeInterface;
use RuleWire\Ast\TernaryNode;
use RuleWire\Ast\UnaryNode;
use RuleWire\Exceptions\ComplexityLimitException;
use RuleWire\Exceptions\ParseException;
use RuleWire\Lexer\Token;
use RuleWire\Lexer\TokenType;

/**
 * Recursive-descent AST parser with strict complexity bounds (depth & node budgets).
 */
final class Parser
{
    private const int DEFAULT_MAX_DEPTH = 64;
    private const int DEFAULT_MAX_NODES = 512;

    /** @var list<Token> */
    private array $tokens = [];
    private int $cursor = 0;
    private int $nodeCount = 0;
    private int $depth = 0;
    private int $maxDepthReached = 0;

    public function __construct(
        private readonly int $maxDepth = self::DEFAULT_MAX_DEPTH,
        private readonly int $maxNodes = self::DEFAULT_MAX_NODES,
    ) {
    }

    /**
     * @param list<Token> $tokens
     */
    public function parse(array $tokens): ParseResult
    {
        $this->tokens = $tokens;
        $this->cursor = 0;
        $this->nodeCount = 0;
        $this->depth = 0;
        $this->maxDepthReached = 0;

        if ($this->peek()->type === TokenType::Eof) {
            throw new ParseException('Cannot parse an empty expression.', 0);
        }

        $ast = $this->parseTernary();

        if ($this->peek()->type !== TokenType::Eof) {
            $unexpected = $this->peek();
            throw new ParseException(
                sprintf("Unexpected token '%s' after end of expression.", $unexpected->lexeme ?: $unexpected->type->value),
                $unexpected->offset,
            );
        }

        return new ParseResult($ast, $this->nodeCount, $this->maxDepthReached);
    }

    private function parseTernary(): NodeInterface
    {
        return $this->descend(function (): NodeInterface {
            $condition = $this->parseNullCoalesce();

            if ($this->match(TokenType::Question)) {
                $whenTrue = $this->parseTernary();
                $this->consume(TokenType::Colon, "Expected ':' in ternary conditional expression.");
                $whenFalse = $this->parseTernary();
                return $this->registerNode(new TernaryNode($condition, $whenTrue, $whenFalse));
            }

            return $condition;
        });
    }

    private function parseNullCoalesce(): NodeInterface
    {
        $left = $this->parseOr();

        if ($this->match(TokenType::NullCoalesce)) {
            $right = $this->parseNullCoalesce();
            return $this->registerNode(new BinaryNode('??', $left, $right));
        }

        return $left;
    }

    private function parseOr(): NodeInterface
    {
        $left = $this->parseAnd();

        while ($this->match(TokenType::Or)) {
            $right = $this->parseAnd();
            $left = $this->registerNode(new BinaryNode('||', $left, $right));
        }

        return $left;
    }

    private function parseAnd(): NodeInterface
    {
        $left = $this->parseEquality();

        while ($this->match(TokenType::And)) {
            $right = $this->parseEquality();
            $left = $this->registerNode(new BinaryNode('&&', $left, $right));
        }

        return $left;
    }

    private function parseEquality(): NodeInterface
    {
        $left = $this->parseRelational();

        while ($this->peek()->is(TokenType::Equal, TokenType::StrictEqual, TokenType::NotEqual, TokenType::StrictNotEqual)) {
            $op = $this->advance();
            $right = $this->parseRelational();
            $left = $this->registerNode(new BinaryNode($op->lexeme, $left, $right));
        }

        return $left;
    }

    private function parseRelational(): NodeInterface
    {
        $left = $this->parseAdditive();

        while (true) {
            if ($this->peek()->is(
                TokenType::Less,
                TokenType::LessEqual,
                TokenType::Greater,
                TokenType::GreaterEqual,
                TokenType::In,
                TokenType::Contains,
                TokenType::StartsWith,
                TokenType::EndsWith,
                TokenType::Matches,
            )) {
                $op = $this->advance();
                $opName = match ($op->type) {
                    TokenType::In => 'in',
                    TokenType::Contains => 'contains',
                    TokenType::StartsWith => 'starts_with',
                    TokenType::EndsWith => 'ends_with',
                    TokenType::Matches => 'matches',
                    default => $op->lexeme,
                };
                $right = $this->parseAdditive();
                $left = $this->registerNode(new BinaryNode($opName, $left, $right));
                continue;
            }

            // Support "not in"
            if ($this->peek()->type === TokenType::Not && $this->peekNext()->type === TokenType::In) {
                $this->advance(); // consume 'not'
                $this->advance(); // consume 'in'
                $right = $this->parseAdditive();
                $left = $this->registerNode(new BinaryNode('not in', $left, $right));
                continue;
            }

            break;
        }

        return $left;
    }

    private function parseAdditive(): NodeInterface
    {
        $left = $this->parseMultiplicative();

        while ($this->peek()->is(TokenType::Plus, TokenType::Minus, TokenType::Tilde)) {
            $op = $this->advance();
            $right = $this->parseMultiplicative();
            $left = $this->registerNode(new BinaryNode($op->lexeme, $left, $right));
        }

        return $left;
    }

    private function parseMultiplicative(): NodeInterface
    {
        $left = $this->parseUnary();

        while ($this->peek()->is(TokenType::Star, TokenType::Slash, TokenType::Percent)) {
            $op = $this->advance();
            $right = $this->parseUnary();
            $left = $this->registerNode(new BinaryNode($op->lexeme, $left, $right));
        }

        return $left;
    }

    private function parseUnary(): NodeInterface
    {
        if ($this->peek()->is(TokenType::Not, TokenType::Minus, TokenType::Plus)) {
            $op = $this->advance();
            $opName = $op->type === TokenType::Not ? '!' : $op->lexeme;
            return $this->descend(function () use ($opName): NodeInterface {
                $operand = $this->parseUnary();
                return $this->registerNode(new UnaryNode($opName, $operand));
            });
        }

        return $this->parsePostfix();
    }

    private function parsePostfix(): NodeInterface
    {
        $expr = $this->parsePrimary();

        while (true) {
            if ($this->peek()->is(TokenType::Dot, TokenType::OptionalDot)) {
                $op = $this->advance();
                $optional = $op->type === TokenType::OptionalDot;
                $propToken = $this->peek();

                if (!$this->isPropertyNameToken($propToken)) {
                    throw new ParseException(
                        sprintf("Expected property name after '%s'.", $op->lexeme),
                        $propToken->offset,
                    );
                }
                $this->advance();

                if ($this->peek()->type === TokenType::LeftParen) {
                    throw new ParseException(
                        sprintf("Direct method calls ('.%s()') are disabled in sandboxed expressions; use registered functions instead.", $propToken->lexeme),
                        $this->peek()->offset,
                    );
                }

                $expr = $this->registerNode(new MemberAccessNode($expr, $propToken->lexeme, $optional));
                continue;
            }

            if ($this->match(TokenType::LeftBracket)) {
                $indexExpr = $this->descend(fn(): NodeInterface => $this->parseTernary());
                $this->consume(TokenType::RightBracket, "Expected closing ']' after index expression.");
                $expr = $this->registerNode(new IndexAccessNode($expr, $indexExpr));
                continue;
            }

            break;
        }

        return $expr;
    }

    private function parsePrimary(): NodeInterface
    {
        $token = $this->peek();

        if ($token->is(TokenType::Number, TokenType::String, TokenType::Boolean, TokenType::Null)) {
            $this->advance();
            /** @var int|float|string|bool|null $val */
            $val = $token->value;
            return $this->registerNode(new LiteralNode($val));
        }

        if ($token->type === TokenType::Identifier) {
            $this->advance();
            $name = (string) $token->value;

            if ($this->match(TokenType::LeftParen)) {
                $args = [];
                if ($this->peek()->type !== TokenType::RightParen) {
                    do {
                        $args[] = $this->descend(fn(): NodeInterface => $this->parseTernary());
                    } while ($this->match(TokenType::Comma));
                }
                $this->consume(TokenType::RightParen, sprintf("Expected ')' after arguments to '%s()'.", $name));
                return $this->registerNode(new FunctionCallNode($name, $args));
            }

            return $this->registerNode(new IdentifierNode($name));
        }

        if ($this->match(TokenType::LeftParen)) {
            $expr = $this->descend(fn(): NodeInterface => $this->parseTernary());
            $this->consume(TokenType::RightParen, "Expected closing ')' for grouped expression.");
            return $expr;
        }

        if ($this->match(TokenType::LeftBracket)) {
            $elements = [];
            if ($this->peek()->type !== TokenType::RightBracket) {
                do {
                    if ($this->peek()->type === TokenType::RightBracket) {
                        break; // tolerate trailing comma in array literals
                    }
                    $elements[] = $this->descend(fn(): NodeInterface => $this->parseTernary());
                } while ($this->match(TokenType::Comma));
            }
            $this->consume(TokenType::RightBracket, "Expected closing ']' after array literal.");
            return $this->registerNode(new ArrayNode($elements));
        }

        throw new ParseException(
            sprintf("Unexpected token '%s'.", $token->lexeme !== '' ? $token->lexeme : $token->type->value),
            $token->offset,
        );
    }

    private function isPropertyNameToken(Token $token): bool
    {
        return $token->is(
            TokenType::Identifier,
            TokenType::In,
            TokenType::Not,
            TokenType::And,
            TokenType::Or,
            TokenType::Contains,
            TokenType::StartsWith,
            TokenType::EndsWith,
            TokenType::Matches,
            TokenType::Boolean,
            TokenType::Null,
        );
    }

    private function peek(): Token
    {
        return $this->tokens[$this->cursor] ?? new Token(TokenType::Eof, null, 0, '');
    }

    private function peekNext(): Token
    {
        return $this->tokens[$this->cursor + 1] ?? new Token(TokenType::Eof, null, 0, '');
    }

    private function advance(): Token
    {
        $tok = $this->peek();
        if ($tok->type !== TokenType::Eof) {
            $this->cursor++;
        }
        return $tok;
    }

    private function match(TokenType ...$types): bool
    {
        if ($this->peek()->is(...$types)) {
            $this->advance();
            return true;
        }
        return false;
    }

    private function consume(TokenType $expected, string $errorMessage): Token
    {
        if ($this->peek()->type === $expected) {
            return $this->advance();
        }
        throw new ParseException($errorMessage, $this->peek()->offset);
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function descend(callable $fn): mixed
    {
        $this->depth++;
        if ($this->depth > $this->maxDepthReached) {
            $this->maxDepthReached = $this->depth;
        }
        if ($this->depth > $this->maxDepth) {
            throw new ComplexityLimitException(
                sprintf('AST nesting depth exceeded maximum allowed depth of %d.', $this->maxDepth)
            );
        }

        try {
            return $fn();
        } finally {
            $this->depth--;
        }
    }

    private function registerNode(NodeInterface $node): NodeInterface
    {
        $this->nodeCount++;
        if ($this->nodeCount > $this->maxNodes) {
            throw new ComplexityLimitException(
                sprintf('Expression AST exceeded maximum allowed node budget of %d.', $this->maxNodes)
            );
        }
        return $node;
    }
}
