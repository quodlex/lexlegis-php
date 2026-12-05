<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

use PHPUnit\Framework\Attributes\TestWith;

/** RS-4. */
final class ShrinkValuesTest extends ShrinkTestCase
{
    #[TestWith(['positive', 'add(n: 10)'])]
    #[TestWith(['negative', 'add(n: -10)'])]
    #[TestWith(['smallest', 'a(b: false, s: "", c: "p")'])]
    public function testTheSmallestFailingInputsAreReported(string $scenario, string $steps): void
    {
        $this->assertSame($steps, $this->failing($scenario)[1]);
    }
}
