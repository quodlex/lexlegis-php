<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Action;
use Lexlegis\Gen;
use Lexlegis\Internal\Engine\Search;
use Lexlegis\Internal\Failure;
use PHPUnit\Framework\TestCase;

/** The sequence generator and the search that drives it. */
final class SearchTest extends TestCase
{
    private static function actions(): array
    {
        $noop = static fn () => null;

        return [
            'a' => new Action('a', ['i' => Gen::int(-2, 2), 'b' => Gen::bool(), 's' => Gen::string()], $noop),
            '1' => new Action('1', ['fixed' => Gen::choice(['p', 'q']), 'late' => Gen::choice(static fn () => [])], $noop),
        ];
    }

    private function sequences(int $seed): array
    {
        $all = [];
        $failure = Search::find('law', self::actions(), 50, 4, $seed, function (array $steps) use (&$all): ?Failure {
            $all[] = array_map(static fn ($s) => [$s->order, $s->inputs], $steps);

            return null;
        });
        $this->assertNull($failure);

        return $all;
    }

    public function testEachRunGetsStepsWithinTheDeclarations(): void
    {
        $all = $this->sequences(1);
        $first = [];

        $this->assertCount(50, $all);
        foreach ($all as $steps) {
            $this->assertCount(4, $steps);
            foreach ($steps as [$order, $inputs]) {
                $first[$order[0]] = true;
                $this->assertEqualsCanonicalizing(['a', '1'], $order);
                $this->assertContainsOnlyString($order);
                $this->assertGreaterThanOrEqual(-2, $inputs['a']['i']);
                $this->assertLessThanOrEqual(2, $inputs['a']['i']);
                $this->assertIsBool($inputs['a']['b']);
                $this->assertLessThanOrEqual(32, mb_strlen($inputs['a']['s']));
                $this->assertContains($inputs['1']['fixed'], [0, 1]);
                $this->assertGreaterThanOrEqual(0, $inputs['1']['late']);
            }
        }
        $this->assertCount(2, $first, 'each action is first in some step');
    }

    public function testTheSeedDecidesTheSequences(): void
    {
        $this->assertSame($this->sequences(5), $this->sequences(5));
        $this->assertNotSame($this->sequences(5), $this->sequences(6));
    }

    public function testTheSearchReturnsTheFirstFailureAndStops(): void
    {
        $runs = 0;
        $failure = new Failure('check', 'x', []);

        $found = Search::find('law', self::actions(), 50, 4, 1, function () use (&$runs, $failure): ?Failure {
            return ++$runs === 3 ? $failure : null;
        });

        $this->assertSame([$failure, 3], [$found, $runs]);
    }
}
