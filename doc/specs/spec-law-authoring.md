# Law authoring PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

Built: LA-1 to LA-10, see [the laws guide](../guide/laws.md). A `check()` that verifies nothing in any run fails the law (SE-7 in `spec-execution.md`). Checked against specification 0.1 on 2026-12-04. "APV" means "assumption pending validation".

## Problem and goal

A PHP developer has rules that must always hold, for example "a balance is never negative". An example-based test checks only the call sequences that the developer thought of. The developer needs a way to state the rule, the starting state and the possible calls, and to let the library choose the calls.

Goal: a developer declares a law as one PHP class in `laws/`, and PHPUnit finds and runs it. Automated coding agents are secondary users. They need predictable names and errors that say what to fix.

Success criteria:

- The [wallet case](../../../lexlegis-spec/doc/conformance/wallet.md) can be written with only the API in this document.
- A law that needs a value from an earlier action can be written with the same API.
- A wrong declaration never gives a passed law.

## Scope

### In scope

The `Law` class, setup, actions, availability, values from earlier actions, checks, rejections, law names, and discovery in `laws/`.

### Out of scope

| Topic | Document |
|---|---|
| Run loop, run and action limits, vacuous laws, action selection, how generators produce values | `spec-execution.md` |
| Reset hooks and their names | `spec-reset.md` |
| Seeds, replay, shrinking | `spec-replay-shrinking.md` |
| Report, JSON, exit codes | `spec-reporting.md` |
| Laravel support | `spec-laravel-adapter.md` |
| Approval of changes to `laws/` | `spec-law-protection.md` |
| Concurrent actions, solvers, mutation testing | [Outside version 0.1](../../../lexlegis-spec/doc/spec/lexlegis.md#outside-version-01) |

This document also leaves out: a law name override, a second law directory, attribute-based or builder-based declaration, and more than one check method.

### Priority

- Must: LA-1 to LA-8.
- Next, and first to cut: LA-9, LA-10.

## Terms and public API

The [specification terms](../../../lexlegis-spec/doc/spec/lexlegis.md#terms) apply. This document adds:

| Term | Meaning |
|---|---|
| Law class | A concrete class that extends `Lexlegis\Law` |
| Input | One named, generated argument of an action |
| Available | The action can be selected for the next step |
| Configuration error | A wrong declaration. The law is not shown as passed. `spec-reporting.md` defines the exit code and output |

The execution and reset PRDs add `runs()`, `maxActions()`, `beforeRun()` and `afterRun()`. [ADR 0002](../adr/0002-public-api-names.md) accepts these names. This table replaces the positional input list in the [API sketch](../design/law-api.md).

| Name | Purpose |
|---|---|
| `abstract class Lexlegis\Law extends PHPUnit\Framework\TestCase` | Base class. It supplies the test method that PHPUnit runs |
| `protected function given(): void` | Setup. Required |
| `protected function actions(): array` | Returns a list of `Lexlegis\Action`. Required |
| `protected function check(): void` | Checks, written with PHPUnit assertions. Required |
| `protected function rejections(): array` | Class names of rejections. Default: empty |
| `protected function action(string $name, array $inputs, Closure $call): Lexlegis\Action` | Declares one action. `$inputs` maps an input name to a generator |
| `Action::when(Closure $condition): Lexlegis\Action` | Declares availability. `$condition` returns `bool` |
| `Lexlegis\Gen::int(int $min, int $max)`, `Gen::bool()`, `Gen::string()`, `Gen::choice(array\|Closure $values)` | Generators |

The library passes input values to `$call` in the order of `$inputs`. The input names appear in the report. The parameter names of `$call` are free.

```php
<?php

namespace Laws;

use Lexlegis\Gen;
use Lexlegis\Law;

final class CancelledOrderStaysCancelledLaw extends Law
{
    private Shop $shop; // Shop and AlreadyCancelled are application classes.
    private array $orders = [];
    private array $cancelled = [];

    protected function given(): void
    {
        $this->shop = new Shop();
    }

    protected function actions(): array
    {
        return [
            $this->action('order', ['quantity' => Gen::int(1, 5)],
                fn (int $q) => $this->orders[] = $this->shop->order($q)),
            $this->action('cancel', ['id' => Gen::choice(fn () => $this->orders)],
                function (string $id): void {
                    $this->shop->cancel($id);
                    $this->cancelled[] = $id;
                }),
            $this->action('pay', ['id' => Gen::choice(fn () => $this->orders)],
                fn (string $id) => $this->shop->pay($id))
                ->when(fn () => $this->cancelled !== []),
        ];
    }

    protected function check(): void
    {
        foreach ($this->cancelled as $id) {
            $this->assertSame('cancelled', $this->shop->status($id));
        }
    }

    protected function rejections(): array
    {
        return [AlreadyCancelled::class];
    }
}
```

## Requirements

The [Law](../../../lexlegis-spec/doc/spec/lexlegis.md#law) and [Execution](../../../lexlegis-spec/doc/spec/lexlegis.md#execution) sections of the specification define the rules. The stories below add PHP behavior. All PHP behavior here is APV.

### LA-1 Declare and run a law

As a developer, I want to declare a law as one class, so that PHPUnit tests my rule without a call order from me.

- Given a law class with `given()`, `actions()` and `check()`, when PHPUnit runs it, then the library calls the declared actions with generated input and the developer's code calls none of them in order.
- Given the wallet law, when PHPUnit runs it against the faulty wallet, then the law fails because of the check. Given the corrected wallet, it passes.
- Given `actions()` returns an empty list, a value that is not an `Action`, or two actions with the same name, when the law starts, then it is a configuration error.
- Given `$call` requires more parameters than `$inputs` supplies, when the law starts, then it is a configuration error.
- Given `$call` accepts fewer parameters than `$inputs` supplies and is not variadic, when the law starts, then it is a configuration error.
- Given an action with an empty `$inputs`, when the library selects it, then it calls `$call` with no arguments.
- Given an `$inputs` entry that is not a generator or has no string name, when the law starts, then it is a configuration error.

### LA-2 Set up each run

As a developer, I want each run to start from my setup and a clean law object, so that one run cannot change the result of another.

- Given a law that appends to a property with a default value, when a second run starts, then the property holds its default before `given()` runs.
- Given a property that `given()` or an action set, when the next run starts, then the earlier value is gone.
- Given `given()` throws, when the law runs, then the law fails with reason `error` and the message of the thrown error. A rejection class does not change this.
- Given `actions()`, when a run starts, then the library calls it after `given()`. If the action names differ between runs, it is a configuration error.
- Given an input name, type, integer bound or fixed choice list length differs between runs, when the law runs, then it is a configuration error. A value that changes between runs belongs in a `Gen::choice()` closure.

PHPUnit's `setUp()` is not the setup of a run. The documentation must say that `given()` runs for each run. The reset of static properties, globals and stored state is not part of this story; see `spec-reset.md`.

### LA-3 State checks with PHPUnit assertions

As a developer, I want to write checks with PHPUnit assertions, so that I need no new assertion language.

- Given `check()` has a failing assertion, when the library runs it, then the law fails with reason `check` and the assertion message.
- Given `check()` has several assertions, when any one fails, then the law fails.
- Given `check()` throws any other error, including a class in `rejections()`, when it runs, then the law fails with reason `error`.

The specification defines [when checks run](../../../lexlegis-spec/doc/spec/lexlegis.md#execution).

### LA-4 Declare rejections

As a developer, I want to declare which errors are correct behavior, so that a refused call does not fail my law.

- Given an action throws an instance of a class in `rejections()`, or of a subclass, when the run continues, then the checks run and the step counts as rejected.
- Given an action throws any other `Throwable`, when it runs, then the law fails with reason `error`.
- Given an action has a failing PHPUnit assertion, when `rejections()` lists a parent class of that failure, then the law still fails with reason `error`. An assertion failure is never a rejection.
- Given `rejections()` names a class or interface that does not exist, or one that is not a `Throwable` type, when the law starts, then it is a configuration error.

An interface that extends `Throwable` is a valid entry.

### LA-5 Limit when an action is available

As a developer, I want to declare when an action is available, so that the library does not waste steps on calls that make no sense.

- Given an action with `when()` that returns `false`, when the library selects the next step, then it does not call that action.
- Given the condition becomes `true` after an earlier action, when later steps run, then the library can select the action.
- Given an action without `when()`, when the law runs, then it is available unless LA-6 says otherwise.
- Given `when()` is called twice on one action, when the law starts, then it is a configuration error.
- Given the condition throws or returns a value that is not `bool`, when the library evaluates it, then the law fails with reason `error`.

The library evaluates the condition before each selection. A condition must not change state; the documentation must say so. `spec-execution.md` defines the case where no action is available and the vacuous case.

### LA-6 Use values from earlier steps

As a developer, I want an input to come from values that the setup or an earlier action created, so that I can test calls on things that exist.

- Given an action stores a value in a law property, when a later action declares `Gen::choice()` with a closure that returns that property, then its input is one of the stored values.
- Given `given()` stores values, when the first step runs, then the same closure can choose them.
- Given the closure returns an empty list, when the library selects a step, then the action is not available.
- Given an action has `when()` that returns `false`, when the law runs, then the library does not call its choice closures.
- Given the closure throws or returns a value that is not an array, when the law runs, then the law fails with reason `error`.
- Given `Gen::choice([])` with a fixed empty array, when the law runs, then it is a configuration error.

The library evaluates the closure at selection time. An action must take such values as inputs and must not pick them with its own random call, because [replay](../../../lexlegis-spec/doc/spec/lexlegis.md#replay-and-shrinking) cannot repeat that call. `spec-replay-shrinking.md` defines how a chosen value behaves when a sequence shrinks. `spec-reporting.md` defines how a value that is not a scalar appears.

### LA-7 Find laws in `laws/`

As a developer, I want PHPUnit to find every law in `laws/`, so that I do not register laws by hand.

The setup is: `Laws\` maps to `laws/` under `autoload-dev`, and the PHPUnit configuration has a separate test suite named `laws` (APV) with `<directory suffix="Law.php">laws</directory>`. The documentation must show both.

- Given this setup and law classes in `laws/` and its subdirectories, when the developer runs the suite, then each law class is exactly one PHPUnit test.
- Given an abstract class that extends `Law`, when PHPUnit runs the suite, then it does not run as a law, and a law class can extend it.
- Given a support class in `laws/` that does not extend `Law`, when PHPUnit runs the suite, then it does not run as a law.
- Given this setup, when the unit test suite runs alone, then no law runs.
- Given no law class exists, when the laws run, then the result is "zero laws found". `spec-reporting.md` defines the exit code.

### LA-8 Give each law a stable name

As a developer, I want the law name to come from the class name, so that reports are readable and I write the name once.

The name is the short class name without the final `Law`, in lower snake case. A word starts at an upper-case letter that follows a lower-case letter or digit, and at the last letter of an upper-case group that a lower-case letter follows.

- Given `BalanceNeverNegativeLaw`, when the library names the law, then the name is `balance_never_negative`.
- Given `HTTPRetryLaw`, when the library names the law, then the name is `http_retry`.
- Given two law classes with the same name in different namespaces, when the laws run, then it is a configuration error that names both classes. This also applies when a filter selects only one of them.

### LA-9 Report a law that would never run

As a developer, I want an error for a law that the suite would skip, so that I do not believe an untested rule holds.

- Given a law class in `laws/` in a file whose name does not end in `Law.php`, when the laws run, then it is a configuration error that names the file.
- Given a file in `laws/` ends in `Law.php` and holds no class that extends `Law`, when the laws run, then it is a configuration error that names the file.
- Given a concrete law class whose short name is not the name of its file, for example a second law in one file, when the laws run, then it is a configuration error that names the class and the file.

### LA-10 Explain a wrong declaration

As a developer or a coding agent, I want a configuration error to say what is wrong and where, so that I can fix it without reading library code.

- Given any configuration error in this document, when it is shown, then the message names the law class, the action or method concerned, and the expected form.
- Given a configuration error in one law class, when the law runs, then that law is not shown as passed.
- Given two law classes with the same name, when the law runs, then neither is shown as passed.

## Non-functional requirements

- Performance: no target. The specification has an [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions) on speed, and nothing is measured. Conditions and choice closures run before each selection, so the documentation must tell developers to keep them cheap.
- Security: a law is developer code with the same trust as a test. The library takes no untrusted input here. `spec-law-protection.md` covers changes to laws.
- Reliability: LA-2, LA-9 and LA-10 protect against a false pass.
- Privacy: not applicable. This feature stores and sends no data.
- Boundaries: the core imports no application framework, and the property testing library stays behind an interface that this project owns ([architecture rules](../rules/architecture.md)). No type of that library appears in the public API.
- Observability: configuration error messages (LA-10). The report is in `spec-reporting.md`.
- Rollout: a new package with no users to migrate. The specification is a draft, so names can change before a stable release.

## UX and design

The interface is PHP code and PHPUnit output. There is no graphical interface and no design system, so responsive layout and visual accessibility do not apply. Messages are plain text and do not depend on color.

- First use: add the package, add the two configuration entries of LA-7, write one law, run the suite.
- Empty state: zero laws found (LA-7).
- Errors: LA-10.
- Reuse: PHPUnit assertions, test suites and discovery. No new runner.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance: every story has a passing integration test, the public API has an accepted ADR, and [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) is accepted or replaced.

## Phases

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Library trial | LA-5, LA-6 | none | High. `rasuvaeff/property-testing-core` is untested here | A trial shows availability, choice from values made during the run, and replay of both through our interface, or records what is missing. This adds to the trial in ADR 0001 |
| 1. Declare and check | LA-1 to LA-4 | Unit 0; run loop from `spec-execution.md` | Medium. One PHPUnit test object must act as new for each run | Tests for LA-1 to LA-4 pass |
| 2. Availability and values | LA-5, LA-6 | Unit 1 | High. Depends on Unit 0 | Tests for LA-5 and LA-6 pass |
| 3. Discovery and names | LA-7, LA-8 | Unit 1 | Medium. A check across all laws under a PHPUnit filter is unproven | Tests for LA-7 and LA-8 pass |
| 4. Guard rails | LA-9, LA-10 | Unit 3 | Low | Tests for LA-9 and LA-10 pass |

This PRD depends on no other PRD for its terms. Its tests need the run loop that `spec-execution.md` defines.

## Testing and traceability

Each story has integration tests that run real law classes through PHPUnit, as the [testing rules](../rules/testing.md) require. Name derivation (LA-8) also has unit tests. Tests that expect a failure run PHPUnit on a fixture law and assert on the outcome. Tests of "never" and "always" behavior must use a fixed seed or a fixture in which only one choice is possible, so they are not flaky.

| Story | Integration test file (proposed) | Key scenarios, including edge cases |
|---|---|---|
| LA-1 | `tests/Integration/Authoring/DeclareLawTest.php` | Wallet fails and passes; empty actions; duplicate action; parameter count; variadic `$call`; empty and invalid `$inputs` |
| LA-2 | `tests/Integration/Authoring/SetupTest.php` | Property default restored; `given()` throws; action names change |
| LA-3 | `tests/Integration/Authoring/CheckTest.php` | Failing assertion; second assertion fails; check throws |
| LA-4 | `tests/Integration/Authoring/RejectionTest.php` | Subclass rejected; other error; assertion in action; unknown class |
| LA-5 | `tests/Integration/Authoring/AvailabilityTest.php` | Never true; true after a step; non-bool; throws |
| LA-6 | `tests/Integration/Authoring/EarlierValuesTest.php` | Value from action; from setup; empty list; closure not called; fixed empty array |
| LA-7 | `tests/Integration/Authoring/DiscoveryTest.php` | Subdirectory; abstract class; support class; unit suite only; zero laws |
| LA-8 | `tests/Integration/Authoring/LawNameTest.php` | Wallet name; acronym; duplicate with and without filter |
| LA-9 | `tests/Integration/Authoring/SkippedLawTest.php` | Wrong file suffix; `Law.php` file without a law |
| LA-10 | `tests/Integration/Authoring/ConfigurationErrorTest.php` | Message content for each error; no passed status |

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- [ADR 0002](../adr/0002-public-api-names.md) accepts the public API names.
- Inputs are a map from name to generator.

Decided by existing documents: the `Laws\` namespace and `laws/` directory, a `TestCase` base class, PHPUnit assertions and a separate test suite ([API sketch](../design/law-api.md), which can still change), and the specification rules.

APV, each with the recommended answer used above:

1. The public API names and signatures.
2. Inputs are a map from name to generator, because the specification report shows input names.
3. Values from earlier actions are law properties plus `Gen::choice()` with a closure.
4. The law name derives from the class name, with no override.
5. `spec-execution.md` owns generator behavior (SE-1, SE-2).
6. LA-9 is worth a directory scan.
7. Closed. The minimum versions are PHP 8.3 and PHPUnit 12.5.11, and PHPUnit stays below 13.
8. PHPUnit allows a base class to define `given`, `actions`, `check`, `rejections` and `action` without a name clash, and to give each run clean properties.
9. The candidate library supports what LA-5 and LA-6 need (Unit 0).
10. Decided: a `check()` that verifies nothing in any run fails the law as `vacuous` (specification, Execution 7; SE-7).
