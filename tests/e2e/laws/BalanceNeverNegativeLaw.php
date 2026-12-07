<?php

use Lexlegis\Gen;

final class BalanceNeverNegativeLaw extends Lexlegis\Law
{
    private int $balance;

    protected function given(): void
    {
        $this->balance = 100;
    }

    protected function actions(): array
    {
        return [
            $this->action('withdraw', ['amount' => Gen::int(1, 200)], function (int $amount): void {
                // The planted bug allows one more than the balance.
                if ($amount > $this->balance + (getenv('WALLET_FIXED') ? 0 : 1)) {
                    throw new DomainException('overdraft');
                }
                $this->balance -= $amount;
            }),
        ];
    }

    protected function rejections(): array
    {
        return [DomainException::class];
    }

    protected function check(): void
    {
        $this->assertGreaterThanOrEqual(0, $this->balance, "balance is {$this->balance}");
    }
}
