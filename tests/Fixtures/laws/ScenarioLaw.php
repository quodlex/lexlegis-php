<?php

use Lexlegis\Gen;
use Lexlegis\Law;

/** SCENARIO selects the behavior. Each scenario asserts for itself or fails on purpose. */
final class ScenarioLaw extends Law
{
    private static array $log = [];
    private static int $setups = 0;
    private static int $calls = 0;
    private static ?stdClass $object = null;
    private array $items = [];

    protected function runs(): int
    {
        return match ($this->s()) { 'limits' => 3, 'never-selected' => 1, 'bad-limit' => 0, 'defaults' => parent::runs(), default => 200 };
    }

    protected function maxActions(): int
    {
        return match ($this->s()) { 'limits' => 2, 'never-selected', 'from-setup' => 1, default => parent::maxActions() };
    }

    protected function rejections(): array
    {
        return match ($this->s()) {
            'bad-rejection' => ['NoSuchClass'],
            'rejection-not-string' => [123],
            'config-in-action' => [LogicException::class],
            'mockery-mismatch', 'stub-exhausted' => [RuntimeException::class],
            'rejection', 'assertion-in-action', 'always-rejected', 'mixed-vacuous', 'once' => [RuntimeException::class, Exception::class],
            default => [],
        };
    }

    protected function given(): void
    {
        self::$setups++;
        if ($this->s() !== 'mock-only-check') {
            $this->assertSame([], $this->items, 'property from an earlier run');
        }
        if ($this->s() === 'from-setup') {
            $this->items[] = 7;
        }
        if ($this->s() === 'given-throws') {
            throw new RuntimeException('setup broke');
        }
    }

