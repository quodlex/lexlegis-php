<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

use Lexlegis\Tests\Integration\LawProcess;

/** RS-2. */
final class ReplayTest extends ShrinkTestCase
{
    public function testTheSameSeedGivesTheSameRunsAndSteps(): void
    {
        [$first, $steps] = $this->failing('two-steps', '7');
        [$second, $again] = $this->failing('two-steps', '7');

        $this->assertSame($steps, $again);
        // The same calls in the same order, so the same number of runs.
        $trace = static fn (string $output) => preg_match_all('/CALL=\w+;|B;|A;/', $output, $m) ? implode($m[0]) : '';
        $this->assertSame($trace($first), $trace($second));
    }

    public function testEveryLawUsesTheSeedAndKeepsItsStepsAfterAnotherLaw(): void
    {
        [, $both] = LawProcess::run('two/', ['LEXLEGIS_SEED' => '7']);
        [, $alone] = LawProcess::run('two/BTwoLaw.php', ['LEXLEGIS_SEED' => '7']);
        $report = static fn (string $output) => preg_match('/Law b_two failed[\s\S]*?\nsteps:\n(?:  .*\n)+/', $output, $m) ? $m[0] : null;

        $this->assertSame(2, substr_count($both, "\nseed: 7\n"), $both);
        $this->assertNotNull($report($alone), $alone);
        $this->assertSame($report($alone), $report($both));
    }

    public function testAVacuousLawFailsAgainWithItsSeed(): void
    {
        foreach ([1, 2] as $execution) {
            [, $output] = LawProcess::run('ScenarioLaw', ['SCENARIO' => 'always-rejected', 'LEXLEGIS_SEED' => '7']);

            $this->assertStringContainsString('(reason: vacuous)', $output);
        }
    }
}
