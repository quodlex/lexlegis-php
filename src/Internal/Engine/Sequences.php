<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Engine;

use Lexlegis\Action;
use Lexlegis\Internal\Generator;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Random;
use Rasuvaeff\PropertyTesting\Shrinkable;

/**
 * @internal
 * @implements ArbitraryInterface<list<Step>>
 */
final class Sequences implements ArbitraryInterface
{
    /** @param array<string, Action> $actions */
    public function __construct(private readonly array $actions, private readonly int $length) {}

    public function generate(Random $random): Shrinkable
    {
        $steps = [];

        for ($i = 0; $i < $this->length; $i++) {
            // Fisher-Yates with plain draws: the special value bias must not skew the choice of action.
            $order = array_keys($this->actions);
            for ($j = count($order) - 1; $j > 0; $j--) {
                $k = $random->int(0, $j);
                [$order[$j], $order[$k]] = [$order[$k], $order[$j]];
            }

            $inputs = [];
            foreach ($this->actions as $name => $action) {
                foreach ($action->inputs as $input => $generator) {
                    $inputs[$name][$input] = $this->draw($generator, $random);
                }
            }

            $steps[] = new Step(array_map(strval(...), $order), $inputs);
        }

        // A leaf: Internal\Shrink makes the smaller forms, not the library.
        return Shrinkable::leaf($steps);
    }

    private function draw(Generator $generator, Random $random): mixed
    {
        if ($generator->type !== 'choice') {
            return $this->arbitrary($generator)->generate($random)->value;
        }

        // For a choice, a number that the run turns into a position. Plain draws, as for the order.
        return $random->int(0, is_array($generator->values) ? count($generator->values) - 1 : PHP_INT_MAX);
    }

    private function arbitrary(Generator $generator): ArbitraryInterface
    {
        return match ($generator->type) {
            'int' => Gen::intBetween($generator->min, $generator->max),
            'bool' => Gen::bool(),
            'string' => Gen::stringOf(0, 32),
        };
    }
}
