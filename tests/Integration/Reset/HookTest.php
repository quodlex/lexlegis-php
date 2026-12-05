<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reset;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** HR-1, HR-2, HR-4 to HR-6. */
final class HookTest extends TestCase
{
    private function law(string $scenario = ''): array
    {
        return LawProcess::run('ResetLaw', ['SCENARIO' => $scenario ?: 'none', 'LEXLEGIS_SEED' => '1']);
    }

    public function testBothHooksSurroundEveryRun(): void
    {
        [$code, $output] = $this->law();

        $this->assertSame(0, $code, $output);
        // The setup that reads the declarations, then two runs.
        $this->assertStringContainsString('BGABGCSCABGCSCA', $output);
    }

    #[TestWith(['failed-check', 'BGCA', '(reason: check): rule broken'])]
    #[TestWith(['throw-S', 'BGCSA', '(reason: error): RuntimeException: S broke'])]
    #[TestWith(['throw-G', 'BGA', '(reason: error): RuntimeException: G broke'])]
    public function testAfterRunRunsWhenARunFails(string $scenario, string $calls, string $message): void
    {
        [$code, $output] = $this->law($scenario);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString($calls, $output);
        $this->assertStringContainsString($message, $output);
    }

    /** HR-1 and HR-7. */
    public function testHooksUndoTheirRowsAndNothingElse(): void
    {
        $env = ['LEXLEGIS_SEED' => '1'];
        foreach (['MAIN', 'OTHER', 'REMAINS_FILE'] as $name) {
            $env[$name] = sys_get_temp_dir() . "/lexlegis-remains-$name";
            @unlink($env[$name]);
        }
        foreach (['MAIN', 'OTHER'] as $name) {
            (new \PDO("sqlite:{$env[$name]}"))->exec('create table entries (amount int)');
        }

        [$code, $output] = LawProcess::run('RemainsLaw', $env);

        $this->assertSame(0, $code, $output);
        // The setup run, then three runs of one action each.
        $this->assertStringContainsString('SEEN=0,0,0,0;SEEN=0,0,0,0;SEEN=1,1,1,0;SEEN=2,2,2,0;', $output);
        $this->assertSame(0, (int) (new \PDO("sqlite:{$env['MAIN']}"))->query('select count(*) from entries')->fetchColumn());
    }

    public function testAFailedAfterRunStartsNoFurtherRun(): void
    {
        [$code, $output] = $this->law('throw-A,in-run');

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('afterRun() threw RuntimeException: A broke (run 1)', $output);
        $this->assertSame(2, substr_count($output, 'BG'), $output);
    }

    #[TestWith(['throw-B,rejected', 'beforeRun() threw RuntimeException: B broke'])]
    #[TestWith(['assert-in-hook', 'beforeRun() threw PHPUnit\\Framework\\AssertionFailedError: in hook'])]
    public function testARejectionOrAnAssertionInAHookIsAHookFailure(string $scenario, string $message): void
    {
        [$code, $output] = $this->law($scenario);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString($message, $output);
    }

    public function testAFailedBeforeRunSkipsSetupAndStillCallsAfterRun(): void
    {
        [$code, $output] = $this->law('throw-B');

        $this->assertNotSame(0, $code);
        // Once: no other run starts.
        $this->assertSame(1, substr_count($output, 'BA'), $output);
        $this->assertStringNotContainsString('BG', $output);
        $this->assertStringContainsString('Law reset stopped: beforeRun() threw RuntimeException: B broke (setup run)', $output);
    }

    public function testBothHookErrorsAreShownInOrder(): void
    {
        [, $output] = $this->law('throw-B,throw-A');

        $this->assertMatchesRegularExpression('/beforeRun\(\) threw .*B broke\nafterRun\(\) threw .*A broke/', $output);
    }

    public function testAHookFailureKeepsTheRunFailureAndSeed(): void
    {
        [, $output] = $this->law('failed-check,throw-A');

        $this->assertStringContainsString('afterRun() threw RuntimeException: A broke', $output);
        $this->assertStringContainsString('The run had also failed (reason: check): rule broken', $output);
        $this->assertStringContainsString('seed: 1', $output);
    }

    public function testASkipInAHookIsAHookFailure(): void
    {
        [$code, $output] = $this->law('skip-in-hook');

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('beforeRun() threw', $output);
    }

    public function testAResetCanComeFromABaseClassAndATrait(): void
    {
        [$code, $output] = LawProcess::run('SharedResetLaw');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('base;own;trait;', $output);
    }

    public function testALaterLawDoesNotRunAfterAStop(): void
    {
        [$code, $output] = LawProcess::run('stop/');

        $this->assertNotSame(0, $code);
        $this->assertSame(1, substr_count($output, '-ran;'), $output);
        $this->assertStringContainsString('did not run, because of an earlier stop', $output);
    }
}
