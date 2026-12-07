<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Protection;

use PHPUnit\Framework\Attributes\TestWith;

/** LP-2. */
final class CodeOwnersExampleTest extends ProtectionTestCase
{
    public function testItHasOneLineForEachFixedPath(): void
    {
        $this->assertSame(
            ['/laws/', '/phpunit.xml', '/phpunit.dist.xml', '/phpunit.xml.dist', '/composer.json', '/composer.lock', '/.github/'],
            array_column(self::owners(), 0),
        );
    }

    public function testTheGithubLineCoversTheFileItself(): void
    {
        $this->assertNotSame([], self::ownersOf('.github/CODEOWNERS'));
        $this->assertStringContainsString('`.github/CODEOWNERS`', self::section('Setup'));
    }

    public function testEachOwnerIsThePlaceholderAndTheGuideSaysToReplaceIt(): void
    {
        foreach (self::owners() as [$pattern, $names]) {
            $this->assertSame(['@your-org/law-approvers'], $names, $pattern);
        }
        $this->assertStringContainsString('Replace `@your-org/law-approvers` with people', self::section('Setup'));
    }

    #[TestWith(['at the **end**'])]
    #[TestWith(['write access'])]
    #[TestWith(['Require a pull request'])]
    #[TestWith(['Require review from Code Owners'])]
    #[TestWith(['Require status checks to pass'])]
    #[TestWith(['Dismiss stale pull request approvals'])]
    #[TestWith(['Do not allow bypassing'])]
    #[TestWith(['It is not an approver'])]
    #[TestWith(['no administrator rights'])]
    #[TestWith(['does not use a token of a person'])]
    #[TestWith(['at least one approver who is not the author'])]
    #[TestWith(['A project with one person cannot meet this'])]
    public function testTheGuideCoversTheSixItems(string $text): void
    {
        $this->assertStringContainsString($text, self::section('Setup'));
    }

    public function testALocalHookIsNotEnough(): void
    {
        $this->assertStringContainsString('A local git hook does not meet the requirement', self::shipped('law-protection.md'));
    }

    public function testTheNeedsAreStatedForOtherHosts(): void
    {
        $section = self::section('Other code hosts');

        $this->assertStringNotContainsString('GitHub', $section);
        $this->assertSame(6, preg_match_all('/^\d\. /m', $section));
        $this->assertStringContainsString('A host that cannot enforce these needs does not meet the specification.', $section);
    }

    public function testGithubBehaviorIsMarkedNotVerified(): void
    {
        $this->assertStringContainsString('not verified', strstr(self::shipped('law-protection.md'), "\n## ", true));
        foreach (['Setup', 'The law job', 'Trial'] as $heading) {
            $this->assertStringContainsString('(not verified)', self::section($heading), $heading);
        }
    }
}
