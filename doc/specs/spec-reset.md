# Reset PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

Built: HR-1 to HR-7, see [the reset page](../guide/reset.md). Checked against specification 0.1 on 2026-12-04. "APV" means "assumption pending validation".

## Problem and goal

A law runs many times. An application often keeps state outside the law object, for example rows in a database. If one run leaves state behind, a later run can fail or pass for the wrong reason, and a seed can stop reproducing the failure.

Goal: a PHP developer returns stored state to its start for every run. The developer sees when that reset breaks and knows what it does not undo. Automated coding agents are secondary users. They need fixed hook names and messages that name the failed hook.

Success criteria:

- A law that writes to a database can start every run from the same stored state with only the two hooks.
- A broken hook never gives a passed law.
- A developer can read one documentation page and see which effects remain after a run.

## Scope

### In scope

The "before run" and "after run" hooks, their order and pairing, shared hooks, hook failures, and the documented limits of a reset.

### Out of scope

| Topic | Document |
|---|---|
| Law class, `given()`, actions, checks, rejections | `spec-law-authoring.md` |
| Run loop, run and action limits | `spec-execution.md` |
| Seeds, replay, shrinking | `spec-replay-shrinking.md` |
| Report, JSON, exit codes, the command that returns them | `spec-reporting.md` |
| A ready-made database reset for Laravel | `spec-laravel-adapter.md` |
| Approval of changes to `laws/` | `spec-law-protection.md` |

This document also leaves out these items:

- A built-in reset in the core.
- Hook registration or attributes.
- Hooks around one action or around a whole law.
- Retry or a time limit for a hook.
- Reset for concurrent processes that share one database.

### Priority

- Must: HR-1, HR-2, HR-3, HR-5, HR-7.
- Next, and first to cut: HR-4, HR-6. If HR-6 is cut, HR-5 still names the failed hook.

## Terms and public API

