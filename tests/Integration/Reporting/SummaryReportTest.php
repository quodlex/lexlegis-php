<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\TestCase;

/** RP-2, and RS-1: a passed law has a seed. */
final class SummaryReportTest extends TestCase
{
    public function testEveryLawPassedShowsCountsAndNoClaimOfProof(): void
    {
        $project = new CommandProject();
        $project->law('BetaLaw');
        $project->law('AlphaLaw', directory: 'laws/z');

        [$code, $output, $errors] = $project->run(env: ['LEXLEGIS_SEED' => '7']);

        $this->assertSame(0, $code, $output . $errors);
        $this->assertSame(
            "\nlexlegis report\nalpha: passed, seed 7, runs 2\nbeta: passed, seed 7, runs 2\n\n2 laws: 2 passed, 0 failed. Exit 0.\nNo failure was found.\n",
            CommandProject::report($output),
        );
    }

    public function testAMixedResultCountsBothAndSaysNothingAboutNoFailure(): void
    {
        $project = new CommandProject();
        $project->law('GoodLaw');
        $project->law('BadLaw', 'protected function check(): void { $this->fail("bad"); }');

        [$code, $output, $errors] = $project->run(env: ['LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output . $errors);
        $report = CommandProject::report($output);
        $this->assertStringContainsString("\nbad: failed, seed 7, runs ", $report);
        $this->assertStringContainsString("\ngood: passed, seed 7, runs 2\n\n2 laws: 1 passed, 1 failed. Exit 1.\n", $report);
        $this->assertStringNotContainsString('No failure', $report);
    }

    public function testAPassedLawHasItsSeed(): void
    {
        $project = new CommandProject();
        $project->law('GoodLaw');

        [$code, $output, $errors] = $project->run();

        $this->assertSame(0, $code, $output . $errors);
        $this->assertMatchesRegularExpression('/^good: passed, seed \d+, runs 2$/m', $output);

        preg_match('/good: passed, seed (\d+)/', $output, $first);
        [, $again] = $project->run(env: ['LEXLEGIS_SEED' => $first[1]]);

        $this->assertStringContainsString("good: passed, seed {$first[1]}, runs 2", $again);
        // The private result directory is removed.
        $this->assertSame([], glob("{$project->dir}/tmp/lexlegis-*"));
    }
}
