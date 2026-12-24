<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Lexlegis\Internal\LawStopped;
use Lexlegis\Laravel\Law;
use PHPUnit\Framework\TestCase;

/**
 * The Laravel adapter, run in this process so that its lines are measured.
 * The tests in this folder that use LawProcess run the same code in a child.
 */
final class LaravelLawInProcessTest extends TestCase
{
    private const VARIABLES = ['APP_BASE_PATH', 'APP_ENV', 'DB_CONNECTION', 'DB_DATABASE'];

    /** @var array<string, string|false> */
    private array $saved = [];
    private string $database;

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->saved[$name] = getenv($name);
        }
        $this->database = sys_get_temp_dir() . '/lexlegis-inprocess-' . bin2hex(random_bytes(6)) . '.sqlite';
        touch($this->database);
        $this->environment(['APP_BASE_PATH' => dirname(__DIR__, 2) . '/Fixtures/laravel-app', 'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->database]);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            $value === false ? $this->unset($name) : $this->environment([$name => $value]);
        }
        @unlink($this->database);
        // A stop is kept for the rest of the process. No other law may see this one.
        (new \ReflectionProperty(\Lexlegis\Law::class, 'stopped'))->setValue(null, null);
    }

    /** @param array<string, string> $values */
    private function environment(array $values): void
    {
        foreach ($values as $name => $value) {
            putenv("$name=$value");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    private function unset(string $name): void
    {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }

    /** @param array<string, mixed> $with connections: list or Throwable; given: Closure */
    private function law(array $with = []): Law
    {
        $law = new class ('law') extends Law {
            public static array $with = [];

            protected function runs(): int
            {
                return 2;
            }

            protected function connections(): array
            {
                $connections = self::$with['connections'] ?? parent::connections();
                if ($connections instanceof \Throwable) {
                    throw $connections;
                }

                return $connections;
            }

            protected function actions(): array
            {
                return [$this->action('noop', [], static fn () => null)];
            }

            protected function given(): void
            {
                (self::$with['given'] ?? static fn () => null)($this);
            }

            protected function beforeRun(): void
            {
                (self::$with['beforeRun'] ?? static fn () => null)();
            }

            protected function afterRun(): void
            {
                (self::$with['afterRun'] ?? static fn () => null)();
            }

            protected function check(): void
            {
                $this->assertSame('testing', $this->app->environment());
            }
        };
        $law::$with = $with;

        return $law;
    }

    public function testALawRunsAgainstTheApplicationAndRollsBack(): void
    {
        $this->law(['given' => function (): void {
            $this->assertTrue(true);
        }])->law();
    }

    public function testRollbackCanBeTurnedOffWithAnEmptyList(): void
    {
        $this->law(['connections' => []])->law();
    }

    public function testAnEnvironmentOtherThanTestingStopsTheLaw(): void
    {
        $this->environment(['APP_ENV' => 'production']);

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('Laws run only in "testing"');

        $this->law()->law();
    }

    public function testAMissingBootstrapFileStopsTheLaw(): void
    {
        $this->environment(['APP_BASE_PATH' => '/nowhere']);

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('the application did not boot: no bootstrap file');

        $this->law()->law();
    }

    public function testAThrowingConnectionsMethodStopsTheLaw(): void
    {
        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('connections() threw: nope');

        $this->law(['connections' => new \RuntimeException('nope')])->law();
    }

    public function testAnInMemoryDatabaseStopsTheLaw(): void
    {
        $this->environment(['DB_DATABASE' => ':memory:']);

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('is an in-memory SQLite database');

        $this->law()->law();
    }

    public function testAFailingBeforeRunHookStopsTheLaw(): void
    {
        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('beforeRun()');

        $this->law(['beforeRun' => static fn () => throw new \RuntimeException('hook broke')])->law();
    }

    public function testAFailingAfterRunHookStopsTheLaw(): void
    {
        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('afterRun()');

        $this->law(['afterRun' => static fn () => throw new \RuntimeException('hook broke')])->law();
    }

    public function testAnErrorInGivenIsTheFailureOfTheLaw(): void
    {
        $this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
        $this->expectExceptionMessage('RuntimeException: setup broke');

        $this->law(['given' => static fn () => throw new \RuntimeException('setup broke')])->law();
    }

    public function testNoLawRunsAfterAStopInTheSameProcess(): void
    {
        try {
            $this->law(['connections' => new \RuntimeException('nope')])->law();
            $this->fail('The first law did not stop.');
        } catch (LawStopped) {
        }

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('did not run, because of an earlier stop in this process');

        $this->law()->law();
    }
}
