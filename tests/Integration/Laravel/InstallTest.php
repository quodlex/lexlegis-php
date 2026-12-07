<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

final class InstallTest extends TestCase
{
    public function testAnotherLaravelMajorStopsAndNamesTheVersions(): void
    {
        [$code, $output] = LawProcess::run('other-major/');

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('Law other_major stopped: Laravel 11.9.0 is not supported. Use Laravel 12 or 13.', $output);
        $this->assertStringNotContainsString('GIVEN;', $output);
    }

    public function testComposerRequiresNoLaravelPackage(): void
    {
        $composer = json_decode(file_get_contents(dirname(__DIR__, 3) . '/composer.json'), true);

        $this->assertSame([], preg_grep('#^(laravel|illuminate)/#', array_keys($composer['require'])));
    }
}
