<?php

declare(strict_types=1);

namespace Lexlegis;

use Closure;
use Lexlegis\Internal\Command\Channel;
use Lexlegis\Internal\ConfigurationError;
use Lexlegis\Internal\Engine\Search;
use Lexlegis\Internal\Failure;
use Lexlegis\Internal\Generator;
use Lexlegis\Internal\LawName;
use Lexlegis\Internal\LawScan;
use Lexlegis\Internal\LawStopped;
use Lexlegis\Internal\Run;
use Lexlegis\Internal\Seed;
use Lexlegis\Internal\Shrink;
use Lexlegis\Internal\Tally;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;

abstract class Law extends TestCase
{
    /** The first stop in this process. State was not reset, so no later result can be trusted. */
    private static ?LawStopped $stopped = null;

    /** @var list<string>|null the same for every law, so laws/ is scanned once in a process */
    private static ?array $problems = null;

    private int $run = 0;

    /** The number of the search run that the current run belongs to. Shrinking keeps the failing one. */
    private int $case = 0;

    /** Runs before each run. */
    protected function beforeRun(): void {}

    /** Runs after each run, also after a failed run or a failed beforeRun(). */
    protected function afterRun(): void {}

    abstract protected function given(): void;

    /** @return list<Action> */
    abstract protected function actions(): array;

    abstract protected function check(): void;

    /** @return list<class-string<\Throwable>> */
    protected function rejections(): array
    {
        return [];
    }

    protected function runs(): int
    {
        return 500;
    }

    protected function maxActions(): int
    {
        return 20;
    }

    /** @param array<string, Generator> $inputs */
    final protected function action(string $name, array $inputs, Closure $call): Action
    {
        foreach ($inputs as $input => $generator) {
            if (! is_string($input) || ! $generator instanceof Generator) {
                throw new ConfigurationError("Action {$name}: \$inputs must map an input name to a Gen generator, for example ['amount' => Gen::int(1, 9)].");
            }
        }

        $parameters = new \ReflectionFunction($call);
        $count = count($inputs);

        if ($parameters->getNumberOfRequiredParameters() > $count
            || (! $parameters->isVariadic() && $parameters->getNumberOfParameters() < $count)) {
            throw new ConfigurationError("Action {$name}: the closure does not accept {$count} arguments. Declare one parameter for each input.");
        }

        return new Action($name, $inputs, $call);
    }

