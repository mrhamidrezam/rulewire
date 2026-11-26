<?php

declare(strict_types=1);

final class CliTest extends TestCase
{
    /**
     * Execute bin/rulewire safely across Linux, macOS, and Windows using array-mode proc_open.
     *
     * @param list<string> $args
     */
    private function runCli(array $args): string
    {
        $cmd = [PHP_BINARY, __DIR__ . '/../bin/rulewire', ...$args];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = proc_open($cmd, $descriptors, $pipes);
        $this->assertTrue(is_resource($proc), 'Failed to spawn CLI subprocess.');

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($proc);
        if ($exitCode !== 0) {
            throw new AssertionError(sprintf(
                "CLI command failed (exit %d): %s\nStderr: %s\nStdout: %s",
                $exitCode,
                implode(' ', $args),
                $stderr,
                $stdout,
            ));
        }

        return $stdout;
    }

    public function testCliVersionAndCheck(): void
    {
        $ver = $this->runCli(['--version']);
        $this->assertStringContains('RuleWire v0.1.0', $ver);

        $check = $this->runCli(['check', "actor.role == 'admin' && !actor.suspended", '--json']);
        $data = json_decode($check, true);
        $this->assertTrue(is_array($data) && $data['valid'] === true);
        $this->assertSame(['actor.role', 'actor.suspended'], $data['variables']);
    }

    public function testCliEvalTraceAndPolicyRun(): void
    {
        $ctxJson = '{"actor":{"id":7,"role":"editor","suspended":false},"resource":{"owner_id":7,"locked":false}}';

        $evalOut = $this->runCli(['eval', "actor.role == 'editor'", '--context=' . $ctxJson]);
        $this->assertStringContains('Result: true', $evalOut);

        $traceOut = $this->runCli(['trace', "actor.id == 7 && resource.locked == false", '--context=' . $ctxJson]);
        $this->assertStringContains('Outcome: PASS', $traceOut);

        $policyFile = __DIR__ . '/../examples/policy.json';
        $runOut = $this->runCli(['run', $policyFile, '--context=' . $ctxJson, '--json']);
        $data = json_decode($runOut, true);
        $this->assertTrue(is_array($data) && $data['allowed'] === true);
        $this->assertSame('allow-owner-when-unlocked', $data['winningRule']);
    }
}
