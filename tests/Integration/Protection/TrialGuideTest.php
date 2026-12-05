<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Protection;

use PHPUnit\Framework\Attributes\TestWith;

/** LP-4. The trial itself is manual. */
final class TrialGuideTest extends ProtectionTestCase
{
    #[TestWith(['Change a file in `laws/`, no approval', 'Merge blocked'])]
    #[TestWith(['Change the code owners file, no approval', 'Merge blocked'])]
    #[TestWith(['Change the law job so that it does nothing, no approval', 'Merge blocked'])]
    #[TestWith(['Approve, then push another protected change', 'Approval removed, merge blocked'])]
    #[TestWith(['Make a law fail, with approval', 'Merge blocked by the law job'])]
    #[TestWith(['Approve with the agent identity', 'Merge still blocked'])]
    #[TestWith(['Merge as an administrator without approval', 'Not possible'])]
    #[TestWith(['Push directly to the protected branch', 'Rejected'])]
    public function testEachCaseHasAResultAndASettingToExamine(string $case, string $result): void
    {
        $this->assertMatchesRegularExpression(
            '/^\| ' . preg_quote($case, '/') . ' \| ' . preg_quote($result, '/') . ' \| [^|\n]{5,} \|$/m',
            self::section('Trial'),
        );
    }

    public function testACaseThatCanMergeMeansNoProtection(): void
    {
        $this->assertStringContainsString('If a case merges or can merge, the project is not protected.', self::section('Trial'));
        $this->assertStringContainsString('never merge', self::section('Trial'));
    }
}
