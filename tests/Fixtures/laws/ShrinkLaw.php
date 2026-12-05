<?php

use Lexlegis\Gen;
use Lexlegis\Law;

/** SCENARIO selects the fault. CALL=name; is printed for each action call, B and A for the hooks. */
final class ShrinkLaw extends Law
{
    private static int $setups = 0;
    private static bool $failed = false;

    /** @var list<string> */
    private array $made = [];
    private bool $broken = false;
    private bool $open = false;

    private function s(): string
    {
        return (string) getenv('SCENARIO');
    }

    protected function runs(): int
    {
        return 50;
    }

    protected function beforeRun(): void
    {
        fwrite(STDOUT, 'B;');
    }

    protected function afterRun(): void
    {
        fwrite(STDOUT, 'A;');
        // Shrinking has started when a second run fails.
        if ($this->s() === 'hook-in-shrink' && self::$failed && ! $this->broken) {
            throw new RuntimeException('hook broke');
        }
        self::$failed = self::$failed || $this->broken;
    }

    protected function given(): void
    {
        self::$setups++;
    }

    private function say(string $call): void
    {
        fwrite(STDOUT, "CALL=$call;");
    }

    private function fault(): void
    {
        $this->broken = true;
        throw new LogicException('planned');
    }

    protected function actions(): array
    {
        $noise = $this->action('noise', [], fn () => $this->say('noise'));

        return match ($this->s()) {
            'one-step', 'hook-in-shrink' => [$noise, $this->action('break', [], fn () => $this->fault())],
            'two-steps' => [
                $noise,
                $this->action('open', [], function (): void { $this->open = true; }),
                $this->action('break', [], fn () => $this->open ? $this->fault() : null),
            ],
            'positive' => [$this->action('add', ['n' => Gen::int(0, 1000)], fn (int $n) => $n >= 10 ? $this->fault() : null)],
            'negative' => [$this->action('add', ['n' => Gen::int(-1000, -5)], fn (int $n) => $n <= -10 ? $this->fault() : null)],
            'smallest' => [$this->action('a', ['b' => Gen::bool(), 's' => Gen::string(), 'c' => Gen::choice(['p', 'q', 'r'])], fn (mixed ...$x) => $this->fault())],
            // The IDs differ in every run. "use" needs two of them.
            'random-ids' => [
                $noise,
                $this->action('make', [], function (): void { $this->made[] = 'id-' . bin2hex(random_bytes(4)); }),
                $this->action('use', ['id' => Gen::choice(fn () => $this->made)], fn (string $id) => count($this->made) >= 2 && $id === $this->made[1] ? $this->fault() : null),
            ],
            // As state that a reset keeps: after the first fault, actions() declares another input.
            'config-in-shrink' => [$this->action('break', self::$failed ? ['x' => Gen::bool()] : [], fn (mixed ...$x) => $this->fault())],
            'once' => [$this->action('a', [], function (): void {
                if (! self::$failed) {
                    $this->fault();
                }
            })],
            // Only the whole sequence fails, so no candidate can be accepted.
            'long' => [$this->action('a', [], function (): void {
                $this->made[] = 'x';
                if (count($this->made) === 1500) {
                    $this->fault();
                }
            })],
        };
    }

    protected function maxActions(): int
    {
        return $this->s() === 'long' ? 1500 : 20;
    }

    protected function check(): void
    {
        $this->assertTrue(true);
    }
}
