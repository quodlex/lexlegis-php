<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Laravel\Law;
use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EnvironmentGuardTest extends TestCase
{
    #[TestWith(['production'])]
    #[TestWith(['local'])]
    public function testAnotherEnvironmentStopsBeforeSetup(string $environment): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['APP_ENV' => $environment]);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString("the environment is \"$environment\"", $output);
        $this->assertStringNotContainsString('GIVEN-RAN', $output);
        $this->assertStringNotContainsString('TRAIT-RAN', $output);
    }

    public function testAFailedTearDownStopsTheLaw(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['SCENARIO' => 'tear-down']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('Law guard stopped: tear down failed: T broke (setup run)', $output);
    }

    public function testABootMockThatTheActionsMeetDoesNotStopTheLaw(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['SCENARIO' => 'boot-mock']);

        $this->assertSame(0, $code, $output);
    }

    public function testALawCannotReplaceTheEnvironmentGuard(): void
    {
        $this->assertTrue((new \ReflectionMethod(Law::class, 'refreshApplication'))->isFinal());
    }

    #[TestWith(['skip'])]
    #[TestWith(['skip-mock'])]
    #[TestWith(['skip-connections-mock'])]
    #[TestWith(['skip-runs-mock'])]
    public function testASkipFromATestingTraitSkipsTheLaw(string $scenario): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['SCENARIO' => $scenario]);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Skipped: 1', $output);
        $this->assertStringNotContainsString('stopped', $output);
    }

    public function testAMockedDatabaseFacadeDoesNotStopTheLaw(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['SCENARIO' => 'db-mock']);

        $this->assertSame(0, $code, $output);
    }

    public function testExpectingNoAssertionsDoesNotExemptACheckThatVerifiesNothing(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['SCENARIO' => 'no-assertions']);

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString('(reason: vacuous): check() made no assertion', $output);
    }

    public function testNumericActionNamesRun(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw', ['SCENARIO' => 'numeric']);

        $this->assertSame(0, $code, $output);
    }

    public function testTheTestingEnvironmentRuns(): void
    {
        [$code, $output] = LawProcess::run('GuardLaw');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('GIVEN-RAN', $output);
    }
}
