<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Testing\Fakes\EventFake;
use Lexlegis\Laravel\Law;
use PHPUnit\Framework\AssertionFailedError;

final class FreshApplicationLaw extends Law
{
    private static int $run = 0;
    private array $seen = [];

    protected function runs(): int
    {
        return 3;
    }

    protected function actions(): array
    {
        $noop = $this->action('noop', [], static fn () => null);

        // A fault in a step, so that the library shrinks.
        return getenv('SCENARIO') === 'shrink'
            ? [$noop, $this->action('break', [], static fn () => throw new LogicException('planned failure'))]
            : [$noop];
    }

    protected function given(): void
    {
        self::$run++;
        fwrite(STDOUT, 'RUN;');

        // Printed too: shrinking drops a candidate that fails in another way, so the failure alone would hide a leak.
        try {
            $this->assertSame([], $this->seen, 'property from an earlier run');
            $this->assertSame(['hello'], $this->app->make('greeting')->getArrayCopy(), 'singleton');
            $this->assertNull(config('lexlegis.mark'), 'configuration');
            $this->assertNotInstanceOf(EventFake::class, Event::getFacadeRoot(), 'fake');
            $this->assertFalse(Carbon::hasTestNow(), 'clock');
        } catch (AssertionFailedError $e) {
            fwrite(STDOUT, "LEAK: {$e->getMessage()};");

            throw $e;
        }

        $this->seen[] = self::$run;
        $this->app->make('greeting')->append('changed');
        config(['lexlegis.mark' => true]);
        Event::fake();
        Carbon::setTestNow('2000-01-01');
    }

    protected function check(): void
    {
        if (getenv('FAIL_ON_RUN') === (string) self::$run) {
            $this->fail('planned failure');
        }

        $this->addToAssertionCount(1);
    }

    protected function assertPostConditions(): void
    {
        $this->assertSame(4, self::$run);
    }
}
