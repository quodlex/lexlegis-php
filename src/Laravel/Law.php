<?php

declare(strict_types=1);

namespace Lexlegis\Laravel;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\Concerns\InteractsWithTestCaseLifecycle;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Lexlegis\Internal\LawStopped;
use Lexlegis\Internal\SupportedLaravel;
use Lexlegis\Laravel\Internal\MissingBootstrap;
use Lexlegis\Laravel\Internal\Transactions;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;
use Throwable;

abstract class Law extends \Lexlegis\Law
{
    // Laravel's own set up and tear down, so the list of state to clear follows each release.
    use InteractsWithTestCaseLifecycle;

    /**
     * The database connections to roll back after each run. An empty list turns rollback off.
     *
     * @return list<string|null> null is the default connection
     */
    protected function connections(): array
    {
        return [$this->app['config']['database.default']];
    }

    protected function createApplication(): Application
    {
        $bootstrap = Application::inferBasePath() . '/bootstrap/app.php';

        if (! is_file($bootstrap)) {
            throw new MissingBootstrap("no bootstrap file at {$bootstrap}. Override createApplication().");
        }

        $app = require $bootstrap;
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /** @internal Called by the Laravel trait. */
    final protected function refreshApplication(): void
    {
        $this->app = $this->createApplication();

        // Here, because Laravel boots the testing traits (RefreshDatabase and others) right after this.
        if (! $this->app->environment('testing')) {
            throw LawStopped::because(static::class, sprintf(
                'the environment is "%s". Laws run only in "testing". Set APP_ENV=testing.',
                $this->app->environment(),
            ));
        }
    }

    /** @internal */
    final protected function runOnce(\Closure $body, int $dataSeed): void
    {
        if (! SupportedLaravel::includes(Application::VERSION)) {
            throw LawStopped::because(static::class, sprintf(
                'Laravel %s is not supported. Use Laravel %s.',
                Application::VERSION,
                implode(' or ', SupportedLaravel::MAJORS),
            ));
        }

        $stopped = null;
        $database = null;

        try {
            try {
                $this->setUpTheTestEnvironment();
            } catch (SkippedTest|IncompleteTest $e) {
                // No step ran, so a mock that the boot set up cannot be judged: it must not turn a skip into a stop.
                $this->discardMockery();

                throw $e;
            } catch (LawStopped $e) {
                throw $e;
            } catch (Throwable $e) {
                throw LawStopped::because(static::class, 'the application did not boot: ' . $e->getMessage(), $e);
            }

            $database = $this->app['db'];
            $transactions = new Transactions(static::class, $database);

            try {
                try {
                    $connections = $this->connections();
                } catch (SkippedTest|IncompleteTest $e) {
                    $this->discardMockery();

                    throw $e;
                } catch (Throwable $e) {
                    throw LawStopped::because(static::class, 'connections() threw: ' . $e->getMessage(), $e);
                }

                // As Laravel's DatabaseTransactions does: else after-commit callbacks wait for a commit that never comes.
                $manager = new DatabaseTransactionsManager($connections);
                // Not with rollback off: it would run callbacks when a nested transaction commits.
                if ($connections !== []) {
                    $this->app->instance('db.transactions', $manager);
                }
                $transactions->begin($connections, $manager);
                // A Faker generator reseeds mt_rand at random when it is destroyed, so destroy those of
                // earlier runs before the seed, not at a random point during this run (ADR 0007).
                gc_collect_cycles();
                mt_srand($dataSeed);
                parent::runOnce($body, $dataSeed);
            } catch (LawStopped $e) {
                throw $stopped = $e;
            } finally {
                // Cleanup callbacks and trait tearDown methods run first, so the rollback undoes their writes.
                // An error in one is kept by the trait and thrown by the tear down.
                $this->callBeforeApplicationDestroyedCallbacks();
                $this->beforeApplicationDestroyedCallbacks = [];

                try {
                    $transactions->rollBack();
                } catch (LawStopped $e) {
                    throw $stopped = $e->after($stopped);
                }
            }
        } catch (LawStopped $e) {
            throw $stopped = $e;
        } finally {
            // Code after the law must not get predictable numbers.
            mt_srand();

            // Registered last, so it runs after the rollback.
            if ($this->app?->resolved('db')) {
                // The manager from before the run: given() can put a mock in its place, as DB::shouldReceive() does.
                $database ??= $this->app['db'];
                $this->beforeApplicationDestroyed(static function () use ($database): void {
                    foreach ($database->getConnections() as $connection) {
                        $connection->disconnect();
                    }
                });
            }

            try {
                $this->tearDownTheTestEnvironment();
            } catch (Throwable $e) {
                // A failed tear down can leave state behind, so it stops like a failed hook.
                throw LawStopped::because(static::class, 'tear down failed: ' . $e->getMessage(), $e)->after($stopped);
            }
        }
    }
}
