<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Tally;
use PHPUnit\Framework\TestCase;

final class TallyTest extends TestCase
{
    public function testALawWithEveryActionAcceptedIsNotVacuous(): void
    {
        $tally = new Tally();
        $tally->verified = true;
        $tally->accepted = ['a' => true];
        $tally->rejected = ['a' => \RuntimeException::class];

        $this->assertNull($tally->vacuity(['a']));
    }

    public function testEachActionThatWasNeverAcceptedHasItsCause(): void
    {
        $tally = new Tally();
        $tally->verified = true;
        $tally->available = ['rejected' => true, 'unlucky' => true];
        $tally->rejected = ['rejected' => \RuntimeException::class];

        $this->assertSame(
            'no call was accepted: rejected was always rejected, for example by RuntimeException; unlucky was never selected; hidden was never available',
            $tally->vacuity(['rejected', 'unlucky', 'hidden']),
        );
    }

    public function testALawWhoseCheckNeverVerifiedIsVacuous(): void
    {
        $tally = new Tally();
        $tally->accepted = ['a' => true];

        $this->assertStringStartsWith('check() made no assertion in any run', $tally->vacuity(['a']));
    }
}
