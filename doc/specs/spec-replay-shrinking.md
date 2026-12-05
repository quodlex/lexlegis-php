# Replay and shrinking PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

Built: RS-1 to RS-7, see [the replay guide](../guide/replay.md). Only the command reports show the seed of a passed law. Checked against specification 0.1 on 2026-12-04. "APV" means "assumption pending validation".

## Problem and goal

The library selects actions and input at random. When a law fails, a PHP developer must see the same failure again to debug it and to prove a fix. The first failing sequence can also be long, with many steps that do not matter.

Goal: every failure comes with a seed that repeats it, and with a shortened sequence that still fails. Automated coding agents are secondary users. They need a fixed way to supply a seed and a result they can compare.

Success criteria:

- The [wallet case](../../../lexlegis-spec/doc/conformance/wallet.md) meets its expected result, including the same steps on a second execution with the reported seed.
- On the fixtures in RS-3 and RS-4, the library reports the exact short sequence that the story states.
- No reported sequence is one that the library did not see fail.

## Scope

### In scope

Seed selection, seed input, replay, shrinking of sequences and input values, and what happens when a failure does not repeat.

### Out of scope

| Topic | Document |
|---|---|
| Law API, availability, choice from earlier values | `spec-law-authoring.md` |
| Run loop, limits, vacuous laws, action selection, generators | `spec-execution.md` |
| Reset hooks and hook failures | `spec-reset.md` |
| How the seed and steps are printed, JSON, `runs`, exit codes | `spec-reporting.md` |
| Laravel support | `spec-laravel-adapter.md` |
| Approval of changes to `laws/` | `spec-law-protection.md` |
| Replay between libraries or library versions | [Specification](../../../lexlegis-spec/doc/spec/lexlegis.md#replay-and-shrinking) |

This document also leaves out:

- Replay of a step list from a file or JSON.
- A saved store of past failures.
- A setting that turns off or tunes shrinking.
- A seed for each law.
- A guarantee of the shortest sequence.

### Priority

- Must: RS-1 to RS-5.
- Next, and first to cut: RS-6, RS-7. The specification does not require them.

## Terms and public API

The [specification terms](../../../lexlegis-spec/doc/spec/lexlegis.md#terms) and the terms in `spec-law-authoring.md` apply. This document adds:

| Term | Meaning |
|---|---|
| Execution | One test of one law: its runs, and shrinking if a run fails |
| Replay | A new execution with a seed that the developer supplies |
| Original sequence | The steps of the first run that failed |
| Same failure | The same `reason` (`check` or `error`). For `error`, also the same error class. For `check`, a failure of the verification at the end of the run (mock expectations) differs from a failed `check()`. Messages can differ. APV |
| Same steps | The same action names, order, `rejected` values, generated inputs, and list positions for `Gen::choice()` |

The only new public name is the environment variable `LEXLEGIS_SEED` (APV). PHPUnit stays the runner:

```sh
LEXLEGIS_SEED=48213 vendor/bin/phpunit --testsuite laws --filter BalanceNeverNegativeLaw
```

The [architecture rules](../rules/architecture.md) require an ADR for this name before the build.

## Requirements

The [Replay and shrinking](../../../lexlegis-spec/doc/spec/lexlegis.md#replay-and-shrinking) section of the specification defines the rules. The stories below add PHP behavior. All PHP behavior here is APV.

### RS-1 Get a seed for every execution

As a developer, I want each execution to have a seed, so that I can repeat any failure that I see.

- Given `LEXLEGIS_SEED` is not set, when a law runs, then the library picks a seed. Given a fixture that records the seed of several separate executions, then the seeds are not all equal.
- Given a law fails with reason `check`, `error` or `vacuous`, when the law runs, then the library gives that seed to the report.
- Given a law passes, when the law runs, then the library also gives its seed to the report.
- Given the seed is used again as `LEXLEGIS_SEED`, when the law runs, then the library accepts it unchanged.

`spec-reporting.md` defines where the seed appears.

### RS-2 Replay a failure

As a developer, I want to supply a seed, so that I see the same failure while I debug it.

Replay is a complete execution: the same runs in the same order, then the same shrinking. It repeats the result only while these stay the same:

- The seed, the code and the library version.
- The installed packages, the PHP version, the run and action limits, and the stored state at the start of each run (APV).

- Given a failed wallet law and its seed, when the developer replays it twice, then both results match. They have the same steps, reason and number of runs.
- Given the seed of a law that failed with `vacuous`, when it is replayed, then it fails with `vacuous` again.
- Given `LEXLEGIS_SEED` is set, when several laws run, then each uses that seed.
- Given the same seed, when a filter or another law order is used, then each law has the same steps as before.
- Given a bad `LEXLEGIS_SEED`, when a law starts, then it is a configuration error and the law is not shown as passed. Bad means empty, negative, not a whole decimal number, or larger than `PHP_INT_MAX`. The message names the variable and the accepted form.
- Given a corrected wallet, when the developer replays the failing seed, then the library tests the corrected code and the law passes. The sequences can differ from before.

An application that uses its own random numbers or clock can break replay. A `Gen::choice()` closure must return values in a stable order, for example with an explicit sort on a database query. The documentation must say both.

### RS-3 Shorten the failing sequence

As a developer, I want steps that do not matter removed, so that I read only what leads to the failure.

- Given a run fails with `check` or `error`, when the execution ends, then the reported sequence is no longer than the original sequence. The library ran the reported sequence and saw the same failure.
- Given a fixture law that fails after any one call of `break`, among harmless actions, when the law runs, then the reported sequence is exactly one `break` step.
- Given a fixture law that fails only after `open` and then `break`, when the law runs, then the reported sequence is exactly those two steps.
- Given a shorter candidate fails in a different way, when the law runs, then the library does not report it in place of the original failure.
- Given the law fails after `given()` with no step, or `given()` throws, when the law runs, then the reported sequence is empty and the library does not shrink.
- Given a `vacuous` failure or a configuration error, when the law runs, then the library does not shrink.
- Given the wallet law, when the law runs, then the last reported step is a `withdraw` that leaves a balance of -1.

The result does not have to be the shortest possible one.

### RS-4 Make input values smaller

As a developer, I want the smallest input values that still fail, so that I can see the boundary that my code gets wrong.

"Smaller" means (APV):

| Generator | Smaller |
|---|---|
| `Gen::int` | Nearer to zero, or nearer to the bound closest to zero if the range excludes it |
| `Gen::bool` | `false` |
| `Gen::string` | Fewer characters |
| `Gen::choice` | An earlier position in the list |

- Given a fixture law that fails when `add(n)` has `n >= 10`, with `Gen::int(0, 1000)`, then the reported input is 10.
- Given a fixture law that fails when `add(n)` has `n <= -10`, with `Gen::int(-1000, -5)`, then the reported input is -10.
- Given a fixture action with a boolean, a string and a fixed choice, when every input fails, then the report shows `false`, the empty string and the first choice.
- Given any candidate, when the law runs, then every input is a value that its generator can produce.

### RS-5 Keep each candidate a valid run

As a developer, I want my law to allow every shortened sequence, so that I do not chase an impossible failure.

The library records a `Gen::choice()` input as a position in the list. On each candidate run it evaluates the closure again and takes the value at that position (APV). This works when values, such as IDs, differ between runs.

- Given a candidate without the step that created a value, when a later step finds nothing at its position, then the library skips it. The report omits the skipped step.
- Given a candidate step whose `when()` condition returns `false`, when the law runs, then the library does not call that action and does not report it.
- Given an application with random IDs, when the library shrinks or replays a failure, then each call receives an ID from that run. The results have the same steps.
- Given any candidate or replay run, when the law runs, then it starts like any other run: a clean law object and `given()` (`spec-law-authoring.md` LA-2), checks as in [Execution](../../../lexlegis-spec/doc/spec/lexlegis.md#execution), and both [reset hooks](../../../lexlegis-spec/doc/spec/lexlegis.md#reset).
- Given a reset hook fails during shrinking, when the law runs, then shrinking stops. `spec-reset.md` and `spec-reporting.md` define the result.

### RS-6 Say when a failure does not repeat

As a developer, I want to know that a failure did not repeat, so that I look for hidden state or randomness.

- Given a run fails, when one repeat of the original sequence does not give the same failure, then:
  - The law still fails, and the library does not shrink.
  - The reported steps are the original sequence.
  - The message says that the failure did not repeat.
- Given a law that fails only the first time it runs, when the law runs, then it is never shown as passed.

A failure that repeats only sometimes can pass this one repeat. The library then reports the shortest sequence that it saw fail.

### RS-7 Finish shrinking

As a developer, I want a limit on shrinking runs, so that a slow application cannot keep the test running.

- Given a long original sequence, when shrinking reaches its limit, then it stops. It reports the shortest failing sequence that it saw.
- Given any failure, when the law runs, then the library starts at most 1000 candidate runs (APV).

The limit is a fixed number in the library, with no setting. The documentation states it. The trial in Unit 0 confirms or changes the number. The limit counts runs, not time, so that replay gives the same result.

## Non-functional requirements

- Performance: no time target. Nothing is measured, and the specification has an [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions) on speed. Each shrinking run repeats setup and reset, so RS-7 bounds the count. One slow run is not bounded.
- Reliability: the same inputs give the same result (RS-2). The report holds only observed failures (RS-3, RS-6).
- Security: the seed is the only outside input, and RS-2 validates it. The seed is not a secret and is not for cryptography. Shrinking calls the application many times, including after a fault, so effects that a reset cannot undo repeat. See [Reset](../../../lexlegis-spec/doc/spec/lexlegis.md#reset).
- Privacy: this feature stores nothing. `spec-reporting.md` covers printed input values.
- Boundaries: the property testing library stays behind an interface that this project owns, and no type of it appears in the public API ([architecture rules](../rules/architecture.md)).
- Observability: the seed, the message in RS-6 and the report.
- Rollout: a new package with no users to migrate. A new library version can change what a seed produces. The release notes must say so.

## UX and design

The interface is one environment variable and PHPUnit output. There is no graphical interface and no design system, so responsive layout and visual accessibility do not apply. Messages are plain text.

Flow: a law fails, the developer reads the short sequence, runs it again with the seed, fixes the code, and runs without the variable. A developer who leaves the variable set tests the same sequences each time; the documentation must warn about this. Errors: a bad seed (RS-2) and a failure that does not repeat (RS-6). There is no loading state; a long shrink shows no progress.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance: every story has a passing integration test, `LEXLEGIS_SEED` has an accepted ADR, and [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) is accepted or replaced.

## Phases

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Library trial | all | A minimal run loop for the trial | High. `rasuvaeff/property-testing-core` is untested here | The trial records, for our interface: seed input and repeat, sequence shrinking, value shrinking per RS-4, choice by position per RS-5, a same-failure filter and a run limit. It records each gap and whether we fill it or replace the library |
| 1. Seed and replay | RS-1, RS-2 | Unit 0; run loop from `spec-execution.md`, reset hooks from `spec-reset.md`, a result that tests can read from `spec-reporting.md` | Medium. Replay depends on every source of randomness | Tests for RS-1 and RS-2 pass without shrinking. The same-steps test with shrinking passes in Unit 2 |
| 2. Shrinking | RS-3 to RS-5 | Unit 1, LA-5 and LA-6 in `spec-law-authoring.md` | High. Choice by position and value shrinking are unproven | Tests for RS-3 to RS-5 pass, and the wallet case passes with database rollback, as ADR 0001 requires |
| 3. Guard rails | RS-6, RS-7 | Unit 2 | Low | Tests for RS-6 and RS-7 pass |

This work connects to the law base class, the run loop and the reset hooks.

## Testing and traceability

All scenarios are the Given/When/Then criteria above. Each story has integration tests that run real law classes through PHPUnit ([testing rules](../rules/testing.md)). Seed parsing (RS-2) and the "smaller" order (RS-4) also have unit tests. Tests other than the unset-seed test of RS-1 set `LEXLEGIS_SEED`, so they are not flaky. Replay tests start separate PHPUnit processes. Fixtures for RS-3 and RS-4 must fail within the default limits for the chosen seed.

| Story | Integration test file (proposed) | Key scenarios, including edge cases | Level |
|---|---|---|---|
| RS-1 | `tests/Integration/Replay/SeedTest.php` | Seed on pass and on each failure reason, reported seed accepted | Integration |
| RS-2 | `tests/Integration/Replay/ReplayTest.php` | Wallet twice, vacuous, filter and order, bad values, fixed fault | Integration, unit (seed parsing) |
| RS-3 | `tests/Integration/Replay/ShrinkSequenceTest.php` | One step, two ordered steps, different failure, empty sequence, vacuous, wallet | Integration |
| RS-4 | `tests/Integration/Replay/ShrinkValuesTest.php` | Positive and negative bounds, boolean, string, choice, range respected | Integration, unit (value order) |
| RS-5 | `tests/Integration/Replay/ValidCandidateTest.php` | Creator removed, condition false, random IDs, hooks counted, hook fails | Integration |
| RS-6 | `tests/Integration/Replay/NotRepeatedTest.php` | Fails once only | Integration |
| RS-7 | `tests/Integration/Replay/ShrinkLimitTest.php` | At most 1000 candidate runs, best sequence reported | Integration |

The wallet case also runs in CI with Laravel and without it ([testing rules](../rules/testing.md)). `spec-laravel-adapter.md` covers the Laravel variant.

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- [ADR 0002](../adr/0002-public-api-names.md) accepts `LEXLEGIS_SEED`.

Decided by the specification:

- A failure prints its seed.
- The same seed, code and library version give the same sequence.
- The library shrinks after a failure. The result need not be the shortest.
- Reset hooks run for shrinking and replay.

APV, each with the recommended answer used above:

1. The developer supplies a seed with `LEXLEGIS_SEED`, one value for all selected laws.
2. Without it, each execution picks a new seed. CI therefore explores new sequences, and a CI failure can be new.
3. Replay also needs the same packages, PHP version, limits and starting state.
4. A candidate must give the "same failure" as defined above.
5. The "smaller" order in RS-4.
6. `Gen::choice()` inputs are recorded by position, and a step that cannot run is dropped.
7. The library repeats the original sequence once before it shrinks (RS-6).
8. The shrinking limit is 1000 candidate runs. It is fixed and has no setting. No measurement supports the number yet.
9. The candidate library can support RS-1 to RS-7 (Unit 0).
10. A process that dies (fatal error, out of memory) can lose the seed. This version accepts that. `spec-reporting.md` can print the seed earlier.
