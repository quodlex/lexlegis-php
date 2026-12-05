<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Engine;

use Closure;
use Lexlegis\Action;
use Rasuvaeff\PropertyTesting\Runner\Falsified;
use Rasuvaeff\PropertyTesting\Runner\Passed;
use Rasuvaeff\PropertyTesting\Runner\PropertyConfig;
use Rasuvaeff\PropertyTesting\Runner\PropertyDefinition;
use Rasuvaeff\PropertyTesting\Runner\PropertyRunner;
use Rasuvaeff\PropertyTesting\Runner\ShrinkMode;
use Rasuvaeff\PropertyTesting\Runner\TrialExecutor;
use Rasuvaeff\PropertyTesting\Runner\TrialOutcome;

/** @internal The only code that drives the property testing library. */
final class Search
{
    /**
     * @param array<string, Action> $actions
     * @param Closure(list<Step>): ?\Lexlegis\Internal\Failure $run
     */
    public static function find(
        string $law,
        array $actions,
        int $runs,
        int $length,
        int $seed,
        Closure $run,
    ): ?\Lexlegis\Internal\Failure {
        $executor = new class ($run) implements TrialExecutor {
            public ?\Lexlegis\Internal\Failure $failure = null;

            public function __construct(private readonly Closure $run) {}

            public function execute(array $arguments): TrialOutcome
            {
                // Anything thrown here (a boot failure, a wrong declaration) ends the search.
                $this->failure = ($this->run)($arguments['steps']);

                return $this->failure === null
                    ? TrialOutcome::passed()
                    : TrialOutcome::failed(new \RuntimeException($this->failure->reason));
            }
        };

        $result = (new PropertyRunner())->run(new PropertyDefinition(
            $law,
            $law,
            ['steps' => new Sequences($actions, $length)],
            ['steps'],
            new PropertyConfig(runs: $runs, seed: $seed, shrink: ShrinkMode::Off, flakyReplays: 0),
        ), $executor);

        return match (true) {
            $result instanceof Passed => null,
            $result instanceof Falsified => $executor->failure,
            default => throw new \LogicException('Unexpected search result: ' . $result::class),
        };
    }
}
