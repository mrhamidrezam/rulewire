<div align="center">

# ⚡ RuleWire

**Zero-dependency sandboxed expression language compiler, AST explainability engine, priority Policy RuleSet evaluator, and visual decision-tree exporter for PHP 8.4+.**

[![CI](https://github.com/mrhamidrezam/rulewire/actions/workflows/ci.yml/badge.svg)](https://github.com/mrhamidrezam/rulewire/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/badge/php-%5E8.4-777bb4.svg?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Zero Dependencies](https://img.shields.io/badge/dependencies-0-success.svg?style=flat-square)](composer.json)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)

[Architecture](#-architecture) • [Why RuleWire](#-why-rulewire) • [Quick Start](#-quick-start) • [Language Syntax](#-language-syntax) • [Explainability Trace](#-explainability--mermaid-export) • [Policy RuleSets](#-policy-engine--rulesets) • [CLI Tool](#-cli-tool) • [Testing](#-running-tests)

</div>

---

## 💡 Why RuleWire?

Modern backends routinely evaluate user-authored or dynamic rules for **feature flags, ABAC/RBAC authorization, dynamic pricing, webhook routing, and alerting thresholds**. Passing expressions to PHP `eval()` opens an immediate Remote Code Execution (RCE) hole, while heavy libraries either lack security bounds or fail silently without explaining *why* a rule rejected a request.

**RuleWire** solves this with clean, strict PHP 8.4+ primitives and zero third-party packages:

1. **Strict Sandbox (Zero `eval()`)**: Recursive-descent AST parser with explicit function allowlisting; object method calls (`obj.method()`) are syntactically rejected, and private properties are inaccessible.
2. **DoS & ReDoS Defense**: Enforces configurable `maxLength` (4096 B), `maxDepth` (64), and `maxNodes` (512) budgets plus PCRE backtrack limits (`10,000`) on `matches`.
3. **AST Explainability (`evaluateWithTrace`)**: Captures every sub-expression's evaluated value, marks short-circuited branches (`[SKIPPED]`), and exports live color-coded Mermaid flowcharts.
4. **Modern PHP 8.4+ Core**: Built with strict typing (`declare(strict_types=1);`), backed enums, asymmetric visibility (`public private(set)`), property hooks, and `array_any` / `array_all` / `array_find`.
5. **Static Dependency Extraction**: Inspect `$compiled->variables` and `$compiled->functions` *before* runtime so you can validate rule editors or pre-fetch only required database fields.

---

## 🏗 Architecture

```mermaid
flowchart LR
    classDef stage fill:#0f172a,stroke:#38bdf8,stroke-width:2px,color:#f8fafc;
    classDef out fill:#064e3b,stroke:#10b981,stroke-width:2px,color:#ecfdf5;

    Expr["Raw Expression"] --> Lexer["Lexer (Tokens)"]:::stage
    Lexer --> Parser["Recursive-Descent Parser<br/>(Depth & Node Budgets)"]:::stage
    Parser --> Compiled["CompiledRule<br/>(Cached AST + Vars)"]:::stage
    Compiled --> Eval["Sandboxed Evaluator<br/>(+ VariableResolver & Registry)"]:::stage
    Eval --> Result["EvaluationResult + TraceNode"]:::out
    Compiled --> RuleSet["Policy RuleSet Engine<br/>(First / All / Any / Collect)"]:::out
    Result --> Export["Mermaid / DOT Exporters"]:::out
```

---

## 📦 Installation

```bash
composer require mrhamidrezam/rulewire
```

Or include the zero-dependency PSR-4 autoloader directly:

```php
require_once '/path/to/rulewire/src/autoload.php';
```

---

## 🚀 Quick Start

```php
<?php

use RuleWire\RuleWire;

$engine = RuleWire::create();

$expr = "user.tier in ['pro', 'enterprise'] && order.total >= 500_000 && !order.refunded";

// 1. Static validation & variable discovery
$compiled = $engine->validate($expr);
// $compiled->variables => ['order.refunded', 'order.total', 'user.tier']

// 2. Fast-path evaluation across many payloads
$eligible = $compiled->matches([
    'user'  => ['tier' => 'pro'],
    'order' => ['total' => 750_000, 'refunded' => false],
]); // true

// 3. Ternary & null-safe optional chaining
$discount = $engine->evaluate(
    "order?.coupon?.rate ?? (user.tier == 'pro' ? 0.10 : 0.0)",
    ['user' => ['tier' => 'pro'], 'order' => null]
); // 0.10
```

---

## 🔤 Language Syntax

| Category | Operators & Features | Examples |
| :--- | :--- | :--- |
| **Literals** | Int (`500_000`), Float (`1.5e2`), String, Bool, `null`, Lists | `['admin', 'editor']`, `1_000` |
| **Navigation** | Dot-path, bracket indexing, optional chaining | `order.items[0].price`, `headers['x-key']`, `user?.plan` |
| **Arithmetic** | `+`, `-`, `*`, `/`, `%`, unary `-` / `+` | `(price * qty) - discount` |
| **String Concat** | `~` (type-safe concatenation) | `'user:' ~ actor.id` |
| **Comparisons** | `==`, `!=`, `===`, `!==`, `<`, `<=`, `>`, `>=` | `actor.tier.value === 'pro'` |
| **Logical** | `&&` / `and`, `\|\|` / `or`, `!` / `not` (short-circuiting) | `!actor.suspended && (a \|\| b)` |
| **Matching** | `in`, `not in`, `contains`, `starts_with`, `ends_with`, `matches` | `email matches '/^dev@acme\.io$/'` |
| **Conditionals** | Ternary `?:`, Null-coalesce `??` | `user?.name ?? 'Guest'` |
| **Built-in Functions** | `len`, `lower`, `upper`, `trim`, `abs`, `min`, `max`, `round`, `floor`, `ceil`, `contains`, `starts_with`, `ends_with`, `in_range`, `has_key`, `intersects`, `subset`, `coalesce` | `intersects(actor.roles, ['admin', 'ops'])` |

You can also register custom domain functions safely:

```php
$engine->registerFunction(
    'is_work_email',
    static fn(string $email): bool => !str_ends_with($email, '@gmail.com'),
);
```

---

## 🔍 Explainability & Mermaid Export

When debugging why an access check or pricing rule failed, call `evaluateWithTrace()`:

```php
$compiled = $engine->compile("env == 'prod' && (error_rate > 0.05 || latency_p99 >= 300)");
$result = $compiled->evaluateWithTrace([
    'env'         => 'staging',
    'error_rate'  => 0.12,
    'latency_p99' => 410,
]);

echo $result->formatTrace();       // Human-readable subtree with [SKIPPED] markers
echo $compiled->toMermaid($result); // Emerald=passed, Crimson=failed, Gray=short-circuited
echo $compiled->toDot('AlertRule');
```

Sample `formatTrace()` output showing real short-circuit skip behavior:

```text
&& => false
└─ == => false
  └─ env => 'staging'
  └─ 'prod' => 'prod'
└─ || [SKIPPED]
  └─ > [SKIPPED]
  ...
```

---

## 🛡️ Policy Engine & RuleSets

Compose priority-ordered rules in code or declarative JSON (`examples/policy.json`) with four evaluation strategies (`RuleStrategy::FirstMatch`, `AllMatch`, `AnyMatch`, `CollectAll`). Explicit `deny` rules override `allow` rules safely:

```php
use RuleWire\Policy\RuleSet;

$policy = RuleSet::fromJson(file_get_contents('examples/policy.json'));
$decision = $policy->evaluate([
    'actor'    => ['id' => 42, 'role' => 'editor', 'suspended' => false],
    'resource' => ['owner_id' => 42, 'locked' => false],
]);

if ($decision->allowed) {
    echo "Granted by: " . $decision->winningRule?->id;
}
```

---

## 🖥 CLI Tool

RuleWire ships with an executable CLI (`bin/rulewire`) for checking, evaluating, tracing, and visualizing policies directly in CI pipelines or shell scripts:

```bash
# Validate syntax and extract variable dependencies
php bin/rulewire check "actor.role == 'admin' && !actor.suspended" --json

# Evaluate expression with JSON context (also supports --context-file=ctx.json)
php bin/rulewire eval "order.total >= 500_000 && tier in ['gold', 'platinum']" --context='{"order":{"total":750000},"tier":"gold"}'

# Print detailed AST explainability tree
php bin/rulewire trace "actor.id == 7 && (actor.role == 'admin' || resource.owner_id == 7)" --context='{"actor":{"id":7,"role":"member"},"resource":{"owner_id":7}}'

# Run a declarative JSON Policy RuleSet
php bin/rulewire run examples/policy.json --context='{"actor":{"id":7,"role":"editor","suspended":false},"resource":{"owner_id":7,"locked":false}}'

# Generate live trace-annotated Mermaid diagram
php bin/rulewire mermaid "env == 'prod' && latency > 200" --context='{"env":"staging","latency":350}'
```

---

## 🧪 Running Tests

Run the entire zero-dependency unit and CLI test suite on PHP 8.4+:

```bash
php tests/run.php
```

---

## 📄 License

MIT License © 2026 [Hamidreza Moghaddam Kohi](https://hamidrezamoghaddam.ir). See [LICENSE](LICENSE) for full terms.
