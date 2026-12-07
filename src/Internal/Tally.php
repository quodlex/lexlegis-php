<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal What happened to each action, and to check(), over all runs of one law. */
final class Tally
{
    /** @var array<string, true> */
    public array $available = [];

    /** @var array<string, class-string> action => one class that rejected it */
    public array $rejected = [];

    /** @var array<string, true> */
    public array $accepted = [];

    /** True once check() verified something. */
    public bool $verified = false;

    /**
     * @param list<string> $names
     * @return string|null why the law is vacuous, or null if every action was accepted and check() verified something
     */
    public function vacuity(array $names): ?string
    {
        $causes = [];

        foreach ($names as $name) {
            if (! isset($this->accepted[$name])) {
                $causes[] = Text::line((string) $name) . match (true) {
                    isset($this->rejected[$name]) => " was always rejected, for example by {$this->rejected[$name]}",
                    isset($this->available[$name]) => ' was never selected',
                    default => ' was never available',
                };
            }
        }

        $vacuous = $causes === [] ? [] : ['no call was accepted: ' . implode('; ', $causes)];

        if (! $this->verified) {
            $vacuous[] = 'check() made no assertion in any run, so it checked no rule. In check(), use a PHPUnit assertion or a Mockery expectation. '
                . 'If check() verifies in another way, call $this->addToAssertionCount(1) after it passes.';
        }

        return $vacuous === [] ? null : implode("\n", $vacuous);
    }
}
