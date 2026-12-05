# Laravel adapter PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

Built: LV-1 to LV-9. To start, see [the install page](../guide/install.md). Checked against specification 0.1 on 2026-12-04. "APV" means "assumption pending validation". All PHP behavior, names and statements about how Laravel behaves here are APV unless a project document decides them.

## Problem and goal

A PHP developer with a Laravel application cannot yet write a useful law for it. A law needs the booted application, its service container and its model factories. It also writes to a database, and rows from one run must not change the next run. Without an adapter, the developer must build this by hand, and a mistake gives a false failure, a false pass or damaged data.

Goal: the developer changes one base class and writes a law that uses the application as their Laravel tests do. The library returns the database to its earlier rows after each run. Automated coding agents are secondary users. They need errors that say what to fix.

Success criteria:

- The [wallet case](../../../lexlegis-spec/doc/conformance/wallet.md), with the balance in a database table, meets its expected result.
- No test fixture row that a run wrote through a wrapped connection exists after that run.
- When the adapter detects that it cannot undo a run, no law is shown as passed.

## Scope

### In scope

An optional Laravel base class: application boot, service container, database rollback, factories, the documented limits of the reset, and supported versions.

### Out of scope

| Topic | Document or reason |
|---|---|
| `Law` class, actions, checks, rejections, discovery | `spec-law-authoring.md` |
| Run loop and limits | `spec-execution.md` |
| Reset hooks, their names and their failure rules | `spec-reset.md` |
| Seeds, replay, shrinking | `spec-replay-shrinking.md` |
| Report, JSON, exit codes | `spec-reporting.md` |
| Approval of changes to `laws/` | `spec-law-protection.md` |
| Migrating, seeding, refreshing or wiping a database | The developer prepares the test database. The adapter never does these |
| In-memory SQLite | See LV-3 |
| Fakes or replacements for HTTP, queue, mail, files and cache | The developer uses Laravel's own tools in `given()` |
| HTTP test helpers (`get()`, `postJson()`), Artisan and browser helpers | Not needed to call the application |
| Isolation by database copy or truncation | The specification has an [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions) |
| Other frameworks, other Laravel versions, a service provider, published configuration | Not needed for this goal |

### Priority

