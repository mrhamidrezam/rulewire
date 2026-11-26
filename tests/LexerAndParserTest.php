<?php

declare(strict_types=1);

use RuleWire\Exceptions\LexerException;
use RuleWire\Exceptions\ParseException;
use RuleWire\Lexer\Lexer;
use RuleWire\Lexer\TokenType;
use RuleWire\Parser\Parser;

final class LexerAndParserTest extends TestCase
{
    public function testTokenizesNumbersWithUnderscoresAndExponents(): void
    {
        $tokens = (new Lexer())->tokenize('500_000 + 1.5e2');
        $this->assertSame(TokenType::Number, $tokens[0]->type);
        $this->assertSame(500000, $tokens[0]->value);
        $this->assertSame(TokenType::Plus, $tokens[1]->type);
        $this->assertSame(TokenType::Number, $tokens[2]->type);
        $this->assertSame(150.0, $tokens[2]->value);
    }

    public function testTokenizesEscapedStrings(): void
    {
        $tokens = (new Lexer())->tokenize("'it\\'s\\nline2'");
        $this->assertSame(TokenType::String, $tokens[0]->type);
        $this->assertSame("it's\nline2", $tokens[0]->value);
    }

    public function testRejectsSingleEquals(): void
    {
        $this->assertThrows(LexerException::class, static function (): void {
            (new Lexer())->tokenize('a = 1');
        });
    }

    public function testRejectsUnterminatedString(): void
    {
        $this->assertThrows(LexerException::class, static function (): void {
            (new Lexer())->tokenize('"unclosed');
        });
    }

    public function testRejectsEmptyExpression(): void
    {
        $this->assertThrows(ParseException::class, static function (): void {
            $tokens = (new Lexer())->tokenize('   ');
            (new Parser())->parse($tokens);
        });
    }

    public function testParsesOperatorPrecedenceAndParentheses(): void
    {
        $tokens = (new Lexer())->tokenize('1 + 2 * 3 == 7');
        $parsed = (new Parser())->parse($tokens);
        $this->assertSame('==', $parsed->ast->label());
        $this->assertTrue($parsed->nodeCount >= 5);
    }

    public function testAllowsKeywordNamedPropertiesAfterDot(): void
    {
        $tokens = (new Lexer())->tokenize('filter.contains == true && plan.in != null');
        $parsed = (new Parser())->parse($tokens);
        $this->assertSame('&&', $parsed->ast->label());
    }
}
