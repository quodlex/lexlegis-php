<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\TestCase;

/** RP-8. */
final class SelectLawTest extends TestCase
{
    private CommandProject $project;

    protected function setUp(): void
    {
        $this->project = new CommandProject();
        $this->project->law('GoodLaw');
        $this->project->law('NotGoodLaw', 'protected function check(): void { $this->fail("bad"); }');
        $this->project->namespacedLaw('Deep', 'OtherGoodLaw', 'laws/deep/OtherGoodLaw.php');
    }

    public function testOnlyThatLawRunsAndOnlyItIsReported(): void
    {
        [$code, $output, $errors] = $this->project->run(['--law=good', '--json=r.json']);

        $this->assertSame(0, $code, $output . $errors);
        $this->assertStringContainsString('RAN-GoodLaw;', $output);
        $this->assertStringNotContainsString('RAN-NotGoodLaw;', $output);
        $this->assertStringNotContainsString('RAN-OtherGoodLaw;', $output);
        $this->assertStringContainsString('1 law: 1 passed, 0 failed', $output);
        $this->assertSame(['good'], array_column(json_decode(file_get_contents("{$this->project->dir}/r.json"), true)['laws'], 'name'));

        [$code, $output, $errors] = $this->project->run(['--law=other_good']);

        $this->assertSame(0, $code, $output . $errors);
        $this->assertStringContainsString('other_good: passed', $output);
    }

    public function testTheSeedReachesTheLaw(): void
    {
        [$code, $output, $errors] = $this->project->run(['--law=not_good'], ['LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output . $errors);
        $this->assertStringContainsString('not_good: failed, seed 7', $output);
        $this->assertStringContainsString('1 law: 0 passed, 1 failed', $output);
    }

    public function testAnUnknownNameRunsNoLaw(): void
    {
        foreach (['nope', '.*', 'Good'] as $name) {
            [$code, $output, $errors] = $this->project->run(["--law=$name"]);

            $this->assertSame(2, $code, $output . $errors);
            $this->assertStringContainsString("no law has the name $name", $errors);
            $this->assertStringNotContainsString('RAN-', $output);
        }
    }

    public function testALawThatPhpunitLeavesOutIsNotCalledUnknown(): void
    {
        $this->project->law('SlowLaw');
        $file = "{$this->project->dir}/laws/SlowLaw.php";
        file_put_contents($file, str_replace('final class', "#[PHPUnit\\Framework\\Attributes\\Group('slow')]\nfinal class", file_get_contents($file)));
        $this->project->configure(inside: '<groups><exclude><group>slow</group></exclude></groups>');

        [$code, $output, $errors] = $this->project->run(['--law=slow']);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString('Law slow did not run: PHPUnit did not select it (SlowLaw)', $errors);
        $this->assertStringNotContainsString('no law has the name', $errors);
        $this->assertStringNotContainsString('no law was found', $errors);
    }

    public function testDuplicateNamesAnywhereGiveTwo(): void
    {
        $this->project->namespacedLaw('Again', 'NotGoodLaw', 'laws/again/NotGoodLaw.php');

        [$code, $output, $errors] = $this->project->run(['--law=good']);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString('Two law classes have the name not_good', $errors);
    }

    public function testAnInvalidConfigurationKeepsItsCause(): void
    {
        $this->project->write('phpunit.xml', '<phpunit');

        [$code, $output, $errors] = $this->project->run(['--law=good']);

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString('PHPUnit ended before it ran the laws', $errors);
    }
}
