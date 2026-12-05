<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Command;

/** @internal */
final class Arguments
{
    private function __construct(public readonly ?string $configuration, public readonly ?string $json, public readonly ?string $law) {}

    /**
     * @param list<string> $arguments
     * @return self|null null for a usage error, and for --help
     */
    public static function parse(array $arguments): ?self
    {
        $values = ['configuration' => null, 'json' => null, 'law' => null];

        foreach ($arguments as $argument) {
            if (! preg_match('/^--(configuration|json|law)=(.+)$/s', $argument, $match) || $values[$match[1]] !== null) {
                return null;
            }
            $values[$match[1]] = $match[2];
        }

        return new self(...$values);
    }
}
