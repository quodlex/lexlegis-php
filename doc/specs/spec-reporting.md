# Reporting PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

Built: RP-1 to RP-8, see [the report guide](../guide/report.md). The command names are accepted ([ADR 0008](../adr/0008-command-names.md)). Checked against specification 0.1 on 2026-12-04. "APV" means "assumption pending validation".

## Problem and goal

A PHP developer whose law fails needs to know which rule broke, which calls broke it and how to repeat them. A CI (continuous integration) job needs to know whether the laws passed, failed or did not run. A PHPUnit result alone does not give the report or the exit codes that the specification requires.

Goal: a developer finds the broken rule from the report. If a law did not run, the build is never green. Automated coding agents are secondary users. They need a JSON file with a fixed shape and exit codes they can trust.

Success criteria:

- The [wallet case](../../../lexlegis-spec/doc/conformance/wallet.md) gives its expected reason, last step and exit code through the command.
- Every way of not running a law in this document ends with exit code 2, never 0.
- Every JSON report matches the shape in the [specification](../../../lexlegis-spec/doc/spec/lexlegis.md#report).

## Scope

### In scope

The text report, the JSON report, the command, its options for these, its exit codes, and how input values appear.

### Out of scope

| Topic | Document |
|---|---|
| Law declaration, law names, discovery, which declarations are configuration errors | `spec-law-authoring.md` |
| Run loop, run and action limits, the vacuous rule | `spec-execution.md` |
| Reset hooks and hook failures | `spec-reset.md` |
| Seed creation, replay with `LEXLEGIS_SEED`, shrinking | `spec-replay-shrinking.md` |
| Laravel support, including any Artisan command | `spec-laravel-adapter.md` |
| Approval of changes to `laws/` and the CI file | `spec-law-protection.md` |

Also out of scope:

- HTML and JUnit formats, and JSON on standard output.
- Color themes and translation.
- Parallel runners.
- History or comparison of reports.
- Other PHPUnit options on the command line.

### Priority

- Must: RP-1 to RP-6.
- Next: RP-7.
- First to cut: RP-8.

## Terms and public API

The [specification terms](../../../lexlegis-spec/doc/spec/lexlegis.md#terms) and the terms of `spec-law-authoring.md` (law class, input, configuration error) apply. This document adds:

| Term | Meaning |
|---|---|
| Result | The outcome of one law: the fields of the specification report |
| Selected law | A law that this execution of the command must run |
| Did not run | A selected law has no complete result, or no law was selected |

The [architecture rules](../rules/architecture.md) require an ADR (architecture decision record) for each public API change. [ADR 0008](../adr/0008-command-names.md) accepts the command, its options and the suite name below.

| Name | Purpose |
|---|---|
| `vendor/bin/lexlegis` | Runs the laws and returns the specification exit codes |
| `--json=<file>` | Also writes the JSON report to this file |
| `--law=<name>` | Selects one law by its law name |
| `--configuration=<file>` | The PHPUnit configuration file. Default: the one PHPUnit finds |
| PHPUnit test suite `laws` | The suite the command runs. `spec-law-authoring.md` (LA-7) defines it |

The command works without an application framework.

## Requirements

The [Report](../../../lexlegis-spec/doc/spec/lexlegis.md#report), [Exit codes](../../../lexlegis-spec/doc/spec/lexlegis.md#exit-codes) and [Replay and shrinking](../../../lexlegis-spec/doc/spec/lexlegis.md#replay-and-shrinking) sections of the specification define the rules. The stories below add PHP behavior. All PHP behavior here is APV.

### RP-1 Read a failure

As a developer, I want a text report of a failed law, so that I can see which rule broke and how.

- Given a law that fails a check, when the command ends, then standard output shows its name, status and reason.
- Given the same law, when the command ends, then the report shows the message, seed and number of runs.
- Given the same law, when the command ends, then the report numbers the steps in call order. `spec-replay-shrinking.md` defines which sequence it is.
- Given a step, when it appears, then it shows the action name and each input name and value. A rejected step has the mark `rejected`.
- Given reason `error`, when the report appears, then the message starts with the class name of the thrown error.
- Given reason `error`, when the report appears, then the text report also shows the file and line of the throw.
- Given reason `vacuous`, when the report appears, then the message names each action never accepted, or says that `check()` verified nothing, and no steps appear.
- Given a failed law, when the report appears, then the text report shows the seed as `LEXLEGIS_SEED=<seed>` for replay.
- Given a `given()` that throws, when the report appears, then it says that no step ran.

Illustration only, not a fixed format:

```text
FAILED balance_never_negative (check), seed 48213, 17 runs
  Failed asserting that -1 is equal to 0 or is greater than 0.
  1. withdraw(amount: 101)

1 law: 0 passed, 1 failed. Exit 1.
```

### RP-2 See what passed

As a developer, I want to see every law that ran, so that I know which rules a green result covers.

- Given a law that passes, when the command ends, then it shows name, `passed`, seed and runs, and no reason, message or steps.
- Given a complete execution, when the report ends, then it shows the number of laws, passed and failed.
- Given several laws, when the report appears, then it lists them in law name order.
- Given that every law passes, when the report ends, then it says that no failure was found. It makes no claim of correctness or proof ([ADR 0002](../../../lexlegis-spec/doc/adr/0002-search-for-counterexamples-not-proof.md)).

### RP-3 Get a trustworthy pass or fail

As a developer, I want one command with the specification exit codes, so that CI can act on the result.

- Given that every selected law passes, when the command ends, then it exits with 0.
- Given that every selected law ran and one or more failed, when the command ends, then it exits with 1. This applies to `check`, `error` and `vacuous`.
- Given the faulty wallet, when the command ends, then the reason is `check`, the last step is `withdraw` and the code is 1.
- Given the corrected wallet, when the command ends, then the code is 0.
- Given a thrown error for which PHPUnit returns another code, when the command ends, then it still returns 1.
- Given only PHPUnit warnings or deprecation notices besides passed laws, when the command ends, then it returns 0.
- Given `--configuration=<file>`, when the command runs, then it runs the `laws` suite of that file.

### RP-4 Know when laws did not run

As a developer, I want exit code 2 and a cause for laws that did not run, so that no untested rule looks passed.

When the command meets a case below, then it exits with 2 and prints the cause on standard error. Code 2 wins over code 1. The text report still shows each completed result and says that the execution is incomplete.

| Given | Extra "then" |
|---|---|
| No law is found, or `--law` matches no law | |
| A configuration error from any PRD, for example a wrong declaration or a bad `LEXLEGIS_SEED` | |
| A reset hook fails (`spec-reset.md`) | No further law starts |
| The `laws` suite or the PHPUnit configuration is missing or invalid | |
| A law file has a syntax error, or the bootstrap file fails | |
| The PHP process ends during a law, for example by a fatal error or `exit(0)` | The cause names the running law, if the command knows it |
| A selected law is skipped, incomplete or not started, for example by stop-on-failure in the PHPUnit configuration | |
| An unknown option, a missing option value, or `--help` | Usage appears, no law runs and no file changes |

For a hook failure, the printed cause keeps all the content that `spec-reset.md` (HR-6) requires.

The command returns 0 only when it holds a passed result for every selected law. It does not infer a pass from the absence of a failure.

### RP-5 Get the result as JSON

As a developer or a coding agent, I want the result as JSON, so that a program can read it without parsing text.

A "lexlegis report" is a file that holds a JSON object with the keys `spec` and `laws`.

- Given `--json=<file>` and a complete execution, when the command ends, then the file has the [specification shape](../../../lexlegis-spec/doc/spec/lexlegis.md#report) and no extra fields.
- Given the same execution, when the file is written, then its laws, values and order match the text report.
- Given an action with no inputs, when the file is written, then its `input` is `{}`, not `[]`.
- Given a failed law with no steps, when the file is written, then `steps` is `[]`.
- Given no `--json`, when the command ends, then it writes no report file.
- Given an old lexlegis report at the path, when the command starts, then it removes the file before any law runs.
- Given `--json` and an execution that ends with 2, when it ends, then the command writes no report. The usage errors of RP-4 change no file.
- Given another kind of file at the path, when the command starts, then it keeps the file, runs no law and exits with 2.
- Given a directory that is missing or read-only, when the command starts, then it runs no law and exits with 2.
- Given a write that fails after the laws ran, when the command ends, then it exits with 2 and leaves no partial file.

### RP-6 Read any input value safely

As a developer, I want each input value in a readable, safe form, so that no value can break the report.

`Gen::choice()` can return any PHP value. Both reports use this mapping:

| PHP value | In the report |
|---|---|
| `null`, bool, int, string, finite float | The same JSON value |
| Array | A JSON array if it is a list, otherwise an object, the same mapping for each element |
| Backed enum / other enum | Its value / its case name |
| `INF`, `-INF`, `NAN` | The string `"INF"`, `"-INF"`, `"NAN"` |
| Other object | The string `object(<class name>)` |
| Resource | The string `resource(<type>)` |
| Array nested deeper than 10 levels | The string `array(...)` |

- Given a value from the table in a failing step, when the reports appear, then both show the mapped form.
- Given an object input, when the report is built, then the library calls no method of it, including `__toString()`.
- Given a string that is not valid UTF-8, when the report is built, then the Unicode replacement character takes the place of invalid bytes.
- Given control characters in a name, input or message, when the text report appears, then it escapes them. Line breaks in a message stay.
- Given an action that changes its copy of an array input, when the report appears, then it shows the value that the library passed.

The `object(<class name>)` form does not tell two objects of one class apart. The documentation must advise authors to choose identifiers, as the `spec-law-authoring.md` example does.

### RP-7 See the report under plain PHPUnit

As a developer, I want the failure report under plain PHPUnit or my editor, so that I can debug at once.

- Given a failing law, when PHPUnit runs it without the command, then the failure message has the RP-1 content and the seed.
- Given a passing law, when PHPUnit runs it without the command, then the library prints nothing.

In that case, PHPUnit exit codes apply, not the specification codes. The documentation must tell developers to use the command in CI.

### RP-8 Run one law

As a developer, I want to run one law by the name in the report, so that I can work on one failure.

- Given `--law=balance_never_negative`, when the command runs, then only that law runs.
- Given the same option, when the command ends, then the report and exit code cover only that law.
- Given two law classes with one name, when `--law` selects any law, then the command exits with 2 (`spec-law-authoring.md`, LA-8).

To replay, a developer sets `LEXLEGIS_SEED` (`spec-replay-shrinking.md`) for the command. The command passes it to the laws unchanged.

## Non-functional requirements

- Performance: no target. Nothing is measured. Report content is built for the final result of each law, not for each run of the search.
- Security: the command runs developer code with the same trust as a test. RP-6 stops terminal control sequences and calls on input objects.
- Privacy: messages and inputs can hold application data or secrets. The library sends nothing over a network and writes only the file the developer names. The documentation must warn before a developer publishes reports as CI artifacts.
- Reliability: RP-4 and RP-5 protect against a false pass and a stale report.
- Scale: a report holds at most one sequence for each law. The report keeps long strings complete.
- Observability: standard error names the cause of every exit code 2.
- Boundaries: the core imports no application framework, and no type of the property testing library appears in a report or in the command interface ([architecture rules](../rules/architecture.md)).
- Rollout: a new package with no users to migrate. The JSON field `spec` states the specification version. The specification is a draft, so the shape can change.

## UX and design

The interface is a command, plain text and a JSON file. There is no graphical interface or design system, so responsive layout does not apply.

- First use: complete the setup in `spec-law-authoring.md` (LA-7), then run `vendor/bin/lexlegis`. The documentation shows a CI step.
- Empty state: zero laws found (RP-4).
- Waiting: no progress display is required.
- Errors: each exit 2 message names the cause. If known, it also names the law or file.
- Accessibility: words carry every status. No meaning depends on color.
- Reuse: PHPUnit runs the laws, and PHP's own JSON encoder writes the file. No new runner.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance: every story has a passing integration test, the command has an accepted ADR, and [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) is accepted or replaced.

## Phases

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Trials | RP-1, RP-4 | none | High. (a) APV: `rasuvaeff/property-testing-core`, untested here, supplies report data (seed, shrunk steps, rejected marks, inputs, runs). (b) Unproven: the command can account for every selected test, even after the process ends | A trial shows both, or records what is missing. This adds to the trial in ADR 0001 |
| 1. Command and exit codes | RP-3, RP-4 | Unit 0, `spec-execution.md`, `spec-law-authoring.md` discovery, `spec-reset.md` for the hook case | High. A missed path gives a false pass | Tests for RP-3 and RP-4 pass. The wallet reason and last-step assertions can wait for unit 2 |
| 2. Text report | RP-1, RP-2, RP-6, RP-7 | Unit 1, `spec-replay-shrinking.md` | Medium. Depends on Unit 0 | Their tests pass |
| 3. JSON report | RP-5, RP-6 | Unit 2 | Low | Tests for RP-5 and the JSON cases of RP-6 pass |
| 4. Select one law | RP-8 | Units 1, 2 | Low | Tests for RP-8 pass |

## Testing and traceability

Each story has integration tests that run real law classes through PHPUnit, as the [testing rules](../rules/testing.md) require. Command tests start the command as a process on a small fixture project and assert on the exit code, both output streams and the file. The value mapping (RP-6) and escaping also have unit tests. Fixtures that expect a failure use laws with only one possible choice, or a fixed seed. The wallet case runs with Laravel and without it.

| Story | Integration test file (proposed) | Key scenarios (Given/When/Then above) | Level |
|---|---|---|---|
| RP-1 | `tests/Integration/Reporting/FailureReportTest.php` | Check, error, vacuous, rejected step, `given()` throws | Integration |
| RP-2 | `tests/Integration/Reporting/SummaryReportTest.php` | All pass, mixed, order, no claim of proof | Integration |
| RP-3 | `tests/Integration/Reporting/ExitCodeTest.php` | Wallet faulty and corrected, thrown error, warning, other configuration file | Integration, process |
| RP-4 | `tests/Integration/Reporting/DidNotRunTest.php` | One case for each table row, failure plus configuration error gives 2 | Integration, process |
| RP-5 | `tests/Integration/Reporting/JsonReportTest.php` | Shape, `{}` input, empty steps, old report removed, other file kept, bad directory, failed write | Integration, process |
| RP-6 | `tests/Integration/Reporting/InputValueTest.php` | Throwing `__toString()`, invalid UTF-8, escape sequence, changed array | Integration, unit for each table row and escaping |
| RP-7 | `tests/Integration/Reporting/PhpUnitMessageTest.php` | Failing and passing law without the command | Integration, process |
| RP-8 | `tests/Integration/Reporting/SelectLawTest.php` | One law, unknown name, duplicate names, replay with `LEXLEGIS_SEED` | Integration, process |

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- Exit code 2 wins over code 1, with no JSON file. The text report keeps the failure and seed.

Decided by existing documents: the report fields and values, and the three exit codes. Also a command for different runner codes, and failure for a vacuous action.

APV, each with the recommended answer used above:

1. PHPUnit's exit codes do not match the specification for every case, so the command is required. This was checked on PHPUnit 12.5.
2. Decided: [ADR 0008](../adr/0008-command-names.md) accepts the command name, options and the suite name `laws`.
3. JSON goes to a file only, because application output can mix with standard output.
4. Code 2 wins over code 1. Exit 2 writes no JSON file, because the specification shape cannot say "did not run".
5. A skipped or incomplete law counts as did not run.
6. `--help` exits with 2, so that a wrong CI step cannot be green.
7. `runs` counts every run the library started for the law, including shrinking and replay runs (literal reading of the specification).
8. The value mapping of RP-6, including the depth limit of 10.
9. A failed law with no sequence has `steps: []`.
10. The command can detect every case of RP-4 (Unit 0).
