<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Failure;
use Lexlegis\Internal\LawStopped;
use PHPUnit\Framework\TestCase;

final class LawStoppedTest extends TestCase
{
    public function testHookErrorsAreListedInOrderWithWhatTheRunThrew(): void
    {
        $first = new \RuntimeException('B');
        $stop = LawStopped::hooks('WalletLaw', ['beforeRun()' => $first, 'afterRun()' => new \LogicException('A')], new \Error('T'));

        $this->assertSame("Law wallet stopped: beforeRun() threw RuntimeException: B\nafterRun() threw LogicException: A\nThe run had also thrown Error: T", $stop->getMessage());
        $this->assertSame($first, $stop->getPrevious());
    }

    public function testASecondStopKeepsTheFirstMessageAndCause(): void
    {
        $second = LawStopped::because('WalletLaw', 'second');
        $joined = $second->after(LawStopped::because('WalletLaw', 'first', $cause = new \RuntimeException()));

        $this->assertSame("Law wallet stopped: first\nLaw wallet stopped: second", $joined->getMessage());
        $this->assertSame($cause, $joined->getPrevious());
        $this->assertSame($second, $second->after(null));
    }

    public function testAStopNamesTheRun(): void
    {
        $stop = LawStopped::because('WalletLaw', 'x');

        $this->assertSame('Law wallet stopped: x (setup run)', $stop->during(0, null, 7)->getMessage());
        $this->assertSame('Law wallet stopped: x (run 2)', $stop->during(2, null, 7)->getMessage());
    }

    public function testAStopKeepsTheFailureOfTheRun(): void
    {
        $stop = LawStopped::because('WalletLaw', 'x');

        $this->assertStringEndsWith("(reason: check): bad\nseed: 7\nreplay: LEXLEGIS_SEED=7\nsteps:\n  1. a()\n  2. b()", $stop->during(1, new Failure('check', 'bad', [['action' => 'a', 'input' => [], 'rejected' => false], ['action' => 'b', 'input' => [], 'rejected' => false]]), 7)->getMessage());
        $this->assertStringEndsWith('steps: none (no step ran)', $stop->during(1, new Failure('error', 'bad', []), 7)->getMessage());
    }

    public function testShrinkingAddsTheFailureItWorkedOn(): void
    {
        $stop = LawStopped::because('WalletLaw', 'x', $cause = new \RuntimeException());
        $shrunk = $stop->shrinking(new Failure('check', 'bad', []), 7);

        $this->assertSame("Law wallet stopped: x\nShrinking stopped. The failure it worked on (reason: check): bad\nseed: 7\nreplay: LEXLEGIS_SEED=7\nsteps: none (no step ran)", $shrunk->getMessage());
        $this->assertSame($cause, $shrunk->getPrevious());
    }
}
