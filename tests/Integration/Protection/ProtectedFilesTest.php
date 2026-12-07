<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Protection;

use PHPUnit\Framework\Attributes\TestWith;

/** LP-1. */
final class ProtectedFilesTest extends ProtectionTestCase
{
    #[TestWith(['laws/'])]
    #[TestWith(['phpunit.xml'])]
    #[TestWith(['phpunit.dist.xml'])]
    #[TestWith(['phpunit.xml.dist'])]
    #[TestWith(['composer.json'])]
    #[TestWith(['composer.lock'])]
    #[TestWith(['.github/'])]
    public function testTheGuideShowsEachPathWithItsReason(string $path): void
    {
        $this->assertMatchesRegularExpression('/^\|[^|\n]*`' . preg_quote($path, '/') . '`[^|\n]*\| [^|\n]{10,}\|$/m', self::section('Protected files'));
    }

    public function testTheGuideSaysToAddEachOtherFileThatIsRead(): void
    {
        $this->assertStringContainsString('Add each other file that the law job or PHPUnit reads.', self::section('Protected files'));
    }

    #[TestWith(['laws/BalanceNeverNegativeLaw.php'])]
    #[TestWith(['laws/Billing/Support/FakeClock.php'])]
    #[TestWith(['phpunit.xml'])]
    #[TestWith(['phpunit.dist.xml'])]
    #[TestWith(['phpunit.xml.dist'])]
    #[TestWith(['composer.json'])]
    #[TestWith(['composer.lock'])]
    #[TestWith(['.github/CODEOWNERS'])]
    #[TestWith(['.github/workflows/laws.yml'])]
    public function testEachProtectedFileHasAnApprover(string $file): void
    {
        $this->assertNotSame([], self::ownersOf($file), "$file has no approver");
    }
}
