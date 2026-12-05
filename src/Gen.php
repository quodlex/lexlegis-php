<?php

declare(strict_types=1);

namespace Lexlegis;

use Closure;
use Lexlegis\Internal\ConfigurationError;
use Lexlegis\Internal\Generator;

final class Gen
{
    public static function int(int $min, int $max): Generator
    {
        if ($min > $max) {
            throw new ConfigurationError("Gen::int({$min}, {$max}): the minimum is greater than the maximum. Pass the smaller bound first.");
        }

        return new Generator('int', min: $min, max: $max);
    }

    public static function bool(): Generator
    {
        return new Generator('bool');
    }

    public static function string(): Generator
    {
        return new Generator('string');
    }

    /** @param array<mixed>|Closure(): array<mixed> $values */
    public static function choice(array|Closure $values): Generator
    {
        if ($values === []) {
            throw new ConfigurationError('Gen::choice([]): the list is empty. Pass one value or more, or a closure that returns the list.');
        }

        return new Generator('choice', values: is_array($values) ? array_values($values) : $values);
    }
}
