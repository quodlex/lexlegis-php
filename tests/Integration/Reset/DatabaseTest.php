<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reset;

use Lexlegis\Tests\Integration\LawProcess;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** LV-3 and LV-4 on each supported database. */
final class DatabaseTest extends TestCase
{
    private const DATABASES = ['sqlite', 'mysql', 'pgsql'];

    /** @var resource */
    private static $lock;

    /** Suite runs share the database servers and their object names, so one run waits for the other. */
    public static function setUpBeforeClass(): void
    {
        self::$lock = fopen(__FILE__, 'r');
        flock(self::$lock, LOCK_EX);
    }

    public static function tearDownAfterClass(): void
    {
        fclose(self::$lock);
    }

    /** @return array{0: PDO, 1: array<string, string>} an empty table, and the environment of the law */
    private function database(string $driver): array
    {
        if ($driver === 'sqlite') {
            $file = sys_get_temp_dir() . '/lexlegis-test.sqlite';
            @unlink($file);
            $pdo = new PDO("sqlite:$file");
            $env = ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file];
        } else {
            [$host, $user] = $driver === 'mysql' ? ['mysql', 'root'] : ['postgres', 'postgres'];
            $pdo = new PDO("$driver:host=$host;dbname=trial", $user, 'root');
            $env = ['DB_CONNECTION' => $driver, 'DB_HOST' => $host, 'DB_PORT' => $driver === 'mysql' ? '3306' : '5432',
                'DB_DATABASE' => 'trial', 'DB_USERNAME' => $user, 'DB_PASSWORD' => 'root'];
        }

        $pdo->exec('drop table if exists entries');
        $pdo->exec('drop table if exists lexlegis_leak');
        $pdo->exec('create table entries (amount int)');

