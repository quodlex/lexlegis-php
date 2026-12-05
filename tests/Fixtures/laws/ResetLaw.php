<?php

use Lexlegis\Law;

/** Prints B (beforeRun), G (given), S (step), C (check), A (afterRun). SCENARIO selects what breaks. */
final class ResetLaw extends Law
{
    private string $mark = '';
    private bool $checked = false;

    protected function rejections(): array
    {
        return str_contains((string) getenv('SCENARIO'), 'rejected') ? [RuntimeException::class] : [];
    }

    protected function runs(): int
    {
        return 2;
    }

    protected function maxActions(): int
    {
        return 1;
    }

    private function say(string $letter): void
    {
        fwrite(STDOUT, $letter);
        $scenario = (string) getenv('SCENARIO');

        $wanted = in_array("throw-$letter", explode(',', $scenario), true);
        // With a failed check, afterRun() throws only in the run that failed.
        if ($wanted && ($letter !== 'A' || $this->checked || ! preg_match('/failed-check|in-run/', $scenario))) {
            throw new RuntimeException("$letter broke");
        }
    }

    protected function beforeRun(): void
    {
        $this->mark = 'set';
        $this->say('B');
        if (getenv('SCENARIO') === 'skip-in-hook') {
            $this->markTestSkipped('not here');
        }
        if (getenv('SCENARIO') === 'assert-in-hook') {
            $this->fail('in hook');
        }
    }

    protected function afterRun(): void
    {
        $this->assertSame('set', $this->mark);
        $this->say('A');
    }

    protected function given(): void
    {
        $this->assertSame('set', $this->mark);
        $this->say('G');
    }

    protected function actions(): array
    {
        return [$this->action('a', [], fn () => $this->say('S'))];
    }

    protected function check(): void
    {
        $this->checked = true;
        $this->say('C');
        if (getenv('SCENARIO') && str_contains(getenv('SCENARIO'), 'failed-check')) {
            $this->fail('rule broken');
        }
        $this->assertTrue(true);
    }
}
