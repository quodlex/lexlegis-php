<?php

use Lexlegis\Law;

abstract class BaseResetLaw extends Law
{
    protected function beforeRun(): void
    {
        fwrite(STDOUT, 'base;');
    }
}

trait AfterReset
{
    protected function afterRun(): void
    {
        fwrite(STDOUT, 'trait;');
    }
}

final class SharedResetLaw extends BaseResetLaw
{
    use AfterReset;

    protected function beforeRun(): void
    {
        parent::beforeRun();
        fwrite(STDOUT, 'own;');
    }

    protected function runs(): int
    {
        return 1;
    }

    protected function given(): void {}

    protected function actions(): array
    {
        return [$this->action('a', [], static fn () => null)];
    }

    protected function check(): void
    {
        $this->assertTrue(true);
    }
}
