<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

use Composer\InstalledVersions;
use Lexlegis\Law;

/** @internal The law classes of the project, whatever PHPUnit selects. */
final class LawScan
{
    /** The laws/ directory at the project root. */
    public static function directory(): string
    {
        return rtrim(InstalledVersions::getRootPackage()['install_path'], '/') . '/laws';
    }

    /**
     * Loads each PHP file under the directory.
     *
     * @return list<class-string<Law>> the concrete law classes
     */
    public static function classes(string $directory): array
    {
        $laws = array_merge([], ...array_values(self::load($directory)));

        return array_values(array_filter($laws, static fn (string $class) => ! (new \ReflectionClass($class))->isAbstract()));
    }

    /**
     * Wrong declarations that no single law can see: a law that the suite would skip, and a name used twice.
     *
     * @return list<string>
     */
    public static function problems(string $directory): array
    {
        $problems = $names = [];

        foreach (self::load($directory) as $file => $laws) {
            if ($laws === [] && str_ends_with($file, 'Law.php')) {
                $problems[] = "$file ends in Law.php but holds no class that extends Lexlegis\\Law. Declare a law class in it, or rename the file.";
            }

            foreach ($laws as $class) {
                $reflection = new \ReflectionClass($class);
                if ($reflection->isAbstract()) {
                    continue;
                }
                $names[LawName::of($class)][] = $class;
                array_push($problems, ...self::misplaced($file, $class, $reflection));
            }
        }

        foreach ($names as $name => $classes) {
            if (count($classes) > 1) {
                sort($classes);
                $problems[] = "Two law classes have the name $name: " . implode(', ', $classes) . '. Give each class a short name of its own.';
            }
        }

        return $problems;
    }

    /** @return list<string> why PHPUnit would skip this class because of its file */
    private static function misplaced(string $file, string $class, \ReflectionClass $reflection): array
    {
        if (! str_ends_with($file, 'Law.php')) {
            return ["$class: its file $file does not end in Law.php, so PHPUnit skips it. Rename the file to a name that ends in Law.php."];
        }

        // PHPUnit runs one class of a file, the one with the file's name.
        return basename($file, '.php') === $reflection->getShortName()
            ? []
            : ["$class: its file $file does not have the name of the class, so PHPUnit skips it. Move it to {$reflection->getShortName()}.php."];
    }

    /** @return array<string, list<class-string<Law>>> real path of each PHP file => the law classes in it, also abstract ones */
    private static function load(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $files = [];
        $flags = \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, $flags)) as $file) {
            if ($file->getExtension() === 'php') {
                require_once $file->getRealPath();
                $files[$file->getRealPath()] = [];
            }
        }
        ksort($files);

        foreach (get_declared_classes() as $class) {
            $reflection = new \ReflectionClass($class);
            $file = (string) realpath((string) $reflection->getFileName());

            if (isset($files[$file]) && $reflection->isSubclassOf(Law::class) && ! $reflection->isAnonymous()) {
                // By the real name, so that a class_alias() is no second law.
                $files[$file][$reflection->getName()] = $reflection->getName();
            }
        }

        return array_map(array_values(...), $files);
    }
}
