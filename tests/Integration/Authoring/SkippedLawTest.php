<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Authoring;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\Version;

/** LA-9. */
final class SkippedLawTest extends TestCase
{
    private CommandProject $project;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
        $this->project->law('GoodLaw');
    }

    #[TestWith(['laws/Refunds.php', '<?php final class RefundsLaw extends Lexlegis\Law { protected function given(): void {} protected function actions(): array { return []; } protected function check(): void {} }', 'RefundsLaw: its file'])]
    #[TestWith(['laws/deep/EmptyLaw.php', '<?php final class NotALaw {}', 'holds no class that extends Lexlegis\Law'])]
    #[TestWith(['laws/FirstLaw.php', '<?php final class FirstLaw extends Lexlegis\Law { protected function given(): void {} protected function actions(): array { return []; } protected function check(): void {} } final class SecondLaw extends Lexlegis\Law { protected function given(): void {} protected function actions(): array { return []; } protected function check(): void {} }', 'SecondLaw: its file'])]
    #[TestWith(['laws/RefundLaw.php', '<?php final class RefundsLaw extends Lexlegis\Law { protected function given(): void {} protected function actions(): array { return []; } protected function check(): void {} }', 'RefundsLaw: its file'])]
    public function testAFileThatTheSuiteWouldSkip(string $file, string $source, string $cause): void
    {
        $this->project->write($file, $source);

        [$code, $output] = $this->project->phpunit(['--testsuite', 'laws']);

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString($cause, $output);
        $this->assertStringContainsString($file, $output);

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString($cause, $errors);
        $this->assertStringContainsString($file, $errors);
    }

    public function testTheCommandNamesTheFileAlsoWhenNoLawRuns(): void
    {
        unlink("{$this->project->dir}/laws/GoodLaw.php");
        $this->project->write('laws/EmptyLaw.php', '<?php');

        [$code, , $errors] = $this->project->run();

        $this->assertSame(2, $code, $errors);
        $this->assertStringContainsString('laws/EmptyLaw.php ends in Law.php', $errors);
    }

    /** Plain PHPUnit loads only *Law.php files, so with no such law no library code runs. Only the command can name the file. */
    public function testWithOnlyAWronglyNamedFileOnlyTheCommandNamesIt(): void
    {
        $this->project->law('RefundsLaw');
        unlink("{$this->project->dir}/laws/GoodLaw.php");
        rename("{$this->project->dir}/laws/RefundsLaw.php", "{$this->project->dir}/laws/Refunds.php");

        [$code, $output] = $this->project->phpunit(['--testsuite', 'laws']);

        // Before 12.5.18, PHPUnit passes a suite with no test.
        $this->assertSame(version_compare(Version::id(), '12.5.18', '<') ? 0 : 1, $code, $output);

        [$code, , $errors] = $this->project->run();

        $this->assertSame(2, $code, $errors);
        $this->assertStringContainsString('laws/Refunds.php does not', $errors);
    }

    public function testAnAliasOfALawIsNoSecondLaw(): void
    {
        $this->project->law('OldLaw');
        file_put_contents("{$this->project->dir}/laws/OldLaw.php", "class_alias(OldLaw::class, 'RenamedLaw_alias');\n", FILE_APPEND);

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(0, $code, $output . $errors);
        $this->assertStringContainsString('2 laws: 2 passed', $output);
    }

    public function testSupportAndAbstractClassesAreNoError(): void
    {
        $this->project->write('laws/Support.php', '<?php final class Support {}');
        $this->project->write('laws/Base.php', '<?php abstract class Base extends Lexlegis\Law {}');
        $this->project->write('laws/BaseLaw.php', '<?php abstract class BaseLaw extends Lexlegis\Law {}');

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(0, $code, $output . $errors);
    }
}
