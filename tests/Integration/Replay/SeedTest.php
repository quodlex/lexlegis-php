<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Replay;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SeedTest extends TestCase
{
    public function testEachExecutionPicksItsOwnSeed(): void
    {
        $seeds = [];

        for ($i = 0; $i < 3; $i++) {
            [, $output] = LawProcess::run('ScenarioLaw', ['SCENARIO' => 'check-after-setup']);
            preg_match('/seed: (\d+)/', $output, $match);
            $seeds[] = $match[1] ?? null;
        }

        $this->assertNotContains(null, $seeds);
        $this->assertGreaterThan(1, count(array_unique($seeds)));
    }

    #[TestWith(['-1'])]
    #[TestWith(['1.5'])]
    #[TestWith(['abc'])]
    #[TestWith(['9223372036854775808'])]
    public function testABadSeedStops(string $seed): void
    {
        [$code, $output] = LawProcess::run('ScenarioLaw', ['SCENARIO' => 'orders', 'LEXLEGIS_SEED' => $seed]);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('LEXLEGIS_SEED must be a whole number', $output);
    }
}
