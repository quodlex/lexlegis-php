<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Closure;
use Lexlegis\Action;
use Lexlegis\Gen;
use Lexlegis\Internal\Engine\Step;
use Lexlegis\Internal\Failure;
use Lexlegis\Internal\Run;
use Lexlegis\Internal\Shrink;
use Lexlegis\Internal\Tally;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;

final class ShrinkTest extends TestCase
{
    private int $runs = 0;

    /**
     * Runs the steps for real, then shrinks.
     *
     * @param Closure(): array{0: array<string, Action>, 1: Closure} $law a new set of actions and a check, per run
     * @param list<Step> $steps
     */
    private function shrink(Closure $law, array $steps): Failure
    {
        $run = function (array $steps) use ($law): ?Failure {
            $this->runs++;
            [$actions, $check] = $law();

            return (new Run(static fn () => null, static fn () => $actions, $check, [], new Tally(), static fn () => null))
                ->execute($steps, $actions);
        };
        $original = $run($steps);
        $this->assertNotNull($original);

        return Shrink::of($original, $law()[0], $run);
    }

    private static function step(string $action, array $inputs = []): Step
    {
        return new Step([$action], [$action => $inputs]);
    }

    /** @return list<Step> */
    private static function steps(string ...$actions): array
    {
        return array_map(static fn (string $a) => self::step($a), $actions);
    }

    private static function named(string $name, ?Closure $call = null, array $inputs = []): Action
    {
        return new Action($name, $inputs, $call ?? static fn () => null);
    }

    public function testOnlyTheStepsThatMatterRemainInTheirOrder(): void
    {
        $law = static function (): array {
            $open = false;

            return [[
                'open' => self::named('open', function () use (&$open) { $open = true; }),
                'noise' => self::named('noise'),
                'break' => self::named('break', function () use (&$open) { $open && throw new \LogicException('broken'); }),
            ], static fn () => null];
        };

        $failure = $this->shrink($law, self::steps('noise', 'break', 'noise', 'open', 'noise', 'noise', 'break', 'noise'));

        $this->assertSame(['open()', 'break()'], $failure->lines());
    }

    #[TestWith([0, 1000, 700, 10, 10])]
    #[TestWith([-1000, -5, -700, -10, -10])]
    #[TestWith([PHP_INT_MIN, PHP_INT_MAX, PHP_INT_MIN, -10, -10])]
    public function testAnIntegerMovesToTheBoundary(int $min, int $max, int $from, int $edge, int $expected): void
    {
        $law = static fn () => [['add' => self::named('add', static function (int $n) use ($edge) {
            ($edge < 0 ? $n <= $edge : $n >= $edge) && throw new \LogicException();
        }, ['n' => Gen::int($min, $max)])], static fn () => null];

        $this->assertSame(["add(n: $expected)"], $this->shrink($law, [self::step('add', ['n' => $from])])->lines());
    }

    public function testBoolStringAndChoiceBecomeTheSmallest(): void
    {
        $inputs = ['b' => Gen::bool(), 's' => Gen::string(), 'c' => Gen::choice(['p', 'q', 'r']), 'late' => Gen::choice(static fn () => ['x', 'y'])];
        $law = static fn () => [['a' => self::named('a', static fn () => throw new \LogicException(), $inputs)], static fn () => null];

        $failure = $this->shrink($law, [self::step('a', ['b' => true, 's' => 'héllo', 'c' => 2, 'late' => 1])]);

        $this->assertSame(['a(b: false, s: "", c: "p", late: "x")'], $failure->lines());
    }

    public function testAStringKeepsOnlyTheCharactersThatMatter(): void
    {
        $law = static fn () => [['a' => self::named('a', static fn (string $s) => str_contains($s, '!') && throw new \LogicException(), ['s' => Gen::string()])], static fn () => null];

        $this->assertSame(['a(s: "!")'], $this->shrink($law, [self::step('a', ['s' => 'abc!def'])])->lines());
    }

    /** The fault needs an amount of exactly balance + 1, so a removed step must move a later amount. */
    #[TestWith([[['deposit', 30], ['deposit', 20], ['withdraw', 151]]])]
    #[TestWith([[['withdraw', 60], ['deposit', 5], ['withdraw', 46]]])]
    public function testARemovedStepMovesALaterIntegerByItsAmount(array $calls): void
    {
        $law = static function (): array {
            $balance = 100;
            $amount = ['amount' => Gen::int(-10, 200)];

            return [[
                'deposit' => self::named('deposit', function (int $n) use (&$balance) { $n > 0 && $balance += $n; }, $amount),
                'withdraw' => self::named('withdraw', function (int $n) use (&$balance) { $n > 0 && $n <= $balance + 1 && $balance -= $n; }, $amount),
            ], static function () use (&$balance) { Assert::assertGreaterThanOrEqual(0, $balance); }];
        };

        $steps = array_map(static fn (array $c) => self::step($c[0], ['amount' => $c[1]]), $calls);

        $this->assertSame(['withdraw(amount: 101)'], $this->shrink($law, $steps)->lines());
    }

