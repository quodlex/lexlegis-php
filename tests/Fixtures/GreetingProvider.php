<?php

namespace Lexlegis\Tests\Fixtures;

use Illuminate\Support\ServiceProvider;

class GreetingProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('greeting', fn () => new \ArrayObject(['hello']));
    }
}
