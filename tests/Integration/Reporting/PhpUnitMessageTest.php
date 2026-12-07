<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reporting;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\TestCase;

/** RP-7. */
final class PhpUnitMessageTest extends TestCase
{
    public function testAFailingLawShowsTheReportUnderPlainPhpUnit(): void
    {
        [$code, $output] = LawProcess::run('ReportLaw', ['SCENARIO' => 'check', 'LEXLEGIS_SEED' => '7']);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Law report failed (reason: check): rule broken', $output);
        $this->assertStringContainsString('replay: LEXLEGIS_SEED=7', $output);
    }

    public function testAPassingLawPrintsNothingOfItsOwn(): void
    {
        [$code, $output] = LawProcess::run('BalanceNeverNegativeLaw', ['WALLET_FIXED' => '1', 'LEXLEGIS_SEED' => '7']);

        $this->assertSame(0, $code, $output);
        // Only the lines of PHPUnit itself.
        $this->assertMatchesRegularExpression('/\APHPUnit [^\n]+\n\nRuntime: [^\n]+\n\n\.\s+1 \/ 1 \(100%\)\n\nTime: [^\n]+\n\nOK \([^\n]+\)\n\z/', $output);
    }
}
