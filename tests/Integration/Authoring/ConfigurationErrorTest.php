<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Authoring;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** LA-10, and the LA-7 to LA-9 rule that no wrong declaration passes. Duplicate names are in LawNameTest, files in SkippedLawTest. */
final class ConfigurationErrorTest extends TestCase
{
    public static function declarations(): array
    {
        $actions = static fn (string $body) => "protected function actions(): array { $body }";
        $one = static fn (string $action) => $actions("return [$action];");

        return [
            'no action' => [$actions('return [];'), ['::actions() returned no action', 'Return one']],
            'not an action' => [$actions('return [1];'), ['::actions() must return only Action values', '$this->action()']],
            'two names' => [$actions('$a = $this->action("pay", [], fn () => null); return [$a, $a];'), ['::actions()', 'name pay', 'its own name']],
            'inputs' => [$one('$this->action("pay", [1], fn ($a) => null)'), ['::actions()', 'Action pay', 'must map an input name']],
            'parameters' => [$one('$this->action("pay", [], fn ($a) => null)'), ['::actions()', 'Action pay', 'one parameter for each input']],
            'when twice' => [$one('$this->action("pay", [], fn () => null)->when(fn () => true)->when(fn () => true)'), ['::actions()', 'Action pay', 'Join the conditions']],
            'empty choice' => [$one('$this->action("pay", ["a" => Lexlegis\Gen::choice([])], fn ($a) => null)'), ['::actions()', 'Gen::choice([])', 'Pass one value or more']],
            'reversed range' => [$one('$this->action("pay", ["a" => Lexlegis\Gen::int(2, 1)], fn ($a) => null)'), ['::actions()', 'Gen::int(2, 1)', 'smaller bound first']],
            'other names' => [$actions('static $n = 0; return [$this->action("a" . $n++, [], fn () => null)];'), ['actions() returned other action names', 'same names']],
            'other inputs' => [$actions('static $n = 0; return [$this->action("a", ["v" => Lexlegis\Gen::int(0, $n++)], fn ($v) => null)];'), ['actions() returned other inputs', 'Gen::choice() closure']],
            'rejections' => [$one('$this->action("a", [], fn () => null)') . ' protected function rejections(): array { return ["Nope"]; }', ['::rejections()', 'Nope', 'Throwable type']],
            'limit' => [$one('$this->action("a", [], fn () => null)') . ' protected function maxActions(): int { return 0; }', ['::maxActions()', '1 or more']],
        ];
    }

    /** @param list<string> $parts */
    #[DataProvider('declarations')]
    public function testTheMessageNamesTheClassThePlaceAndTheForm(string $methods, array $parts): void
    {
        $project = new CommandProject();
        $project->write('laws/WrongLaw.php', "<?php\n\nfinal class WrongLaw extends Lexlegis\\Law\n{\n"
            . "protected function given(): void {}\nprotected function check(): void { \$this->assertTrue(true); }\n$methods\n}\n");

        [$code, $output, $errors] = $project->run();

        $this->assertSame(2, $code, $output . $errors);
        foreach (['WrongLaw', ...$parts] as $part) {
            $this->assertStringContainsString($part, $errors);
        }
        $this->assertStringNotContainsString('wrong: passed', $output);
    }
}
