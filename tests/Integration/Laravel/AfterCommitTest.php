<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

/** LV-6: commit, rollback, no transaction and a sync job that waits for commit. */
final class AfterCommitTest extends TestCase
{
    public function testAfterCommitWorkRunsAsInTheApplication(): void
    {
        // A passed law also means that each action ran: otherwise it fails as vacuous.
        [$code, $output] = LawProcess::run('AfterCommitLaw', ['LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
    }
}
