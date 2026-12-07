<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Authoring;

use Lexlegis\Tests\Integration\CommandProject;
use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

/** LA-8. */
final class LawNameTest extends TestCase
{
    public function testTheReportNamesTheLawAfterItsClass(): void
    {
        [, $output] = LawProcess::run('BalanceNeverNegativeLaw', ['LEXLEGIS_SEED' => '1']);

        $this->assertStringContainsString('Law balance_never_negative failed', $output);
    }

    public function testTwoClassesWithOneNameAreAConfigurationError(): void
    {
        $project = new CommandProject();
        $project->namespacedLaw('Orders', 'GoodLaw', 'laws/orders/GoodLaw.php');
        $project->namespacedLaw('Refunds', 'GoodLaw', 'laws/refunds/GoodLaw.php');

        foreach ([[], ['--filter', 'Orders']] as $filter) {
            [$code, $output] = $project->phpunit(['--testsuite', 'laws', ...$filter]);

            $this->assertNotSame(0, $code, $output);
            $this->assertStringContainsString('Two law classes have the name good: Orders\GoodLaw, Refunds\GoodLaw', $output);
            $this->assertStringNotContainsString('RAN-', $output);
        }

        [$code, $output, $errors] = $project->run();

        $this->assertSame(2, $code, $output . $errors);
        $this->assertStringContainsString('Orders\GoodLaw, Refunds\GoodLaw', $errors);
        $this->assertStringNotContainsString('good: passed', $output);
    }
}
