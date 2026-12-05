# Law API sketch

This is a sketch of how a developer writes a law in PHP. It is the first design, not user documentation. The package is now built as a prototype, so see the [install page](../guide/install.md) and the PRDs for what exists. The names can change. The [specification](../../../lexlegis-spec/doc/spec/lexlegis.md) defines the behavior.

A law is a PHP class in the `Laws\` namespace. The project maps this namespace to `laws/` under `autoload-dev` in `composer.json`. The base class extends the PHPUnit `TestCase`, so PHPUnit runs the law.

The developer declares the setup, the actions and the checks. The library selects the actions and their input, many times. The developer does not call the actions in order.

```php
<?php

namespace Laws;

use Lexlegis\Gen;
use Lexlegis\Law;

final class BalanceNeverNegativeLaw extends Law
{
    private Wallet $wallet; // Wallet and InvalidAmount are application classes.

    protected function given(): void
    {
        $this->wallet = new Wallet(balance: 100);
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
        $this->assertGreaterThanOrEqual(0, $this->wallet->balance());
    }

    protected function rejections(): array
    {
        return [InvalidAmount::class];
    }
}
```

The library gives the developer:

- The base class.
- The input generators.
- Reset hooks, "before run" and "after run".
- A failure report with a shortened sequence and its seed.

The developer uses normal PHPUnit assertions in `check()`. A separate PHPUnit test suite for `laws/` keeps laws apart from unit and feature tests.

## Not designed yet

- The names of the reset hooks.
- How an action declares when it is available.
- How an action uses values that an earlier action created.
- How the law gets its name in the report, for example `balance_never_negative` from the class name.
- How the base class connects to `rasuvaeff/property-testing-core`, the candidate library.
