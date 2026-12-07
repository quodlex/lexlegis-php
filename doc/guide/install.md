# Install from a local path

For a Laravel 12 or 13 project with PHP 8.3 or later. The package is not on Packagist. `bin/e2e` follows the blocks on this page in a new Laravel project.

## 1. Add the package

Replace `/path/to/lexlegis-php` with the path of your copy.

```sh
composer config repositories.lexlegis path /path/to/lexlegis-php
composer require --dev --with-all-dependencies "phpunit/phpunit:^12.5.11" "quodlex/lexlegis:*@dev"
```

The package needs PHPUnit 12.5.11 or a later 12 release. A project on an older PHPUnit is upgraded by this command.

## 2. Map the `Laws\` namespace

Add this entry to `composer.json`, and keep the entries that are there:

```json composer.json
{
    "autoload-dev": {
        "psr-4": { "Laws\\": "laws/" }
    }
}
```

```sh
composer dump-autoload
```

## 3. Add the `laws` test suite

Add this inside `<testsuites>` in `phpunit.xml`:

```xml phpunit.xml
<testsuite name="laws">
    <directory suffix="Law.php">laws</directory>
</testsuite>
```

Laws run only when `APP_ENV` is `testing`. A new Laravel project sets this in `phpunit.xml`.

A law rolls back your default database connection after each run. A law that stores data needs a database that only tests use, as a file or on a server, with its tables already migrated. In-memory SQLite, the default in a new project, stops such a law. Read [reset](reset.md) first.

## 4. Write a law

The file name must be the class name and end in `Law.php`. A wrong name is a [configuration error](laws.md#files-and-names). Plain PHPUnit does not report it if no file with a correct name holds a law. This law has a planted bug: it lets you withdraw one more than the balance. It stores nothing in a database, so `connections()` returns an empty list, which turns rollback off. Remove that method when your law stores data.

```php laws/BalanceNeverNegativeLaw.php
<?php

namespace Laws;

use DomainException;
use Lexlegis\Gen;
use Lexlegis\Laravel\Law;

final class BalanceNeverNegativeLaw extends Law
{
    private int $balance;

    protected function connections(): array
    {
        return [];
    }

    protected function given(): void
    {
        $this->balance = 100;
    }

    protected function actions(): array
    {
        return [
            $this->action('withdraw', ['amount' => Gen::int(1, 200)], function (int $amount): void {
                if ($amount > $this->balance + 1) {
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
```

Without Laravel, extend `Lexlegis\Law` instead and remove `connections()`. The `laws` suite and the namespace are the same.

[Write a law](laws.md) explains conditions and limits.

## 5. Run the laws

```sh run
vendor/bin/phpunit --testsuite laws
```

The law fails, and the message contains a [report](report.md) like this:

```text
Law balance_never_negative failed (reason: check): balance is -1
Failed asserting that -1 is equal to 0 or is greater than 0.
seed: 48213
```

Change `$this->balance + 1` to `$this->balance`, and the law passes.

`vendor/bin/phpunit` without `--testsuite` runs every suite, the laws too.

In CI, run `vendor/bin/lexlegis`. It returns the specification [exit codes](report.md#the-command). Add `--json=<file>` for a [JSON report](report.md#json-report). [Protect your laws](law-protection.md), so that a person approves each change to them. Specification 0.1 requires this, and the package cannot do it for you: your code host must enforce it.
