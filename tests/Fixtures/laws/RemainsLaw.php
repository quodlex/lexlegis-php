<?php

use Lexlegis\Law;

/** Hooks roll back one connection. The action also changes what that rollback does not reach. */
final class RemainsLaw extends Law
{
    private static int $changes = 0;
    private PDO $db;

    protected function runs(): int
    {
        return 3;
    }

    protected function maxActions(): int
    {
        return 1;
    }

    private static function open(string $variable): PDO
    {
        return new PDO('sqlite:' . getenv($variable));
    }

    protected function beforeRun(): void
    {
        $this->db = self::open('MAIN');
        $this->db->beginTransaction();
    }

    protected function afterRun(): void
    {
        $this->db->rollBack();
    }

    protected function given(): void
    {
        // Printed: the three effects that earlier runs left, and the rows that they must not leave.
        fwrite(STDOUT, sprintf(
            'SEEN=%d,%d,%d,%d;',
            self::$changes,
            strlen((string) @file_get_contents((string) getenv('REMAINS_FILE'))),
            self::open('OTHER')->query('select count(*) from entries')->fetchColumn(),
            $this->db->query('select count(*) from entries')->fetchColumn(),
        ));
    }

    protected function actions(): array
    {
        return [$this->action('a', [], function (): void {
            $this->db->exec('insert into entries values (1)');
            self::$changes++;
            file_put_contents((string) getenv('REMAINS_FILE'), 'x', FILE_APPEND);
            self::open('OTHER')->exec('insert into entries values (1)');
        })];
    }

    protected function check(): void
    {
        $this->assertTrue(true);
    }
}
