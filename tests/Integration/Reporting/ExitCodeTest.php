<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** RP-3. */
final class ExitCodeTest extends TestCase
{
    private CommandProject $project;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
    }

    #[TestWith(['BalanceNeverNegativeLaw', 'balance_never_negative'])]
    #[TestWith(['LaravelWalletLaw', 'laravel_wallet'])]
    public function testTheFaultyWalletGivesOneAndTheCorrectedWalletZero(string $class, string $name): void
    {
        $this->project->fixture($class);

        [$code, $output, $errors] = $this->project->run(env: ['LEXLEGIS_SEED' => '1']);

        $this->assertSame(1, $code, $output . $errors);
        $this->assertStringContainsString("Law $name failed (reason: check): balance is -1", $output);
        $this->assertStringContainsString("$name: failed, seed 1, runs ", $output);
        $this->assertMatchesRegularExpression('/\d+\. withdraw\(amount: \d+\)\n(?! +\d)/', $output);
        $this->assertSame('', $errors);

        [$code, $output, $errors] = $this->project->run(env: ['LEXLEGIS_SEED' => '1', 'WALLET_FIXED' => '1']);

        $this->assertSame(0, $code, $output . $errors);
        $this->assertStringContainsString("$name: passed, seed 1, runs 500", $output);
    }

    public function testAThrownErrorGivesOne(): void
    {
        $this->project->law('ThrowLaw', 'private function call(): void { throw new Error("broke"); }');

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(1, $code, $output . $errors);
        $this->assertStringContainsString('(reason: error): Error: broke', $output);
    }

    public function testAVacuousLawGivesOne(): void
    {
        $this->project->law('VacuousLaw', 'protected function rejections(): array { return [RuntimeException::class]; }
            private function call(): void { throw new RuntimeException("no"); }');

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(1, $code, $output . $errors);
        $this->assertStringContainsString('(reason: vacuous)', $output);
    }

    public function testWarningsAndDeprecationsBesidePassedLawsGiveZero(): void
    {
        $this->project->configure('failOnWarning="true" failOnDeprecation="true"');
        $this->project->law('WarnLaw', 'private function call(): void {
            trigger_error("old", E_USER_DEPRECATED); trigger_error("careful", E_USER_WARNING); }');
        // An abstract class in a law file gives a PHPUnit runner warning.
        $this->project->write('laws/BaseLaw.php', '<?php abstract class BaseLaw extends Lexlegis\Law {}');

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(0, $code, $output . $errors);
    }

    public function testTheConfigurationOptionSelectsTheSuiteOfThatFile(): void
    {
        $this->project->law('GoodLaw');
        $this->project->law('BadLaw', 'protected function check(): void { $this->fail("bad"); }', 'laws/bad');
        $this->project->configure(file: 'other.xml');
        unlink("{$this->project->dir}/phpunit.xml");

        [$code, $output, $errors] = $this->project->run(['--configuration=other.xml']);

        $this->assertSame(1, $code, $output . $errors);
        $this->assertStringContainsString('good: passed', $output);
        $this->assertStringContainsString('bad: failed', $output);
    }

    public function testACoverageReportInTheConfigurationDoesNotStopTheRun(): void
    {
        $this->project->configure(inside: '<source><include><directory>laws</directory></include></source>
            <coverage><report><text outputFile="php://stdout"/></report></coverage>');
        $this->project->law('GoodLaw');

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(0, $code, $output . $errors);
        $this->assertStringContainsString('RAN-GoodLaw;', $output);
    }

    public function testItRunsFromASubdirectoryWithAConfigurationPath(): void
    {
        $this->project->law('GoodLaw');

        [$code, $output, $errors] = $this->project->run(['--configuration=../phpunit.xml'], from: 'laws');

        $this->assertSame(0, $code, $output . $errors);
    }
}
