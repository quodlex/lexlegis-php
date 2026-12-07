# Write a law

Start from the example on the [install page](install.md). This page states what the limits and conditions do.

## Setup and actions

- `given()` runs for each run, on a new law object. PHPUnit's `setUp()` is not the setup of a run.
- `actions()` returns the calls that the library can make. `when()` makes an action available only while its condition returns `true`:

```php
$this->action('close', [], fn () => $this->account->close())->when(fn () => $this->account->isOpen())
```

- A condition must not change state.
- Conditions and `Gen::choice()` closures run before each selection, so keep them cheap.
- A `Gen::choice()` closure can read values that `given()` or an earlier action stored. While its list is empty, the action is not available.

## Checks

`check()` must verify something in at least one run. Otherwise the law fails with reason `vacuous`, because a rule that checks nothing is a false pass. It need not verify in every run or state.

These count when they happen in `check()`:

- a PHPUnit assertion, also one inside a helper or a Laravel assertion;
- a Mockery expectation or spy verification;
- a PHPUnit mock with an invocation count, such as `expects($this->once())`;
- `$this->addToAssertionCount(1)`.

A `check()` that only calls `$this->fail()` or throws when the rule is broken makes no assertion while the rule holds. Assert the condition instead, or call `$this->addToAssertionCount(1)` after it passes. A mock expectation declared in `given()` or in an action does not count, and `expectNotToPerformAssertions()` does not exempt a law.

## Limits

| Method | Default | Meaning |
| --- | --- | --- |
| `runs()` | 500 | The most sequences that the search tries |
| `maxActions()` | 20 | The most calls in one sequence |

Override a method to change its limit. Each value must be 1 or more.

With the defaults, a law that passes can call `given()` 500 times, actions 10000 times and `check()` 10500 times. A failed law calls them more, in shrinking.

A low limit can hide a failure, or make a law vacuous because an action is never accepted.

A run ends early when no action is available. The search stops at the first failure.

## Selection

Every available action can be selected. The library does not promise that actions are selected equally often.

A passed law means only that the search found no failure. It is not proof.

## When a pass can mislead

- The failure needs more calls than `maxActions()` allows. If a law fails only at the third call and `maxActions()` returns 2, it passes. With the default of 20, the search can reach the third call.
- The failure needs a rare sequence or value, and no run in `runs()` tries it.
- `check()` does not look at the state that is wrong.
- `when()` or an empty choice list hides a call in the state where it fails.
- `rejections()` is so wide that it also covers an error from a fault.

## Files and names

With the setup on the [install page](install.md), each concrete law class in `laws/` and its subdirectories is one test. Abstract classes and other support classes do not run. Put an abstract law class in a file whose name does not end in `Law.php`, or plain PHPUnit warns about it.

These are configuration errors, and no law passes while one exists:

- A law class in a file whose name does not end in `Law.php`.
- A law class whose name is not the name of its file. So each file holds one concrete law.
- A file that ends in `Law.php` and holds no class that extends `Law`.
- Two law classes with the same law name, also in different namespaces.

Plain PHPUnit loads only files that end in `Law.php`. If no such file holds a law, it runs no test and does not name the wrong file. Before PHPUnit 12.5.18 it also exits with 0. `vendor/bin/lexlegis` names the file and exits with 2.

To find them, a law loads every PHP file under `laws/`. Keep only declarations in those files.
