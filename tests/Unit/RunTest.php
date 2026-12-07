<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Closure;
use Lexlegis\Action;
use Lexlegis\Gen;
use Lexlegis\Internal\ConfigurationError;
use Lexlegis\Internal\Engine\Step;
use Lexlegis\Internal\Failure;
use Lexlegis\Internal\Run;
use Lexlegis\Internal\Tally;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\IncompleteTestError;
use PHPUnit\Framework\SkippedWithMessageException;
use PHPUnit\Framework\TestCase;

final class RunTest extends TestCase
{
    private Tally $tally;

    protected function setUp(): void
    {
        $this->tally = new Tally();
    }

    private static function action(string $name = 'a', ?Closure $call = null, array $inputs = [], ?Closure $when = null): Action
    {
        return new Action($name, $inputs, $call ?? static fn () => null, $when);
    }

    /**
     * @param list<Action> $list
     * @param list<Step>|null $steps one step that prefers the actions in list order, if null
     */
    private function execute(array $list, ?array $steps = null, ?Closure $check = null, array $rejections = [], ?Closure $verify = null, ?Closure $given = null, ?array $declared = null): ?Failure
    {
        $actions = array_column($list, null, 'name');
        $noop = static fn () => null;
        $run = new Run($given ?? $noop, static fn () => $actions, $check ?? $noop, $rejections, $this->tally, $verify ?? $noop);

        return $run->execute($steps ?? [new Step(array_keys($actions), [])], $declared ?? $actions);
    }

    public function testAPassingRunAcceptsTheActionAndVerifiesOnce(): void
    {
        $verified = 0;

        $this->assertNull($this->execute([self::action()], verify: function () use (&$verified) { $verified++; }));
        $this->assertSame(['a' => true], $this->tally->accepted);
        $this->assertSame(1, $verified);
    }

    public function testTheCheckRunsAfterSetupAndAfterEachStep(): void
    {
        $checks = 0;

        $this->execute([self::action()], [new Step(['a'], []), new Step(['a'], [])], function () use (&$checks) { $checks++; });

        $this->assertSame(3, $checks);
    }

    public function testAFailedCheckStopsAndKeepsTheSteps(): void
    {
        $calls = 0;
        $failure = $this->execute(
            [self::action(call: function () use (&$calls) { $calls++; })],
            [new Step(['a'], []), new Step(['a'], [])],
            function () use (&$calls) { $calls && Assert::fail('broken'); },
        );

        $this->assertSame(['check', 'broken', ['a()'], 1], [$failure->reason, $failure->message, $failure->lines(), $calls]);
    }

    public function testAFailedComparisonKeepsItsDiff(): void
    {
        $failure = $this->execute([self::action()], check: static fn () => Assert::assertSame([1], [2]));

        $this->assertStringContainsString('+++ Actual', $failure->message);
    }

    public function testAnUnmetExpectationAtTheEndIsACheckFailure(): void
    {
        $failure = $this->execute([self::action()], verify: static fn () => Assert::fail('not called'));

        $this->assertSame(['check', 'not called'], [$failure->reason, $failure->message]);
    }

    #[TestWith(['given'])]
    #[TestWith(['check'])]
    public function testAThrownErrorIsAnErrorFailure(string $where): void
    {
        $throw = static fn () => throw new \LogicException();
        $failure = $where === 'given'
            ? $this->execute([self::action()], given: $throw)
            : $this->execute([self::action()], check: $throw);

        $this->assertSame(['error', \LogicException::class, []], [$failure->reason, $failure->message, $failure->lines()]);
    }

    public static function passedThrough(): array
    {
        return [
            'configuration' => [new ConfigurationError('c')],
            'skip' => [new SkippedWithMessageException('s')],
            'incomplete' => [new IncompleteTestError('i')],
        ];
    }

    #[DataProvider('passedThrough')]
    public function testTheseAreNeverTurnedIntoAFailure(\Throwable $thrown): void
    {
        foreach (['call', 'check'] as $where) {
            $throw = static fn () => throw $thrown;
            try {
                $where === 'call'
                    ? $this->execute([self::action(call: $throw)], rejections: [\Throwable::class])
                    : $this->execute([self::action()], check: $throw);
                $this->fail("$where did not throw");
            } catch (\Throwable $e) {
                $this->assertSame($thrown, $e);
            }
        }
    }

    public function testARejectionIsRecordedAndTheRunGoesOn(): void
    {
        $failure = $this->execute(
            [self::action(call: static fn () => throw new \UnexpectedValueException('no'))],
            [new Step(['a'], []), new Step(['a'], [])],
            static function () { static $n = 0; ++$n === 3 && Assert::fail('end'); },
            [\RuntimeException::class],
        );

        $this->assertSame(['a() [rejected]', 'a() [rejected]'], $failure->lines());
        $this->assertSame(['a' => \UnexpectedValueException::class], $this->tally->rejected);
        $this->assertSame([], $this->tally->accepted);
    }

    public function testAnAssertionInAnActionIsNeverARejection(): void
    {
        $failure = $this->execute([self::action(call: static fn () => Assert::fail('inside'))], rejections: [\RuntimeException::class, \Exception::class]);

        $this->assertSame(['error', 'PHPUnit\Framework\AssertionFailedError: inside', ['a()']], [$failure->reason, $failure->message, $failure->lines()]);
    }