    public function testADifferentFailureDoesNotReplaceTheOriginal(): void
    {
        $law = static fn () => [['a' => self::named('a', static fn (int $n) => throw ($n > 5 ? new \LogicException('big') : new \RuntimeException('small')), ['n' => Gen::int(0, 100)])], static fn () => null];

        $failure = $this->shrink($law, [self::step('a', ['n' => 90])]);

        $this->assertSame([['a(n: 6)'], 'LogicException: big'], [$failure->lines(), $failure->message]);
    }

    public function testAFailureBeforeAnyStepIsNotRunAgain(): void
    {
        $law = static fn () => [['a' => self::named('a')], static fn () => Assert::fail('from the start')];

        $this->assertSame([], $this->shrink($law, self::steps('a'))->lines());
        $this->assertSame(1, $this->runs);
    }

    public function testAFailureThatDoesNotRepeatIsReportedUnshortened(): void
    {
        $calls = 0;
        $law = function () use (&$calls) {
            return [['a' => self::named('a', function () use (&$calls) { ++$calls === 2 && throw new \LogicException('once'); })], static fn () => null];
        };

        $failure = $this->shrink($law, self::steps('a', 'a', 'a'));

        $this->assertSame(['a()', 'a()'], $failure->lines());
        $this->assertStringContainsString('did not repeat', $failure->message);
        $this->assertSame(2, $this->runs);
    }

    public function testShrinkingStopsAtTheLimit(): void
    {
        // Every step is needed, so each removal is a candidate that passes.
        $law = static function (): array {
            $calls = 0;

            return [['a' => self::named('a', function () use (&$calls) { ++$calls === 1500 && throw new \LogicException(); })], static fn () => null];
        };

        $failure = $this->shrink($law, self::steps(...array_fill(0, 1500, 'a')));

        $this->assertCount(1500, $failure->lines());
        $this->assertStringContainsString('limit of 1000 runs', $failure->message);
        // The original, the repeat and 1000 candidates.
        $this->assertSame(1002, $this->runs);
    }

    public function testAnEndOfRunFailureDoesNotReplaceAFailedCheck(): void
    {
        $notified = $broke = false;
        $actions = [
            'notify' => self::named('notify', function () use (&$notified) { $notified = true; }),
            'break' => self::named('break', function () use (&$broke) { $broke = true; }),
        ];
        $run = function (array $steps) use ($actions, &$notified, &$broke): ?Failure {
            $notified = $broke = false;

            return (new Run(static fn () => null, static fn () => $actions, function () use (&$broke) { $broke && Assert::fail('rule'); }, [], new Tally(),
                function () use (&$notified) { $notified || Assert::fail('not notified'); }))->execute($steps, $actions);
        };

        $failure = Shrink::of($run(self::steps('notify', 'break')), $actions, $run);

        $this->assertSame(['rule', ['break()']], [$failure->message, $failure->lines()]);
    }

    public function testNoCandidateIsBuiltAfterTheLimit(): void
    {
        // Only the original fails. Building every pair of 1500 integer steps takes far longer than the bound.
        $steps = array_map(static fn () => self::step('a', ['n' => 500]), range(1, 1500));
        foreach ($steps as $step) {
            $step->pin->action = 'a';
        }
        $original = new Failure('check', 'x', [], $steps);
        $start = hrtime(true);

        Shrink::of($original, ['a' => self::named('a', null, ['n' => Gen::int(0, 1000000)])], static fn (array $s) => $s === $steps ? $original : null);

        $this->assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
    }

    public function testARejectedCandidateDoesNotPinAStepOfTheFailure(): void
    {
        $last = new Step(['b'], ['b' => []]);
        $first = self::step('a');
        $first->pin->action = 'a';
        $original = new Failure('check', 'x', [], [$first, $last]);

        Shrink::of($original, ['a' => self::named('a'), 'b' => self::named('b')], static function (array $steps) use ($original): ?Failure {
            if ($steps === $original->ran) {
                return $original;
            }
            if ($steps !== []) {
                $steps[array_key_last($steps)]->pin->action ??= 'b';
            }

            return null;
        });

        $this->assertNull($last->pin->action);
    }

    public function testASkipInACandidateDoesNotHideTheFailure(): void
    {
        $failure = new Failure('error', 'x', [['action' => 'a', 'input' => [], 'rejected' => false]], self::steps('a'), \LogicException::class);
        $repeated = false;

        $result = Shrink::of($failure, ['a' => self::named('a')], function () use (&$repeated, $failure): Failure {
            if ($repeated) {
                throw new SkippedWithMessageException('skip');
            }
            $repeated = true;

            return $failure;
        });

        $this->assertSame($failure, $result);
    }
}
