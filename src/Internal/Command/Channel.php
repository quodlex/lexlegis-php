<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Command;

use Lexlegis\Internal\Failure;

/**
 * @internal Files in a private directory, through which the PHPUnit process tells the command what happened.
 * Without the variable, which only the command sets, nothing is written (RP-7).
 */
final class Channel
{
    public const VARIABLE = 'LEXLEGIS_RESULTS';

    /** Mapped input values and messages can hold bytes that are not UTF-8, and floats such as 1.0. */
    public static function result(string $class, int $seed, int $runs, ?Failure $failure): void
    {
        if (($dir = self::dir()) === null) {
            return;
        }

        $file = "$dir/result-" . hash('sha256', $class);
        $result = ['class' => $class, 'status' => $failure === null ? 'passed' : 'failed', 'seed' => $seed, 'runs' => $runs];
        if ($failure !== null) {
            $result += ['reason' => $failure->reason, 'message' => $failure->message, 'at' => $failure->at, 'steps' => $failure->steps];
        }
        file_put_contents("$file.tmp", json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION));
        rename("$file.tmp", $file);
    }

    /** A file, because under process isolation the next law starts in a new process. */
    public static function stop(string $cause): void
    {
        if (($dir = self::dir()) !== null && ! is_file("$dir/stop")) {
            file_put_contents("$dir/stop", $cause);
        }
    }

    public static function stopped(): ?string
    {
        $dir = self::dir();

        return $dir !== null && is_file("$dir/stop") ? file_get_contents("$dir/stop") : null;
    }

    /** @param array<string, mixed> $event written at once, so it survives the end of the process */
    public static function event(array $event): void
    {
        if (($dir = self::dir()) !== null) {
            file_put_contents("$dir/events", json_encode($event, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND);
        }
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, array<string, mixed>>} events, and results by class */
    public static function read(string $dir): array
    {
        $events = is_file("$dir/events")
            ? array_values(array_filter(array_map(static fn (string $line) => json_decode($line, true), file("$dir/events")), 'is_array'))
            : [];
        $results = [];

        // Not glob(): TMPDIR can hold pattern characters.
        foreach (preg_grep('/^result-/', scandir($dir)) as $name) {
            $file = "$dir/$name";
            $result = json_decode(file_get_contents($file), true);
            if (isset($result['class'], $result['status'], $result['seed'], $result['runs'])
                && ($result['status'] !== 'failed' || isset($result['reason'], $result['message'], $result['steps']))) {
                $results[$result['class']] = $result;
            }
        }

        return [$events, $results];
    }

    private static function dir(): ?string
    {
        return getenv(self::VARIABLE) ?: null;
    }
}
