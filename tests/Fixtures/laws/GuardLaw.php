<?php

use Lexlegis\Laravel\Law;

trait AnnouncesBoot
{
    protected function setUpAnnouncesBoot(): void
    {
        fwrite(STDOUT, 'TRAIT-RAN');

        if (in_array(getenv('SCENARIO'), ['boot-mock', 'skip-mock', 'skip-connections-mock', 'skip-runs-mock'], true)) {
            GuardLaw::$mock = Mockery::mock(Countable::class);
            GuardLaw::$mock->shouldReceive('count')->atLeast()->once()->andReturn(1);
        }

        if (in_array(getenv('SCENARIO'), ['skip', 'skip-mock'], true)) {
            $this->markTestSkipped('no service');
        }
    }
}

final class GuardLaw extends Law
{
    use AnnouncesBoot;

    public static ?Countable $mock = null;

    protected function connections(): array
    {
        if (getenv('SCENARIO') === 'skip-connections-mock') {
            $this->markTestSkipped('no service');
        }

        return parent::connections();
    }

    protected function runs(): int
    {
        if (getenv('SCENARIO') === 'skip-runs-mock') {
            $this->markTestSkipped('no service');
        }

        return 1;
    }

    protected function actions(): array
    {
        if (getenv('SCENARIO') === 'boot-mock') {
            return [$this->action('a', [], static fn () => self::$mock->count())];
        }

        // Numeric names become integer array keys.
        return getenv('SCENARIO') === 'numeric'
            ? [$this->action('1', [], static fn () => null), $this->action('2', [], static fn () => null)]
            : [$this->action('noop', [], static fn () => null)];
    }

    protected function given(): void
    {
        fwrite(STDOUT, 'GIVEN-RAN');

        if (getenv('SCENARIO') === 'no-assertions') {
            $this->expectNotToPerformAssertions();
        }

        if (getenv('SCENARIO') === 'db-mock') {
            \Illuminate\Support\Facades\DB::shouldReceive('table');
        }

        if (getenv('SCENARIO') === 'tear-down') {
            $this->beforeApplicationDestroyed(static fn () => throw new \RuntimeException('T broke'));
        }
    }

    protected function check(): void
    {
        // Verifies nothing here, which fails the law although it expects no assertions.
        if (getenv('SCENARIO') !== 'no-assertions') {
            $this->assertTrue(true);
        }
    }
}
