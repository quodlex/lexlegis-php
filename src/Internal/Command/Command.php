<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Command;

use Composer\InstalledVersions;
use Lexlegis\Internal\LawName;
use Lexlegis\Internal\Text;

/** @internal vendor/bin/lexlegis. PHPUnit runs the laws in a child process. */
final class Command
{
    private const USAGE = "Usage: vendor/bin/lexlegis [--configuration=<file>] [--json=<file>] [--law=<name>]\n";

    /** @param list<string> $arguments */
    public static function run(array $arguments): int
    {
        if (($options = Arguments::parse($arguments)) === null) {
            fwrite(STDERR, self::USAGE);

            return 2;
        }

        try {
            return self::execute($options);
        } catch (\Throwable $e) {
            return self::cause($e->getMessage());
        }
    }

    private static function execute(Arguments $options): int
    {
        if (($cause = self::refusal($options)) !== null) {
            return self::cause($cause);
        }

        $dir = sys_get_temp_dir() . '/lexlegis-' . bin2hex(random_bytes(16));

        if (! @mkdir($dir, 0700)) {
            return self::cause("cannot create the directory $dir");
        }

        try {
            $verdict = self::collect($options, $dir);
        } finally {
            foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
                unlink("$dir/$name");
            }
            rmdir($dir);
        }

        return is_string($verdict) ? self::cause($verdict) : self::finish($options, $verdict);
    }

    /** @return string|null why the command cannot start */
    private static function refusal(Arguments $options): ?string
    {
        // First, so that no later exit 2 leaves an old report.
        if ($options->json !== null && ($cause = Report::prepare($options->json)) !== null) {
            return $cause;
        }

        $file = $options->configuration;

        if ($file !== null) {
            return is_file($file) && is_readable($file) ? null : "cannot read the configuration file $file";
        }

        // Without one, PHPUnit prints its usage and never loads the extension, so the cause would be lost.
        return array_filter(['phpunit.xml', 'phpunit.dist.xml', 'phpunit.xml.dist'], 'is_file') === []
            ? 'no PHPUnit configuration file in this directory. Add phpunit.xml or use --configuration=<file>.'
            : null;
    }

    /** @return Verdict|string the verdict, or why PHPUnit did not start */
    private static function collect(Arguments $options, string $dir): Verdict|string
    {
        // An array, so no shell reads the arguments.
        $phpunit = [
            PHP_BINARY,
            InstalledVersions::getInstallPath('phpunit/phpunit') . '/phpunit',
            ...($options->configuration === null ? [] : ['--configuration', $options->configuration]),
            '--testsuite', 'laws',
        ];

        $filter = [];

        if ($options->law !== null) {
            $classes = self::named($options->law, $phpunit, $dir);
            // Only exact class names reach the pattern. With none, PHPUnit still runs, to report the causes.
            $filter = ['--filter', $classes === []
                ? '/(?!)/'
                : '/^(?:' . implode('|', array_map(static fn (string $class) => preg_quote($class, '/'), $classes)) . ')::law$/'];
        }

        // Without a coverage driver, a coverage report in the configuration runs no test.
        $started = self::process(
            [...$phpunit, '--no-coverage', ...$filter, '--extension', Recorder::class],
            [STDIN, STDOUT, STDERR],
            [Channel::VARIABLE => $dir] + getenv(),
        );

        return $started ? Verdict::of(...[...Channel::read($dir), $options->law]) : 'cannot start PHPUnit';
    }

    private static function finish(Arguments $options, Verdict $verdict): int
    {
        $code = $verdict->code;
        $causes = $verdict->causes;

        // Before the text report, so that it shows the exit code of a failed write.
        if ($code !== 2 && $options->json !== null && ! Report::write($options->json, $verdict->laws)) {
            $code = 2;
            $causes[] = "cannot write the JSON report {$options->json}";
        }

        fwrite(STDOUT, Report::text($verdict->laws, $code));
        array_map(self::cause(...), $causes);

        return $code;
    }

    /**
     * @param list<string> $command
     * @param array<int, mixed> $streams
     * @param array<string, string>|null $env
     */
    private static function process(array $command, array $streams, ?array $env = null): bool
    {
        $process = proc_open($command, $streams, $pipes, null, $env);

        if ($process === false) {
            return false;
        }
        proc_close($process);

        return true;
    }

    /**
     * The classes in the suite that have this law name, from PHPUnit's own list.
     * Empty also if PHPUnit cannot list them. The run that follows then shows why.
     *
     * @param list<string> $phpunit
     * @return list<string>
     */
    private static function named(string $name, array $phpunit, string $dir): array
    {
        $silent = ['file', "$dir/list-output", 'w'];
        self::process([...$phpunit, '--list-tests-xml', "$dir/list"], [STDIN, $silent, $silent]);

        $xml = new \DOMDocument();
        if (! is_file("$dir/list") || ! @$xml->load("$dir/list")) {
            return [];
        }

        $classes = [];
        foreach ((new \DOMXPath($xml))->query('//*[local-name()="testClass" or local-name()="testCaseClass"]/@name') as $class) {
            if (LawName::of($class->value) === $name) {
                $classes[] = $class->value;
            }
        }

        return $classes;
    }

    private static function cause(string $cause): int
    {
        fwrite(STDERR, 'lexlegis: ' . Text::block($cause) . "\n");

        return 2;
    }
}
