<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

/** RS-7. */
final class ShrinkLimitTest extends ShrinkTestCase
{
    public function testShrinkingStartsAtMostOneThousandCandidateRuns(): void
    {
        [$output] = $this->failing('long');

        $this->assertStringContainsString('Shrinking stopped at the limit of 1000 runs.', $output);
        // The setup run, the failing run, one repeat and 1000 candidates.
        $this->assertSame(1003, substr_count($output, 'B;'));
    }
}
