# Execution PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

Built: SE-1 to SE-8. Checked against specification 0.1 on 2026-12-04. "APV" means "assumption pending validation".

## Problem and goal

A PHP developer who [declares a law](spec-law-authoring.md) does not choose the calls. The library must choose them, give them input that reaches edge cases, check the rules between them, and say when an action was never tested. Without this, a passed law means nothing.

Goal: a developer runs a law with no tuning, and the library searches many call sequences for a failure. The developer can trade search size against time. Automated coding agents are secondary users. They need limits that they can read in code and a vacuous message that says what to fix.

A passed law means only that the library [found no failure](../../../lexlegis-spec/doc/adr/0002-search-for-counterexamples-not-proof.md).

Success criteria:

- The [wallet case](../../../lexlegis-spec/doc/conformance/wallet.md) fails on the faulty wallet with a fixed seed and the default limits, and passes on the corrected wallet.
- A law with an action that no run ever accepts does not pass.

## Scope

### In scope

Input generation, action selection and sequences, run and action limits, when checks run, stopping at the first failure, and vacuous actions.

### Out of scope

| Topic | Document |
|---|---|
| Law declaration, availability conditions, values from earlier actions, rejection declarations, check and error reasons, declaration errors | `spec-law-authoring.md` |
| Reset hooks and where they run in a run | `spec-reset.md` |
| Seed choice and printing, replay, shrinking | `spec-replay-shrinking.md` |
| Report, JSON, exit codes | `spec-reporting.md` |
| Laravel support | `spec-laravel-adapter.md` |
| Approval of changes to `laws/` | `spec-law-protection.md` |
| Concurrent actions, solvers, mutation testing | [Outside version 0.1](../../../lexlegis-spec/doc/spec/lexlegis.md#outside-version-01) |

This document also leaves out these items:

- Action weights and promised frequency.
- New generators, generator parameters and custom generators.
- Time limits and parallel runs.
- Coverage statistics.
- Limit overrides from the command line or environment.

### Priority

- Must: SE-1 to SE-7. The specification requires them.
- First to cut: SE-8.

## Terms and public API

The [specification terms](../../../lexlegis-spec/doc/spec/lexlegis.md#terms) and the [law authoring terms and API](spec-law-authoring.md#terms-and-public-api) apply. This document adds:

| Term | Meaning |
|---|---|
| Step | One selected action call in a run |
| Accepted | The call of a step returned without a throw |
| Rejected | The call of a step threw a rejection |
| Special value | An integer bound, or zero if the range contains it |

This document adds two methods to `Lexlegis\Law`. Both are APV and need the public API ADR that the [architecture rules](../rules/architecture.md) require.

| Name | Purpose |
|---|---|
| `protected function runs(): int` | Number of runs. Default: 500 |
| `protected function maxActions(): int` | Largest number of steps in one run. Default: 20 |

```php
protected function runs(): int { return 500; }

protected function maxActions(): int { return 5; }
```

To share limits between laws, the developer puts these methods in an abstract law class ([LA-7](spec-law-authoring.md#la-7-find-laws-in-laws)).

## Requirements

The specification sections [Execution](../../../lexlegis-spec/doc/spec/lexlegis.md#execution) and [Input generation](../../../lexlegis-spec/doc/spec/lexlegis.md#input-generation) define the rules. The stories below add PHP behavior. All added behavior is APV.

"A run" here means a run of the search. `spec-replay-shrinking.md` covers runs that replay and shrinking start.

### SE-1 Generate input

As a developer, I want input of the declared type and range, so that my action gets only the values that I asked for.

- Given `Gen::int($min, $max)`, when the library generates input, then each value is a PHP `int` from `$min` to `$max`, both included.
- Given `$min` equals `$max`, when the law runs, then each value is that number.
- Given the range `PHP_INT_MIN` to `PHP_INT_MAX`, when the law runs, then generation raises no error and each value is an `int`.
- Given `$min` is greater than `$max`, when the law starts, then it is a configuration error.
- Given `Gen::bool()`, when a law runs with a fixed seed and default limits, then the action receives both `true` and `false`.
- Given `Gen::string()`, when the law runs, then each value is a valid UTF-8 string of 0 to 32 characters. With a fixed seed and default limits, the values include the empty string and a non-ASCII string.
- Given `Gen::choice()` with an array, when the law runs, then each value is one element of the array, unchanged. An object is the same instance. The library ignores array keys.
- Given an action with several inputs, when the law runs, then the library generates each one from its own generator, again for each step.

[LA-6](spec-law-authoring.md#la-6-use-values-from-earlier-steps) covers `Gen::choice()` with a closure.

### SE-2 Try special values often

As a developer, I want bounds and zero to appear often, so that edge-case bugs show up without hand-written cases.

- Given `Gen::int(-1000000, 1000000)`, when a law runs with a fixed seed and default limits, then the action receives `-1000000`, `0` and `1000000`.
- Given a range that does not contain zero, when the law runs, then zero never appears and both bounds do.
- Given the same wide range, when the law runs, then the action also receives values that are not special.

No exact rate is a promise.

### SE-3 Build sequences from available actions

As a developer, I want the library to choose the calls, so that it tries orders that I missed.

- Given two actions that are always available, a fixed seed and default limits, when the law runs, then both orders occur. One action also occurs twice in a row.
- Given a run, when the library selects each step, then it selects only from the actions that are [available](spec-law-authoring.md#la-5-limit-when-an-action-is-available) at that moment.
- Given an action throws a [rejection](spec-law-authoring.md#la-4-declare-rejections), when the law runs, then the run continues, and the step counts toward the action limit.
- Given no action is available, after setup or after a step, when the law runs, then the run ends. This alone is not a failure, and the next run starts.

Every available action can be selected. The documentation must not promise equal frequency.

### SE-4 Search many fresh runs

As a developer, I want a default amount of search, so that my first law does useful work with no tuning.

- Given default limits and an action that is always available, when the law passes, then it started 500 runs of 20 steps.
- Given each run starts, when the law runs, then `given()` runs once before the first step, on clean law state ([LA-2](spec-law-authoring.md#la-2-set-up-each-run)).
- Given a run fails, when the law runs, then the search starts no further run and takes no further step.
- Given two laws in one suite and the first fails, when the law runs, then the second still runs.
- Given the [wallet law](../../../lexlegis-spec/doc/conformance/wallet.md) on the faulty wallet, a fixed seed and default limits, when the law runs, then it fails with reason `check`. The last step is a `withdraw` that leaves a balance of -1.
- Given the same law on the corrected wallet, when the law runs, then it passes.

A run takes the maximum number of steps unless it fails or no action is available. This is APV: the specification only says "at most".

### SE-5 Change the limits

As a developer, I want to change the limits of a law, so that I can trade search size for time.

- Given an action that is always available, `runs()` 3 and `maxActions()` 2, when the law passes, then it ran 3 runs of 2 steps.
- Given an abstract law class overrides a limit, when a subclass does not, then the subclass uses the inherited value.
- Given a limit lower than 1, when the law starts, then it is a configuration error. The message names the class, method and expected form ([LA-10](spec-law-authoring.md#la-10-explain-a-wrong-declaration)).

The library sets no upper limit. The documentation must say that a low limit can hide a failure or make an action vacuous.

### SE-6 Check after setup and after each step

As a developer, I want checks after setup and every action, so that a rule broken for one moment is still found.

- Given a run of three steps that does not fail, when the law runs, then `check()` runs four times: after `given()`, and after each step.
- Given a step is rejected, when the law runs, then `check()` still runs after it.
- Given a rejected call changed state and broke the rule, when the law runs, then the law fails with reason `check`.
- Given `check()` fails after `given()`, when the law runs, then the law fails with reason `check` and no steps, and no action runs.
- Given an action throws an error that is not a rejection, when the law runs, then the law fails with reason `error`. `check()` does not run after that step.
- Given a rule breaks after step 2 and a later step can repair it, when the law runs, then the law fails at step 2.

[LA-3](spec-law-authoring.md#la-3-state-checks-with-phpunit-assertions) and LA-4 define the reasons.

### SE-7 Fail a vacuous law

As a developer or a coding agent, I want an untested action to fail the law, so that I do not trust it.

- Given an action that is rejected at every step in all runs, when all runs finish, then the law fails with reason `vacuous`.
- Given an action that is never available in any run, when the law runs, then the law fails with reason `vacuous`.
- Given no action is ever available, when the law runs, then the law fails with reason `vacuous` and names all actions.
- Given an action that is available but that the library never selects in any run, when the law runs, then the law fails with reason `vacuous`.
- Given an action that is accepted once in one run and rejected or unavailable elsewhere, when the law runs, then it is not vacuous.
- Given a check failure or an error in any run, when the law runs, then the law reports that reason, not `vacuous`.
- Given several vacuous actions, when the law runs, then the message names each one, and says for each whether it was never available, never selected, or always rejected. For a rejected action it names one rejection class.
- Given a `check()` that verifies nothing in any run, when all runs finish, then the law fails with reason `vacuous`, and the message says how to fix it. A verification is a PHPUnit assertion, `addToAssertionCount()`, a Mockery expectation or spy verification declared in `check()`, or a PHPUnit mock with an invocation count declared in `check()`. `expectNotToPerformAssertions()` is not one, and neither is an expectation declared outside `check()`.
- Given a `check()` that verifies in only some runs or states, when the law runs, then it is not vacuous.
- Given a check failure, an error or an unmet mock expectation, when the law would also have verified nothing, then the law reports that failure.
- Given vacuous actions and a `check()` that verifies nothing, when the law runs, then the message names both.

The library judges vacuity once, for the whole law, after the last run. `spec-reporting.md` defines the report fields.

### SE-8 Know the limits of the search

As a developer, I want the documentation to state the limits of the search, so that I do not read a passed law as proof.

- Given the shipped documentation, then it states the default limits and how to change them. It also states when a run ends early, and that a pass is not proof.
- Given a fixed seed and a law that fails only at step 3, when `maxActions()` returns 2, then it passes. When it returns 20, it fails.

## Non-functional requirements

- Performance: no target. Nothing is measured, and the specification has an [open question](../../../lexlegis-spec/doc/spec/lexlegis.md#open-questions) on speed with a real database. With defaults, a law can call `given()` 500 times, actions 10000 times and `check()` 10500 times, before shrinking. The documentation must say this.
- Reliability: SE-6 and SE-7 protect against a false pass. The library has no timeout: an action that does not return, or a PHP fatal error, stops the PHPUnit process.
- Security: inputs go only to the developer's own code. Actions have real effects, so the documentation must tell developers to run laws only against disposable state. `spec-reset.md` covers reset.
- Scale: one process, one run at a time.
- Privacy: not applicable. This feature stores and sends no data.
- Boundaries: the core imports no application framework, and the property testing library stays behind an interface that this project owns ([architecture rules](../rules/architecture.md)).
- Observability: the vacuous message (SE-7) and `spec-reporting.md`.
- Rollout: a new package with no users to migrate. A later change to selection or generation changes which sequence a seed gives. `spec-replay-shrinking.md` covers versions.

## UX and design

The interface is PHP code and PHPUnit output. There is no graphical interface or design system, so responsive layout and visual accessibility do not apply.

- First use: write a law and run it. No configuration is needed.
- Empty states: no available action (SE-3, SE-7). Zero laws is [LA-7](spec-law-authoring.md#la-7-find-laws-in-laws).
- Errors: SE-5 and SE-7 messages are plain text and do not depend on color.
- Waiting: progress output is not part of this document.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance needs all of these:

- Every story has a passing integration test.
- An accepted ADR covers the public API.
- [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) is accepted or replaced.
- The wallet case runs in CI with and without Laravel ([testing rules](../rules/testing.md)). `spec-laravel-adapter.md` owns the Laravel side.

## Phases

All units depend on law authoring. Units 1 to 3 also need a way for a test to fix the seed, from `spec-replay-shrinking.md`. They need nothing else from that document.

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Library trial | SE-1 to SE-4, SE-7 | `spec-law-authoring.md` Unit 0 | High. `rasuvaeff/property-testing-core` is untested here | A trial through our interface shows these, or records each gap: the generators, special value bias, a fixed seed, selection by availability at each step, the run length of SE-4, run and step limits, a count of accepted steps for each action across runs |
| 1. Run loop, limits and checks | SE-3 to SE-6 | Unit 0, `spec-law-authoring.md` LA-1 to LA-4 | High. Depends on the trial | Tests for SE-3 to SE-6 pass, the wallet case waits for Unit 2 |
| 2. Input generation | SE-1, SE-2 | Unit 0 | Medium. The library's bias and string behavior are unknown | Tests for SE-1 and SE-2 pass and the wallet case holds |
| 3. Vacuity and documented bounds | SE-7, SE-8 | Unit 1, LA-5 and LA-6 | Medium. Shrinking runs must not change the counts | Tests for SE-7 and SE-8 pass |

## Testing and traceability

Integration tests run real law classes through PHPUnit. A fixture law records its inputs and calls, and the test asserts on that record and on the PHPUnit outcome. Every test that depends on chance uses a fixed seed. A test sets it with `LEXLEGIS_SEED`, which `spec-replay-shrinking.md` defines. A library upgrade can change what a seed gives, so such a test must be reviewed then. Every scenario below is at integration level, because it is a promise about a law that PHPUnit runs. Generator bounds and special value choice also get unit tests ([testing rules](../rules/testing.md)).

| Story | Integration test file (proposed) | Key scenarios, including edge cases |
|---|---|---|
| SE-1 | `tests/Integration/Execution/InputGenerationTest.php` | Range bounds, single value, full integer range, reversed range, both booleans, strings, choice identity |
| SE-2 | `tests/Integration/Execution/SpecialValuesTest.php` | Wide range, range without zero, other values still appear |
| SE-3 | `tests/Integration/Execution/SequenceTest.php` | Both orders, repeat, unavailable never called, rejected counts, nothing available |
| SE-4 | `tests/Integration/Execution/DefaultSearchTest.php` | 500 by 20, setup per run, stop at failure, next law runs, wallet case |
| SE-5 | `tests/Integration/Execution/LimitsTest.php` | Override, inherited, zero and negative |
| SE-6 | `tests/Integration/Execution/CheckTimingTest.php` | Check count, after rejection, after setup, action error, transient break |
| SE-7 | `tests/Integration/Execution/VacuousTest.php` | Always rejected, never available, accepted once, check failure wins, several actions; check verifies nothing; each way to verify; verifies in some runs only |
| SE-8 | `tests/Integration/Execution/SearchBoundsTest.php` | Failure beyond the limit, failure within it, documentation states the bounds |

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- [ADR 0002](../adr/0002-public-api-names.md) accepts the public API names.
- Limits are set only in law code, with `runs()` and `maxActions()`.

Decided by the specification: the four generator kinds, special values, fresh setup, check timing, rejection handling, vacuity, and the defaults of 500 runs and 20 actions.

APV, each with the recommended answer used above:

1. Limits are the law methods `runs()` and `maxActions()`, with no configuration file entry. This keeps them under the approval of `laws/`.
2. Both limits must be at least 1, with no upper limit.
3. A run takes the maximum number of steps unless it fails or no action is available.
4. A run with no available action ends early and is not a failure.
5. Rejected steps count toward the action limit.
6. The search stops at the first failure.
7. `Gen::string()` gives 0 to 32 characters of valid UTF-8, with non-ASCII included.
8. No action weights and no promised frequency.
9. Vacuity is judged only when all runs finish without another failure.
10. PHPUnit allows the base class to define `runs()` and `maxActions()` without a name clash.
11. The candidate library, or our code behind the interface, supports everything in Unit 0.
