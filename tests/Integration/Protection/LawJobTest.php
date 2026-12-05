<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Protection;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;

/** LP-3. */
final class LawJobTest extends ProtectionTestCase
{
    public function testAPassingLawGivesZero(): void
    {
        $project = new CommandProject();
        $project->law('FineLaw');

        $this->assertJobGives(0, $project);
    }

    public function testTheFaultyWalletGivesOne(): void
    {
        $project = new CommandProject();
        $project->fixture('BalanceNeverNegativeLaw');

        $this->assertJobGives(1, $project);
    }

    public function testNoLawGivesTwo(): void
    {
        $this->assertJobGives(2, new CommandProject());
    }

    public function testItRunsOnEachPullRequestToAProtectedBranch(): void
    {
        $this->assertMatchesRegularExpression('/^on:\n  pull_request:\n    branches: \[main\]\n(?! )/m', self::workflow());
    }

    /** No filter, condition or ignored failure. */
    #[TestWith(['/paths|branches-ignore|types:/'])]
    #[TestWith(['/\bif:/'])]
    #[TestWith(['/continue-on-error|\|\||set \+e|; *true/'])]
    #[TestWith(['/--law\b/'])]
    #[TestWith(['/secrets|: write/'])]
    public function testItHasNothingThatWeakensIt(string $pattern): void
    {
        $this->assertDoesNotMatchRegularExpression($pattern, self::workflow());
    }

    public function testItsPermissionIsReadOnly(): void
    {
        $this->assertStringContainsString("\npermissions:\n  contents: read\n", self::workflow());
    }

    public function testTheCommandIsInTheWorkflowFile(): void
    {
        $this->assertMatchesRegularExpression('/^ +- run: vendor\/bin\/lexlegis( --[^\n]*)?$/m', self::workflow());
    }

    public function testTheDeveloperIsToldToSetThePhpVersion(): void
    {
        $this->assertStringContainsString('# Set php-version to the PHP version of your project.', self::shipped('protection/laws.yml'));
        $this->assertStringContainsString('Set `php-version` to the PHP version of your project', self::section('The law job'));
    }

    public function testTheGuideGivesTheExactJobName(): void
    {
        $this->assertSame(1, preg_match('/^jobs:\n  laws:\n    name: (\S+)$/m', self::workflow(), $job));
        $this->assertStringContainsString("select the check named `{$job[1]}`", self::section('The law job'));
    }

    /** The workflow without its comments. */
    private static function workflow(): string
    {
        return preg_replace('/^\s*#.*\n/m', '', self::shipped('protection/laws.yml'));
    }

    /** Runs the command that the example workflow holds. */
    private function assertJobGives(int $expected, CommandProject $project): void
    {
        $this->assertSame(1, preg_match('/- run: vendor\/bin\/lexlegis(.*)$/m', self::workflow(), $match));

        [$code, $output, $errors] = $project->run(preg_split('/\s+/', $match[1], flags: PREG_SPLIT_NO_EMPTY), ['LEXLEGIS_SEED' => '1']);

        $this->assertSame($expected, $code, $output . $errors);
    }
}
