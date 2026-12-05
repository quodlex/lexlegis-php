<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** RP-1. */
final class FailureReportTest extends TestCase
{
    public function testACheckFailureShowsNameReasonMessageSeedRunsAndNumberedSteps(): void
    {
        $output = $this->report('check');

        $this->assertStringContainsString('Law report failed (reason: check): rule broken', $output);
        $this->assertMatchesRegularExpression('/\nseed: 7\nruns: [1-9]\d*\nreplay: LEXLEGIS_SEED=7\nsteps:\n  1\. add\(n: 5\)\n/', $output);
        $this->assertStringNotContainsString('thrown at:', $output);
    }

    public function testARejectedStepHasAMark(): void
    {
        $this->assertStringContainsString("steps:\n  1. a() [rejected]\n  2. a()\n", $this->report('rejected'));
    }

    public function testAnErrorShowsItsClassAndWhereItWasThrown(): void
    {
        $output = $this->report('error');

        $this->assertStringContainsString('(reason: error): TypeError: broken call', $output);
        $this->assertMatchesRegularExpression('/\nthrown at: .*ReportLaw\.php:\d+\n/', $output);
    }

    public function testAVacuousLawNamesEachActionAndShowsNoSteps(): void
    {
        $output = $this->report('vacuous');

        $this->assertStringContainsString('(reason: vacuous): no call was accepted: refused was always rejected, for example by DomainException; hid\u001bden was never available', $output);
        $this->assertStringContainsString('replay: LEXLEGIS_SEED=7', $output);
        $this->assertStringNotContainsString('steps:', $output);
    }

    public function testAGivenThatThrowsSaysThatNoStepRan(): void
    {
        $output = $this->report('given-throws');

        $this->assertStringContainsString('(reason: error): RuntimeException: setup broke', $output);
        $this->assertStringContainsString('steps: none (no step ran)', $output);
    }

    #[TestWith(['check', ['(reason: check): rule broken', "steps:\n    1. add(n: 5)\n"]])]
    #[TestWith(['rejected', ["steps:\n    1. a() [rejected]\n    2. a()\n"]])]
    #[TestWith(['error', ['(reason: error): TypeError: broken call', 'ReportLaw.php:']])]
    #[TestWith(['vacuous', ['(reason: vacuous): no call was accepted: refused was always rejected']])]
    #[TestWith(['given-throws', ['(reason: error): RuntimeException: setup broke', 'steps: none (no step ran)']])]
    public function testTheCommandShowsTheFailureInItsOwnReport(string $scenario, array $contents): void
    {
        $project = new CommandProject();
        $project->fixture('ReportLaw');

        [$code, $output, $errors] = $project->run(env: ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output . $errors);
        $report = CommandProject::report($output);
        foreach (['report: failed, seed 7, runs ', 'replay: LEXLEGIS_SEED=7', ...$contents] as $content) {
            $this->assertStringContainsString($content, $report);
        }
        // A thrown error, also from given(), shows where.
        $this->assertSame(in_array($scenario, ['error', 'given-throws'], true), str_contains($report, 'thrown at:'));
        $this->assertSame($scenario !== 'vacuous', str_contains($report, 'steps:'));
    }

    private function report(string $scenario): string
    {
        [$code, $output] = LawProcess::run('ReportLaw', ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output);

        return $output;
    }
}
