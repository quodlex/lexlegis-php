<?php

declare(strict_types=1);

namespace Lexlegis\Laravel\Internal;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DatabaseTransactionsManager;
use Lexlegis\Internal\LawStopped;
use Throwable;

/**
 * @internal The transaction around one run. Messages name the connection and the error class only,
 * because a driver message can hold a connection string.
 */
final class Transactions
{
    /** @var array<string, array{0: Connection, 1: \PDO}> */
    private array $open = [];

    public function __construct(private readonly string $law, private readonly DatabaseManager $db) {}

    /** @param list<string|null> $names */
    public function begin(array $names, DatabaseTransactionsManager $manager): void
    {
        foreach ($names as $name) {
            try {
                $connection = $this->db->connection($name);
                $name = $connection->getName();

                if ($connection->getDriverName() === 'sqlite' && preg_match('/:memory:|[?&]mode=memory/', $connection->getDatabaseName())) {
                    throw LawStopped::because($this->law, "connection \"{$name}\" is an in-memory SQLite database. "
                        . 'Each run boots a new application and loses its tables. Use a file or a server database.');
                }

                // A second level would hold back every after-commit callback of the application.
                if ($connection->transactionLevel() > 0) {
                    throw LawStopped::because($this->law, "connection \"{$name}\" is already in a transaction. "
                        . 'Remove RefreshDatabase or DatabaseTransactions, or name the connection once in connections().');
                }

                $connection->setTransactionManager($manager);
                self::quietly($connection, static fn () => $connection->beginTransaction());
                $this->open[$name] = [$connection, $connection->getPdo()];
            } catch (LawStopped $e) {
                throw $e;
            } catch (Throwable $e) {
                throw LawStopped::because($this->law, sprintf(
                    'cannot begin a transaction on connection "%s" (%s). Check it, or change connections().',
                    $name ?? $this->db->getDefaultConnection(),
                    $e::class,
                ));
            }
        }
    }

    /** As Laravel's DatabaseTransactions does: listeners of the application do not see this transaction. */
    private static function quietly(Connection $connection, \Closure $call): void
    {
        $dispatcher = $connection->getEventDispatcher();
        $connection->unsetEventDispatcher();

        try {
            $call();
        } finally {
            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }
        }
    }

    /** Rolls back every connection, then stops if any run escaped its transaction. */
    public function rollBack(): void
    {
        $problems = [];

        foreach ($this->open as $name => [$connection, $pdo]) {
            $problem = null;

            try {
                $problem = match (true) {
                    $connection->getRawPdo() !== $pdo => 'the connection was dropped or opened again',
                    $connection->transactionLevel() < 1 => 'the application committed more than it began',
                    ! $pdo->inTransaction() => 'a statement ended the transaction',
                    default => null,
                };
                self::quietly($connection, static fn () => $connection->rollBack(0));
            } catch (Throwable $e) {
                $problem ??= 'the rollback failed (' . $e::class . ')';
            }

            if ($problem !== null) {
                $problems[] = "connection \"{$name}\": {$problem}";
            }
        }

        $this->open = [];

        if ($problems !== []) {
            throw LawStopped::because($this->law, implode('; ', $problems) . '. Rows can remain in the database.');
        }
    }
}