    protected function actions(): array
    {
        $log = function (string $entry): void {
            self::$log[] = $entry;
        };
        $noop = static fn () => null;

        return match ($this->s()) {
            'empty' => [],
            'expect-error-log' => [$this->action('a', [], fn () => $this->expectErrorLog())],
            'expect-deprecation' => [$this->action('a', [], fn () => $this->expectUserDeprecationMessage('old'))],
            'spy-check' => [$this->action('a', [], $noop)],
            'stub-exhausted' => [$this->action('a', [], function (): void {
                $stub = $this->createStub(Countable::class);
                $stub->method('count')->willReturnOnConsecutiveCalls(1);
                $stub->count();
                $stub->count();
            })],
            'expect-exception' => [$this->action('a', [], fn () => $this->expectException(RuntimeException::class))],
            'expect-then-throw' => [$this->action('a', [], function (): void {
                $this->expectException(RuntimeException::class);
                throw new RuntimeException('boom');
            })],
            'expect-after-run' => [$this->action('a', [], fn () => null)],
            'expect-output' => [$this->action('a', [], fn () => $this->expectOutputString('x'))],
            'when-twice' => [$this->action('a', [], $noop)->when(static fn () => false)->when(static fn () => true)],
            'newline' => [$this->action('a', ['x' => Gen::choice(["one\ntwo"])], static fn (string $x) => throw new LogicException('printed'))],
            'unmet-mock' => [$this->action('a', [], function () {
                $this->createMock(Countable::class)->expects($this->once())->method('count');
            })],
            'stub-mock' => [$this->action('a', [], function () {
                $mock = $this->createMock(Countable::class);
                $mock->method('count')->willReturn(1);
                $this->assertSame(1, $mock->count());
            })],
            'mock-only-check' => [$this->action('a', [], function () {
                $mock = $this->createMock(Countable::class);
                $mock->expects($this->once())->method('count')->willReturn(1);
                $mock->count();
            })],
            'unmet-mockery' => [$this->action('a', [], static function () {
                Mockery::mock(Countable::class)->shouldReceive('count')->once();
            })],
            'met-mockery' => [$this->action('a', [], static function () {
                $mock = Mockery::mock(Countable::class);
                $mock->shouldReceive('count')->once()->andReturn(1);
                $mock->count();
            })],
            'met-mock' => [$this->action('a', [], function () {
                $mock = $this->createMock(Countable::class);
                $mock->expects($this->once())->method('count')->willReturn(1);
                $mock->count();
            })],
            'mockery-mismatch' => [$this->action('a', [], static function () {
                $mock = Mockery::mock(ArrayAccess::class);
                $mock->shouldReceive('offsetExists')->with(1);
                $mock->offsetExists(2);
            })],
            'object-array' => [$this->action('a', ['x' => Gen::choice([[self::circular()]])], static fn (array $x) => throw new LogicException('rendered'))],
            'always-rejected' => [$this->action('a', [], static fn () => throw new RuntimeException('refused'))],
            'never-selected' => [$this->action('a', [], $noop), $this->action('b', [], $noop)],
            'mixed-vacuous' => [
                $this->action('ok', [], $noop),
                $this->action('refused', [], static fn () => throw new RuntimeException('no')),
                $this->action('hidden', [], $noop)->when(static fn () => false),
                $this->action('empty', ['x' => Gen::choice(static fn () => [])], static fn ($x) => null),
            ],
            'once' => [$this->action('a', [], static function () {
                // A property of the class: a static in the closure would start again in each run.
                if (++self::$calls > 1) {
                    throw new RuntimeException('only once');
                }
            })],
            'failure-beats-vacuous' => [
                $this->action('never', [], $noop)->when(static fn () => false),
                $this->action('boom', [], static fn () => throw new LogicException('boom')),
            ],
            'names-change' => [$this->action('a' . self::$setups, [], $noop)],
            'check-throws' => [$this->action('a', [], $noop)],
            'range-change' => [$this->action('a', ['x' => Gen::int(0, self::$setups)], static fn (int $x) => null)],
            'choice-change' => [$this->action('a', ['x' => Gen::choice(range(0, self::$setups))], static fn (int $x) => null)],
            'config-in-action' => [$this->action('a', [], static fn () => Gen::int(2, 1))],
            'when-throws' => [$this->action('a', [], $noop)->when(static fn () => throw new LogicException('condition broke'))],
            'choice-not-array' => [$this->action('a', ['x' => Gen::choice(static fn () => 'x')], static fn ($x) => null)],
            'choice-throws' => [$this->action('a', ['x' => Gen::choice(static fn () => throw new LogicException('list broke'))], static fn ($x) => null)],
            'empty-choice' => [$this->action('a', ['x' => Gen::choice([])], static fn ($x) => null)],
            'silent-error' => [$this->action('a', [], static fn () => throw new LogicException())],
            'resource-input' => [$this->action('a', ['x' => Gen::choice([STDIN])], static fn ($x) => throw new LogicException('seen'))],
            'config-and-hook' => [$this->action('a', [], static fn () => Gen::int(2, 1))],
            'stops' => [$this->action('a', [], function () {
                fwrite(STDOUT, 'CALL;');
                throw new LogicException('first call fails');
            })],
            'unavailable-values' => [
                $this->action('never', ['x' => Gen::choice(static fn () => throw new LogicException('closure called'))], static fn ($x) => null)
                    ->when(static fn () => false),
                $this->action('nothing', ['x' => Gen::choice(static fn () => [])], static fn ($x) => throw new LogicException('called')),
                $this->action('same', ['x' => Gen::choice([self::$object ??= new stdClass()])], fn ($x) => $this->assertSame(self::$object, $x)),
            ],
            'duplicate' => [$this->action('a', [], $noop), $this->action('a', [], $noop)],
            'parameters' => [$this->action('a', ['x' => Gen::bool()], static fn () => null)],
            'not-generator' => [$this->action('a', ['x' => 1], static fn ($x) => null)],
            'reversed-range' => [$this->action('a', ['x' => Gen::int(2, 1)], static fn ($x) => null)],
            'rejection' => [$this->action('a', [], static function () {
                static $calls = 0;
                if (++$calls % 2 === 1) {
                    throw new RuntimeException('refused');
                }
            })],
            'action-error' => [$this->action('a', [], static fn () => throw new TypeError('broken call'))],
            'assertion-in-action' => [$this->action('a', [], fn () => $this->fail('inside action'))],
            'when-not-bool' => [$this->action('a', [], $noop)->when(static fn () => 1)],
            'nothing-available' => [$this->action('a', [], static fn () => throw new LogicException('called'))->when(static fn () => false)],
            // One step only, so the value can come from given() alone.
            'from-setup' => [$this->action('use', ['id' => Gen::choice(fn () => $this->items)], fn (int $id) => $this->assertSame(7, $id))],
            'availability' => [
                $this->action('open', [], fn () => $this->items[] = count($this->items) + 100),
                $this->action('use', ['id' => Gen::choice(fn () => $this->items)], function (int $id) use ($log) {
                    $this->assertContains($id, $this->items);
                    $log('use');
                }),
                $this->action('close', [], fn () => $this->assertNotEmpty($this->items))->when(fn () => $this->items !== []),
            ],
            'inputs' => [$this->action(
                'a',
                ['n' => Gen::int(-1000000, 1000000), 'p' => Gen::int(5, 900), 'full' => Gen::int(PHP_INT_MIN, PHP_INT_MAX),
                    'b' => Gen::bool(), 's' => Gen::string(), 'c' => Gen::choice(['k' => 'x', 'l' => 'y'])],
                function (int $n, int $p, int $full, bool $b, string $s, string $c) use ($log) {
                    $this->assertTrue($n >= -1000000 && $n <= 1000000 && $p >= 5 && $p <= 900);
                    $this->assertTrue(mb_check_encoding($s, 'UTF-8') && mb_strlen($s) <= 32);
                    $this->assertContains($c, ['x', 'y']);
                    foreach (["n=$n", "p=$p", $b ? 'true' : 'false', $s === '' ? 'empty' : null,
                        preg_match('/[^\x00-\x7F]/', $s) ? 'non-ascii' : null, $c] as $seen) {
                        if ($seen !== null) {
                            self::$log[$seen] = true;
                        }
                    }
                },
            )],
            default => [
                $this->action('a', [], static fn () => $log('a')),
                $this->action('b', [], static fn () => $log('b')),
            ],
        };
    }

