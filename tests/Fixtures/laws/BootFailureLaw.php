<?php

use Illuminate\Foundation\Application;
use Lexlegis\Laravel\Law;

final class BootFailureLaw extends Law
{
    protected function createApplication(): Application
    {
        throw new RuntimeException('broken provider');
    }

    protected function runs(): int
    {
        return 2;
    }

    protected function actions(): array
    {
        return [$this->action('noop', [], static fn () => null)];
    }

    protected function given(): void
    {
        echo 'GIVEN-RAN';
    }

    protected function check(): void {}
}
