# lexlegis for PHP

lexlegis is a testing library that finds bugs that depend on the order of calls. You state a rule that must always be true, such as "a balance is never negative". lexlegis then calls your code in many random orders with random values, and looks for a sequence that breaks the rule.

An example test checks only the sequences that you thought of. Many bugs need a sequence that you did not think of, for example a refund after a cancel, or a second withdrawal after a deposit. With lexlegis, you list the possible calls, and the library chooses the sequences. This method is known as stateful property-based testing.

lexlegis runs on PHPUnit. It works with vanilla PHP and has an adapter for Laravel.

## How it works

You write a law, which is a PHPUnit test class with three methods:

| Method | What you write |
| --- | --- |
| `given()` | The start state |
| `actions()` | The calls that lexlegis can make, and the inputs of each call |
| `check()` | The rule that must stay true |

For each law, lexlegis does these steps:

1. It creates a new law object and calls `given()`.
2. It calls `check()`.
3. It chooses an available action and its input values, and makes the call.
4. It calls `check()` again, and repeats from step 3. A sequence has 20 calls or fewer by default.
5. It repeats from step 1, up to 500 times by default.

Some input values find more bugs than others. For this reason, lexlegis chooses the bounds of an integer range, and zero, more often than chance does.

If your code refuses a call with an error that you list in `rejections()`, the search continues. Any other error from an action fails the law.

The search stops at the first failure. lexlegis then shrinks it: it removes calls and makes values smaller while the same failure stays. The report shows the short sequence:

```text
Law balance_never_negative failed (reason: check): balance is -1
Failed asserting that -1 is equal to 0 or is greater than 0.
seed: 48213
runs: 17
replay: LEXLEGIS_SEED=48213
steps:
  1. withdraw(amount: 101)
```

The seed is a number that repeats the same search, so you can reproduce the failure while you fix it.

A law also fails if it tested nothing. This occurs when an action is never accepted, or when `check()` never verifies anything.

A law that passes is not proof. It means only that the search found no failure.

## Requirements

- PHP 8.3 or later
- PHPUnit 12.5.11 or a later 12 release
- Laravel 12 or 13, only for Laravel laws

The package is not on Packagist. You install it from a local copy.

## Install

Run these commands in your project. Replace `/path/to/lexlegis-php` with the path of your copy.

```sh
composer config repositories.lexlegis path /path/to/lexlegis-php
composer require --dev --with-all-dependencies "phpunit/phpunit:^12.5.11" "quodlex/lexlegis:*@dev"
```

The second command upgrades an older PHPUnit.

Add the `Laws\` namespace to `composer.json`, and keep the entries that are there:

```json
{
    "autoload-dev": {
        "psr-4": { "Laws\\": "laws/" }
    }
}
```

Then run `composer dump-autoload`.

## Use with vanilla PHP

This example assumes that `composer.json` maps the `App\` namespace to `src/`.

The class under test is in `src/Wallet.php`. It has a deliberate bug: you can withdraw one more than the balance.

```php
<?php

namespace App;

use DomainException;

final class Wallet
{
    public int $balance = 100;

    public function deposit(int $amount): void
    {
        $this->balance += $amount;
    }

    public function withdraw(int $amount): void
    {
        if ($amount > $this->balance + 1) { // bug: remove "+ 1"
            throw new DomainException('overdraft');
        }

        $this->balance -= $amount;
    }
}
```

The law is in `laws/BalanceNeverNegativeLaw.php`. The file name must be the class name, and it must end in `Law.php`.

```php
<?php

namespace Laws;

use App\Wallet;
use DomainException;
use Lexlegis\Gen;
use Lexlegis\Law;

final class BalanceNeverNegativeLaw extends Law
{
    private Wallet $wallet;

    protected function given(): void
    {
        $this->wallet = new Wallet();
    }

    protected function actions(): array
    {
        return [
            $this->action('deposit', ['amount' => Gen::int(1, 200)], fn (int $amount) => $this->wallet->deposit($amount)),
            $this->action('withdraw', ['amount' => Gen::int(1, 200)], fn (int $amount) => $this->wallet->withdraw($amount)),
        ];
    }

    protected function rejections(): array
    {
        // The application refuses the call with these. That is not a failure.
        return [DomainException::class];
    }

    protected function check(): void
    {
        $this->assertGreaterThanOrEqual(0, $this->wallet->balance);
    }
}
```

Create `phpunit.xml`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="vendor/autoload.php">
    <testsuites>
        <testsuite name="laws">
            <directory suffix="Law.php">laws</directory>
        </testsuite>
    </testsuites>
</phpunit>
```

Run the law:

