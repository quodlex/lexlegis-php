<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Engine;

/** @internal What the first execution of a step decided. */
final class Pin
{
    public ?string $action = null;

    /** @var array<string, int> input name => position, for choice closures */
    public array $positions = [];
}
