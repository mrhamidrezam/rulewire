<?php

declare(strict_types=1);

namespace RuleWire\Lexer;

enum TokenType: string
{
    case Identifier = 'IDENTIFIER';
    case Number = 'NUMBER';
    case String = 'STRING';
    case Boolean = 'BOOLEAN';
    case Null = 'NULL';

    // Punctuation & Grouping
    case LeftParen = 'LPAREN';
    case RightParen = 'RPAREN';
    case LeftBracket = 'LBRACKET';
    case RightBracket = 'RBRACKET';
    case Comma = 'COMMA';
    case Dot = 'DOT';
    case OptionalDot = 'OPTIONAL_DOT';
    case Question = 'QUESTION';
    case Colon = 'COLON';

    // Arithmetic & Concat
    case Plus = 'PLUS';
    case Minus = 'MINUS';
    case Star = 'STAR';
    case Slash = 'SLASH';
    case Percent = 'PERCENT';
    case Tilde = 'TILDE';

    // Comparison & Equality
    case Equal = 'EQ';
    case StrictEqual = 'STRICT_EQ';
    case NotEqual = 'NEQ';
    case StrictNotEqual = 'STRICT_NEQ';
    case Less = 'LT';
    case LessEqual = 'LTE';
    case Greater = 'GT';
    case GreaterEqual = 'GTE';

    // Logical & Null Coalesce
    case And = 'AND';
    case Or = 'OR';
    case Not = 'NOT';
    case NullCoalesce = 'NULL_COALESCE';

    // Word Operators
    case In = 'IN';
    case Contains = 'CONTAINS';
    case StartsWith = 'STARTS_WITH';
    case EndsWith = 'ENDS_WITH';
    case Matches = 'MATCHES';

    case Eof = 'EOF';
}
