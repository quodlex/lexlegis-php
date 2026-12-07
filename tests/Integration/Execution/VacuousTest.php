<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Execution;

use Lexlegis\Tests\Integration\CommandProject;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** SE-7: a check() that verifies nothing in any run fails the law. */
final class VacuousTest extends TestCase
{
    private const CAUSE = 'check() made no assertion in any run';

    #[TestWith(['protected function check(): void {}'])]
    // Holds, so it never reaches fail().
    #[TestWith(['protected function check(): void { if (false) { $this->fail("bad"); } }'])]
    #[TestWith(['protected function given(): void { $this->expectNotToPerformAssertions(); } protected function check(): void {}'])]
    // The expectation is not declared in check().
    #[TestWith(['private function call(): void { $m = $this->createMock(Countable::class); $m->expects($this->once())->method("count"); $m->count(); } protected function check(): void {}'])]
    #[TestWith(['protected function check(): void { Mockery::mock(Countable::class); $this->createStub(Countable::class); }'])]
    public function testACheckThatVerifiesNothingFails(string $methods): void
    {
        [$code, $output] = $this->law($methods);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('(reason: vacuous): ' . self::CAUSE, $output);
        $this->assertStringContainsString('addToAssertionCount(1)', $output);
    }

    #[TestWith(['protected function check(): void { PHPUnit\Framework\Assert::assertTrue(true); }'])]
    #[TestWith(['protected function check(): void { $this->addToAssertionCount(1); }'])]
    #[TestWith(['protected function check(): void { $m = Mockery::mock(Countable::class); $m->shouldReceive("count")->once()->andReturn(1); $m->count(); }'])]
    #[TestWith(['protected function check(): void { $m = Mockery::spy(Countable::class); $m->count(); $m->shouldHaveReceived("count"); }'])]
    #[TestWith(['protected function check(): void { $m = $this->createMock(Countable::class); $m->expects($this->once())->method("count")->willReturn(1); $m->count(); }'])]
    // Only after a call, so not after the setup.
    #[TestWith(['private int $calls = 0; private function call(): void { $this->calls++; } protected function check(): void { if ($this->calls === 2) { $this->assertSame(2, $this->calls); } }'])]
    public function testAVerificationInSomeRunPasses(string $methods): void
    {
        [$code, $output] = $this->law($methods);

        $this->assertSame(0, $code, $output);
    }

    public function testAnotherFailureWins(): void
    {
        [$code, $output] = $this->law('private function call(): void { $this->createMock(Countable::class)->expects($this->once())->method("count"); } protected function check(): void {}');

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('(reason: check)', $output);
        $this->assertStringNotContainsString(self::CAUSE, $output);
    }

    public function testAVacuousActionAndCheckAreBothNamed(): void
    {
        [$code, $output] = $this->law('protected function rejections(): array { return [RuntimeException::class]; }
            private function call(): void { throw new RuntimeException("no"); }
            protected function check(): void {}');

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('no call was accepted: a was always rejected', $output);
        $this->assertStringContainsString(self::CAUSE, $output);
    }

    /** @return array{0: int, 1: string} */
    private function law(string $methods): array
    {
        $project = new CommandProject();
        // maxActions() of 2 at least, so that a second call happens.
        $project->law('SomeLaw', "$methods\nprotected function runs(): int { return 20; }");

        [$code, $output, $errors] = $project->run(env: ['LEXLEGIS_SEED' => '7']);

        return [$code, $output . $errors];
    }
}
