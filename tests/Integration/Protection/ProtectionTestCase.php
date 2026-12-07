<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Protection;

use PHPUnit\Framework\TestCase;

/** Text checks on the shipped guide and examples (ADR 0009). They cannot show that a host blocks a merge. */
abstract class ProtectionTestCase extends TestCase
{
    protected static function shipped(string $file): string
    {
        $path = dirname(__DIR__, 3) . "/doc/guide/$file";
        self::assertFileExists($path);

        return file_get_contents($path);
    }

    /** The text under one "## " heading of the guide. Line breaks stay. */
    protected static function section(string $heading): string
    {
        $found = preg_match('/^## ' . preg_quote($heading, '/') . '\n(.*?)(?=^## |\z)/ms', self::shipped('law-protection.md'), $match);
        self::assertSame(1, $found, "no section $heading");

        return $match[1];
    }

    /** @return list<array{0: string, 1: list<string>}> pattern and owners, in file order */
    protected static function owners(): array
    {
        $lines = [];
        foreach (explode("\n", self::shipped('protection/CODEOWNERS')) as $line) {
            if (trim($line) !== '' && ! str_starts_with($line, '#')) {
                $parts = preg_split('/\s+/', trim($line));
                $lines[] = [array_shift($parts), $parts];
            }
        }

        return $lines;
    }

    /**
     * The last match wins. Knows only the two forms that the example uses: /directory/ and /file.
     *
     * @return list<string>
     */
    protected static function ownersOf(string $path): array
    {
        $owners = [];
        foreach (self::owners() as [$pattern, $names]) {
            self::assertMatchesRegularExpression('~^/[\w./-]+$~', $pattern);
            if (str_ends_with($pattern, '/') ? str_starts_with("/$path", $pattern) : "/$path" === $pattern) {
                $owners = $names;
            }
        }

        return $owners;
    }
}
