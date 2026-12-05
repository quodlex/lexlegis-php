<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Engine;

/** @internal See doc/design/step-format.md. */
final class Step
{
    /**
     * @param list<string> $order action names, in the order of preference
     * @param array<string, array<string, mixed>> $inputs action name => input name => value
     */
    public function __construct(
        public readonly array $order,
        public readonly array $inputs,
        public readonly Pin $pin = new Pin(),
    ) {}
}
