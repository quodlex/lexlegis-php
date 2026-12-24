<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Internal\Command\Command;
use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\TestCase;

/**
 * The refusals of the command, called in this process so that its lines are measured.
 * A run of laws needs the Composer root of the child, so ExitCodeTest and the others run it as a process.
 */
final class CommandInProcessTest extends TestCase
{
    private CommandProject $project;
    private string $previous;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
        $this->previous = (string) getcwd();
        chdir($this->project->dir);
    }

    protected function tearDown(): void
    {
        chdir($this->previous);
    }

    public function testAnUnknownOptionIsAUsageError(): void
    {
        $this->assertSame(2, Command::run(['--nope=1']));
        $this->assertSame(2, Command::run(['--law=a', '--law=b']));
    }

    public function testAMissingConfigurationFileStopsTheCommand(): void
    {
        $this->assertSame(2, Command::run(['--configuration=missing.xml']));
    }

    public function testWithoutAnyConfigurationFileTheCommandStops(): void
    {
        unlink("{$this->project->dir}/phpunit.xml");

        $this->assertSame(2, Command::run([]));
    }

    public function testAnUnwritableJsonPathStopsBeforeAnyLawRuns(): void
    {
        $this->assertSame(2, Command::run(['--json=nowhere/report.json']));
    }

    public function testAJsonReportThatCannotBeReplacedStopsTheCommand(): void
    {
        $this->project->law('PassLaw');
        mkdir("{$this->project->dir}/report.json");

        $this->assertSame(2, Command::run(['--json=report.json']));
    }

    /** The child loads this package's own vendor directory here, so it ends at once. That is the case to test. */
    public function testPhpunitThatEndsBeforeTheLawsRanGivesTwo(): void
    {
        $this->project->law('PassLaw');

        $this->assertSame(2, Command::run([]));
        $this->assertFileDoesNotExist("{$this->project->dir}/report.json");
    }

    public function testTheSameHoldsWhenALawIsNamedAndAReportIsAsked(): void
    {
        $this->project->law('PassLaw');

        $this->assertSame(2, Command::run(['--law=pass', '--json=report.json']));
        $this->assertFileDoesNotExist("{$this->project->dir}/report.json");
    }
}
