<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal */
final class SupportedLaravel
{
    public const MAJORS = [12, 13];

    public static function includes(string $version): bool
    {
        return in_array((int) $version, self::MAJORS, true);
    }
}
