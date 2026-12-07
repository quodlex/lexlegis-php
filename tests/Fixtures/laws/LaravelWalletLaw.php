<?php

use Lexlegis\Gen;
use Lexlegis\Tests\Fixtures\InvalidAmount;
use Lexlegis\Tests\Fixtures\Wallet;

final class LaravelWalletLaw extends Lexlegis\Laravel\Law
{
    private Wallet $wallet;

    protected function given(): void
    {
        $this->wallet = new Wallet();
    }

    protected function actions(): array
    {
        return [
            $this->action('deposit', ['amount' => Gen::int(-10, 200)], fn (int $a) => $this->wallet->deposit($a)),
            $this->action('withdraw', ['amount' => Gen::int(-10, 200)], fn (int $a) => $this->wallet->withdraw($a)),
        ];
    }

    protected function check(): void
    {
        $this->assertGreaterThanOrEqual(0, $this->wallet->balance, "balance is {$this->wallet->balance}");
    }

    protected function rejections(): array
    {
        return [InvalidAmount::class];
    }
}
