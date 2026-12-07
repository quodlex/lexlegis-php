<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** RP-5. */
final class JsonReportTest extends TestCase
{
    private const OLD = '{"spec": "0.1", "laws": []}';

    private CommandProject $project;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
    }

    #[TestWith(['BalanceNeverNegativeLaw', 'balance_never_negative'])]
    #[TestWith(['LaravelWalletLaw', 'laravel_wallet'])]
    public function testTheWalletReportHasTheSpecificationShapeAndItsSeedRepeatsTheSteps(string $class, string $name): void
    {
        $this->project->fixture($class);

        [$code, $output, $errors] = $this->project->run(['--json=report.json']);
        $this->assertSame(1, $code, $output . $errors);
        $report = $this->json();

        $this->assertSame(['spec', 'laws'], array_keys($report));
        $this->assertSame('0.1', $report['spec']);
        $law = $report['laws'][0];
        $this->assertSame(['name', 'status', 'reason', 'message', 'seed', 'runs', 'steps'], array_keys($law));
        $this->assertSame([$name, 'failed', 'check'], [$law['name'], $law['status'], $law['reason']]);
        $this->assertStringStartsWith('balance is -1', $law['message']);

        $balance = 100;
        foreach ($law['steps'] as $step) {
            $this->assertSame(['action', 'input', 'rejected'], array_keys($step));
            $step['rejected'] || $balance += ($step['action'] === 'deposit' ? 1 : -1) * $step['input']['amount'];
        }
        $this->assertSame(['withdraw', -1], [$step['action'], $balance]);
        $this->assertStringContainsString("$name: failed, seed {$law['seed']}, runs {$law['runs']}\n", $output);

        $this->project->run(['--json=report.json'], ['LEXLEGIS_SEED' => (string) $law['seed']]);
        $this->assertSame($law['steps'], $this->json()['laws'][0]['steps']);
    }

    public function testLawsAreInNameOrderAndAPassedLawHasNoExtraField(): void
    {
        $this->project->law('BetaLaw');
        $this->project->law('AlphaLaw', directory: 'laws/z');

        [$code, $output, $errors] = $this->project->run(['--json=report.json'], ['LEXLEGIS_SEED' => '7']);

        $this->assertSame(0, $code, $output . $errors);
        $this->assertSame(['spec' => '0.1', 'laws' => [
            ['name' => 'alpha', 'status' => 'passed', 'seed' => 7, 'runs' => 2],
            ['name' => 'beta', 'status' => 'passed', 'seed' => 7, 'runs' => 2],
        ]], $this->json());
    }

    public function testAnActionWithNoInputsHasAnEmptyObject(): void
    {
        $this->project->law('BadLaw', 'private bool $called = false; private function call(): void { $this->called = true; }
            protected function check(): void { $this->assertFalse($this->called); }');

        $this->project->run(['--json=report.json']);

        $this->assertStringContainsString('"input": {}', file_get_contents("{$this->project->dir}/report.json"));
    }

    public function testAFailedLawWithNoStepsHasAnEmptyList(): void
    {
        $this->project->law('BadLaw', 'protected function check(): void { $this->fail("bad"); }');

        $this->project->run(['--json=report.json']);

        $this->assertSame([], $this->json()['laws'][0]['steps']);
    }

    public function testWithoutTheOptionNoReportIsWritten(): void
    {
        $this->project->law('GoodLaw');
        $this->project->run();
        $before = scandir($this->project->dir);

        $this->project->run();

        $this->assertSame($before, scandir($this->project->dir));
    }

    public function testAnOldReportIsRemovedBeforeAnyLawRuns(): void
    {
        $this->project->law('GoodLaw', 'protected function given(): void { fwrite(STDOUT, is_file("report.json") ? "OLD-THERE" : "OLD-GONE"); }');
        $this->project->write('report.json', self::OLD);

        [$code, $output] = $this->project->run(['--json=report.json']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('OLD-GONE', $output);
        $this->assertStringNotContainsString('OLD-THERE', $output);
        $this->assertSame('good', $this->json()['laws'][0]['name']);
    }

    #[TestWith(['protected function runs(): int { return 0; }'])]
    #[TestWith(['private function call(): void { $this->markTestSkipped("no"); }'])]
    public function testAnExecutionThatEndsWithTwoLeavesNoReport(string $methods): void
    {
        $this->project->law('WrongLaw', $methods);
        $this->project->write('report.json', self::OLD);

        [$code, $output, $errors] = $this->project->run(['--json=report.json']);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertFileDoesNotExist("{$this->project->dir}/report.json");
    }

    public function testAnEarlyExitTwoAlsoRemovesTheOldReport(): void
    {
        $this->project->write('report.json', self::OLD);

        [$code] = $this->project->run(['--json=report.json', '--configuration=nope.xml']);

        $this->assertSame(2, $code);
        $this->assertFileDoesNotExist("{$this->project->dir}/report.json");
    }

    public function testAUsageErrorChangesNoFile(): void
    {
        $this->project->write('report.json', self::OLD);

        [$code] = $this->project->run(['--json=report.json', '--nope']);

        $this->assertSame(2, $code);
        $this->assertStringEqualsFile("{$this->project->dir}/report.json", self::OLD);
    }

    #[TestWith(['mine'])]
    #[TestWith(['{"spec": "0.1"}'])]
    #[TestWith(['{"spec": "0.1", "laws": [], "name": "mine"}'])]
    #[TestWith(['["spec", "laws"]'])]
    public function testAnotherKindOfFileIsKeptAndNoLawRuns(string $content): void
    {
        $this->project->law('GoodLaw');
        $this->project->write('report.json', $content);

        $this->noLawRuns('--json=report.json', 'not a lexlegis report');

        $this->assertStringEqualsFile("{$this->project->dir}/report.json", $content);
    }

    /** /proc takes no new file, also for root. */
    #[TestWith(['missing/report.json'])]
    #[TestWith(['/proc/report.json'])]
    public function testAMissingOrReadOnlyDirectoryRunsNoLaw(string $path): void
    {
        $this->project->law('GoodLaw');

        $this->noLawRuns("--json=$path", 'cannot write');
    }

    public function testAFailedWriteGivesTwoAndLeavesNoPartialFile(): void
    {
        // A directory at the path makes the last step of the write fail.
        $this->project->law('GoodLaw', 'protected function given(): void { is_dir("out/report.json") || mkdir("out/report.json"); }');
        $this->project->write('out/keep', '');

        [$code, $output, $errors] = $this->project->run(['--json=out/report.json']);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString('cannot write the JSON report', $errors);
        $this->assertStringNotContainsString('Exit 0', $output);
        $this->assertSame(['.', '..', 'keep', 'report.json'], scandir("{$this->project->dir}/out"));
    }

    /** A value can come from an object cast, whose keys start with a NUL byte. */
    public function testItsOwnReportWithSuchKeysIsRemovedAndNoInputIsLost(): void
    {
        $this->project->write('laws/NulLaw.php', <<<'PHP'
            <?php

            final class NulLaw extends Lexlegis\Law
            {
                protected function given(): void {}
                protected function check(): void {}
                protected function runs(): int { return 2; }
                protected function actions(): array
                {
                    return [$this->action('a', ["\0name" => Lexlegis\Gen::choice([["\0key" => 1]])], fn (mixed ...$x) => $this->fail('bad'))];
                }
            }
            PHP);

        foreach ([1, 2] as $run) {
            [$code, $output, $errors] = $this->project->run(['--json=report.json']);
            $this->assertSame(1, $code, $output . $errors);
        }

        $json = file_get_contents("{$this->project->dir}/report.json");
        $this->assertStringContainsString('"\u0000name": {', $json);
        $this->assertStringContainsString('"\u0000key": 1', $json);
    }

    /** Decoding or rendering can need more memory than PHP gives a process by default. */
    #[TestWith(['['])]
    #[TestWith(['{"a": ['])]
    public function testALargeFileOfAnotherKindIsKeptAndNoLawRuns(string $start): void
    {
        $content = $start . str_repeat('{},', 3_000_000) . ($start === '[' ? '{}]' : '{}]}');
        $this->project->law('GoodLaw');
        $this->project->write('report.json', $content);

        $this->noLawRuns('--json=report.json', 'not a lexlegis report');

        $this->assertSame(hash('sha256', $content), hash_file('sha256', "{$this->project->dir}/report.json"));
    }

    public function testAVeryLargeMessageStillGivesBothReports(): void
    {
        $this->project->configure(inside: '<php><ini name="memory_limit" value="1G"/></php>');
        $this->project->law('BadLaw', 'protected function check(): void { $this->fail(str_repeat("x\n", 3_000_000)); }');

        [$code, $output, $errors] = $this->project->run(['--json=report.json']);

        $this->assertSame(1, $code, substr($errors, 0, 500));
        $this->assertStringEndsWith("1 law: 0 passed, 1 failed. Exit 1.\n", $output);
    }

    private function noLawRuns(string $option, string $cause): void
    {
        [$code, $output, $errors] = $this->project->run([$option]);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString($cause, $errors);
        $this->assertSame('', $output);
    }

    private function json(): array
    {
        return json_decode(file_get_contents("{$this->project->dir}/report.json"), true, flags: JSON_THROW_ON_ERROR);
    }
}