```sh
vendor/bin/phpunit --testsuite laws
```

The law fails and shows the sequence of calls that makes the balance negative. Remove `+ 1`, and run the command again. The law passes.

A plain law resets only the properties of the law object. If your code writes to a database, a file or a static property, reset it in `beforeRun()` or `afterRun()`. Read [reset](doc/guide/reset.md) first, because these methods can delete data.

## Use with Laravel

A Laravel law extends `Lexlegis\Laravel\Law`. It boots a new application for each run, and it rolls back your default database connection after each run.

Warning: use a database that only tests use. The actions of a law write to it.

A new Laravel project uses an in-memory SQLite database for tests, and a law that stores data stops on it. In `phpunit.xml`, set the database to a file:

```xml
<env name="DB_DATABASE" value="database/testing.sqlite"/>
```

Add the test suite inside `<testsuites>` in the same file:

```xml
<testsuite name="laws">
    <directory suffix="Law.php">laws</directory>
</testsuite>
```

Make sure that `phpunit.xml` also sets `APP_ENV` to `testing`.

The example uses a model in `app/Models/Account.php`, with the same deliberate bug:

```php
<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    protected $guarded = [];

    public function withdraw(int $amount): void
    {
        if ($amount > $this->balance + 1) { // bug: remove "+ 1"
            throw new DomainException('overdraft');
        }

        $this->decrement('balance', $amount);
    }
}
```

Create the migration with `php artisan make:migration create_accounts_table`. Use this schema in its `up()` method:

```php
Schema::create('accounts', function (Blueprint $table) {
    $table->id();
    $table->integer('balance');
    $table->timestamps();
});
```

Create the test database and its tables:

```sh
touch database/testing.sqlite
DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/testing.sqlite" php artisan migrate
```

The law is in `laws/AccountNeverOverdrawnLaw.php`:

```php
<?php

namespace Laws;

use App\Models\Account;
use DomainException;
use Lexlegis\Gen;
use Lexlegis\Laravel\Law;

final class AccountNeverOverdrawnLaw extends Law
{
    private Account $account;

    protected function given(): void
    {
        $this->account = Account::create(['balance' => 100]);
    }

    protected function actions(): array
    {
        return [
            $this->action('withdraw', ['amount' => Gen::int(1, 200)], fn (int $amount) => $this->account->withdraw($amount)),
        ];
    }

    protected function rejections(): array
    {
        return [DomainException::class];
    }

    protected function check(): void
    {
        $this->assertGreaterThanOrEqual(0, $this->account->refresh()->balance);
    }
}
```

Run `vendor/bin/phpunit --testsuite laws`.

If a law uses `RefreshDatabase` or `DatabaseTransactions`, it stops. Do not use them.

The rollback does not undo mail, HTTP requests or jobs on an external queue. Fake them in `given()`, for example with `Mail::fake()`.

## Write actions

Use these generators to make input values:

| Generator | Value |
| --- | --- |
| `Gen::int($min, $max)` | An integer in the range |
| `Gen::bool()` | `true` or `false` |
| `Gen::string()` | A string |
| `Gen::choice($values)` | One item of a list, or of a list that a closure returns |

To permit a call only in some states, add `when()`:

```php
$this->action('close', [], fn () => $this->account->close())->when(fn () => $this->account->isOpen())
```

By default, lexlegis tries 500 sequences with 20 calls or fewer in each. To change these limits, override `runs()` and `maxActions()`.

## Repeat a failure

Set the seed that the failure shows:

```sh
LEXLEGIS_SEED=48213 vendor/bin/phpunit --testsuite laws
```

Remove the variable after you fix the fault.

## Run in CI

In CI (continuous integration), run `vendor/bin/lexlegis`:

```text
vendor/bin/lexlegis [--configuration=<file>] [--json=<file>] [--law=<name>]
```

| Exit code | Meaning |
| --- | --- |
| 0 | All laws passed |
| 1 | One or more laws failed |
| 2 | One or more laws did not run |

Warning: check a report before you publish it. It can hold secrets or personal data.

A person must approve each change to a law. [Protect your laws](doc/guide/law-protection.md) tells you how to set this up on your code host.

## More information

- [Install](doc/guide/install.md)
- [Write a law](doc/guide/laws.md)
- [Reset](doc/guide/reset.md)
- [Replay and shrinking](doc/guide/replay.md)
- [Failure report](doc/guide/report.md)

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md), the [code of conduct](CODE_OF_CONDUCT.md) and the [security policy](SECURITY.md). [CHANGELOG.md](CHANGELOG.md) lists the changes.

## License

[MIT](LICENSE)
