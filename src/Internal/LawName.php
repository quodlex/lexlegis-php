<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal */
final class LawName
{
    public static function of(string $class): string
    {
        $short = preg_replace('/Law$/', '', substr(strrchr('\\' . $class, '\\'), 1));

        return strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $short));
    }
}
