<?php

use Lexlegis\Gen;
use Lexlegis\Law;

/** SCENARIO selects what the report must show. */
final class ReportLaw extends Law
{
    private bool $broken = false;
    private int $calls = 0;

    private function s(): string
    {
        return (string) getenv('SCENARIO');
    }

    protected function runs(): int
    {
        return 5;
    }

    protected function maxActions(): int
    {
        return 3;
    }

    protected function given(): void
    {
        if ($this->s() === 'given-throws') {
            throw new RuntimeException('setup broke');
        }
    }

    protected function rejections(): array
    {
        return [DomainException::class];
    }

    protected function actions(): array
    {
        $object = new class () {
            public function __toString(): string
            {
                throw new LogicException('__toString() was called');
            }
        };

        return match ($this->s()) {
            'vacuous' => [
                $this->action('refused', [], static fn () => throw new DomainException()),
                $this->action("hid\eden", [], static fn () => null)->when(static fn () => false),
            ],
            // The first call is rejected, the second breaks the check.
            'rejected' => [$this->action('a', [], function (): void {
                if (++$this->calls === 1) {
                    throw new DomainException('no');
                }
                $this->broken = true;
            })],
            'error' => [$this->action('a', [], static fn () => throw new TypeError('broken call'))],
            'values' => [$this->action(
                "send\e[2J",
                ['object' => Gen::choice([$object]), 'bytes' => Gen::choice(["a\xff\e"]), 'list' => Gen::choice([[1]])],
                function (object $o, string $bytes, array $list): void {
                    $list[] = 2;
                    $this->broken = true;
                },
            )],
            default => [$this->action('add', ['n' => Gen::choice([5])], function (int $n): void {
                $this->broken = true;
            })],
        };
    }

    protected function check(): void
    {
        $this->assertFalse($this->broken, $this->s() === 'values' ? "first\e]0;x\x07\nsecond" : 'rule broken');
    }
}