        return [$pdo, $env];
    }

    private function rows(PDO $pdo): int
    {
        return (int) $pdo->query('select count(*) from entries')->fetchColumn();
    }

    public static function rolledBack(): iterable
    {
        foreach (self::DATABASES as $driver) {
            foreach (['plain', 'nested', 'left-open', 'fails', 'cleanup-writes', 'hooks', 'rejected'] as $scenario) {
                yield "$driver $scenario" => [$driver, $scenario];
            }
        }
    }

    public function testASecondSuiteMustWaitForTheSharedDatabases(): void
    {
        $this->assertFalse(flock(fopen(__FILE__, 'r'), LOCK_EX | LOCK_NB));
    }

    #[DataProvider('rolledBack')]
    public function testNoRowRemains(string $driver, string $scenario): void
    {
        [$pdo, $env] = $this->database($driver);

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);

        $scenario === 'fails' ? $this->assertStringContainsString('planned', $output) : $this->assertSame(0, $code, $output);
        $this->assertSame(0, $this->rows($pdo));
    }

    public static function drivers(): iterable
    {
        foreach (self::DATABASES as $driver) {
            yield $driver => [$driver];
        }
    }

    #[DataProvider('drivers')]
    public function testShrinkingAndReplayRollBackEveryRun(string $driver): void
    {
        [$pdo, $env] = $this->database($driver);

        foreach (['first execution', 'replay'] as $execution) {
            [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'shrinks', 'LEXLEGIS_SEED' => '1']);

            $this->assertNotSame(0, $code, $execution);
            $this->assertStringContainsString("steps:\n  1. write()\n  2. write()\n", $output, $execution);
            $this->assertGreaterThanOrEqual(4, substr_count($output, 'GIVEN;'), $execution);
            $this->assertStringNotContainsString('LEAK;', $output, $execution);
            $this->assertSame(0, $this->rows($pdo), $execution);
        }
    }

    #[DataProvider('drivers')]
    public function testAnEscapeDuringShrinkingStopsTheLawAlsoOnReplay(string $driver): void
    {
        foreach (['first execution', 'replay'] as $execution) {
            // The rows of the escaped run stay, so each execution needs an empty table.
            [, $env] = $this->database($driver);
            [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'escape-in-shrink', 'LEXLEGIS_SEED' => '1']);

            $this->assertNotSame(0, $code, $execution);
            $this->assertStringContainsString('committed more than it began', $output, $execution);
            $this->assertStringContainsString('Rows can remain in the database', $output, $execution);
            $this->assertStringContainsString('Shrinking stopped. The failure it worked on (reason: check): planned', $output, $execution);
        }
    }

    #[DataProvider('drivers')]
    public function testUpdatesAndDeletesAreRolledBack(string $driver): void
    {
        foreach (['update', 'delete'] as $scenario) {
            [$pdo, $env] = $this->database($driver);
            $pdo->exec('insert into entries values (1)');

            [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);

            $this->assertSame(0, $code, $output);
            $this->assertSame([1], array_map('intval', $pdo->query('select amount from entries')->fetchAll(PDO::FETCH_COLUMN)), $scenario);
        }
    }

    /** LV-2 and LV-8: begin, before run hook, run, after run hook, roll back. */
    public function testBothHooksRunInsideTheTransactionAlsoWhenOneThrows(): void
    {
        foreach (['hooks' => 'B1;A1;B1;A1;', 'hooks-throw' => 'B1;A1;'] as $scenario => $calls) {
            [$pdo, $env] = $this->database('sqlite');

            [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);

            $this->assertStringContainsString($calls, str_replace('GIVEN;', '', $output));
            $scenario === 'hooks' ? $this->assertSame(0, $code, $output) : $this->assertStringContainsString('afterRun() threw', $output);
            $this->assertSame(0, $this->rows($pdo), $scenario);
        }
    }

    public function testAFailureOnOneConnectionDoesNotStopTheAttemptOnTheOther(): void
    {
        [, $env] = $this->database('sqlite');
        $file = sys_get_temp_dir() . '/lexlegis-other.sqlite';
        @unlink($file);
        touch($file);

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'two-escape', 'OTHER_DATABASE' => $file, 'LEXLEGIS_SEED' => '1']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('connection "sqlite": the application committed', $output);
        $this->assertStringContainsString('connection "other": the application committed', $output);
    }

    public function testAFailedRollbackStopsTheLaw(): void
    {
        [, $env] = $this->database('sqlite');

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'rollback-fails', 'LEXLEGIS_SEED' => '1']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('connection "sqlite": the rollback failed (RuntimeException)', $output);
        $this->assertStringContainsString('Rows can remain in the database', $output);
    }

    /** LV-8. */
    public function testAFileAndASequenceRemain(): void
    {
        [$pdo, $env] = $this->database('pgsql');
        $pdo->exec('drop sequence if exists lexlegis_seq');
        $pdo->exec('create sequence lexlegis_seq');
        $file = sys_get_temp_dir() . '/lexlegis-remains';
        @unlink($file);

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'remains', 'REMAINS_FILE' => $file, 'LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
        $this->assertGreaterThan(1, strlen((string) file_get_contents($file)));
        $this->assertSame(strlen(file_get_contents($file)), (int) $pdo->query('select last_value from lexlegis_seq')->fetchColumn());
    }

    public function testAfterCommitCallbacksRun(): void
    {
        [, $env] = $this->database('sqlite');

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'after-commit', 'LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('OUTSIDE;', $output);
        $this->assertStringContainsString('INSIDE;', $output);
    }

    public function testListenersDoNotSeeTheTransactionOfTheLibrary(): void
    {
        [, $env] = $this->database('sqlite');

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'listener', 'LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('GIVEN;', $output);
        $this->assertStringNotContainsString('EVENT;', $output);
    }

    public function testWithoutRollbackACallbackWaitsForTheOuterCommit(): void
    {
        [, $env] = $this->database('sqlite');

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'unwrapped-nested', 'LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
        // The first output of a run after its setup must be the end of the outer transaction, not the callback.
        $this->assertStringContainsString('GIVEN;OUTER-END;CALLBACK;', $output);
    }

    public static function escapes(): iterable
    {
        foreach (self::DATABASES as $driver) {
            yield "$driver extra commit" => [$driver, 'extra-commit', 'committed more than it began'];
            yield "$driver reconnect" => [$driver, 'reconnect', 'dropped or opened again'];
        }
        yield 'mysql implicit commit' => ['mysql', 'implicit-commit', 'a statement ended the transaction'];
    }

    #[DataProvider('escapes')]
    public function testAnEscapedTransactionStopsTheLaw(string $driver, string $scenario, string $message): void
    {
        [, $env] = $this->database($driver);

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString($message, $output);
        $this->assertStringContainsString('Rows can remain in the database', $output);
    }

    public function testBothNamedConnectionsAreRolledBack(): void
    {
        [$pdo, $env] = $this->database('mysql');
        $file = sys_get_temp_dir() . '/lexlegis-other.sqlite';
        @unlink($file);
        $other = new PDO("sqlite:$file");
        $other->exec('create table entries (amount int)');

        [$code, $output] = LawProcess::run('DatabaseLaw', $env + ['SCENARIO' => 'two', 'OTHER_DATABASE' => $file, 'LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
        $this->assertSame([0, 0], [$this->rows($pdo), $this->rows($other)]);
    }

    public function testAnEmptyListNeedsNoDatabase(): void
    {
        [$code, $output] = LawProcess::run('DatabaseLaw', ['SCENARIO' => 'none', 'DB_DATABASE' => '/nowhere/x.sqlite']);

        $this->assertSame(0, $code, $output);
    }

    public static function unusable(): array
    {
        return [
            'open before the adapter' => [['SCENARIO' => 'open-before'], 'already in a transaction'],
            'named twice' => [['SCENARIO' => 'twice'], 'already in a transaction'],
            'unknown name' => [['SCENARIO' => 'unknown'], 'connection "nope"'],
            'connections() throws' => [['SCENARIO' => 'connections-throws'], 'Law database stopped: connections() threw: no such service'],
            'cannot connect' => [['DB_DATABASE' => '/nowhere/x.sqlite'], 'cannot begin a transaction on connection "sqlite"'],
            'in memory' => [['DB_DATABASE' => ':memory:'], 'in-memory SQLite'],
            'in memory by URI' => [['DB_DATABASE' => 'file:laws?mode=memory'], 'in-memory SQLite'],
            'wrong password' => [['DB_CONNECTION' => 'mysql', 'DB_HOST' => 'mysql', 'DB_DATABASE' => 'trial',
                'DB_USERNAME' => 'root', 'DB_PASSWORD' => 's3cret-value'], 'cannot begin a transaction on connection "mysql"'],
        ];
    }

    #[DataProvider('unusable')]
    public function testAnUnusableConnectionStopsBeforeSetup(array $env, string $message): void
    {
        [$code, $output] = LawProcess::run('DatabaseLaw', $env);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString($message, $output);
        $this->assertStringNotContainsString('GIVEN;', $output);
        $this->assertStringNotContainsString('s3cret-value', $output);
    }
}
