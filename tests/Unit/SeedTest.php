<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\ConfigurationError;
use Lexlegis\Internal\Seed;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SeedTest extends TestCase
{
    #[TestWith(['0', 0])]
    #[TestWith(['9223372036854775807', PHP_INT_MAX])]
    public function testAWholeNumberIsTheSeed(string $value, int $seed): void
    {
        $this->assertSame($seed, Seed::from($value));
    }

    public function testWithoutAValueTheSeedIsRandom(): void
    {
        $this->assertNotSame(Seed::from(false), Seed::from(false));
    }

    /** proc_open drops an empty variable, so this value is tested here only. */
    public function testAnEmptyValueIsRejected(): void
    {
        $this->expectException(ConfigurationError::class);

        Seed::from('');
    }
}
