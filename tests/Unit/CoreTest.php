<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Action;
use Lexlegis\Gen;
use Lexlegis\Internal\Engine\Step;
use Lexlegis\Internal\LawStopped;
use Lexlegis\Internal\Run;
use Lexlegis\Internal\SupportedLaravel;
use Lexlegis\Internal\Tally;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase
{
    public function testTheCoreImportsNoLaravelClass(): void
    {
        $src = dirname(__DIR__, 2) . '/src';
        $files = [...glob("$src/*.php"), ...glob("$src/Internal/*.php"), ...glob("$src/Internal/*/*.php")];

        $this->assertNotEmpty($files);
        // src/Laravel is the adapter, so it is not in this list.
        foreach ($files as $file) {
            $this->assertStringNotContainsString('Illuminate\\', file_get_contents($file), $file);
        }
    }

    public function testAJoinedStopKeepsTheOnlyCause(): void
    {
        $cause = new \RuntimeException('T');
        $joined = LawStopped::because(self::class, 'second', $cause)->after(LawStopped::because(self::class, 'first'));

        $this->assertSame($cause, $joined->getPrevious());
    }

    public function testAChoiceThatIsNotAnArrayFailsAlsoForAnActionNotSelected(): void
    {
        $actions = [
            'a' => new Action('a', [], static fn () => null),
            'b' => new Action('b', ['x' => Gen::choice(static fn () => 'x')], static fn () => null),
        ];
        $run = new Run(static fn () => null, static fn () => $actions, static fn () => null, [], new Tally(), static fn () => null);

        $failure = $run->execute([new Step(['a', 'b'], [])], $actions);

        $this->assertStringContainsString('must return an array', $failure?->message ?? 'passed');
    }

    #[TestWith(['11.9.0', false])]
    #[TestWith(['12.0.0', true])]
    #[TestWith(['13.45.0', true])]
    #[TestWith(['14.0.0', false])]
    public function testSupportedLaravelVersions(string $version, bool $supported): void
    {
        $this->assertSame($supported, SupportedLaravel::includes($version));
    }
}
