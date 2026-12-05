<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\LawName;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LawNameTest extends TestCase
{
    #[TestWith(['Laws\\BalanceNeverNegativeLaw', 'balance_never_negative'])]
    #[TestWith(['HTTPRetryLaw', 'http_retry'])]
    public function testTheNameComesFromTheClass(string $class, string $name): void
    {
        $this->assertSame($name, LawName::of($class));
    }
}
