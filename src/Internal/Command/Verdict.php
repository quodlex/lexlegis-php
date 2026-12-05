<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Command;

use Lexlegis\Internal\LawName;

/** @internal The exit code rule (RP-3, RP-4): 0 only with a passed result for every selected law. */
final class Verdict
{
    /**
     * @param list<array<string, mixed>> $laws the name and result of each law with a result, in name order
     * @param list<string> $causes why laws did not run
     */
    private function __construct(public readonly int $code, public readonly array $laws, public readonly array $causes) {}

    /**
     * @param list<array<string, mixed>> $events
     * @param array<string, array<string, mixed>> $results by class
     * @param string|null $law the --law name, so PHPUnit leaves out other laws on purpose
     */
    public static function of(array $events, array $results, ?string $law = null): self
    {
        $causes = $laws = $outcomes = $preparing = [];
        $suites = $selected = $scanned = null;
        $finished = $failed = false;

        foreach ($events as $event) {
            match ($event['e']) {
                'suites' => $suites = $event['names'],
                'started' => $selected = $event['tests'],
                'scanned' => $scanned = $event['classes'],
                'preparing' => $preparing[$event['test']] = true,
                'outcome' => $outcomes[$event['test']][] = $event,
                'error' => $causes[] = $event['message'],
                // Other runner warnings do not mean that a law did not run.
                'warning' => str_contains($event['message'], 'XML configuration file did not pass validation')
                    ? $causes[] = "the PHPUnit configuration is not valid: {$event['message']}"
                    : null,
                'finished' => $finished = true,
            };
        }

        if ($suites !== null && ! in_array('laws', $suites, true)) {
            $causes[] = 'the PHPUnit configuration has no test suite named laws';
        }

        if ($selected === null) {
            $causes[] = 'PHPUnit ended before it ran the laws. Read its output.';

            return new self(2, [], $causes);
        }

        $expected = $scanned ?? [];
        if ($law !== null) {
            $named = static fn (string $class) => LawName::of($class) === $law;
            $expected = array_filter($expected, $named);
            if ($expected === [] && array_filter($selected, $named) === []) {
                $causes[] = "no law has the name $law";
            }
        } elseif ($selected === []) {
            $causes[] = 'no law was found';
        }

        foreach (array_diff($expected, $selected) as $class) {
            $causes[] = sprintf('Law %s did not run: PHPUnit did not select it (%s). Check the laws suite and the group excludes.', LawName::of($class), $class);
        }

        foreach ($selected as $test => $class) {
            $name = LawName::of($class);
            $result = $results[$class] ?? null;
            $seen = array_column($outcomes[$test] ?? [], 'outcome');

            if ($result !== null && ($result['status'] === 'failed' ? in_array('failed', $seen, true) : $seen === ['passed'])) {
                $failed = $failed || $result['status'] === 'failed';
                $laws[$class] = ['name' => $name] + $result;
                continue;
            }

            $other = array_values(array_filter($outcomes[$test] ?? [], static fn (array $o) => $o['outcome'] !== 'passed'))[0] ?? null;
            $causes[] = match (true) {
                $other !== null => "Law $name did not run: {$other['outcome']}: {$other['message']}",
                $seen === [] && isset($preparing[$test]) && ! $finished => "the process ended during law $name",
                $seen === [] && ! isset($preparing[$test]) => "Law $name did not run: it was not started",
                default => "Law $name did not run: it has no complete result",
            };
        }

        if (! $finished) {
            $causes[] = 'PHPUnit did not finish';
        }
        if ($scanned === null && $causes === []) {
            $causes[] = 'laws/ was not scanned';
        }

        uksort($laws, static fn (string $a, string $b) => [LawName::of($a), $a] <=> [LawName::of($b), $b]);

        return new self($causes !== [] ? 2 : (int) $failed, array_values($laws), $causes);
    }
}
