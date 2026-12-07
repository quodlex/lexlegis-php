<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

use Closure;

/** @internal What a Gen method declares. The engine turns it into values. */
final class Generator
{
    /** @param list<mixed>|Closure|null $values */
    public function __construct(
        public readonly string $type,
        public readonly int $min = 0,
        public readonly int $max = 0,
        public readonly array|Closure|null $values = null,
    ) {}
}
