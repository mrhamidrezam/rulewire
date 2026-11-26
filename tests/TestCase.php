<?php

declare(strict_types=1);

abstract class TestCase
{
    private int $assertions = 0;

    public function getAssertionsCount(): int
    {
        return $this->assertions;
    }

    protected function assertTrue(bool $condition, string $message = 'Expected true, got false.'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new AssertionError($message);
        }
    }

    protected function assertFalse(bool $condition, string $message = 'Expected false, got true.'): void
    {
        $this->assertions++;
        if ($condition) {
            throw new AssertionError($message);
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $msg = $message ?: sprintf(
                'Failed asserting that %s === expected %s.',
                var_export($actual, true),
                var_export($expected, true)
            );
            throw new AssertionError($msg);
        }
    }

    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            $msg = $message ?: sprintf("Failed asserting that output contains '%s'.", $needle);
            throw new AssertionError($msg);
        }
    }

    /**
     * @param class-string<Throwable> $exceptionClass
     */
    protected function assertThrows(string $exceptionClass, callable $fn, string $message = ''): void
    {
        $this->assertions++;
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            throw new AssertionError(sprintf(
                'Expected exception %s, got %s: %s',
                $exceptionClass,
                $e::class,
                $e->getMessage()
            ));
        }

        throw new AssertionError($message ?: sprintf('Expected exception %s was not thrown.', $exceptionClass));
    }
}
