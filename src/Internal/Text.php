<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal Makes application data safe to print (RP-6). It calls no method of an input object. */
final class Text
{
    private const DEPTH = 10;

    /** An input value on one line, as JSON. */
    public static function value(mixed $value): string
    {
        return self::line(self::json(self::map($value)));
    }

    /** A name on one line: control characters, line breaks and text direction marks become visible. */
    public static function line(string $text): string
    {
        // The round trip puts the replacement character in the place of bytes that are not UTF-8.
        return preg_replace_callback(
            '/[\p{Cc}\x{061C}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2066}-\x{2069}]/u',
            static fn (array $m) => match ($m[0]) {
                "\n" => '\n',
                "\r" => '\r',
                "\t" => '\t',
                default => sprintf('\u%04x', mb_ord($m[0], 'UTF-8')),
            },
            json_decode(self::json($text)),
        );
    }

    /** A message: as line(), but its line breaks stay. */
    public static function block(string $text): string
    {
        return implode("\n", array_map(self::line(...), preg_split('/\r?\n/', $text)));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** The table of RP-6. The depth limit also ends an array that contains itself. A mapped value maps to itself. */
    public static function map(mixed $value, int $depth = 1): mixed
    {
        return match (true) {
            is_array($value) => $depth > self::DEPTH
                ? 'array(...)'
                : self::items($value, $depth),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            is_object($value) => 'object(' . get_debug_type($value) . ')',
            is_float($value) && ! is_finite($value) => self::nonFinite($value),
            // Also a closed resource, which is_resource() does not accept.
            str_starts_with(gettype($value), 'resource') => 'resource(' . get_resource_type($value) . ')',
            default => $value,
        };
    }

    private static function nonFinite(float $value): string
    {
        return match (true) {
            is_nan($value) => 'NAN',
            $value > 0 => 'INF',
            default => '-INF',
        };
    }

    /**
     * Keys that are not UTF-8 are replaced here, and stay distinct. JSON would merge them.
     *
     * @param array<mixed> $items
     * @return array<mixed>
     */
    private static function items(array $items, int $depth): array
    {
        $mapped = [];

        foreach ($items as $key => $item) {
            if (is_string($key) && ! preg_match('//u', $key)) {
                $key = json_decode(self::json($key));
                while (array_key_exists($key, $items) || array_key_exists($key, $mapped)) {
                    $key .= "\u{FFFD}";
                }
            }
            $mapped[$key] = self::map($item, $depth + 1);
        }

        return $mapped;
    }
}
