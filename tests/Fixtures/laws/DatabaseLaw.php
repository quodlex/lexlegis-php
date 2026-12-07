<?php

use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Lexlegis\Laravel\Law;

/** Writes to the table "entries" on the connection from the environment. SCENARIO selects the trick. */
final class DatabaseLaw extends Law
{
    private static bool $failed = false;

    private int $written = 0;

    protected function runs(): int
    {
        return 3;
    }

    protected function rejections(): array
    {
        return [DomainException::class];
    }

    /** Prints the transaction level that the hook sees, and writes a row. */
    private function hook(string $name): void
    {
        if (str_starts_with((string) getenv('SCENARIO'), 'hooks')) {
            fwrite(STDOUT, $name . DB::transactionLevel() . ';');
            $this->write();
        }
    }

    protected function beforeRun(): void
    {
        $this->hook('B');
    }

    protected function afterRun(): void
    {
        $this->hook('A');
        if (getenv('SCENARIO') === 'hooks-throw') {
            throw new RuntimeException('hook broke');
        }
    }

    protected function maxActions(): int
    {
        if (in_array(getenv('SCENARIO'), ['shrinks', 'escape-in-shrink'], true)) {
            return 8;
        }

        return 2;
    }

    protected function createApplication(): Application
    {
        $app = parent::createApplication();
        $app['config']['database.connections.other'] = ['driver' => 'sqlite', 'database' => getenv('OTHER_DATABASE')];

        if (getenv('SCENARIO') === 'listener') {
            $app['events']->listen(
                [TransactionBeginning::class, TransactionRolledBack::class],
                static fn () => fwrite(STDOUT, 'EVENT;'),
            );
        }

        // As the testing traits of Laravel do, before the adapter begins.
        if (getenv('SCENARIO') === 'open-before') {
            $app['db']->beginTransaction();
        }

        return $app;
    }

    protected function connections(): array
    {
        return match (getenv('SCENARIO')) {
            'two', 'two-escape' => [null, 'other'],
            'unknown' => ['nope'],
            'none', 'unwrapped-nested' => [],
            'twice' => [null, 'sqlite'],
            'connections-throws' => throw new RuntimeException('no such service'),
            default => parent::connections(),
        };
    }

    private function write(?string $connection = null): bool
    {
        return DB::connection($connection)->table('entries')->insert(['amount' => 1]);
    }

    protected function given(): void
    {
        fwrite(STDOUT, 'GIVEN;');

        if (getenv('SCENARIO') === 'cleanup-writes') {
            $this->beforeApplicationDestroyed(fn () => $this->write());
        }

        // These start with rows: from the test, from the hook, or none that they can count.
        if (in_array(getenv('SCENARIO'), ['none', 'unwrapped-nested', 'update', 'delete', 'hooks', 'hooks-throw'], true)) {
            return;
        }

        // Printed, because shrinking drops a candidate that fails in another way.
        if (DB::table('entries')->count() !== 0) {
            fwrite(STDOUT, 'LEAK;');
            $this->fail('rows from an earlier run');
        }
        $this->write();
    }

    protected function actions(): array
    {
        $noise = $this->action('noise', [], static fn () => null);
        $write = $this->action('write', [], function () {
            // The first run that failed is over, so this run belongs to shrinking.
            if (getenv('SCENARIO') === 'escape-in-shrink' && self::$failed) {
                DB::commit();
            }

            match (getenv('SCENARIO')) {
                'update' => DB::table('entries')->update(['amount' => 2]),
                'delete' => DB::table('entries')->delete(),
                'two-escape' => [DB::commit(), DB::connection('other')->commit()],
                'rollback-fails' => DB::connection()->setTransactionManager(new class extends DatabaseTransactionsManager {
                    public function rollback($connection, $newTransactionLevel)
                    {
                        throw new RuntimeException('no rollback');
                    }
                }),
                // A file and a sequence, which no rollback returns.
                'remains' => [file_put_contents((string) getenv('REMAINS_FILE'), 'x', FILE_APPEND), DB::select("select nextval('lexlegis_seq')")],
                'nested' => DB::transaction(fn () => $this->write()),
                'left-open' => [DB::beginTransaction(), $this->write()],
                'two' => [$this->write(), $this->write('other')],
                'extra-commit' => [$this->write(), DB::commit()],
                'implicit-commit' => DB::statement('create table lexlegis_leak (id int)'),
                'reconnect' => DB::reconnect(),
                'none' => null,
                // With rollback off, a callback must still wait for the outer commit.
                'unwrapped-nested' => DB::transaction(function () {
                    DB::transaction(fn () => DB::afterCommit(static fn () => fwrite(STDOUT, 'CALLBACK;')));
                    fwrite(STDOUT, 'OUTER-END;');
                }),
                // Outside and inside a transaction of the application, the callback runs at once or at its commit.
                'after-commit' => [
                    DB::afterCommit(static fn () => fwrite(STDOUT, 'OUTSIDE;')),
                    DB::transaction(fn () => DB::afterCommit(static fn () => fwrite(STDOUT, 'INSIDE;'))),
                ],
                default => $this->write(),
            };
        });

        if (getenv('SCENARIO') === 'rejected') {
            // The action's own transaction rolls back, and the rejection leaves the earlier rows.
            return [
                $this->action('keep', [], function () {
                    $this->write();
                    $this->written++;
                }),
                $this->action('refuse', [], fn () => DB::transaction(function () {
                    // Accepted before any kept row, so that the law is not vacuous.
                    if ($this->written === 0) {
                        return;
                    }
                    $this->write();
                    fwrite(STDOUT, 'REFUSED;');

                    throw new DomainException('refused');
                })),
            ];
        }

        return in_array(getenv('SCENARIO'), ['shrinks', 'escape-in-shrink'], true) ? [$noise, $write] : [$write];
    }

    protected function check(): void
    {
        // The row of given() and of each kept call. A rejected call adds none and removes none.
        if (getenv('SCENARIO') === 'rejected') {
            $this->assertSame(1 + $this->written, DB::table('entries')->count());
        }
        if (getenv('SCENARIO') === 'fails') {
            $this->fail('planned');
        }
        // One row from given() and two from two writes.
        if (in_array(getenv('SCENARIO'), ['shrinks', 'escape-in-shrink'], true) && DB::table('entries')->count() >= 3) {
            self::$failed = true;
            $this->fail('planned');
        }
        $this->assertTrue(true);
    }
}
