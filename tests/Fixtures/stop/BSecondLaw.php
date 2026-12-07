<?php

use Lexlegis\Law;

final class BSecondLaw extends Law
{
    protected function beforeRun(): void
    {
        fwrite(STDOUT, 'BSecondLaw-ran;');
        throw new RuntimeException('reset broke');
    }

    protected function given(): void {}

    protected function actions(): array
    {
        return [$this->action('a', [], static fn () => null)];
    }

    protected function check(): void {}
}
