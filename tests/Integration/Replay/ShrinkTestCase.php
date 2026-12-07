<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

abstract class ShrinkTestCase extends TestCase
{
    /** @return array{0: string, 1: string} the whole output, and the reported steps joined by spaces */
    protected function failing(string $scenario, string $seed = '1'): array
    {
        [$code, $output] = LawProcess::run('ShrinkLaw', ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => $seed]);

        $this->assertNotSame(0, $code, $output);
        $this->assertSame(1, preg_match('/^steps:\n((?:  .*\n)+)/m', $output, $match), $output);

        return [$output, implode(' ', preg_replace('/^\s*\d+\. /', '', explode("\n", rtrim($match[1]))))];
    }
}