The [specification terms](../../../lexlegis-spec/doc/spec/lexlegis.md#terms) and the terms in `spec-law-authoring.md` apply. This document adds:

| Term | Meaning |
|---|---|
| Hook | `beforeRun()` or `afterRun()` |
| Hook failure | A hook throws any `Throwable` |

The names are APV. They need an accepted ADR before the build ([architecture rules](../rules/architecture.md)).

| Name on `Lexlegis\Law` | Purpose |
|---|---|
| `protected function beforeRun(): void` | Runs before each run. Default: does nothing |
| `protected function afterRun(): void` | Runs after each run. Default: does nothing |

One run has this order:

1. Clean law object (LA-2 in `spec-law-authoring.md`).
2. `beforeRun()`.
3. `given()`.
4. `actions()`.
5. Checks and steps.
6. `afterRun()`.

```php
final class StockNeverNegativeLaw extends Law
{
    private PDO $db; // connect() and Warehouse belong to the application.

    protected function beforeRun(): void
    {
        $this->db = connect();
        $this->db->beginTransaction();
    }

    protected function afterRun(): void
    {
        $this->db->rollBack();
    }

    // given(), actions() and check() use $this->db.
}
```

If `connect()` does not return the connection of the application, this example is wrong. It is also wrong if the application commits.

## Requirements

The [Reset](../../../lexlegis-spec/doc/spec/lexlegis.md#reset) section of the specification defines the rules. The stories below add PHP behavior. All PHP behavior here is APV.

### HR-1 Reset stored state around every run

As a developer, I want code that runs before and after each run, so that every run starts from the same stored state.

- Given a law with both hooks, when it does several runs, then each run calls each hook once.
- Given one run, when the law runs, then `beforeRun()` comes before `given()`, and `afterRun()` comes after the last check.
- Given `beforeRun()` sets a property, when `given()`, an action, a check and `afterRun()` of the same run read it, then they get that value.
- Given a law that overrides neither hook, or only one, when it runs, then the run works and the missing hook does nothing.
- Given hooks that roll back a database transaction, and a law that writes a row, when all runs end, then no run saw an earlier row.
- Given the same law, when all runs end, then the database holds no row from the law.
- Given a law with a configuration error that the library finds before the first run, when the law runs, then the library calls no hook.

PHPUnit's `setUp()` and `tearDown()` are not run hooks. They do not run for each run (see HR-7 for the documentation).

### HR-2 Clean up after a run that does not pass

As a developer, I want `afterRun()` to run when a run fails, so that a failure does not leave state for the next run.

- Given a check fails, when the run ends, then the library calls `afterRun()` before it starts another run or reports the result.
- Given an action, a check, a condition, a choice closure, `given()` or `actions()` throws, when the law runs, then the library calls `afterRun()`.
- Given a configuration error that the library finds during a run, when the law runs, then the library calls `afterRun()`.
- Given a run failed and `afterRun()` succeeds, when the law runs, then the law fails with the reason and message of the run, not of the hook.

A PHP fatal error, `exit`, or a killed process can prevent `afterRun()`. This is a documented limit (HR-7).

### HR-3 Reset the runs of shrinking and replay

As a developer, I want the same reset in shrinking and replay, so that a shortened or repeated failure comes from the same starting state.

- Given a failing law, when the library shrinks the sequence, then every run that shrinking starts calls both hooks.
- Given a reported seed, when the developer replays it, then every run that replay starts calls both hooks.
- Given stored state that both hooks reset, when the developer replays a failure, then the failure occurs again.

The specification defines [replay and shrinking](../../../lexlegis-spec/doc/spec/lexlegis.md#replay-and-shrinking).

### HR-4 Share one reset between laws

As a developer, I want to write a reset once and use it in many laws, so that no law has a different or missing reset by mistake.

- Given an abstract law class that implements the hooks, when a law class extends it, then its runs call those hooks.
- Given a trait that implements the hooks, when a law class uses it, then its runs call those hooks.
- Given a law class that overrides an inherited hook and calls the parent method, when the law runs, then both parts run in the order the code states.

An override without the parent call removes the inherited reset. The library does not detect this (HR-7 documents it).

### HR-5 Stop when a hook fails

As a developer, I want everything to stop when a hook fails, so that I never trust a result from state that was not reset.

- Given `beforeRun()` throws, when the law runs, then the library does not call `given()`, calls `afterRun()` once, and starts no other run.
- Given `afterRun()` throws, when the law runs, then the library starts no other run, including for shrinking and replay.
- Given a hook failed in one law, when PHPUnit reaches a later law in the same process, then that law ends with an error that names the first hook failure, and the library calls none of its hooks, setup or actions.
- Given a hook failure, when the law runs, then no law that was running or had not started is shown as passed. Results of laws that finished earlier stay as they were.
- Given a hook throws a rejection class, a PHPUnit assertion failure, or a PHPUnit skip or incomplete signal, when the law runs, then it is a hook failure.
- Given a hook failure, when the developer runs the library command from `spec-reporting.md`, then it exits with code 2, also if an earlier law failed.

A hook can fail after it changed state. For this reason, `afterRun()` follows a failed `beforeRun()`. It must work after a `beforeRun()` that stopped part way (HR-7 documents it).

Plain `phpunit` keeps its own exit codes. The next execution of the suite starts normally.

### HR-6 Understand a hook failure

As a developer or a coding agent, I want the error to say which hook broke and what else happened, so that I can fix the reset without losing the failure that it hid.

- Given a hook failure, when it is shown, then the message names the law, the hook, the run number, and the class and message of the thrown error. The original error stays available with its stack trace.
- Given a run failed and then `afterRun()` throws, when the law runs, then the output shows the hook failure first and also the run failure and its seed.
- Given both hooks throw in one run, when the law runs, then the output shows both errors, `beforeRun()` first.
- Given a hook fails during shrinking, when the law runs, then the output also shows the failure that was being shrunk and its seed.

`spec-reporting.md` defines how the command prints a hook failure. It exits with 2 and writes no JSON file, so this information is in the text output only.

### HR-7 Know what a reset does not undo

As a developer, I want a list of what stays after a run, so that I can replace or reset those effects before they mislead me.

The user documentation must have one reset page. The page must say that the core resets only the law object (LA-2). Hook code does all other reset. The page links to the [specification examples](../../../lexlegis-spec/doc/spec/lexlegis.md#reset).

The page must also state these facts:

- `setUp()` and `tearDown()` do not run for each run.
- An override without the parent call removes an inherited reset.
- `afterRun()` must work after a `beforeRun()` that stopped part way.
- Hooks run in shrinking too, so a slow hook costs more.
- Hooks can destroy data. Use a disposable test database.
- The stop after a hook failure applies inside one process only.

The page must list at least these effects:

| Remains after a run | What the developer can do |
|---|---|
| Sent HTTP requests, email, jobs on an external queue | Replace the client or queue with a fake, or clear it in a hook |
| Static properties, globals, singletons, environment variables, in-process caches | Restore them in a hook |
| Files, external caches, search indexes | Delete or recreate them in a hook |
| Writes that the application commits, or that use another connection | Use another isolation method. See the [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions) |
| Statements that commit implicitly, and generated ID counters that a rollback does not return (depends on the database) | Recreate the database or do not depend on ID values |
| The real clock and the application's own random numbers | Inject a clock and a random source |
| Anything after a fatal error, `exit` or a killed process | Clean the state in `beforeRun()` |

- Given a law whose hooks roll back a transaction and whose action also changes a static property, writes a file and commits through a second connection, when the next run starts, then all three changes remain.
- Given the reset page, when the test reads it, then each fact and each table row above is present.

Any adapter that provides a reset must have its own list. `spec-laravel-adapter.md` covers the Laravel one.

## Non-functional requirements

- Performance: no target. Hooks run for every run, also in shrinking (HR-7 documents it). Speed with a real database is an [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions).
- Security and data safety: hooks are developer code that can destroy data. The library does not check which database a hook uses. HR-7 documents the risk.
- Reliability: HR-2 and HR-5 protect against a false pass and against state that leaks between runs.
- Privacy: the library stores and sends nothing. A hook error message can contain application data or credentials, and the library shows it as the application wrote it.
- Boundaries: the core imports no framework and no database code. Hooks are plain methods ([architecture rules](../rules/architecture.md)). The property testing library stays behind this project's interface.
- Observability: HR-6.
- Rollout: a new package with nothing to migrate. Laws without hooks keep working.

## UX and design

The interface is two PHP methods and PHPUnit output. There is no graphical interface and no design system, so responsive layout and visual accessibility do not apply. Messages are plain text and do not depend on color.

- First use: override both hooks in one law, then move them to a base class or trait (HR-4).
- Empty state: no hooks, nothing happens.
- Errors: HR-5 and HR-6.
- Reuse: PHP inheritance and traits, and PHPUnit error output.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance: every story has a passing integration test, the hook names have an accepted ADR, and the reset page exists.

## Phases

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Library trial | HR-1, HR-3, HR-5 | none | High. `rasuvaeff/property-testing-core` is untested here | A trial shows, through our interface, that we can call code around every run, including shrinking and replay runs, and stop all further runs on an error, or records what is missing. It adds to the trial in [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) |
| 1. Hooks | HR-1, HR-2, HR-4 | Unit 0; `spec-execution.md` | Medium. One PHPUnit test object must act as new for each run | Tests for HR-1, HR-2, HR-4 pass |
| 2. Hook failures | HR-5, HR-6 | Unit 1; exit command from `spec-reporting.md` | High. Stopping later laws and returning code 2 under PHPUnit is unproven | Tests for HR-5 and HR-6 pass, except shrinking cases |
| 3. Shrinking and replay | HR-3, shrinking cases of HR-5 and HR-6 | Unit 2; `spec-replay-shrinking.md` | High. Depends on Unit 0 | Tests for HR-3 and the shrinking cases pass |
| 4. Limits page | HR-7 | Units 1 to 3, because the page states their behavior | Low | Tests for HR-7 pass |

## Testing and traceability

Each story has integration tests that run real law classes through PHPUnit ([testing rules](../rules/testing.md)). All scenarios below are at the integration level. None is pure logic, and there is no separate end-to-end level.

Fixture hooks record their calls. Tests of hook failures use a separate process, so the stop does not affect the test suite. Database cases use a disposable database (APV: SQLite). A test that needs a failure uses a fixture with only one possible choice.

| Story | Integration test file (proposed) | Key scenarios, including edge cases |
|---|---|---|
| HR-1 | `tests/Integration/Reset/HookOrderTest.php` | Order and count; shared property; one hook only; database rollback; configuration error before the first run |
| HR-2 | `tests/Integration/Reset/CleanupTest.php` | Failing check; each throwing part; configuration error during a run; reason kept |
| HR-3 | `tests/Integration/Reset/ShrinkReplayHookTest.php` | Call counts in shrinking; in replay; failure repeats |
| HR-4 | `tests/Integration/Reset/SharedHookTest.php` | Base class; trait; parent call |
| HR-5 | `tests/Integration/Reset/HookFailureTest.php` | Each hook throws; later law; assertion and skip in a hook; exit code 2 after an earlier law failure |
| HR-6 | `tests/Integration/Reset/HookFailureMessageTest.php` | Message content; run and hook both fail; both hooks fail; failure during shrinking |
| HR-7 | `tests/Integration/Reset/ResetLimitsTest.php` | Static, file and second connection remain; page states each fact and row |

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- [ADR 0002](../adr/0002-public-api-names.md) accepts the public API names.
- Exit code 2 wins over code 1.
- The Laravel adapter runs its reset outside the two hooks.

Decided by the specification: two hooks, called for every run, "after run" after a failed run, stop with code 2 on a hook failure, no framework in the core, and documented limits.

APV, each with the recommended answer used above:

1. The names `beforeRun()` and `afterRun()`, as overridable methods. They do not clash with PHPUnit `TestCase`.
2. `beforeRun()` runs before `given()`, on the same clean law object.
3. `afterRun()` runs after a failed `beforeRun()`.
4. "Stop" means all laws in the process, not only the law with the broken hook.
5. A hook failure outranks a law failure for the exit code, and the output keeps both.
6. Inheritance and traits are enough to combine the developer's resets. This is not settled for an adapter: `spec-laravel-adapter.md` runs its reset outside the two hooks, so an override cannot remove it.
7. Hooks run on the law object, so each clean law object must not need PHPUnit's `setUp()` to run again. Developers put per-run preparation in `beforeRun()`.
8. Parallel or process-isolated PHPUnit execution: the stop applies only inside one process. The reset page must say so.
9. The candidate library lets the project run code around every run and stop (Unit 0).
