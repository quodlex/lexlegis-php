<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Tests\Integration\LawProcess;
use PDO;
use PHPUnit\Framework\TestCase;

/** LV-7. */
final class FactoryTest extends TestCase
{
    private PDO $pdo;

    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'lexlegis-factory');
        $this->pdo = new PDO("sqlite:{$this->file}");
        $this->pdo->exec('create table people (id integer primary key, name text, code int)');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testFactoriesCreateRowsThatAreRolledBackAndUniqueValuesStartAgain(): void
    {
        [$code, $output] = $this->law();

        $this->assertSame(0, $code, $output);
        $this->assertSame(0, (int) $this->pdo->query('select count(*) from people')->fetchColumn());
        // Runs get different data.
        $this->assertGreaterThan(20, count(array_unique($this->lines('DATA', $output))), $output);
    }

    public function testShrinkingAndReplayKeepTheFakeDataOfTheFailedRun(): void
    {
        [$code, $output] = $this->law(['SCENARIO' => 'fail']);

        $this->assertNotSame(0, $code, $output);
        $this->assertStringNotContainsString('did not repeat', $output);
        [$search, $shrinking] = explode('FAILED;', $output, 2);
        $failed = $this->lines('DATA', $search);
        $failed = end($failed);
        $shrunk = $this->lines('DATA', $shrinking);
        $this->assertNotEmpty($shrunk, $output);
        $this->assertSame([$failed], array_values(array_unique($shrunk)), $output);
        $this->assertStringContainsString('unlucky ' . substr($failed, 5, -1), $output);

        [, $replay] = $this->law(['SCENARIO' => 'fail']);

        $this->assertSame($this->lines('DATA|STEP', $output), $this->lines('DATA|STEP', $replay));
    }

    public function testFactoriesDoNotChangeTheActionSequence(): void
    {
        [, $with] = $this->law();
        [$code, $without] = $this->law(['NO_FACTORY' => '1']);

        $this->assertSame(0, $code, $without);
        $this->assertSame([], $this->lines('DATA', $without));
        $this->assertNotEmpty($this->lines('STEP', $with));
        $this->assertSame($this->lines('STEP', $with), $this->lines('STEP', $without));
    }

    /** @return array{0: int, 1: string} */
    private function law(array $env = []): array
    {
        return LawProcess::run('FactoryLaw', $env + ['DB_DATABASE' => $this->file, 'LEXLEGIS_SEED' => '1']);
    }

    /** @return list<string> */
    private function lines(string $kind, string $output): array
    {
        preg_match_all("/^(?:$kind):.*;$/m", $output, $matches);

        return $matches[0];
    }
}
