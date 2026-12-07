<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

use Closure;
use Lexlegis\Action;
use Lexlegis\Internal\Engine\Pin;
use Lexlegis\Internal\Engine\Step;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;

/**
 * @internal Searches for a shorter sequence and smaller values with the same failure (ADR 0006).
 * Nothing here is random, so a replay with the same seed gives the same result.
 */
final class Shrink
{
    public const LIMIT = 1000;

    private int $candidates = 0;

    /**
     * @param array<string, Action> $actions
     * @param Closure(list<Step>): ?Failure $run
     */
    private function __construct(private readonly array $actions, private readonly Closure $run, private Failure $best) {}

    /**
     * @param array<string, Action> $actions
     * @param Closure(list<Step>): ?Failure $run
     */
    public static function of(Failure $original, array $actions, Closure $run): Failure
    {
        // It failed before the first step.
        if ($original->ran === []) {
            return $original;
        }

        $shrink = new self($actions, $run, $original);

        // One repeat first. It is not counted as a candidate.
        $repeat = $shrink->attempt($original->ran);
        if ($repeat === null) {
            return $original->with('The failure did not repeat, so the steps are not shortened. Look for state that a reset keeps, or for randomness.');
        }
        $shrink->best = $repeat;

        do {
            $before = $shrink->best;
            $shrink->removeSteps();
            $shrink->shrinkValues();
            // The costly pass, only when the others are stuck.
            if ($shrink->best === $before) {
                $shrink->removeAndOffset();
            }
        } while ($shrink->best !== $before && $shrink->candidates < self::LIMIT);

        return $shrink->candidates < self::LIMIT
            ? $shrink->best
            : $shrink->best->with(sprintf('Shrinking stopped at the limit of %d runs.', self::LIMIT));
    }

    /**
     * @param list<Step> $steps
     * @return Failure|null the failure of these steps, if it is the same failure
     */
    private function attempt(array $steps): ?Failure
    {
        try {
            $failure = ($this->run)($steps);
        } catch (SkippedTest|IncompleteTest) {
            return null; // A skip must not hide the failure that was found.
        }

        return $failure !== null && $failure->sameAs($this->best) ? $failure : null;
    }

    private function spent(): bool
    {
        return $this->candidates >= self::LIMIT;
    }

    /** @param list<Step> $steps */
    private function accept(array $steps): bool
    {
        if ($this->spent()) {
            return false;
        }
        $this->candidates++;

        // A step that never got an action is pinned by its run. A rejected candidate must not pin the original.
        $failure = $this->attempt(array_map(
            static fn (Step $step) => $step->pin->action === null ? new Step($step->order, $step->inputs) : $step,
            $steps,
        ));
        if ($failure === null) {
            return false;
        }
        $this->best = $failure;

        return true;
    }

    /** Removes blocks of steps, large blocks first. */
    private function removeSteps(): void
    {
        for ($size = count($this->best->ran); $size > 0; $size = intdiv($size, 2)) {
            $i = 0;
            while ($i < count($this->best->ran) && ! $this->spent()) {
                $steps = $this->best->ran;
                array_splice($steps, $i, $size);

                // An accepted candidate moves later steps to this index.
                if (! $this->accept($steps)) {
                    $i += $size;
                }
            }
        }
    }

    /**
     * Removes one step and moves one later integer by an integer of that step, up or down.
     * For a fault that needs an exact total, where neither change fails alone.
     */
    private function removeAndOffset(): void
    {
        $i = 0;
        while ($i < count($this->best->ran) - 1 && ! $this->spent()) {
            // An accepted candidate moves the next step to this index, so it is tried again.
            if (! $this->offset($i)) {
                $i++;
            }
        }
    }

