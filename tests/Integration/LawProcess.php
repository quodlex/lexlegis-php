<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration;

/** Runs one fixture law through PHPUnit in a child process. */
final class LawProcess
{
    private static function database(): string
    {
        $file = sys_get_temp_dir() . '/lexlegis-default.sqlite';
        touch($file);

        return $file;
    }

    /** @return array{0: int, 1: string} exit code and output */
    public static function run(string $law, array $env = []): array
    {
        $root = dirname(__DIR__, 2);
        $process = proc_open(
            [PHP_BINARY, "$root/vendor/bin/phpunit", '--no-configuration', '--fail-on-risky', '--fail-on-warning',
                '--test-suffix', 'Law.php', '--bootstrap', "$root/vendor/autoload.php",
                str_contains($law, '/') ? "$root/tests/Fixtures/$law" : "$root/tests/Fixtures/laws/$law.php"],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $root,
            $env + ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => self::database(), 'APP_BASE_PATH' => "$root/tests/Fixtures/laravel-app"] + getenv(),
        );
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }
}