    #[Test]
    final public function law(): void
    {
        if (self::$stopped !== null) {
            throw new LawStopped(sprintf(
                "Law %s did not run, because of an earlier stop in this process:\n%s",
                LawName::of(static::class),
                self::$stopped->getMessage(),
            ), 0, self::$stopped);
        }

        // Under process isolation the static property is empty again.
        if (($cause = Channel::stopped()) !== null) {
            throw new LawStopped(sprintf("Law %s did not run, because of an earlier stop:\n%s", LawName::of(static::class), $cause));
        }

        // Every law, so that neither of two laws with one name passes, also when a filter selects one.
        if ((self::$problems ??= LawScan::problems(LawScan::directory())) !== []) {
            throw new ConfigurationError(implode("\n", self::$problems));
        }

        $seed = Seed::from(getenv('LEXLEGIS_SEED'));

        try {
            // Read inside an adapter's run, so they can use the application. No hook: nothing has run yet.
            $runs = $length = 0;
            $rejections = [];
            (new static($this->name()))->runOnce(static function (self $law) use (&$runs, &$length, &$rejections): void {
                try {
                    $runs = $law->limit('runs', $law->runs());
                    $length = $law->limit('maxActions', $law->maxActions());
                    $rejections = $law->declaredRejections();
                } finally {
                    // No step ran, so a mock that the boot set up cannot be judged, also after a skip or an error.
                    $law->discardMockery();
                }
            }, $this->dataSeed($seed));

            // One setup before the search, to learn the actions and their input types.
            $declared = [];
            $failure = $this->oneRun($seed, static function (self $law) use (&$declared): ?Failure {
                try {
                    $law->given();
                    $declared = $law->declaredActions();
                } catch (ConfigurationError|SkippedTest|IncompleteTest $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    return Failure::thrown($e);
                }

                return null;
            });

            $tally = new Tally();
            $run = fn (array $steps): ?Failure => $this->oneRun(
                $seed,
                static fn (self $law): ?Failure => (new Run($law->given(...), $law->declaredActions(...), static fn () => $law->checkAndNote($tally), $rejections, $tally, $law->verifyMocks(...)))
                    ->execute($steps, $declared),
            );

            $search = function (array $steps) use ($run): ?Failure {
                $this->case++;

                return $run($steps);
            };

            if ($failure === null && ($found = Search::find(static::class, $declared, $runs, $length, $seed, $search)) !== null) {
                try {
                    $failure = Shrink::of($found, $declared, $run);
                } catch (LawStopped $e) {
                    throw $e->shrinking($found, $seed);
                } catch (ConfigurationError $e) {
                    // For example state that a reset keeps. The error must not hide what was found.
                    throw new ConfigurationError("{$e->getMessage()}\nShrinking stopped. The failure it worked on {$found->report($seed)}", 0, $e);
                }
            }

            // Judged once, after the last run, and only if nothing else failed.
            if ($failure === null && ($cause = $tally->vacuity(array_keys($declared))) !== null) {
                $failure = new Failure('vacuous', $cause, []);
            }
        } catch (LawStopped $e) {
            Channel::stop($e->getMessage());

            throw self::$stopped = $e;
        } catch (ConfigurationError $e) {
            // Some are raised where the class is not known.
            throw str_starts_with($e->getMessage(), static::class)
                ? $e
                : new ConfigurationError(static::class . ": {$e->getMessage()}", 0, $e);
        }

        // Without the setup run, which only reads the declarations.
        Channel::result(static::class, $seed, $this->run - 1, $failure);

        if ($failure !== null) {
            $this->fail(sprintf(
                'Law %s failed %s',
                LawName::of(static::class),
                $failure->report($seed, $this->run - 1),
            ));
        }
    }

    /**
     * One run on a new law object: the reset hooks around the body.
     *
     * @param Closure(self): ?Failure $body
     */
    private function oneRun(int $seed, Closure $body): ?Failure
    {
        // The first call is the setup run, so the runs of the search count from 1.
        $number = $this->run++;
        // A new object per run, so no property survives from the run before.
        $law = new static($this->name());
        $failure = null;
        $errors = [];
        $thrown = null;

        try {
            $law->runOnce(static function (self $law) use ($body, &$failure, &$errors, &$thrown): void {
                try {
                    $law->beforeRun();
                } catch (\Throwable $e) {
                    $errors['beforeRun()'] = $e;
                }

                try {
                    if ($errors === []) {
                        $failure = $body($law);
                    }
                } catch (\Throwable $e) {
                    $thrown = $e;

                    throw $e;
                } finally {
                    try {
                        $law->afterRun();
                    } catch (\Throwable $e) {
                        $errors['afterRun()'] = $e;
                    }

                    $law->discardMockery();

                    if ($errors !== []) {
                        throw LawStopped::hooks($law::class, $errors, $thrown);
                    }
                }

                // After afterRun(), and also for a failed run, which never reaches verifyMocks().
                $law->refuseExpectMethods();
            }, $this->dataSeed($seed));
        } catch (LawStopped $e) {
            throw $e->during($number, $failure, $seed);
        }

        // A mock expectation counts on the object of the run. PHPUnit reads the count of this one.
        $this->addToAssertionCount($law->numberOfAssertionsPerformed());
        if ($law->doesNotPerformAssertions()) {
            $this->expectNotToPerformAssertions();
        }

        return $failure;
    }

    /** For the random data of one run (ADR 0007). */
    private function dataSeed(int $seed): int
    {
        return crc32("{$seed}:{$this->case}");
    }

    /**
     * @internal Adapters wrap this, outside the hooks of the developer.
     * @param Closure(self): void $body
     */
    protected function runOnce(Closure $body, int $dataSeed): void
    {
        $body($this);
    }

    /** Notes whether check() verified something: a law whose check() never does is vacuous. */
    private function checkAndNote(Tally $tally): void
    {
        $before = $this->verifications();
        $this->check();
        $tally->verified = $tally->verified || $this->verifications() > $before;
    }

