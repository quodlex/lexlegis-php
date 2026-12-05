<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

final class FreshApplicationTest extends TestCase
{
    public function testEachRunStartsFromANewApplicationAndLawObject(): void
    {
        [$code, $output] = LawProcess::run('FreshApplicationLaw');

        $this->assertSame(0, $code, $output);
    }

    public function testShrinkingAndReplayAlsoStartEachRunFresh(): void
    {
        foreach (['first execution', 'replay'] as $execution) {
            [$code, $output] = LawProcess::run('FreshApplicationLaw', ['SCENARIO' => 'shrink', 'LEXLEGIS_SEED' => '1']);

            $this->assertNotSame(0, $code, $execution);
            $this->assertStringContainsString("steps:\n  1. break()\n", $output, $execution);
            // The setup run, the failed run, the repeat and at least one candidate.
            $this->assertGreaterThanOrEqual(4, substr_count($output, 'RUN;'), $execution);
            $this->assertStringNotContainsString('LEAK', $output, $execution);
        }
    }

    public function testAFailedRunStillDiscardsItsApplicationCleanly(): void
    {
        [$code, $output] = LawProcess::run('FreshApplicationLaw', ['FAIL_ON_RUN' => '2']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('planned failure', $output);
        $this->assertStringNotContainsString('error handlers', $output);
    }
}
