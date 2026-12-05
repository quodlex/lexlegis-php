<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal A reset failed or the law cannot run safely. Everything stops. */
final class LawStopped extends \RuntimeException
{
    public static function because(string $class, string $cause, ?\Throwable $previous = null): self
    {
        return new self(sprintf('Law %s stopped: %s', LawName::of($class), Text::block($cause)), 0, $previous);
    }

    /**
     * @param non-empty-array<string, \Throwable> $errors hook name => error, in the order they happened
     * @param \Throwable|null $thrown what the run itself threw, which this stop replaces
     */
    public static function hooks(string $class, array $errors, ?\Throwable $thrown = null): self
    {
        $causes = array_map(
            static fn (string $hook, \Throwable $e) => sprintf('%s threw %s: %s', $hook, $e::class, $e->getMessage()),
            array_keys($errors),
            $errors,
        );

        if ($thrown !== null) {
            $causes[] = sprintf('The run had also thrown %s: %s', $thrown::class, $thrown->getMessage());
        }

        return self::because($class, implode("\n", $causes), reset($errors));
    }

    /** Keeps an earlier stop that this one would otherwise replace. */
    public function after(?self $first): self
    {
        return $first === null
            ? $this
            : new self($first->getMessage() . "\n" . $this->getMessage(), 0, $first->getPrevious() ?? $this->getPrevious());
    }

    /** Adds the failure that shrinking worked on, so that the stop does not hide it. */
    public function shrinking(Failure $failure, int $seed): self
    {
        return new self(
            "{$this->getMessage()}\nShrinking stopped. The failure it worked on {$failure->report($seed)}",
            0,
            $this->getPrevious(),
        );
    }

    /** Adds where it happened, and the failure of the run that the stop would otherwise hide. */
    public function during(int $run, ?Failure $failure, int $seed): self
    {
        $message = sprintf('%s (%s)', $this->getMessage(), $run === 0 ? 'setup run' : "run {$run}");

        if ($failure !== null) {
            $message .= "\nThe run had also failed {$failure->report($seed)}";
        }

        return new self($message, 0, $this->getPrevious());
    }
}
