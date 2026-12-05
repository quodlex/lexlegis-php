<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

/** RS-6. */
final class NotRepeatedTest extends ShrinkTestCase
{
    public function testAFailureThatHappensOnceStillFailsTheLaw(): void
    {
        [$output, $steps] = $this->failing('once');

        $this->assertStringContainsString('The failure did not repeat', $output);
        $this->assertSame('a()', $steps);
    }
}
