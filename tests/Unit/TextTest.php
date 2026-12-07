<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Command\Channel;
use Lexlegis\Internal\Command\Report;
use Lexlegis\Internal\Failure;
use Lexlegis\Internal\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

enum Backed: string
{
    case One = 'first';
}

enum Plain
{
    case Two;
}

final class TextTest extends TestCase
{
    public static function values(): array
    {
        $object = new class () {
            public function __toString(): string
            {
                throw new \LogicException('called');
            }
        };
        $closed = fopen('php://memory', 'r');
        fclose($closed);
        $self = [];
        $self[0] = &$self;
        $nest = static function (int $levels): array {
            $value = 1;
            while ($levels-- > 0) {
                $value = [$value];
            }

            return $value;
        };

        return [
            'null' => [null, 'null'],
            'bool' => [false, 'false'],
            'int' => [-3, '-3'],
            'float' => [1.0, '1.0'],
            'string' => ['a/é "b"', '"a/é \"b\""'],
            'list' => [[1, 'a'], '[1,"a"]'],
            'empty array' => [[], '[]'],
            'map' => [['k' => [Plain::Two]], '{"k":["Two"]}'],
            'backed enum' => [Backed::One, '"first"'],
            'other enum' => [Plain::Two, '"Two"'],
            'infinity' => [INF, '"INF"'],
            'minus infinity' => [-INF, '"-INF"'],
            'not a number' => [NAN, '"NAN"'],
            'object' => [new \stdClass(), '"object(stdClass)"'],
            'anonymous object' => [$object, '"object(class@anonymous)"'],
            'resource' => [STDIN, '"resource(stream)"'],
            'closed resource' => [$closed, '"resource(Unknown)"'],
            'ten levels' => [$nest(10), '[[[[[[[[[[1]]]]]]]]]]'],
            'eleven levels' => [$nest(11), '[[[[[[[[[["array(...)"]]]]]]]]]]'],
            'array in itself' => [$self, '[[[[[[[[[["array(...)"]]]]]]]]]]'],
            'invalid UTF-8' => ["a\xffb", "\"a\u{FFFD}b\""],
            'invalid UTF-8 key' => [["\xff" => 1], "{\"\u{FFFD}\":1}"],
            'control characters' => ["\e\n\x7f\u{9b}\u{202e}", '"\u001b\n\u007f\u009b\u202e"'],
        ];
    }

    #[DataProvider('values')]
    public function testValues(mixed $value, string $text): void
    {
        $this->assertSame($text, Text::value($value));
    }

    /** The same table in JSON, through the result file that the command reads. */
    #[DataProvider('values')]
    public function testValuesInJson(mixed $value, string $text): void
    {
        $dir = sys_get_temp_dir() . '/lexlegis-unit-' . bin2hex(random_bytes(8));
        mkdir($dir);
        $before = getenv(Channel::VARIABLE);
        putenv(Channel::VARIABLE . "=$dir");

        try {
            $step = ['action' => 'a', 'input' => ['v' => Text::map($value)], 'rejected' => false];
            Channel::result('ALaw', 7, 1, new Failure('check', 'x', [$step]));
            $results = Channel::read($dir)[1];
        } finally {
            putenv($before === false ? Channel::VARIABLE : Channel::VARIABLE . "=$before");
            array_map(unlink(...), glob("$dir/*"));
            rmdir($dir);
        }

        $json = json_decode(Report::json([['name' => 'a'] + $results['ALaw']]), true);

        $this->assertSame(json_decode($text, true), $json['laws'][0]['steps'][0]['input']['v']);
    }

    /** Otherwise the JSON report, which a program reads, loses an entry. */
    public function testKeysThatAreNotUtf8StayDistinct(): void
    {
        $mapped = Text::map(["\xff" => 1, "\xfe" => 2, "\u{FFFD}" => 3]);

        $this->assertSame(["\u{FFFD}\u{FFFD}" => 1, "\u{FFFD}\u{FFFD}\u{FFFD}" => 2, "\u{FFFD}" => 3], $mapped);
    }

    public function testALineEscapesLineBreaksAndABlockKeepsThem(): void
    {
        $text = "a\r\nb\rc\td\e\0\xff";

        $this->assertSame("a\\r\\nb\\rc\\td\\u001b\\u0000\u{FFFD}", Text::line($text));
        $this->assertSame("a\nb\\rc\\td\\u001b\\u0000\u{FFFD}", Text::block($text));
    }

    public function testAnErrorReportNamesTheClassAndTheThrow(): void
    {
        $line = __LINE__ + 1;
        $report = Failure::thrown(new \LogicException("bad\e"), [['action' => 'a', 'input' => [], 'rejected' => false]])->with('note')->report(7, 3);

        $this->assertSame(
            "(reason: error): LogicException: bad\\u001b\nnote\nthrown at: " . __FILE__ . ":$line\nseed: 7\nruns: 3\nreplay: LEXLEGIS_SEED=7\nsteps:\n  1. a()",
            $report,
        );
    }

    public function testAVacuousReportHasNoSteps(): void
    {
        $this->assertStringEndsWith('replay: LEXLEGIS_SEED=7', (new Failure('vacuous', 'x', []))->report(7, 3));
    }
}
