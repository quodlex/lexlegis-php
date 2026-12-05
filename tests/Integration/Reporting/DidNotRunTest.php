<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** RP-4, one case or more for each row of its table, and the exit code of HR-5. */
final class DidNotRunTest extends TestCase
{
    private CommandProject $project;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
    }

    /** @param list<string> $arguments */
    private function didNotRun(string $cause, array $arguments = [], array $env = []): string
    {
        [$code, $output, $errors] = $this->project->run($arguments, $env);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString($cause, $errors, $output);

        return $output;
    }

    public function testNoLawFound(): void
    {
        $this->didNotRun('no law was found');
    }

    public function testALawThatTheConfigurationLeavesOut(): void
    {
        $this->project->configure(inside: '<groups><exclude><group>slow</group></exclude></groups>');
        $this->project->law('GoodLaw');
        $this->project->law('SlowLaw');
        $this->project->write('laws/SlowLaw.php', str_replace('final class', "#[PHPUnit\\Framework\\Attributes\\Group('slow')]\nfinal class",
            file_get_contents("{$this->project->dir}/laws/SlowLaw.php")));

        $this->didNotRun('Law slow did not run: PHPUnit did not select it');
    }

    public function testAWrongDeclaration(): void
    {
        $this->project->law('WrongLaw', 'protected function runs(): int { return 0; }');
        $this->project->law('BadLaw', 'protected function check(): void { $this->fail("bad"); }');

        $output = $this->didNotRun('WrongLaw::runs() must return 1 or more, got 0', env: ['LEXLEGIS_SEED' => '7']);

        // Code 2 wins over code 1, and the failure keeps its seed.
        $this->assertStringContainsString('bad: failed, seed 7', $output);
        $this->assertStringContainsString('incomplete', $output);
    }

    public function testABadSeed(): void
    {
        $this->project->law('GoodLaw');

        $this->didNotRun('LEXLEGIS_SEED must be a whole number', env: ['LEXLEGIS_SEED' => 'x']);
    }

    #[TestWith([''])]
    #[TestWith(['processIsolation="true"'])]
    public function testAHookFailureStopsEveryLaterLaw(string $attributes): void
    {
        $this->project->configure($attributes);
        $this->project->law('AFirstLaw', 'protected function check(): void { $this->fail("bad"); }');
        $this->project->law('BSecondLaw', 'protected function afterRun(): void { throw new RuntimeException("reset broke"); }');
        $this->project->law('CThirdLaw');

        [$code, $output, $errors] = $this->project->run(env: ['LEXLEGIS_SEED' => '7']);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString('afterRun() threw RuntimeException: reset broke', $errors);
        // The specification: the text report keeps the failure and its seed, although the exit code is 2.
        $report = CommandProject::report($output);
        $this->assertStringContainsString("a_first: failed, seed 7, runs ", $report);
        $this->assertStringContainsString("(reason: check): bad\n", $report);
        $this->assertStringContainsString('replay: LEXLEGIS_SEED=7', $report);
        // Also under isolation, where PHPUnit does not pass the output of a law on.
        $this->assertStringContainsString('c_third did not run, because of an earlier stop', $errors);
        $this->assertStringNotContainsString('RAN-CThirdLaw;', $output);
    }

    public function testAHookFailureKeepsItsCauseAndTheRunFailure(): void
    {
        $this->project->law('BothLaw', 'protected function check(): void { $this->fail("bad"); }
            protected function afterRun(): void { static $n = 0; if (++$n === 2) { throw new RuntimeException("reset broke"); } }');

        [$code, $output, $errors] = $this->project->run(env: ['LEXLEGIS_SEED' => '7']);

        $this->assertSame(2, $code, $output . $errors);
        foreach (['Law both', 'run 1', 'afterRun() threw RuntimeException: reset broke', '(reason: check): bad', 'seed: 7'] as $content) {
            $this->assertStringContainsString($content, $errors);
        }
    }

    /** The scan reads laws/ only, so it cannot know what the suite drops from another directory. */
    #[TestWith(['phpunit.xml', 'tests-laws', 'tests-laws', false])]
    #[TestWith(['sub/phpunit.xml', 'laws', 'sub/laws', false])]
    #[TestWith(['phpunit.xml', 'laws</directory><directory suffix="Law.php">tests-laws', 'tests-laws', true])]
    public function testALawsSuiteOutsideTheLawsDirectory(string $file, string $directory, string $at, bool $alsoInLaws): void
    {
        rmdir("{$this->project->dir}/laws");
        $alsoInLaws && $this->project->law('RootLaw');
        $this->project->configure(inside: '<groups><exclude><group>slow</group></exclude></groups>', file: $file, directory: $directory);
        $file === 'sub/phpunit.xml' && $this->project->write($file, str_replace('"vendor/', '"../vendor/', file_get_contents("{$this->project->dir}/$file")));
        $this->project->law('GoodLaw', directory: $at);
        $this->project->law('SlowLaw', directory: $at);
        $this->project->write("$at/SlowLaw.php", str_replace('final class', "#[PHPUnit\\Framework\\Attributes\\Group('slow')]\nfinal class",
            file_get_contents("{$this->project->dir}/$at/SlowLaw.php")));

        $this->didNotRun('the laws suite reads outside the laws/ directory', ["--configuration=$file"]);
    }

    public function testATemporaryDirectoryWithPatternCharacters(): void
    {
        mkdir($tmp = "{$this->project->dir}/t[1]");
        $this->project->law('GoodLaw');

        [$code, $output, $errors] = $this->project->run(env: ['TMPDIR' => $tmp]);

        $this->assertSame(0, $code, $output . $errors);
        $this->assertSame(['.', '..'], scandir($tmp));
    }

    public function testAMissingLawsSuite(): void
    {
        $this->project->configure(suite: 'unit');
        $this->project->law('GoodLaw');

        $this->didNotRun('no test suite named laws');
    }

    public function testAMissingConfigurationFile(): void
    {
        $this->didNotRun('cannot read the configuration file nope.xml', ['--configuration=nope.xml']);

        unlink("{$this->project->dir}/phpunit.xml");
        $this->didNotRun('no PHPUnit configuration file');
    }

    #[TestWith(['<phpunit', 'PHPUnit ended before it ran the laws'])]
    #[TestWith(['<phpunit nope="1"><testsuites><testsuite name="laws"><directory suffix="Law.php">laws</directory></testsuite></testsuites></phpunit>', 'the PHPUnit configuration is not valid'])]
    public function testAnInvalidConfigurationFile(string $xml, string $cause): void
    {
        $this->project->law('GoodLaw');
        $this->project->write('phpunit.xml', str_replace('<phpunit nope', '<phpunit bootstrap="vendor/autoload.php" nope', $xml));

        $this->didNotRun($cause);
    }

    public function testALawFileWithASyntaxError(): void
    {
        $this->project->write('laws/BrokenLaw.php', '<?php final class BrokenLaw {');

        $this->didNotRun('PHPUnit ended before it ran the laws');
    }

    #[TestWith(['throw new RuntimeException("boot broke");'])]
    #[TestWith(['exit(0);'])]
    public function testAFailedBootstrapFile(string $code): void
    {
        $this->project->law('GoodLaw');
        $this->project->write('vendor/boot.php', "<?php require __DIR__ . '/autoload.php'; $code");
        $this->project->write('phpunit.xml', str_replace('vendor/autoload.php', 'vendor/boot.php', file_get_contents("{$this->project->dir}/phpunit.xml")));

        $this->didNotRun('PHPUnit ended before it ran the laws');
    }

    #[TestWith(['exit(0);'])]
    #[TestWith(['ini_set("memory_limit", "64M"); str_repeat("x", 1 << 30);'])]
    public function testTheProcessEndsDuringALaw(string $code): void
    {
        $this->project->law('DiesLaw', "private function call(): void { $code }");
        $this->project->law('ZLaterLaw');

        $this->didNotRun('the process ended during law dies');
    }

    public function testTheProcessEndsDuringAnIsolatedLaw(): void
    {
        $this->project->configure('processIsolation="true"');
        $this->project->law('DiesLaw', 'private function call(): void { exit(0); }');

        $this->didNotRun('Law dies did not run');
    }

    #[TestWith(['private function call(): void { $this->markTestSkipped("not here"); }', 'not here'])]
    #[TestWith(['private function call(): void { $this->markTestIncomplete("later"); }', 'later'])]
    #[TestWith(['protected function setUp(): void { $this->markTestSkipped("no setup"); }', 'no setup'])]
    #[TestWith(['public static function setUpBeforeClass(): void { throw new RuntimeException("class broke"); }', 'class broke'])]
    #[TestWith(['public static function setUpBeforeClass(): void { self::markTestSkipped("class skipped"); }', 'Law a did not run'])]
    #[TestWith(['public static function tearDownAfterClass(): void { throw new RuntimeException("after class broke"); }', 'after class broke'])]
    #[TestWith(['public static function tearDownAfterClass(): void { self::fail("after class failed"); }', 'after class failed'])]
    #[TestWith(['protected function tearDown(): void { throw new RuntimeException("tear down broke"); }', 'tear down broke'])]
    #[TestWith(['protected function assertPostConditions(): void { $this->fail("post broke"); }', 'post broke'])]
    public function testASkippedIncompleteOrUnfinishedLaw(string $methods, string $cause): void
    {
        $this->project->law('ALaw', $methods);

        $this->didNotRun($cause);
    }

    public function testALawThatAnAttributeSkips(): void
    {
        $this->project->law('ALaw');
        $this->project->write('laws/ALaw.php', str_replace('final class', "#[PHPUnit\\Framework\\Attributes\\RequiresPhp('>= 99')]\nfinal class",
            file_get_contents("{$this->project->dir}/laws/ALaw.php")));

        $this->didNotRun('Law a did not run: skipped');
    }

    public function testALawNotStartedBecauseOfStopOnFailure(): void
    {
        $this->project->configure('stopOnFailure="true"');
        $this->project->law('ALaw', 'protected function check(): void { $this->fail("bad"); }');
        $this->project->law('BLaw');

        $output = $this->didNotRun('Law b did not run: it was not started');

        $this->assertStringContainsString('a: failed', $output);
    }

    #[TestWith([['--nope']])]
    #[TestWith([['--configuration']])]
    #[TestWith([['--configuration=']])]
    #[TestWith([['--help']])]
    public function testAUsageErrorRunsNoLaw(array $arguments): void
    {
        $this->project->law('GoodLaw');

        $output = $this->didNotRun('Usage: vendor/bin/lexlegis', $arguments);

        $this->assertSame('', $output);
        $this->assertSame([], glob("{$this->project->dir}/tmp/*"));
    }
}
