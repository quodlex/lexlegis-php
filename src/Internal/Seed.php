<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal */
final class Seed
{
    /** @param string|false $variable the value of LEXLEGIS_SEED, false if not set */
    public static function from(string|false $variable): int
    {
        if ($variable === false) {
            return random_int(0, PHP_INT_MAX);
        }

        // The round trip rejects signs, spaces, fractions and values above PHP_INT_MAX.
        if (! ctype_digit($variable) || (string) (int) $variable !== $variable) {
            throw new ConfigurationError(sprintf(
                'LEXLEGIS_SEED must be a whole number from 0 to %d, got "%s".',
                PHP_INT_MAX,
                addcslashes($variable, "\0..\37\177"),
            ));
        }

        return (int) $variable;
    }
}
