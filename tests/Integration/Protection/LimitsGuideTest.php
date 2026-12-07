<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Protection;

use PHPUnit\Framework\Attributes\TestWith;

/** LP-5. */
final class LimitsGuideTest extends ProtectionTestCase
{
    #[TestWith(['It does not show that the law is still strong.'])]
    #[TestWith(['Code outside the protected files can change what a law tests.'])]
    #[TestWith(['a fake that a law uses'])]
    #[TestWith(['a rejection class that now covers more errors'])]
    #[TestWith(['A base law class outside `laws/` can lower the run limits.'])]
    #[TestWith(['A law class outside `laws/` is not protected by the `laws/` line.'])]
    #[TestWith(['A person who controls the host settings can remove the protection. The package does not detect this.'])]
    #[TestWith(['The protection does not exist until the host settings are on.'])]
    #[TestWith(['The code owners file alone blocks nothing.'])]
    #[TestWith(['A person who pushed a commit to a change is also its author.'])]
    #[TestWith(['every dependency change needs an approver'])]
    public function testTheLimitsSectionStatesEachLimit(string $limit): void
    {
        $this->assertStringContainsString($limit, self::section('Limits'));
    }
}
