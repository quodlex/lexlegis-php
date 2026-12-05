<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testBindingsFacadesAndReplacedBindingsWork(): void
    {
        [$code, $output] = LawProcess::run('ApplicationLaw');

        $this->assertSame(0, $code, $output);
    }

    public function testLimitsAndRejectionsCanUseTheApplication(): void
    {
        [$code, $output] = LawProcess::run('ConfiguredLaw');

        $this->assertSame(0, $code, $output);
    }

    public function testABootFailureStopsBeforeSetup(): void
    {
        [$code, $output] = LawProcess::run('BootFailureLaw');

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('Law boot_failure stopped: the application did not boot: broken provider', $output);
        $this->assertStringNotContainsString('GIVEN-RAN', $output);
    }

    public function testAMissingBootstrapFileStops(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['APP_BASE_PATH' => '/nowhere']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('no bootstrap file', $output);
    }
}