- Must: LV-1 to LV-5, LV-8, LV-9, and the first two criteria of LV-7 (factories work).
- Next, and first to cut: LV-6, then the replay criteria of LV-7 (the last two). If those are cut, the documentation must say that factory data can differ on replay, and the specification rule on [replay](../../../lexlegis-spec/doc/spec/lexlegis.md#replay-and-shrinking) needs a review. If LV-6 is cut, the documentation must say how after-commit work behaves in a law.

## Public API

All names are APV. The [architecture rules](../rules/architecture.md) require an ADR for them before the build.

| Name | Purpose |
|---|---|
| `abstract class Lexlegis\Laravel\Law extends Lexlegis\Law` | Base class for a law of a Laravel application |
| `$this->app` | The application of the current run |
| `protected function createApplication(): Application` | Boots the application. Default: the project's `bootstrap/app.php`. The developer can override it |
| `protected function connections(): array` | Names of the database connections to roll back. Default: the default connection. An empty list turns rollback off |

`given()`, `actions()`, `check()`, `rejections()` and `action()` stay as `spec-law-authoring.md` defines them.

```php
<?php

namespace Laws;

use App\Exceptions\InsufficientFunds;
use App\Models\Account;
use App\Services\Payments;
use Lexlegis\Gen;
use Lexlegis\Laravel\Law;

final class AccountNeverOverdrawnLaw extends Law
{
    private Account $account;

    protected function given(): void
    {
        $this->account = Account::factory()->create(['balance' => 100]);
    }

    protected function actions(): array
    {
        return [
            $this->action('withdraw', ['amount' => Gen::int(1, 200)],
                fn (int $amount) => $this->app->make(Payments::class)->withdraw($this->account, $amount)),
        ];
    }

    protected function check(): void
    {
        $this->assertGreaterThanOrEqual(0, $this->account->refresh()->balance);
    }

    protected function rejections(): array
    {
        return [InsufficientFunds::class];
    }
}
```

## Requirements

The specification sections on [execution](../../../lexlegis-spec/doc/spec/lexlegis.md#execution) and [reset](../../../lexlegis-spec/doc/spec/lexlegis.md#reset) define the rules. The stories add Laravel behavior.

In this document, "stop" means: the library treats the problem as a failed hook under the [reset rules](../../../lexlegis-spec/doc/spec/lexlegis.md#reset). The message names the law, the cause and what to change. `spec-reset.md` and `spec-reporting.md` define how the stop and its exit code work.

Order in each run (APV):

1. Boot the application.
2. Check the environment and the connections.
3. Begin a transaction on each connection.
4. Call the developer's "before run" hook.
5. Run `given()`, the actions and the checks.
6. Call the developer's "after run" hook.
7. Roll back.
8. Discard the application.

### LV-1 Use the application in a law

As a developer, I want my law to use the booted application and its container, so that it calls my code as the application does.

- Given an adapter law, when any of its methods or closures runs, then `$this->app`, facades, configuration and Eloquent work.
- Given a binding in a service provider, when the law resolves that class, then it gets the bound implementation.
- Given `given()` replaces a binding or starts a fake, when later steps of the same run execute, then they use the replacement.
- Given the developer overrides `createApplication()`, when the law runs, then each run uses its result.
- Given the application cannot boot, or `createApplication()` finds no bootstrap file, when the law runs, then the library stops.

### LV-2 Start each run from a new application

As a developer, I want a new application for each run, so that a singleton or a fake from one run cannot change another.

- Given a run changes a singleton, a binding, a configuration value or a fake, when the next run starts, then the change is gone.
- Given a run sets the test clock, when the next run starts, then the clock is not set.
- Given a run ends with a failure or an error, when the law runs, then the library still discards its application.
- Given shrinking or replay starts a run, when the law runs, then the same rules apply.

The adapter clears the framework state that Laravel's own test case clears between tests. Static properties and globals in application code stay; see LV-8.

### LV-3 Roll back the database after each run

As a developer, I want rows restored after each run, so that runs start from the same data.

- Given an action inserts, updates or deletes rows on a wrapped connection, when the run ends, then the rows are as before the run.
- Given `given()` or a developer hook writes rows, when the law runs, then they are rolled back too.
- Given a run ends with a failed check, an error or a rejection, or the "after run" hook throws, when the law runs, then the rollback still happens.
- Given the application uses `DB::transaction()` or paired begin and commit calls, when it commits, then the later rollback still removes the rows.
- Given the application leaves a transaction open, when the run ends, then the library rolls back every level.
- Given an action's own transaction rolls back and raises a rejection, when the law runs, then rows from earlier steps of the run remain until the run ends.
- Given `connections()` names two connections, when the law runs, then both are rolled back. A failure on one does not prevent the attempt on the other.
- Given `connections()` returns an empty list, when the law runs, then the library opens no transaction and needs no database.
- Given `connections()` names an unknown connection, or a connection cannot connect or begin, when the law runs, then the library stops before `given()`.
- Given a wrapped connection is an in-memory SQLite database, when the law runs, then the library stops and says to use a file or a server database. A new application loses its schema.
- Given a later connection or the "before run" hook fails, when the law runs, then the library rolls back every transaction it opened.
- Given a connection fails, when the law runs, then the message holds no database password or connection string.
- Given shrinking or replay starts a run, when the law runs, then the same rules apply.

### LV-4 Stop when the rollback is not possible

As a developer, I want to know when a run escaped the transaction, so that I do not trust results from dirty data.

- Given the application commits more times than it began, when the run ends, then the library stops.
- Given a statement ends the transaction implicitly, such as a MySQL table change, when the run ends, then the library stops if the driver reports no open transaction.
- Given the connection drops or reconnects during a run, when the law runs, then the library stops.
- Given a rollback fails, when the law runs, then the library stops.
- In each case, the message names the connection and says that rows can remain in the database.

The adapter cannot detect every escape, for example a raw commit followed by a raw begin. The documentation must say so.

### LV-5 Refuse to run outside the testing environment

As a developer, I want laws to refuse a non-testing environment, so that random calls never reach production data or services.

- Given the application environment is not `testing`, when a law starts, then the library stops before it opens a transaction or runs `given()`.
- Given the environment is `testing`, when a law starts, then it runs.

This check does not prove that the configured database is safe. The documentation must say that the developer chooses a database used only for tests.

### LV-6 Run after-commit work

As a developer, I want after-commit work to run in a law, so that the law can find its bugs.

- Given the application registers an after-commit callback inside its own transaction, when that transaction commits, then the callback runs before the next check.
- Given that transaction rolls back, when the law runs, then the callback does not run.
- Given an after-commit callback outside any application transaction, when the law runs, then it runs at once.
- Given a job on the `sync` queue that waits for commit, when the law runs, then it follows the same rules.

### LV-7 Create data with factories

As a developer, I want to use my model factories in a law, so that I do not write setup data again.

- Given `given()` or an action calls a model factory, when the law runs, then the models are created and later rolled back.
- Given two runs, when the law runs, then a factory sequence or a unique value rule of the first run does not affect the second.
- Given a replay with the reported seed, when the law runs, then factory fields filled by Laravel's fake data helper have the same values as in the original run.
- Given the library seeds fake data, when the law runs, then the generated action sequence for a seed does not change because a factory ran.

Other random sources, the real clock and database-generated identifiers can differ between runs. The documentation must say so, and tell developers to set the test clock in `given()` and to choose identifiers with `Gen::choice()` closures. `spec-replay-shrinking.md` defines how a chosen value replays. Replay of fake data uses a per-run seed ([ADR 0007](../adr/0007-fake-data-seed.md), which also lists what can still differ, such as Faker dates relative to now).

### LV-8 Know what the reset does not undo

As a developer or a coding agent, I want to know what a reset leaves, so that I can handle it.

The documentation of the adapter must list at least:

- Outgoing HTTP requests, sent mail and notifications.
- Jobs on an external queue. A job on the `sync` queue runs in the process. Only its writes to wrapped connections are undone.
- Files, cache, session and Redis data outside the process.
- Connections that `connections()` does not name, and non-transactional tables or stores.
- Auto-increment values and database sequences.
- Table changes and other statements that commit implicitly, and raw transaction statements.
- Writes by another process or another connection.
- Static properties and globals in application and third-party code.

Acceptance:

- Given the documentation, when a developer reads it, then it holds each item above and says how to handle it in `given()` or a reset hook.
- Given a law that writes a file and advances a database sequence, when the run ends, then both effects remain, as the list says.
- Given the developer implements the reset hooks, when the law runs, then both run for every run in the order above.

### LV-9 Install only what I use

As a developer, I want the Laravel support to be optional and to state its versions, so that I know it fits my project.

- Given a project without Laravel, when it installs the package, then Composer adds no Laravel package, and the wallet law passes and fails as expected.
- Given Laravel 12 or 13 on PHP 8.3 or later, when the adapter tests run, then the stories in this document pass.
- Given a law extends the adapter base class and Laravel is another major version, when the law runs, then the library stops and names the supported versions.
- Given the core source, when a test reads its imports, then it imports no Laravel class.

The owner set this version list on 2026-12-03. Security fixes for Laravel 12 end on 2027-02-24 (from a web search, check the official table).

## Non-functional requirements

- Performance: no target, because nothing is measured. Each run boots an application. The Unit 0 trial times 500 runs of the wallet law on each database. The owner then decides on a target. See the specification [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions).
- Security: LV-5, and the password rule in LV-3.
- Reliability: LV-3 and LV-4. The adapter never migrates, truncates or drops.
- Scale: one process, one run at a time. Parallel PHPUnit runners are not supported or tested.
- Databases: SQLite file, MySQL and PostgreSQL are tested. Others are not supported claims. If time is short, cut PostgreSQL first.
- Privacy: the adapter stores and sends no data. Test data stays in the developer's database.
- Observability: the stop messages. There is no production telemetry; this is a development tool.
- Rollout: new and opt-in by base class, so there is nothing to migrate. To stop using it, extend `Lexlegis\Law` again.
- Boundaries: the adapter is in the same Composer package, in the `Lexlegis\Laravel` namespace, and loads only if used ([architecture rules](../rules/architecture.md)).

## UX and design

The interface is PHP code, PHPUnit output and documentation. There is no graphical interface or design system, so responsive layout and visual accessibility do not apply. Messages are plain text and do not depend on color.

- First use: prepare a migrated test database, extend the adapter base class, run the law suite of `spec-law-authoring.md`.
- Empty state: no connections (LV-3).
- Errors: LV-1, LV-3, LV-4, LV-5, LV-9. A missing table fails the law as any other error does.
- Unreachable database: LV-3. A slow database only makes the run slow.
- Reuse: Laravel's container, factories, fakes and transaction handling; PHPUnit's runner.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance has three conditions. Every story in the final scope has passing integration tests on both Laravel versions. The public API has an accepted ADR. Also, [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) is accepted or replaced.

## Phases

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Trial | LV-2, LV-3, LV-7 | none | High. `rasuvaeff/property-testing-core` is untested. Booting Laravel inside a `Lexlegis\Law` object, which cannot also extend Laravel's test case, is unproven | The wallet case passes with database rollback, as ADR 0001 requires. Each run boots a new application. Results record run times and whether a per-run seed controls fake data |
| 1. Boot | LV-1, LV-2, LV-5, LV-9 | Unit 0, `spec-law-authoring.md`, run loop of `spec-execution.md` | Medium. Installing an old Laravel version in CI can be blocked by Composer security checks | Tests for these stories pass |
| 2. Rollback | LV-3, LV-4, LV-8 | Unit 1, hooks of `spec-reset.md` | High. Detection of escaped transactions differs by database | Tests for these stories pass |
| 3. Commit work and factories | LV-6, LV-7 | Unit 2, seed and replay from `spec-replay-shrinking.md`, which also completes the replay scenarios of LV-2 and LV-3 | High. Both rest on Laravel internals and an unchosen seed design | Tests for these stories pass |

## Testing and traceability

All tests are integration tests that run real law classes through PHPUnit against a small fixture Laravel application, as the [testing rules](../rules/testing.md) require. Tests that expect a failure or a stop run PHPUnit in a child process on a fixture law and assert on the outcome. CI runs them on Laravel 12 and 13, and runs the wallet case without Laravel. Version-number checks (LV-9) can also have unit tests. Tests use a fixed seed or only one possible choice.

| Story | Integration test file (proposed) | Key scenarios (Given/When/Then in the story) |
|---|---|---|
| LV-1 | `tests/Integration/Laravel/ApplicationTest.php` | Container binding, replaced binding, override, boot failure |
| LV-2 | `tests/Integration/Laravel/FreshApplicationTest.php` | Singleton, config, fake and clock gone, after failure, on replay |
| LV-3 | `tests/Integration/Laravel/RollbackTest.php` | Wallet in a table, failure and hook error, nested commit, open transaction, two connections, empty and unknown, in-memory, no password in message, on each database |
| LV-4 | `tests/Integration/Laravel/EscapedTransactionTest.php` | Extra commit, implicit commit on MySQL, reconnect, failed rollback |
| LV-5 | `tests/Integration/Laravel/EnvironmentGuardTest.php` | `production` and `local` stop with no query, `testing` runs |
| LV-6 | `tests/Integration/Laravel/AfterCommitTest.php` | Commit, rollback, no transaction, sync job |
| LV-7 | `tests/Integration/Laravel/FactoryTest.php` | Rows rolled back, unique reset, same data on replay, same sequence |
| LV-8 | `tests/Integration/Laravel/ResetLimitsTest.php` | Documented items present, file and sequence remain, hook order |
| LV-9 | `tests/Integration/Laravel/InstallTest.php` | No Laravel installed (CI job), other major version, no core imports |

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- The adapter runs its boot and rollback outside the two hooks. A boot or rollback failure counts as a hook failure.
- `afterRun()` of the developer runs only if `beforeRun()` was reached.

Decided by existing documents or the owner's scope:

- The adapter is optional, and the core imports no framework.
- Laravel 12 and 13, on PHP 8.3 or later.
- Both reset hooks run on every run, and a reset documents its limits.
- The wallet case runs in CI with Laravel and without it.

Open, each APV with the recommended answer used above:

1. Versions: decided on 2026-12-03. The adapter supports Laravel 12 and 13.
2. Packaging and names: one package with a `Lexlegis\Laravel\Law` base class. Recommended: yes.
3. In-memory SQLite: rejected. Recommended: reject now, add later if developers ask.
4. Environment guard: only `testing`, with no override. Recommended: yes.
5. Default connections: the default connection only. Recommended: yes.
6. Databases tested: SQLite file, MySQL, PostgreSQL. Recommended: yes.
7. A failure of the adapter's boot or rollback counts as a failed hook. Recommended: yes, and say so in the specification.
8. Fake data is seeded from a per-run seed: decided in [ADR 0007](../adr/0007-fake-data-seed.md).
9. Laravel behaviors relied on (state clearing, nested transactions as savepoints, after-commit handling inside a test transaction, driver transaction state) work as described. Recommended: prove each in Unit 0 or its phase.
10. A test-only package can supply the fixture Laravel application. Recommended: choose it in the plan.
