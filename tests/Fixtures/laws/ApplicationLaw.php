<?php

use Illuminate\Support\Facades\Config;
use Lexlegis\Laravel\Law;

final class ApplicationLaw extends Law
{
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
        $this->assertSame('hello', $this->app->make('greeting')[0]);
        $this->app->instance('greeting', new ArrayObject(['replaced']));
    }

    protected function check(): void
    {
        $this->assertSame('replaced', $this->app->make('greeting')[0]);
        $this->assertSame('testing', Config::get('app.env'));
    }
}
