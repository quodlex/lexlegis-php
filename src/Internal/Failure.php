<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

use Lexlegis\Internal\Engine\Step;

/** @internal */
final class Failure
{
    /**
     * @param list<array{action: string, input: array<mixed>, rejected: bool}> $steps input values are mapped (Text::map)
     * @param list<Step> $ran the steps that the run executed, without the skipped ones
     * @param class-string<\Throwable>|null $error the class that was thrown, for reason "error"
     * @param string|null $at file and line of the throw, for reason "error"
     * @param bool $atEnd failed in the verification after the last check, not in check()
     */
    public function __construct(
        public readonly string $reason,
        public readonly string $message,
        public readonly array $steps,
        public readonly array $ran = [],
        public readonly ?string $error = null,
        public readonly ?string $at = null,
        public readonly bool $atEnd = false,
    ) {}

    /**
     * @param list<array{action: string, input: array<mixed>, rejected: bool}> $steps
     * @param list<Step> $ran
     */
    public static function thrown(\Throwable $e, array $steps = [], array $ran = []): self
    {
        $message = get_debug_type($e) . ($e->getMessage() === '' ? '' : ": {$e->getMessage()}");

        return new self('error', $message, $steps, $ran, $e::class, "{$e->getFile()}:{$e->getLine()}");
    }

    /** The text report from the reason on (RP-1). */
    public function report(int $seed, ?int $runs = null): string
    {
        $text = sprintf('(reason: %s): %s', $this->reason, Text::block($this->message));

        if ($this->at !== null) {
            $text .= "\nthrown at: " . Text::line($this->at);
        }

        $text .= "\nseed: {$seed}" . ($runs === null ? '' : "\nruns: {$runs}") . "\nreplay: LEXLEGIS_SEED={$seed}";

        // A vacuous law has no sequence to show.
        if ($this->reason === 'vacuous') {
            return $text;
        }
        if ($this->steps === []) {
            return "{$text}\nsteps: none (no step ran)";
        }

        $text .= "\nsteps:";
        foreach ($this->lines() as $i => $line) {
            $text .= sprintf("\n  %d. %s", $i + 1, $line);
        }

        return $text;
    }

    /** @return list<string> the steps as the text report shows them */
    public function lines(): array
    {
        return array_map(static fn (array $step) => sprintf(
            '%s(%s)%s',
            Text::line($step['action']),
            implode(', ', array_map(
                static fn (int|string $input, mixed $value) => Text::line((string) $input) . ': ' . Text::value($value),
                array_keys($step['input']),
                $step['input'],
            )),
            $step['rejected'] ? ' [rejected]' : '',
        ), $this->steps);
    }

    /** Messages can differ between two runs of the same failure. */
    public function sameAs(self $other): bool
    {
        return $this->reason === $other->reason && $this->error === $other->error && $this->atEnd === $other->atEnd;
    }

    public function with(string $note): self
    {
        return new self($this->reason, "{$this->message}\n{$note}", $this->steps, $this->ran, $this->error, $this->at, $this->atEnd);
    }
}
