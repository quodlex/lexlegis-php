<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Command\Arguments;
use Lexlegis\Internal\Command\Verdict;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Argument parsing and the exit code rule of the command. */
final class CommandTest extends TestCase
{
    #[TestWith([[], null, null])]
    #[TestWith([['--configuration=a.xml'], 'a.xml', null])]
    #[TestWith([['--json=r.json', '--configuration=a.xml'], 'a.xml', 'r.json'])]
    public function testValidArguments(array $arguments, ?string $configuration, ?string $json): void
    {
        $parsed = Arguments::parse($arguments);

        $this->assertSame([$configuration, $json], [$parsed->configuration, $parsed->json]);
    }

    public function testTheLawOption(): void
    {
        $this->assertSame('a_b', Arguments::parse(['--law=a_b'])->law);
    }

    #[TestWith([['--help']])]
    #[TestWith([['--nope']])]
    #[TestWith([['laws']])]
    #[TestWith([['--configuration']])]
    #[TestWith([['--configuration=']])]
    #[TestWith([['--configuration', 'a.xml']])]
    #[TestWith([['--configuration=a.xml', '--configuration=b.xml']])]
    #[TestWith([['--json']])]
    #[TestWith([['--json=']])]
    #[TestWith([['--json=a', '--json=b']])]
    #[TestWith([['--law']])]
    #[TestWith([['--law=']])]
    #[TestWith([['--law=a', '--law=b']])]
    public function testUsageErrors(array $arguments): void
    {
        $this->assertNull(Arguments::parse($arguments));
    }

    private const SUITE = ['e' => 'suites', 'names' => ['laws']];

    private const STARTED = ['e' => 'started', 'tests' => ['ALaw::law' => 'ALaw']];

    private const FINISHED = ['e' => 'finished'];

    private function code(array $events, ?string $status = 'passed', array $scanned = ['ALaw']): int
    {
        $results = $status === null ? [] : ['ALaw' => ['status' => $status, 'seed' => 1, 'runs' => 1]];

        return Verdict::of([self::SUITE, ...$events, ['e' => 'scanned', 'classes' => $scanned]], $results)->code;
    }

    public function testTheExitCodeRule(): void
    {
        $passed = ['e' => 'outcome', 'test' => 'ALaw::law', 'outcome' => 'passed', 'message' => ''];
        $errored = ['outcome' => 'errored', 'message' => 'x'] + $passed;
        $failed = ['outcome' => 'failed', 'message' => 'x'] + $passed;

        $this->assertSame(0, $this->code([self::STARTED, $passed, self::FINISHED]));
        $this->assertSame(1, $this->code([self::STARTED, $failed, self::FINISHED], 'failed'));
        // No result, no passed event, or another outcome beside it.
        $this->assertSame(2, $this->code([self::STARTED, $passed, self::FINISHED], null));
        $this->assertSame(2, $this->code([self::STARTED, self::FINISHED]));
        $this->assertSame(2, $this->code([self::STARTED, $passed, $errored, self::FINISHED]));
        // Not finished, an error outside a test, a law not selected, no law.
        $this->assertSame(2, $this->code([self::STARTED, $passed]));
        $this->assertSame(2, $this->code([self::STARTED, $passed, ['e' => 'error', 'message' => 'x'], self::FINISHED]));
        $this->assertSame(2, $this->code([self::STARTED, $passed, self::FINISHED], scanned: ['ALaw', 'BLaw']));
        $this->assertSame(2, $this->code([['e' => 'started', 'tests' => []], self::FINISHED], scanned: []));
        $this->assertSame(2, Verdict::of([], [])->code);
    }
}
