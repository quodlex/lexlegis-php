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
        [$causes, $outcomes, $preparing, $suites, $selected, $scanned, $finished] = self::read($events);

        if ($suites !== null && ! in_array('laws', $suites, true)) {
            $causes[] = 'the PHPUnit configuration has no test suite named laws';
        }

        if ($selected === null) {
            $causes[] = 'PHPUnit ended before it ran the laws. Read its output.';

            return new self(2, [], $causes);
        }

        array_push($causes, ...self::unselected($scanned ?? [], $selected, $law));

        $laws = [];
        $failed = false;

        foreach ($selected as $test => $class) {
            $result = $results[$class] ?? null;

            if (self::complete($result, array_column($outcomes[$test] ?? [], 'outcome'))) {
                $failed = $failed || $result['status'] === 'failed';
                $laws[$class] = ['name' => LawName::of($class)] + $result;
                continue;
            }

            $causes[] = self::notRun(LawName::of($class), $outcomes[$test] ?? [], isset($preparing[$test]), $finished);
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

    /**
     * @param list<array<string, mixed>> $events
     * @return array{0: list<string>, 1: array<string, list<array<string, mixed>>>, 2: array<string, true>, 3: list<string>|null, 4: array<string, string>|null, 5: list<string>|null, 6: bool}
     *         the causes, outcomes by test, tests that started preparing, suites, selected tests, scanned classes, whether PHPUnit finished
     */
    private static function read(array $events): array
    {
        $causes = $outcomes = $preparing = [];
        $suites = $selected = $scanned = null;
        $finished = false;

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

        return [$causes, $outcomes, $preparing, $suites, $selected, $scanned, $finished];
    }

    /**
     * @param list<string> $scanned
     * @param array<string, string> $selected
     * @return list<string>
     */
    private static function unselected(array $scanned, array $selected, ?string $law): array
    {
        $causes = [];
        $expected = $scanned;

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

        return $causes;
    }

    /**
     * @param array<string, mixed>|null $result
     * @param list<string> $seen
     */
    private static function complete(?array $result, array $seen): bool
    {
        return $result !== null && ($result['status'] === 'failed' ? in_array('failed', $seen, true) : $seen === ['passed']);
    }

    /** @param list<array<string, mixed>> $outcomes */
    private static function notRun(string $name, array $outcomes, bool $preparing, bool $finished): string
    {
        $other = array_values(array_filter($outcomes, static fn (array $o) => $o['outcome'] !== 'passed'))[0] ?? null;

        return match (true) {
            $other !== null => "Law $name did not run: {$other['outcome']}: {$other['message']}",
            $outcomes === [] && $preparing && ! $finished => "the process ended during law $name",
            $outcomes === [] && ! $preparing => "Law $name did not run: it was not started",
            default => "Law $name did not run: it has no complete result",
        };
    }
}