    public function testAnErrorThatIsNotARejectionFails(): void
    {
        $failure = $this->execute([self::action(call: static fn () => throw new \LogicException('boom'))], rejections: [\RuntimeException::class]);

        $this->assertSame(['error', 'LogicException: boom', ['a()']], [$failure->reason, $failure->message, $failure->lines()]);
    }

    public static function changed(): array
    {
        $a = static fn (array $inputs) => ['a' => new Action('a', $inputs, static fn () => null)];

        return [
            'names' => [['b' => new Action('b', [], static fn () => null)], $a([]), 'other action names'],
            'input name' => [$a(['x' => Gen::bool()]), $a(['y' => Gen::bool()]), 'other inputs'],
            'type' => [$a(['x' => Gen::bool()]), $a(['x' => Gen::string()]), 'other inputs'],
            'minimum' => [$a(['x' => Gen::int(0, 5)]), $a(['x' => Gen::int(1, 5)]), 'other inputs'],
            'maximum' => [$a(['x' => Gen::int(0, 5)]), $a(['x' => Gen::int(0, 6)]), 'other inputs'],
            'list length' => [$a(['x' => Gen::choice([1])]), $a(['x' => Gen::choice([1, 2])]), 'other inputs'],
        ];
    }

    #[DataProvider('changed')]
    public function testChangedDeclarationsAreAConfigurationError(array $now, array $first, string $message): void
    {
        $this->expectException(ConfigurationError::class);
        $this->expectExceptionMessage($message);

        $this->execute(array_values($now), [], declared: $first);
    }

    public function testTheFirstAvailableActionInTheOrderIsCalled(): void
    {
        $this->execute([self::action('a', when: static fn () => false), self::action('b'), self::action('c')]);

        $this->assertSame(['b' => true], $this->tally->accepted);
        // c was not reached, but it was available. a was not.
        $this->assertSame(['b' => true, 'c' => true], $this->tally->available);
    }

    public function testAnActionWithAnEmptyChoiceIsNotAvailable(): void
    {
        $empty = ['x' => Gen::choice(static fn () => [])];

        $this->execute(
            [self::action('a', inputs: $empty), self::action('b'), self::action('c', inputs: $empty)],
            [new Step(['a', 'b', 'c'], ['a' => ['x' => 0], 'c' => ['x' => 0]])],
        );

        $this->assertSame(['b' => true], $this->tally->available);
    }

    public function testANewStepWithNothingAvailableEndsTheRun(): void
    {
        $asked = 0;
        $never = static function () use (&$asked) { $asked++; return false; };

        $this->assertNull($this->execute([self::action(when: $never)], [new Step(['a'], []), new Step(['a'], [])]));
        $this->assertSame(1, $asked);
    }

    public function testAPinnedStepThatCannotRunIsSkipped(): void
    {
        $pinned = new Step(['a', 'b'], []);
        $pinned->pin->action = 'a';

        $this->execute([self::action('a', when: static fn () => false), self::action('b')], [$pinned, new Step(['b'], [])]);

        $this->assertSame(['b' => true], $this->tally->accepted);
    }

    public function testAStepKeepsItsActionAndChoicePositionOnReplay(): void
    {
        $list = ['p', 'q', 'r'];
        $seen = [];
        $actions = [self::action(
            call: function (string $x) use (&$seen) { $seen[] = $x; },
            inputs: ['x' => Gen::choice(function () use (&$list) { return $list; })],
        )];
        $step = new Step(['a'], ['a' => ['x' => 4]]);

        $this->execute($actions, [$step]);   // 4 % 3 = position 1
        $list = ['s', 't'];
        $this->execute($actions, [$step]);   // the pinned position 1, not 4 % 2
        $list = ['u'];
        $this->execute($actions, [$step]);   // position 1 is gone, so the step is skipped

        $this->assertSame(['q', 't'], $seen);
        $this->assertSame(['a', ['x' => 1]], [$step->pin->action, $step->pin->positions]);
    }

    public function testAFixedChoiceUsesTheGeneratedPosition(): void
    {
        $seen = null;

        $this->execute(
            [self::action(call: function ($x) use (&$seen) { $seen = $x; }, inputs: ['x' => Gen::choice(['k' => 'p', 'l' => 'q'])])],
            [new Step(['a'], ['a' => ['x' => 1]])],
        );

        $this->assertSame('q', $seen);
    }

    public function testAnEarlierRunDoesNotChangeHowOftenConditionsAreCalled(): void
    {
        $calls = 0;
        $actions = [self::action(), self::action('b', when: function () use (&$calls) { $calls++; return true; })];

        $this->execute($actions);
        $first = $calls;
        $this->execute($actions);

        $this->assertSame($first, $calls - $first);
    }

    public function testAConditionThatIsNotBoolFails(): void
    {
        $this->assertSame('UnexpectedValueException: when() of action a must return bool.', $this->execute([self::action(when: static fn () => 1)])->message);
    }

    public function testInputsAreRenderedAsTheLibraryPassedThem(): void
    {
        $failure = $this->execute(
            [self::action(call: static function (array $x): void { $x[] = 2; throw new \LogicException('x'); }, inputs: ["x\n" => Gen::choice([[1]])])],
            [new Step(['a'], ['a' => ["x\n" => 0]])],
        );

        $this->assertSame(['a(x\n: [1])'], $failure->lines());
    }
}