    /**
     * Assertions made, and mock expectations that are judged at the end of the run.
     * shortcut: reads a private PHPUnit property. Check it for each supported PHPUnit version.
     */
    private function verifications(): int
    {
        $count = Assert::getCount() + $this->numberOfAssertionsPerformed();

        foreach ((new \ReflectionProperty(TestCase::class, 'mockObjects'))->getValue($this) as $mock) {
            $count += (int) $mock['mockObject']->__phpunit_hasInvocationCountRule();
        }

        return class_exists(\Mockery::class) ? $count + \Mockery::getContainer()->mockery_getExpectationCount() : $count;
    }

    /**
     * PHPUnit and Mockery verify mocks only of the test object that PHPUnit runs, not of the object of a run.
     * shortcut: calls a private PHPUnit method. Check it for each supported PHPUnit version.
     */
    private function verifyMocks(): void
    {
        // A mock without expectations raises a notice, which needs this value on a test that never ran.
        $this->valueObjectForEvents();
        (new \ReflectionMethod(TestCase::class, 'verifyMockObjects'))->invoke($this);

        if (class_exists(\Mockery::class)) {
            $this->addToAssertionCount(\Mockery::getContainer()->mockery_getExpectationCount());

            try {
                \Mockery::close();
            } catch (\Mockery\Exception\InvalidCountException $e) {
                throw new AssertionFailedError($e->getMessage(), 0, $e);
            }
        }
    }

    /** PHPUnit judges these only on the test it runs, so on a run object they would pass without a check. */
    private function refuseExpectMethods(): void
    {
        foreach (['expectedException', 'expectedExceptionMessage', 'expectedExceptionMessageRegExp', 'expectedExceptionCode', 'outputExpectedString', 'outputExpectedRegex',
            'expectErrorLog', 'expectedUserDeprecationMessage', 'expectedUserDeprecationMessageRegularExpression'] as $property) {
            if (! in_array((new \ReflectionProperty(TestCase::class, $property))->getValue($this), [null, false, []], true)) {
                throw new ConfigurationError(static::class . ': PHPUnit expect*() methods for exceptions, output, error log and deprecations do not work in a law. Assert in check(), or use rejections().');
            }
        }
    }

    /** @internal Drops what a run that did not reach verifyMocks() left, so that it cannot affect a later run. */
    final protected function discardMockery(): void
    {
        if (class_exists(\Mockery::class)) {
            try {
                \Mockery::close();
            } catch (\Throwable) {
                // The run already has its result.
            }
        }
    }

    /** @return array<string, Action> */
    private function declaredActions(): array
    {
        $actions = [];

        try {
            $declared = $this->actions();
        } catch (ConfigurationError $e) {
            // From action(), when() or Gen, which do not know the class.
            throw new ConfigurationError(static::class . "::actions(): {$e->getMessage()}", 0, $e);
        }

        foreach ($declared as $action) {
            if (! $action instanceof Action) {
                throw new ConfigurationError(static::class . '::actions() must return only Action values. Build each one with $this->action().');
            }
            if (isset($actions[$action->name])) {
                throw new ConfigurationError(static::class . "::actions(): Two actions have the name {$action->name}. Give each action its own name.");
            }
            $actions[$action->name] = $action;
        }

        if ($actions === []) {
            throw new ConfigurationError(static::class . '::actions() returned no action. Return one $this->action() or more.');
        }

        return $actions;
    }

    /** @return list<class-string<\Throwable>> */
    private function declaredRejections(): array
    {
        $rejections = $this->rejections();

        foreach ($rejections as $class) {
            if (! is_string($class) || ! (class_exists($class) || interface_exists($class)) || ! is_a($class, \Throwable::class, true)) {
                $name = is_string($class) ? $class : get_debug_type($class);
                throw new ConfigurationError(static::class . "::rejections(): {$name} is not a Throwable type. Return class or interface names of Throwable types.");
            }
        }

        return $rejections;
    }

    private function limit(string $method, int $value): int
    {
        if ($value < 1) {
            throw new ConfigurationError(static::class . "::{$method}() must return 1 or more, got {$value}.");
        }

        return $value;
    }
}
