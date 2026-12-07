<?php

use Lexlegis\Laravel\Law;

/** The limits and rejections come from the application, and no hook runs to read them. */
final class ConfiguredLaw extends Law
{
    private static int $hooks = 0;

    protected function runs(): int
    {
        return (int) config('lexlegis.runs', 2);
    }

    protected function maxActions(): int
    {
        return $this->app->make('config')->get('lexlegis.length', 1);
    }

    protected function rejections(): array
    {
        return config('lexlegis.rejections', [RuntimeException::class]);
    }

    protected function beforeRun(): void
    {
        self::$hooks++;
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

    protected function assertPostConditions(): void
    {
        // The setup that reads the declarations, then two runs.
        $this->assertSame(3, self::$hooks);
    }
}