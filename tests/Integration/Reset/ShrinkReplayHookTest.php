<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reset;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

/** HR-3, and the shrinking cases of HR-5 and HR-6. */
final class ShrinkReplayHookTest extends TestCase
{
    private function law(string $scenario): string
    {
        [$code, $output] = LawProcess::run('ShrinkLaw', ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);
        $this->assertNotSame(0, $code, $output);

        return $output;
    }

    public function testBothHooksSurroundEveryRunOfShrinking(): void
    {
        $output = $this->law('two-steps');

        preg_match('/(?:B;(?:CALL=\w+;)*A;)+/', $output, $match);
        // Every B and A is inside this one unbroken chain of hook pairs.
        $this->assertSame(substr_count($output, 'B;'), substr_count($match[0], 'B;'));
        $this->assertSame(substr_count($output, 'B;'), substr_count($output, 'A;'));
    }

    public function testAHookFailureStopsShrinkingAndKeepsTheFailure(): void
    {
        $output = $this->law('hook-in-shrink');

        $this->assertStringContainsString('afterRun() threw RuntimeException: hook broke', $output);
        $this->assertStringContainsString('Shrinking stopped. The failure it worked on (reason: error): LogicException: planned', $output);
        $this->assertStringContainsString('seed: 1', $output);
    }
}
