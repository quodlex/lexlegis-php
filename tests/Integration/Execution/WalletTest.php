<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Execution;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WalletTest extends TestCase
{
    #[TestWith(['BalanceNeverNegativeLaw', 'balance_never_negative'])]
    #[TestWith(['LaravelWalletLaw', 'laravel_wallet'])]
    public function testTheFaultyWalletFailsAndTheCorrectedOnePasses(string $law, string $name): void
    {
        [$code, $output] = LawProcess::run($law, ['LEXLEGIS_SEED' => '1']);

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString("Law $name failed (reason: check): balance is -1", $output);
        $this->assertStringContainsString("seed: 1\n", $output);
        $this->assertMatchesRegularExpression('/  \d+\. withdraw\(amount: \d+\)\n\n/', $output);

        [, $again] = LawProcess::run($law, ['LEXLEGIS_SEED' => '1']);
        $steps = static fn (string $text) => preg_replace('/^.*?steps:(.*?)\n\n.*$/s', '$1', $text);
        $this->assertSame($steps($output), $steps($again));

        [$code, $output] = LawProcess::run($law, ['LEXLEGIS_SEED' => '1', 'WALLET_FIXED' => '1']);
        $this->assertSame(0, $code, $output);
    }
}
