<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Closure;
use Lexlegis\Action;
use Lexlegis\Gen;
use Lexlegis\Law;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The validation and the verdict of the base law, run in this process. */
final class LawTest extends TestCase
{
    /** @param Closure(Closure): array<mixed> $actions gets action() */
    private function law(?Closure $actions = null, array $rejections = [], int $runs = 3, int $length = 3): Law
    {
        $law = new class ('law') extends Law {
            public static array $with;

            protected function given(): void {}

            protected function check(): void
            {
                $this->assertTrue(true);
            }

            protected function actions(): array
            {
                return self::$with[0] === null
                    ? [$this->action('a', [], static fn () => null)]
                    : self::$with[0]($this->action(...));
            }

            protected function rejections(): array
            {
                return self::$with[1];
            }

            protected function runs(): int
            {
                return self::$with[2];
            }

            protected function maxActions(): int
            {
                return self::$with[3];
            }
        };
        $law::$with = [$actions, $rejections, $runs, $length];

        return $law;
    }

    public function testAValidLawPasses(): void
    {
        $this->law(static fn ($action) => [
            $action('optional', ['x' => Gen::bool()], static fn (bool $x = false) => null),
            $action('variadic', ['x' => Gen::bool()], static fn (...$x) => null),
        ])->law();
    }

    public static function invalid(): array
    {
        $noop = static fn () => null;

        return [
            'unnamed input' => [[static fn ($action) => [$action('a', [Gen::bool()], $noop)]], 'must map an input name'],
            'not a generator' => [[static fn ($action) => [$action('a', ['x' => 1], $noop)]], 'must map an input name'],
            'too few parameters' => [[static fn ($action) => [$action('a', ['x' => Gen::bool()], $noop)]], 'does not accept 1 arguments'],
            'too many parameters' => [[static fn ($action) => [$action('a', [], static fn ($x) => null)]], 'does not accept 0 arguments'],
            'not an action' => [[static fn () => ['a']], 'only Action values'],
            'duplicate' => [[static fn ($action) => [$action('a', [], $noop), $action('a', [], $noop)]], 'Two actions have the name a'],
            'no action' => [[static fn () => []], 'returned no action'],
            'rejection class' => [[null, ['Nope']], 'Nope is not a Throwable type'],
            'rejection type' => [[null, [\stdClass::class]], 'stdClass is not a Throwable type'],
            'runs' => [[null, [], 0], 'runs() must return 1 or more, got 0'],
            'length' => [[null, [], 1, 0], 'maxActions() must return 1 or more, got 0'],
        ];
    }

    #[DataProvider('invalid')]
    public function testAnInvalidLawNamesTheProblem(array $with, string $message): void
    {
        try {
            $this->law(...$with)->law();
        } catch (\Throwable $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('The law passed.');
    }

    public function testAVacuousLawFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('(reason: vacuous): no call was accepted: a was never available');

        $this->law(static fn ($action) => [$action('a', [], static fn () => null)->when(static fn () => false)])->law();
    }
}
