<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\ConfigurationError;
use Lexlegis\Internal\Guards;
use PHPUnit\Framework\TestCase;

final class GuardsTest extends TestCase
{
    private function law(): TestCase
    {
        return new class('x') extends TestCase {};
    }

    public function testRejectionsKeepsThrowableNamesAndRefusesOthers(): void
    {
        $this->assertSame([\LogicException::class], Guards::rejections([\LogicException::class], self::class));

        foreach ([\stdClass::class, 'Nope\\Missing', 5] as $bad) {
            try {
                Guards::rejections([$bad], 'WalletLaw');
                $this->fail('A non-Throwable entry must be refused.');
            } catch (ConfigurationError $e) {
                $this->assertStringContainsString('WalletLaw::rejections(): ' . (is_string($bad) ? $bad : 'int') . ' is not a Throwable type', $e->getMessage());
            }
        }
    }

    public function testAFreshLawObjectPassesTheExpectMethodCheck(): void
    {
        Guards::refuseExpectMethods($this->law());

        $this->addToAssertionCount(1);
    }

    public function testAnExpectedExceptionIsRefused(): void
    {
        $law = $this->law();
        $law->expectException(\RuntimeException::class);

        $this->expectException(ConfigurationError::class);
        $this->expectExceptionMessage('PHPUnit expect*() methods');
        Guards::refuseExpectMethods($law);
    }

    public function testVerificationsCountsMockExpectations(): void
    {
        $law = $this->law();
        $before = Guards::verifications($law);

        $mock = \Mockery::mock(\stdClass::class);
        $mock->shouldReceive('go')->once();

        $this->assertSame($before + 1, Guards::verifications($law));
        $mock->go();
    }
}
