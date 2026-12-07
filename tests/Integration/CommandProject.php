<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration;

/**
 * A small project in a temporary directory that runs the command as a process.
 * It is the Composer root, so a law and the command find its laws/ directory.
 */
final class CommandProject
{
    public readonly string $dir;

    public function __construct()
    {
        $repo = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/lexlegis-project-' . bin2hex(random_bytes(8));
        mkdir("{$this->dir}/vendor", recursive: true);
        mkdir("{$this->dir}/laws");
        mkdir("{$this->dir}/tmp");

        // Copies, because these find the project from their own directory. The rest is linked.
        $copy = ['composer', 'phpunit', 'autoload.php'];
        foreach ($copy as $name) {
            self::copy("$repo/vendor/$name", "{$this->dir}/vendor/$name");
        }
        foreach (array_diff(scandir("$repo/vendor"), ['.', '..', ...$copy]) as $name) {
            symlink("$repo/vendor/$name", "{$this->dir}/vendor/$name");
        }
        foreach (['src', 'tests'] as $name) {
            symlink("$repo/$name", "{$this->dir}/$name");
        }
        self::copy("$repo/bin/lexlegis", "{$this->dir}/bin/lexlegis");

        $this->configure();
    }

    public function __destruct()
    {
        self::remove($this->dir);
    }

    /** Writes phpunit.xml, or another file. */
    public function configure(string $attributes = '', string $inside = '', string $suite = 'laws', string $file = 'phpunit.xml', string $directory = 'laws'): void
    {
        $this->write($file, <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <phpunit bootstrap="vendor/autoload.php" $attributes>
              <testsuites>
                <testsuite name="$suite"><directory suffix="Law.php">$directory</directory></testsuite>
              </testsuites>
              $inside
            </phpunit>
            XML);
    }

    public function write(string $file, string $content): void
    {
        is_dir(dirname("{$this->dir}/$file")) || mkdir(dirname("{$this->dir}/$file"), recursive: true);
        file_put_contents("{$this->dir}/$file", $content);
    }

    /**
     * A law with one action. It prints RAN-<class>; at each setup.
     *
     * @param string $methods more methods, or replacements for given(), check() and call()
     */
    public function law(string $class, string $methods = '', string $directory = 'laws'): void
    {
        $default = [
            'given' => "protected function given(): void { fwrite(STDOUT, 'RAN-$class;'); }",
            'check' => 'protected function check(): void { $this->assertTrue(true); }',
            'call' => 'private function call(): void {}',
            'runs' => 'protected function runs(): int { return 2; }',
        ];
        foreach (array_keys($default) as $name) {
            if (str_contains($methods, "function $name(")) {
                unset($default[$name]);
            }
        }

        $this->write("$directory/$class.php", "<?php\n\nfinal class $class extends Lexlegis\\Law\n{\n"
            . implode("\n", $default) . "\n$methods\n"
            . "protected function actions(): array { return [\$this->action('a', [], fn () => \$this->call())]; }\n}\n");
    }

    /** Copies a law from tests/Fixtures/laws. */
    public function fixture(string $class): void
    {
        copy(dirname(__DIR__) . "/Fixtures/laws/$class.php", "{$this->dir}/laws/$class.php");
    }

    /** The part of standard output that the command prints after PHPUnit. */
    public static function report(string $output): string
    {
        return (string) strstr($output, "\nlexlegis report\n");
    }

    /** A law class in a namespace, in a file of the given name. */
    public function namespacedLaw(string $namespace, string $class, string $file): void
    {
        // Written elsewhere first, so that it cannot replace a law of the same name.
        $this->law($class, directory: 'draft');
        $source = file_get_contents("{$this->dir}/draft/$class.php");
        unlink("{$this->dir}/draft/$class.php");
        $this->write($file, str_replace(["<?php\n\n", 'extends Lexlegis'], ["<?php\n\nnamespace $namespace;\n\n", 'extends \\Lexlegis'], $source));
    }

    /**
     * Plain PHPUnit, without the command.
     *
     * @param list<string> $arguments
     * @return array{0: int, 1: string} exit code and output
     */
    public function phpunit(array $arguments): array
    {
        $process = proc_open([PHP_BINARY, "{$this->dir}/vendor/phpunit/phpunit/phpunit", ...$arguments], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $this->dir);
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $env
     * @return array{0: int, 1: string, 2: string} exit code, standard output, standard error
     */
    public function run(array $arguments = [], array $env = [], string $from = ''): array
    {
        $errors = "{$this->dir}/stderr";
        $process = proc_open(
            [PHP_BINARY, "{$this->dir}/bin/lexlegis", ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['file', $errors, 'w']],
            $pipes,
            rtrim("{$this->dir}/$from", '/'),
            $env + ['TMPDIR' => "{$this->dir}/tmp", 'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => "{$this->dir}/database.sqlite",
                'APP_BASE_PATH' => dirname(__DIR__) . '/Fixtures/laravel-app'] + getenv(),
        );
        touch("{$this->dir}/database.sqlite");
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output, file_get_contents($errors)];
    }

    private static function copy(string $from, string $to): void
    {
        if (is_dir($from)) {
            foreach (array_diff(scandir($from), ['.', '..']) as $name) {
                self::copy("$from/$name", "$to/$name");
            }

            return;
        }

        is_dir(dirname($to)) || mkdir(dirname($to), recursive: true);
        copy($from, $to);
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && ! is_link($path)) {
            foreach (array_diff(scandir($path), ['.', '..']) as $name) {
                self::remove("$path/$name");
            }
            rmdir($path);

            return;
        }

        unlink($path);
    }
}