    protected function check(): void
    {
        // In these two, check() verifies nothing: the expectation of the action does not count.
        if (in_array($this->s(), ['mock-only-check', 'met-mockery'], true)) {
            return;
        }
        if ($this->s() === 'spy-check') {
            Mockery::spy(Countable::class)->shouldHaveReceived('count');
        }
        if ($this->s() === 'check-throws') {
            throw new RuntimeException('check broke');
        }
        if ($this->s() === 'check-after-setup') {
            $this->fail('broken from the start');
        }
        if (in_array($this->s(), ['limits', 'defaults'], true)) {
            self::$log[] = 'check';
        }
        $this->assertTrue(true);
    }

    protected function afterRun(): void
    {
        if ($this->s() === 'expect-after-run') {
            $this->expectOutputString('x');
        }
        if ($this->s() === 'config-and-hook' && self::$setups > 1) {
            throw new RuntimeException('hook broke');
        }
    }

    protected function assertPostConditions(): void
    {
        $count = array_count_values(array_filter(self::$log, 'is_string'));

        match ($this->s()) {
            // setups: one to read the declarations, then one for each run
            'limits' => $this->assertSame([4, 9, 6], [self::$setups, $count['check'], ($count['a'] ?? 0) + ($count['b'] ?? 0)]),
            'defaults' => $this->assertSame([501, 500 * 21, 500 * 20], [self::$setups, $count['check'], $count['a'] + $count['b']]),
            'orders' => $this->assertSame([], array_diff(['a,b', 'b,a', 'a,a'], $this->pairs())),
            'availability' => $this->assertGreaterThan(0, $count['use']),
            'inputs' => $this->assertSame([], array_diff(
                ['n=-1000000', 'n=0', 'n=1000000', 'p=5', 'p=900', 'true', 'false', 'empty', 'non-ascii', 'x', 'y'],
                array_keys(self::$log),
            )),
            default => null,
        };
    }

    private static function circular(): stdClass
    {
        $a = new stdClass();
        $a->self = $a;

        return $a;
    }

    private function pairs(): array
    {
        return array_map(static fn ($i) => self::$log[$i] . ',' . self::$log[$i + 1], range(0, 200));
    }

    private function s(): string
    {
        return (string) getenv('SCENARIO');
    }
}
