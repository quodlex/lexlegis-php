<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Command;

use Lexlegis\Internal\Failure;
use Lexlegis\Internal\Text;

/** @internal The text and JSON reports of the command (RP-1, RP-2, RP-5). */
final class Report
{
    private const SPEC = '0.1';

    /** @param list<array<string, mixed>> $laws */
    public static function text(array $laws, int $code): string
    {
        $text = "\nlexlegis report\n";

        foreach ($laws as $law) {
            $text .= sprintf("%s: %s, seed %d, runs %d\n", Text::line($law['name']), $law['status'], $law['seed'], $law['runs']);

            if ($law['status'] === 'failed') {
                $failure = new Failure($law['reason'], $law['message'], $law['steps'], at: $law['at'] ?? null);
                $text .= '  ' . str_replace("\n", "\n  ", $failure->report($law['seed'])) . "\n";
            }
        }

        if ($code === 2) {
            return "{$text}The execution is incomplete.\n";
        }

        $failed = count(array_keys(array_column($laws, 'status'), 'failed'));
        $text .= sprintf("\n%d %s: %d passed, %d failed. Exit %d.\n", count($laws), count($laws) === 1 ? 'law' : 'laws', count($laws) - $failed, $failed, $code);

        return $failed === 0 ? "{$text}No failure was found.\n" : $text;
    }

    /** @param list<array<string, mixed>> $laws */
    public static function json(array $laws): string
    {
        $laws = array_map(static function (array $law): array {
            $fields = ['name' => $law['name'], 'status' => $law['status']];
            $failed = $law['status'] === 'failed';

            if ($failed) {
                $fields += ['reason' => $law['reason'], 'message' => $law['message']];
            }
            $fields += ['seed' => $law['seed'], 'runs' => $law['runs']];
            if ($failed) {
                // A list becomes an object, so that no inputs give {}. A cast of other arrays loses keys that start with NUL.
                $fields['steps'] = array_map(static fn (array $step) => ['action' => $step['action'], 'input' => array_is_list($step['input']) ? (object) $step['input'] : $step['input'], 'rejected' => $step['rejected']], $law['steps']);
            }

            return $fields;
        }, $laws);

        return json_encode(
            ['spec' => self::SPEC, 'laws' => $laws],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION,
        ) . "\n";
    }

    /**
     * Before the laws run: removes an old report and keeps any other file.
     *
     * @return string|null why no report can be written to this path
     */
    public static function prepare(string $path): ?string
    {
        return self::unwritable($path) ?? self::removeOld($path);
    }

    private static function unwritable(string $path): ?string
    {
        // A real write, because is_writable() does not see every read-only directory.
        $probe = self::temporary($path);
        if (str_ends_with($path, '/') || @file_put_contents($probe, '') === false) {
            return "cannot write the JSON report $path: its directory is missing or read-only";
        }
        unlink($probe);

        return null;
    }

    private static function removeOld(string $path): ?string
    {
        if (! file_exists($path) && ! is_link($path)) {
            return null;
        }

        // is_file() first: reading a pipe would block.
        // As arrays, because an object takes no key that starts with a NUL byte. Only a JSON object can have these keys.
        $content = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
        $keys = is_array($content) ? array_keys($content) : [];
        sort($keys);

        if ($keys !== ['laws', 'spec']) {
            return "$path is not a lexlegis report, so it is kept";
        }

        return @unlink($path) ? null : "cannot remove the old report $path";
    }

    /**
     * To a temporary file and then renamed, so that no partial report exists.
     *
     * @param list<array<string, mixed>> $laws
     */
    public static function write(string $path, array $laws): bool
    {
        $json = self::json($laws);
        $temporary = self::temporary($path);

        if (@file_put_contents($temporary, $json) === strlen($json) && @rename($temporary, $path)) {
            return true;
        }
        @unlink($temporary);

        return false;
    }

    /** In the same directory, so that rename() is atomic. */
    private static function temporary(string $path): string
    {
        return dirname($path) . '/.lexlegis-' . bin2hex(random_bytes(8)) . '.tmp';
    }
}
