<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

use PHPUnit\Framework\Attributes\TestWith;

/** RS-3. */
final class ShrinkSequenceTest extends ShrinkTestCase
{
    #[TestWith(['one-step', 'break()'])]
    #[TestWith(['two-steps', 'open() break()'])]
    public function testOnlyTheStepsThatMatterAreReported(string $scenario, string $steps): void
    {
        $this->assertSame($steps, $this->failing($scenario)[1]);
    }

    public function testAConfigurationErrorInShrinkingKeepsTheFoundFailure(): void
    {
        [$output, $steps] = $this->failing('config-in-shrink');

        $this->assertStringContainsString('actions() returned other inputs', $output);
        $this->assertStringContainsString('Shrinking stopped. The failure it worked on (reason: error): LogicException: planned', $output);
        $this->assertStringContainsString('seed: 1', $output);
        $this->assertSame('break()', $steps);
    }
}
