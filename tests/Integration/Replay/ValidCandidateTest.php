<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

/** RS-5. */
final class ValidCandidateTest extends ShrinkTestCase
{
    public function testChoicesReplayByPositionWhenIdsDiffer(): void
    {
        $shape = static fn (string $steps) => preg_replace('/id-[0-9a-f]+/', 'ID', $steps);

        $steps = $this->failing('random-ids')[1];

        $this->assertSame('make() make() use(id: "ID")', $shape($steps));
        $this->assertSame($shape($steps), $shape($this->failing('random-ids')[1]));
    }
}
