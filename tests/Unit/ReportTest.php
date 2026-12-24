<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Command\Report;
use PHPUnit\Framework\TestCase;

/** The text and JSON reports and the safe write of the JSON file. */
final class ReportTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/lexlegis-report-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (array_diff(scandir($this->dir), ['.', '..']) as $name) {
            @unlink("{$this->dir}/$name");
        }
        rmdir($this->dir);
    }

    /** @return list<array<string, mixed>> */
    private function laws(): array
    {
        return [
            ['name' => 'alpha', 'status' => 'passed', 'seed' => 1, 'runs' => 5],
            ['name' => 'beta', 'status' => 'failed', 'seed' => 2, 'runs' => 3, 'reason' => 'assertion', 'message' => 'broken',
                'steps' => [['action' => 'deposit', 'input' => [10], 'rejected' => false], ['action' => 'noop', 'input' => ['k' => 1], 'rejected' => true]]],
        ];
    }

    public function testTextListsEachLawAndTheFailure(): void
    {
        $text = Report::text($this->laws(), 1);

        $this->assertStringContainsString("alpha: passed, seed 1, runs 5\n", $text);
        $this->assertStringContainsString("beta: failed, seed 2, runs 3\n  (reason: assertion): broken", $text);
        $this->assertStringContainsString('2 laws: 1 passed, 1 failed. Exit 1.', $text);
        $this->assertStringNotContainsString('No failure was found.', $text);
    }

    public function testTextSaysNoFailureWasFoundForPassingLaws(): void
    {
        $text = Report::text([$this->laws()[0]], 0);

        $this->assertStringContainsString('1 law: 1 passed, 0 failed. Exit 0.', $text);
        $this->assertStringEndsWith("No failure was found.\n", $text);
    }

    public function testTextOfAnIncompleteExecutionHasNoSummary(): void
    {
        $text = Report::text([$this->laws()[0]], 2);

        $this->assertStringEndsWith("The execution is incomplete.\n", $text);
        $this->assertStringNotContainsString('1 law: 1 passed', $text);
        $this->assertStringNotContainsString('Exit', $text);
    }

    public function testJsonHasTheSpecVersionAndTheStepsOfAFailedLaw(): void
    {
        $json = json_decode(Report::json($this->laws()), true);

        $this->assertSame('0.1', $json['spec']);
        $this->assertSame(['name', 'status', 'seed', 'runs'], array_keys($json['laws'][0]));
        $this->assertSame('assertion', $json['laws'][1]['reason']);
        $this->assertSame('deposit', $json['laws'][1]['steps'][0]['action']);
        $this->assertTrue($json['laws'][1]['steps'][1]['rejected']);
    }

    public function testAListOfInputsBecomesAnObject(): void
    {
        $laws = $this->laws();
        $laws[1]['steps'] = [['action' => 'a', 'input' => [], 'rejected' => false]];

        $this->assertStringContainsString('"input": {}', Report::json($laws));
    }

    public function testWriteCreatesTheReportAndLeavesNoTemporaryFile(): void
    {
        $path = "{$this->dir}/report.json";

        $this->assertTrue(Report::write($path, $this->laws()));
        $this->assertSame(['report.json'], array_values(array_diff(scandir($this->dir), ['.', '..'])));
        $this->assertSame('0.1', json_decode((string) file_get_contents($path), true)['spec']);
    }

    public function testWriteFailsWithoutADirectory(): void
    {
        $this->assertFalse(Report::write("{$this->dir}/missing/report.json", $this->laws()));
    }

    public function testPrepareAcceptsAFreshPath(): void
    {
        $this->assertNull(Report::prepare("{$this->dir}/fresh.json"));
        $this->assertSame([], array_values(array_diff(scandir($this->dir), ['.', '..'])));
    }

    public function testPrepareRemovesAnOldReport(): void
    {
        $path = "{$this->dir}/old.json";
        Report::write($path, $this->laws());

        $this->assertNull(Report::prepare($path));
        $this->assertFileDoesNotExist($path);
    }

    public function testPrepareKeepsAFileThatIsNotAReport(): void
    {
        $path = "{$this->dir}/notes.json";
        file_put_contents($path, '{"other": 1}');

        $this->assertStringContainsString('is not a lexlegis report, so it is kept', (string) Report::prepare($path));
        $this->assertFileExists($path);
    }

    public function testPrepareRefusesAMissingDirectoryAndADirectoryPath(): void
    {
        $this->assertStringContainsString('cannot write the JSON report', (string) Report::prepare("{$this->dir}/missing/report.json"));
        $this->assertStringContainsString('cannot write the JSON report', (string) Report::prepare("{$this->dir}/"));
    }
}
