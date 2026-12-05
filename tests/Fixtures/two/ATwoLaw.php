<?php

use Lexlegis\Gen;
use Lexlegis\Law;

final class ATwoLaw extends Law
{
    protected function given(): void {}

    protected function actions(): array
    {
        return [
            $this->action('noise', ['n' => Gen::int(0, 1000)], static fn (int $n) => null),
            $this->action('break', ['n' => Gen::int(0, 1000)], static fn (int $n) => $n > 500 ? throw new LogicException('planned') : null),
        ];
    }

    protected function check(): void
    {
        $this->assertTrue(true);
    }
}
