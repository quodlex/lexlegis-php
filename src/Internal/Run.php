<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

use Closure;
use Lexlegis\Action;
use Lexlegis\Internal\Engine\Step;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;
use Throwable;

/** @internal One run: setup, then steps, with the check after each. */
final class Run
{
    /** @var list<array{action: string, input: array<mixed>, rejected: bool}> */
    private array $trace = [];

    /** @var list<Step> */
    private array $ran = [];

    /**
     * @param Closure(): void $given
     * @param Closure(): array<string, Action> $actions
     * @param Closure(): void $check
     * @param list<class-string<Throwable>> $rejections
     */
    public function __construct(
        private readonly Closure $given,
        private readonly Closure $actions,
        private readonly Closure $check,
        private readonly array $rejections,
        private readonly Tally $tally,
        private readonly Closure $verify,
    ) {}

    /**
     * @param list<Step> $steps
     * @param array<string, Action> $declared the actions of the first declaration, which the steps were built from
     */
    public function execute(array $steps, array $declared): ?Failure
    {
        try {
            ($this->given)();
            $actions = ($this->actions)();

            if (array_keys($actions) !== array_keys($declared)) {
                throw new ConfigurationError('actions() returned other action names than in the first run. Return the same names in each run, and use when() to make an action unavailable.');
            }
            if (self::shape($actions) !== self::shape($declared)) {
                throw new ConfigurationError('actions() returned other inputs than in the first run. Use a Gen::choice() closure for values that change.');
            }

            if ($failure = $this->checked()) {
                return $failure;
            }

            foreach ($steps as $step) {
                // Added before the selection, which can throw. Shrinking needs this step then.
                $this->ran[] = $step;
                $selected = $this->select($step, $actions);

                if ($selected === null) {
                    array_pop($this->ran);
                    // A pinned step that cannot run is skipped. A new step that finds nothing ends the run.
                    if ($step->pin->action !== null) {
                        continue;
                    }
                    break;
                }

                if ($failure = $this->step(...$selected) ?? $this->checked()) {
                    return $failure;
                }
            }

            // Unmet mock expectations are checks that can only be judged at the end of the run.
            try {
                ($this->verify)();
            } catch (AssertionFailedError $e) {
                return $this->failed($e, atEnd: true);
            }
        } catch (ConfigurationError|SkippedTest|IncompleteTest $e) {
            throw $e;
        } catch (Throwable $e) {
            return Failure::thrown($e, $this->trace, $this->ran);
        }

        return null;
    }

    /**
     * What the generated values depend on: input names, types, bounds and fixed list lengths.
     *
     * @param array<string, Action> $actions
     * @return array<mixed>
     */
    private static function shape(array $actions): array
    {
        return array_map(static fn (Action $action) => array_map(
            static fn (Generator $g) => [$g->type, $g->min, $g->max, is_array($g->values) ? count($g->values) : null],
            $action->inputs,
        ), $actions);
    }

    /**
     * @param array<string, Action> $actions
     * @return array{0: Action, 1: array<string, mixed>}|null
     */
    private function select(Step $step, array $actions): ?array
    {
        $candidates = $step->pin->action === null ? $step->order : [$step->pin->action];

        foreach ($candidates as $name) {
            $action = $actions[$name];

            if (! $this->holds($name, $action)) {
                continue;
            }

            $values = [];
            $positions = [];

            foreach ($action->inputs as $input => $generator) {
                $value = $step->inputs[$name][$input];

                if ($generator->type === 'choice') {
                    $list = $generator->values;

                    if ($list instanceof Closure) {
                        $list = $list();
                        if (! is_array($list)) {
                            throw new \UnexpectedValueException("The choice closure of action {$name} must return an array.");
                        }
                        $list = array_values($list);
                        if ($list === []) {
                            continue 2;
                        }
                        $value = $step->pin->positions[$input] ?? $value % count($list);
                        if (! array_key_exists($value, $list)) {
                            continue 2;
                        }
                        $positions[$input] = $value;
                    }

                    $value = $list[$value];
                }

                $values[$input] = $value;
            }

            $this->tally->available[$name] = true;
            $this->noteAvailable($actions);
            $step->pin->action = $name;
            $step->pin->positions = $positions;

            return [$action, $values];
        }

        return null;
    }

    private function holds(string $name, Action $action): bool
    {
        if ($action->condition === null) {
            return true;
        }

        $holds = ($action->condition)();

        if (! is_bool($holds)) {
            throw new \UnexpectedValueException("when() of action {$name} must return bool.");
        }

        return $holds;
    }

    /**
     * Tells "never selected" from "never available" for actions that the selection did not reach.
     *
     * @param array<string, Action> $actions
     */
    private function noteAvailable(array $actions): void
    {
        foreach ($actions as $name => $action) {
            // Also for an action that is already noted: the calls must not depend on earlier runs, or seeded data shifts.
            if (! $this->holds((string) $name, $action)) {
                continue;
            }

            foreach ($action->inputs as $generator) {
                if ($generator->values instanceof Closure) {
                    $list = ($generator->values)();
                    if (! is_array($list)) {
                        throw new \UnexpectedValueException("The choice closure of action {$name} must return an array.");
                    }
                    if ($list === []) {
                        continue 2;
                    }
                }
            }

            $this->tally->available[$name] = true;
        }
    }

    /** @param array<string, mixed> $values */
    private function step(Action $action, array $values): ?Failure
    {
        // Mapped before the call, so a change that the action makes to its input does not show.
        $record = ['action' => $action->name, 'input' => array_map(static fn (mixed $value) => Text::map($value), $values), 'rejected' => false];

        try {
            ($action->call)(...array_values($values));
        // A call that no mock expects is a broken test double, never a rejection, also under RuntimeException.
        } catch (\PHPUnit\Exception|ConfigurationError|\Mockery\Exception\MockeryExceptionInterface $e) {
            $this->trace[] = $record;

            throw $e;
        } catch (Throwable $e) {
            foreach ($this->rejections as $rejection) {
                if ($e instanceof $rejection) {
                    $this->trace[] = array_replace($record, ['rejected' => true]);
                    $this->tally->rejected[$action->name] = get_debug_type($e);

                    return null;
                }
            }
            $this->trace[] = $record;

            throw $e;
        }

        $this->trace[] = $record;
        $this->tally->accepted[$action->name] = true;

        return null;
    }

    private function checked(): ?Failure
    {
        try {
            ($this->check)();
        } catch (SkippedTest|IncompleteTest $e) {
            throw $e;
        // A Mockery spy that check() verifies is an assertion too.
        } catch (AssertionFailedError|\Mockery\Exception\InvalidCountException $e) {
            return $this->failed($e);
        }

        return null;
    }

    private function failed(Throwable $e, bool $atEnd = false): Failure
    {
        $diff = $e instanceof ExpectationFailedException ? $e->getComparisonFailure()?->getDiff() : null;
        $message = rtrim(($e->getMessage() ?: $e::class) . $diff);

        return new Failure('check', $message, $this->trace, $this->ran, atEnd: $atEnd);
    }
}
