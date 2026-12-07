<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Authoring;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\TestCase;

/** LA-7. */
final class DiscoveryTest extends TestCase
{
    private CommandProject $project;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
    }

    public function testEachLawClassIsOneTestAlsoInASubdirectory(): void
    {
        $this->project->law('TopLaw');
        $this->project->law('DeepLaw', directory: 'laws/orders/refunds');
        $this->project->write('laws/Base.php', '<?php abstract class BaseLaw extends Lexlegis\Law {}');
        $this->project->law('ChildLaw');
        $this->project->write('laws/ChildLaw.php', "<?php require_once __DIR__ . '/Base.php';" . str_replace(
            ['<?php', 'extends Lexlegis\Law'], ['', 'extends BaseLaw'], file_get_contents("{$this->project->dir}/laws/ChildLaw.php")));
        $this->project->write('laws/Support.php', '<?php final class Support {}');

        [$code, $output] = $this->project->phpunit(['--testsuite', 'laws', '--testdox']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('OK (3 tests', $output);
        foreach (['TopLaw', 'DeepLaw', 'ChildLaw'] as $class) {
            $this->assertStringContainsString("RAN-$class;", $output);
        }

        [$code, $output, $errors] = $this->project->run();

        $this->assertSame(0, $code, $output . $errors);
        $this->assertStringContainsString('3 laws: 3 passed, 0 failed', $output);
    }

    public function testNoLawRunsInTheUnitSuite(): void
    {
        $this->project->law('GoodLaw');
        $this->project->write('unit/SumTest.php', '<?php final class SumTest extends PHPUnit\Framework\TestCase { public function testSum(): void { $this->assertSame(2, 1 + 1); } }');
        $this->project->write('phpunit.xml', str_replace('<testsuites>', '<testsuites><testsuite name="unit"><directory>unit</directory></testsuite>',
            file_get_contents("{$this->project->dir}/phpunit.xml")));

        [$code, $output] = $this->project->phpunit(['--testsuite', 'unit']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('OK (1 test', $output);
        $this->assertStringNotContainsString('RAN-', $output);
    }

    public function testNoLawClassGivesZeroLawsFound(): void
    {
        [$code, , $errors] = $this->project->run();

        $this->assertSame(2, $code, $errors);
        $this->assertStringContainsString('no law was found', $errors);
    }

    public function testTheInstallPageShowsTheSetup(): void
    {
        $page = file_get_contents(dirname(__DIR__, 3) . '/doc/guide/install.md');

        $this->assertStringContainsString('"Laws\\\\": "laws/"', $page);
        $this->assertStringContainsString('<directory suffix="Law.php">laws</directory>', $page);
    }
}
