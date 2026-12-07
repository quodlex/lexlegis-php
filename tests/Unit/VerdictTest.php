<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Command\Verdict;
use PHPUnit\Framework\TestCase;

final class VerdictTest extends TestCase
{
    private const PASSED = ['class' => 'A\\WalletLaw', 'status' => 'passed', 'seed' => 1, 'runs' => 2];

    /** @return list<array<string, mixed>> */
    private function events(string $outcome = 'passed', array $extra = []): array
    {
        return [
            ['e' => 'suites', 'names' => ['laws']],
            ['e' => 'scanned', 'classes' => ['A\\WalletLaw']],
            ['e' => 'started', 'tests' => ['t1' => 'A\\WalletLaw']],
            ['e' => 'preparing', 'test' => 't1'],
            ['e' => 'outcome', 'test' => 't1', 'outcome' => $outcome, 'message' => 'boom'],
            ...$extra,
            ['e' => 'finished'],
        ];
    }

    public function testAPassedLawGivesCodeZero(): void
    {
        $verdict = Verdict::of($this->events(), ['A\\WalletLaw' => self::PASSED]);

        $this->assertSame(0, $verdict->code);
        $this->assertSame([], $verdict->causes);
        $this->assertSame('wallet', $verdict->laws[0]['name']);
    }

    public function testAFailedLawGivesCodeOne(): void
    {
        $result = ['status' => 'failed', 'reason' => 'check', 'message' => 'm', 'steps' => []] + self::PASSED;

        $this->assertSame(1, Verdict::of($this->events('failed'), ['A\\WalletLaw' => $result])->code);
    }

    public function testNoStartedEventMeansPhpunitEndedEarly(): void
    {
        $verdict = Verdict::of([['e' => 'error', 'message' => 'crash']], []);

        $this->assertSame(2, $verdict->code);
        $this->assertSame(['crash', 'PHPUnit ended before it ran the laws. Read its output.'], $verdict->causes);
    }

    public function testASuiteWithoutLawsAndAnUnfinishedRunAreCauses(): void
    {
        $events = array_filter($this->events(), static fn (array $e) => ! in_array($e['e'], ['finished', 'scanned'], true));
        $events[] = ['e' => 'suites', 'names' => ['other']];

        $causes = Verdict::of($events, ['A\\WalletLaw' => self::PASSED])->causes;

        $this->assertContains('the PHPUnit configuration has no test suite named laws', $causes);
        $this->assertContains('PHPUnit did not finish', $causes);
    }

    public function testAnInvalidConfigurationWarningIsACauseButOtherWarningsAreNot(): void
    {
        $events = $this->events('passed', [
            ['e' => 'warning', 'message' => 'XML configuration file did not pass validation'],
            ['e' => 'warning', 'message' => 'something else'],
        ]);

        $this->assertSame(['the PHPUnit configuration is not valid: XML configuration file did not pass validation'], Verdict::of($events, ['A\\WalletLaw' => self::PASSED])->causes);
    }

    public function testALawPhpunitDidNotSelectIsACause(): void
    {
        $events = $this->events();
        $events[1] = ['e' => 'scanned', 'classes' => ['A\\WalletLaw', 'A\\OtherLaw']];

        $causes = Verdict::of($events, ['A\\WalletLaw' => self::PASSED])->causes;

        $this->assertCount(1, $causes);
        $this->assertStringStartsWith('Law other did not run: PHPUnit did not select it (A\\OtherLaw)', $causes[0]);
    }

    public function testTheLawOptionNamesALawThatMustExist(): void
    {
        $this->assertSame(['no law has the name ghost'], Verdict::of($this->events(), ['A\\WalletLaw' => self::PASSED], 'ghost')->causes);
        $this->assertSame([], Verdict::of($this->events(), ['A\\WalletLaw' => self::PASSED], 'wallet')->causes);
    }

    public function testNoLawFoundIsACause(): void
    {
        $events = [['e' => 'scanned', 'classes' => []], ['e' => 'started', 'tests' => []], ['e' => 'finished']];

        $this->assertSame(['no law was found'], Verdict::of($events, [])->causes);
    }

    public function testAMissingScanIsACause(): void
    {
        $events = [['e' => 'started', 'tests' => ['t1' => 'A\\WalletLaw']], ['e' => 'outcome', 'test' => 't1', 'outcome' => 'passed', 'message' => ''], ['e' => 'finished']];

        $this->assertSame(['laws/ was not scanned'], Verdict::of($events, ['A\\WalletLaw' => self::PASSED])->causes);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reasons')]
    public function testWhyALawDidNotRun(array $events, string $expected): void
    {
        $this->assertSame($expected, Verdict::of($events, [])->causes[0]);
    }

    /** @return array<string, array{0: list<array<string, mixed>>, 1: string}> */
    public static function reasons(): array
    {
        $base = [['e' => 'scanned', 'classes' => ['A\\WalletLaw']], ['e' => 'started', 'tests' => ['t1' => 'A\\WalletLaw']]];

        return [
            'other outcome' => [[...$base, ['e' => 'outcome', 'test' => 't1', 'outcome' => 'skipped', 'message' => 'why'], ['e' => 'finished']], 'Law wallet did not run: skipped: why'],
            'not started' => [[...$base, ['e' => 'finished']], 'Law wallet did not run: it was not started'],
            'process ended' => [[...$base, ['e' => 'preparing', 'test' => 't1']], 'the process ended during law wallet'],
            'no result' => [[...$base, ['e' => 'preparing', 'test' => 't1'], ['e' => 'finished']], 'Law wallet did not run: it has no complete result'],
        ];
    }
}
