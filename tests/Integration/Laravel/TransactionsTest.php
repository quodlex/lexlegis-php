<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Laravel;

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\DatabaseTransactionsManager;
use Lexlegis\Internal\LawStopped;
use Lexlegis\Laravel\Internal\Transactions;
use PHPUnit\Framework\TestCase;

/** The transaction around one run, on a real SQLite file and without an application. */
final class TransactionsTest extends TestCase
{
    private string $file;
    private Manager $capsule;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/lexlegis-transactions-' . bin2hex(random_bytes(6)) . '.sqlite';
        touch($this->file);
        $this->capsule = $this->capsule($this->file);
        $this->capsule->getConnection()->statement('create table items (id integer primary key)');
    }

    protected function tearDown(): void
    {
        $this->capsule->getConnection()->disconnect();
        @unlink($this->file);
    }

    private function capsule(string $database): Manager
    {
        $capsule = new Manager();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => $database, 'prefix' => '']);

        return $capsule;
    }

    private function transactions(?Manager $capsule = null): Transactions
    {
        return new Transactions('SomeLaw', ($capsule ?? $this->capsule)->getDatabaseManager());
    }

    private function begin(Transactions $transactions, array $names = ['default']): void
    {
        $transactions->begin($names, new DatabaseTransactionsManager($names));
    }

    private function rows(): int
    {
        return (int) $this->capsule->getConnection()->table('items')->count();
    }

    public function testARowWrittenInsideTheTransactionIsRolledBack(): void
    {
        $transactions = $this->transactions();
        $this->begin($transactions);
        $this->capsule->getConnection()->table('items')->insert(['id' => 1]);
        $this->assertSame(1, $this->rows());

        $transactions->rollBack();

        $this->assertSame(0, $this->rows());
    }

    public function testNoConnectionsMeansNothingToRollBack(): void
    {
        $transactions = $this->transactions();
        $this->begin($transactions, []);

        $transactions->rollBack();

        $this->assertSame(0, $this->rows());
    }

    public function testAnInMemoryDatabaseStopsTheLaw(): void
    {
        $capsule = $this->capsule(':memory:');

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('is an in-memory SQLite database');

        $this->begin($this->transactions($capsule));
    }

    public function testAConnectionThatIsAlreadyInATransactionStopsTheLaw(): void
    {
        $this->capsule->getConnection()->beginTransaction();

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('is already in a transaction');

        try {
            $this->begin($this->transactions());
        } finally {
            $this->capsule->getConnection()->rollBack();
        }
    }

    public function testAnUnknownConnectionStopsTheLawWithoutItsDriverMessage(): void
    {
        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('cannot begin a transaction on connection "nowhere"');

        $this->begin($this->transactions(), ['nowhere']);
    }

    public function testACommitThatTheApplicationAddedIsReported(): void
    {
        $transactions = $this->transactions();
        $this->begin($transactions);
        $this->capsule->getConnection()->commit();

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('the application committed more than it began');

        $transactions->rollBack();
    }

    public function testARollbackThatFailsIsReportedByItsClassOnly(): void
    {
        $transactions = $this->transactions();
        $this->begin($transactions);
        $this->capsule->getConnection()->getPdo()->exec('COMMIT');

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('the rollback failed (PDOException)');

        $transactions->rollBack();
    }

    public function testADroppedConnectionIsReported(): void
    {
        $transactions = $this->transactions();
        $this->begin($transactions);
        $this->capsule->getConnection()->disconnect();
        $this->capsule->getConnection()->reconnect();

        $this->expectException(LawStopped::class);
        $this->expectExceptionMessage('the connection was dropped or opened again');

        $transactions->rollBack();
    }
}
