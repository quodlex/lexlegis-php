<?php

namespace Lexlegis\Tests\Fixtures;

/** The wallet case of the specification. The bug is on unless WALLET_FIXED is set. */
final class Wallet
{
    public int $balance = 100;

    public function deposit(int $amount): void
    {
        $this->positive($amount);
        $this->balance += $amount;
    }

    public function withdraw(int $amount): void
    {
        $this->positive($amount);

        if ($amount > $this->balance + (getenv('WALLET_FIXED') ? 0 : 1)) {
            throw new InvalidAmount('overdraft');
        }

        $this->balance -= $amount;
    }

    private function positive(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidAmount('not positive');
        }
    }
}
