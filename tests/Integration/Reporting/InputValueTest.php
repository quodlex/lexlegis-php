<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

/** RP-6. */
final class InputValueTest extends TestCase
{
    public function testNoValueNameOrMessageCanBreakTheReport(): void
    {
        $output = $this->report('values');

        // No __toString() call, and the array as the library passed it.
        $this->assertStringContainsString("  1. send\\u001b[2J(object: \"object(class@anonymous)\", bytes: \"a\u{FFFD}\\u001b\", list: [1])\n", $output);
        $this->assertStringContainsString("(reason: check): first\\u001b]0;x\\u0007\nsecond", $output);
        $this->assertStringNotContainsString("\e", $output);
    }

    public function testBothReportsOfTheCommandShowTheSameValues(): void
    {
        $project = new CommandProject();
        $project->fixture('ReportLaw');

        [$code, $output, $errors] = $project->run(['--json=report.json'], ['SCENARIO' => 'values', 'LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output . $errors);
        $report = CommandProject::report($output);
        $this->assertStringContainsString("1. send\\u001b[2J(object: \"object(class@anonymous)\", bytes: \"a\u{FFFD}\\u001b\", list: [1])\n", $report);
        $this->assertStringContainsString("(reason: check): first\\u001b]0;x\\u0007\n  second", $report);
        $this->assertStringNotContainsString("\e", $report);

        $json = file_get_contents("{$project->dir}/report.json");
        $this->assertStringNotContainsString("\e", $json);
        $law = json_decode($json, true)['laws'][0];
        $this->assertSame(
            ['action' => "send\e[2J", 'input' => ['object' => 'object(class@anonymous)', 'bytes' => "a\u{FFFD}\e", 'list' => [1]], 'rejected' => false],
            $law['steps'][0],
        );
        $this->assertStringStartsWith("first\e]0;x\x07\nsecond", $law['message']);
    }

    private function report(string $scenario): string
    {
        [$code, $output] = LawProcess::run('ReportLaw', ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output);

        return $output;
    }
}
