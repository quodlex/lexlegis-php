<?php

declare(strict_types=1);

namespace Lexlegis;

use Closure;
use Lexlegis\Internal\Generator;

final class Action
{
    /**
     * @internal Use Law::action().
     * @param array<string, Generator> $inputs
     */
    public function __construct(
        public readonly string $name,
        public readonly array $inputs,
        public readonly Closure $call,
        public readonly ?Closure $condition = null,
    ) {}

    /** @param Closure(): bool $condition */
    public function when(Closure $condition): self
    {
        if ($this->condition !== null) {
            throw new Internal\ConfigurationError("Action {$this->name}: when() was called twice. Join the conditions in one closure.");
        }

        return new self($this->name, $this->inputs, $this->call, $condition);
    }
}