    private function offset(int $i): bool
    {
        $removed = $this->integers($this->best->ran[$i]);
        // The last step first: it is most often the one that fails.
        for ($j = count($this->best->ran) - 1; $j > $i && ! $this->spent(); $j--) {
            if ($this->offsetStep($i, $j, $removed)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, array{0: int, 1: Generator}> $removed the integer inputs of the step that goes */
    private function offsetStep(int $i, int $j, array $removed): bool
    {
        foreach ($this->integers($this->best->ran[$j]) as $input => [$value, $generator]) {
            foreach (self::moves($value, $removed, $generator) as $moved) {
                $steps = $this->best->ran;
                $name = $steps[$j]->pin->action;
                $inputs = $steps[$j]->inputs;
                $inputs[$name][$input] = $moved;
                $steps[$j] = new Step($steps[$j]->order, $inputs, clone $steps[$j]->pin);
                array_splice($steps, $i, 1);

                if ($this->accept($steps)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, array{0: int, 1: Generator}> $removed
     * @return list<int> the values that stay in the bounds of the generator
     */
    private static function moves(int $value, array $removed, Generator $generator): array
    {
        $moves = [];

        foreach ($removed as [$amount]) {
            foreach ([$value + $amount, $value - $amount] as $moved) {
                // An overflow gives a float.
                if (is_int($moved) && $moved !== $value && $moved >= $generator->min && $moved <= $generator->max) {
                    $moves[] = $moved;
                }
            }
        }

        return $moves;
    }

    /** @return array<string, array{0: int, 1: Generator}> the integer inputs of the action of the step */
    private function integers(Step $step): array
    {
        $name = $step->pin->action;
        $integers = [];

        foreach ($name === null ? [] : $this->actions[$name]->inputs as $input => $generator) {
            if ($generator->type === 'int') {
                $integers[$input] = [$step->inputs[$name][$input], $generator];
            }
        }

        return $integers;
    }

    private function shrinkValues(): void
    {
        for ($i = 0; $i < count($this->best->ran) && ! $this->spent(); $i++) {
            $name = $this->best->ran[$i]->pin->action;
            if ($name === null) {
                continue;
            }

            foreach ($this->actions[$name]->inputs as $input => $generator) {
                // An accepted candidate can be shorter than before.
                if (($this->best->ran[$i]->pin->action ?? null) !== $name) {
                    break;
                }
                $this->shrinkValue($i, $name, (string) $input, $generator);
            }
        }
    }

    private function shrinkValue(int $i, string $name, string $input, Generator $generator): void
    {
        $step = $this->best->ran[$i];
        // A choice from a closure is a position that the pin holds.
        $pinned = $step->pin->positions[$input] ?? null;
        $value = $pinned ?? $step->inputs[$name][$input];

        $try = function (mixed $smaller) use ($i, $name, $input, $pinned): bool {
            $steps = $this->best->ran;
            if (! isset($steps[$i]) || $steps[$i]->pin->action !== $name) {
                return false;
            }
            $inputs = $steps[$i]->inputs;
            $pin = clone $steps[$i]->pin;
            if ($pinned === null) {
                $inputs[$name][$input] = $smaller;
            } else {
                $pin->positions[$input] = $smaller;
            }
            $steps[$i] = new Step($steps[$i]->order, $inputs, $pin);

            return $this->accept($steps);
        };

        match ($generator->type) {
            'bool' => $value && $try(false),
            'string' => self::shorten($value, $try),
            'int' => self::approach(max($generator->min, min(0, $generator->max)), $value, $try),
            'choice' => self::approach(0, $value, $try),
        };
    }

    /**
     * The target first, then a binary search between a value that passes and one that fails.
     *
     * @param Closure(int): bool $fails
     */
    private static function approach(int $target, int $failing, Closure $fails): void
    {
        if ($failing === $target || $fails($target)) {
            return;
        }

        $passing = $target;
        while (abs($failing - $passing) > 1) {
            $middle = $passing + intdiv($failing - $passing, 2);
            if ($fails($middle)) {
                $failing = $middle;
            } else {
                $passing = $middle;
            }
        }
    }

    /** @param Closure(string): bool $fails */
    private static function shorten(string $value, Closure $fails): void
    {
        if ($value === '' || $fails('')) {
            return;
        }

        for ($size = intdiv(mb_strlen($value), 2); $size > 0; $size = intdiv($size, 2)) {
            $i = 0;
            while ($i < mb_strlen($value)) {
                $shorter = mb_substr($value, 0, $i) . mb_substr($value, $i + $size);
                if ($fails($shorter)) {
                    $value = $shorter;
                } else {
                    $i += $size;
                }
            }
        }
    }
}
