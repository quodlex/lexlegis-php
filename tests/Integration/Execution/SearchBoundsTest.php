<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Execution;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** SE-8. */
final class SearchBoundsTest extends TestCase
{
    #[TestWith([2, 0])]
    #[TestWith([20, 1])]
    public function testAFailureAtStepThreeNeedsThreeActions(int $maxActions, int $exit): void
    {
        $project = new CommandProject();
        $project->law('ThirdStepLaw', "private int \$calls = 0;
            private function call(): void { \$this->calls++; }
            protected function check(): void { \$this->assertLessThan(3, \$this->calls); }
            protected function maxActions(): int { return $maxActions; }");

        [$code, $output, $errors] = $project->run(env: ['LEXLEGIS_SEED' => '1']);

        $this->assertSame($exit, $code, $output . $errors);
    }

    public function testTheGuideStatesTheBounds(): void
    {
        $guide = file_get_contents(dirname(__DIR__, 3) . '/doc/guide/laws.md');

        foreach (['| `runs()` | 500 |', '| `maxActions()` | 20 |', 'Override a method', 'A run ends early', 'not proof',
            'When a pass can mislead', '`maxActions()` returns 2', 'third call'] as $statement) {
            $this->assertStringContainsString($statement, $guide);
        }
    }
}
