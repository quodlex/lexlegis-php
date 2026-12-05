<?php

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Lexlegis\Laravel\Law;

final class RecordJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public static array $log = [];

    public function handle(): void
    {
        self::$log[] = 'job';
    }
}

/** Each action says which after-commit work must have run before the next check. */
final class AfterCommitLaw extends Law
{
    private array $expected = [];

    protected function runs(): int
    {
        return 5;
    }

    protected function maxActions(): int
    {
        return 4;
    }

    protected function given(): void
    {
        config(['queue.default' => 'sync']);
        RecordJob::$log = [];
    }

    protected function actions(): array
    {
        return [
            $this->action('commit', [], function () {
                $before = RecordJob::$log;
                DB::transaction(function () use ($before) {
                    $this->register();
                    $this->assertSame($before, RecordJob::$log, 'ran before the commit');
                });
                array_push($this->expected, 'callback', 'job');
            }),
            $this->action('rollBack', [], function () {
                DB::beginTransaction();
                $this->register();
                DB::rollBack();
            }),
            $this->action('outside', [], function () {
                $this->register();
                array_push($this->expected, 'callback', 'job');
                $this->assertSame($this->expected, RecordJob::$log, 'did not run at once');
            }),
        ];
    }

    private function register(): void
    {
        DB::afterCommit(static fn () => RecordJob::$log[] = 'callback');
        RecordJob::dispatch()->afterCommit();
    }

    protected function check(): void
    {
        $this->assertSame($this->expected, RecordJob::$log);
    }
}
