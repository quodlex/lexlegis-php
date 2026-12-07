# Failure report

A failed law gives this text as the PHPUnit failure message:

```text
Law balance_never_negative failed (reason: check): balance is -1
Failed asserting that -1 is equal to 0 or is greater than 0.
seed: 48213
runs: 17
replay: LEXLEGIS_SEED=48213
steps:
  1. withdraw(amount: 101)
```

- `reason` is `check`, `error` or `vacuous`. For `error`, the message starts with the class of the thrown error, and a `thrown at:` line gives the file and line.
- `runs` counts each run of the search and of shrinking. It does not count the setup run that reads your declarations.
- The steps are in call order. `[rejected]` marks a call that threw one of your rejections. A vacuous law has no steps: an action was never accepted, or [`check()` verified nothing](laws.md#checks).
- See [replay and shrinking](replay.md) to repeat a failure.

## Values

Each input appears as JSON. An enum shows its value or case name. `INF`, `-INF` and `NAN` are strings. Another object shows as `"object(<class>)"`, a resource as `"resource(<type>)"`, and an array nested deeper than 10 levels as `"array(...)"`. The library calls no method of an input object.

Two objects of one class look the same. Use identifiers as inputs, such as an order ID.

Control characters and text direction marks are escaped. PHPUnit can print more than this report, for example the previous exception of a stopped law. That text is not escaped.

## Privacy

Messages and inputs can hold application data or secrets. Check a report before you publish it, for example as a CI artifact.

## The command

`vendor/bin/lexlegis` runs the `laws` suite. That suite must read only from the `laws/` directory at the Composer root, or the exit code is 2. Use the command in CI. Plain PHPUnit keeps its own exit codes, and they can be 0 when a law did not run.

```text
vendor/bin/lexlegis [--configuration=<file>] [--json=<file>] [--law=<name>]
```

`--law=<name>` runs only the law with that name, as the report shows it. The report and exit code cover only that law. If no law has the name, the exit code is 2. To replay one law, also set `LEXLEGIS_SEED`.

After the PHPUnit output, it prints each law that has a result, in name order:

```text
lexlegis report
balance_never_negative: failed, seed 48213, runs 17
  (reason: check): balance is -1
  Failed asserting that -1 is equal to 0 or is greater than 0.
  seed: 48213
  replay: LEXLEGIS_SEED=48213
  steps:
    1. withdraw(amount: 101)

1 law: 0 passed, 1 failed. Exit 1.
```

If every law passes, the report ends with `No failure was found.` The search tries a limited number of sequences, so a fault can remain. If the exit code is 2, the report says that the execution is incomplete.

| Exit code | Meaning |
| --- | --- |
| 0 | All laws passed |
| 1 | One or more laws failed |
| 2 | One or more laws did not run. Standard error names each cause |

## JSON report

`--json=<file>` also writes the result as JSON, in the [shape of the specification](../../../lexlegis-spec/doc/spec/lexlegis.md#report). The laws, values and order are the same as in the text report.

- The directory must exist and accept new files.
- A lexlegis report at the path is removed before any law runs. This is a JSON object with only the keys `spec` and `laws`.
- Any other file at the path is kept. No law runs, and the exit code is 2.
- If the exit code is 2, no report is written. A usage error changes no file.

**Warning:** the report can hold secrets or personal data from your inputs and messages. Check it before you store it as a CI artifact or share it.

## Limits of conformance

Tests cover what specification 0.1 requires of the library, with these gaps:

- A law whose `check()` verifies nothing in any run [fails as vacuous](laws.md#checks). The library cannot judge whether an assertion tests the right thing: `assertTrue(true)` counts.
- [Protection of laws](law-protection.md) depends on your code host, and no trial has verified it. Its settings may let a person who pushed an earlier commit [approve the change](law-protection.md#limits), although the approver must not be an author.

### Cases that PHP cannot fully cover

The [specification](../../../lexlegis-spec/doc/spec/lexlegis.md#language-limits) permits these differences. "The command" is `vendor/bin/lexlegis`.

| Case | The command | Plain PHPUnit |
| --- | --- | --- |
| A law calls `exit`, or a fatal error such as no free memory ends PHP | 2, with the name of the law | 2 |
| A shutdown function calls `exit` after the laws ran | Keeps its own code, which comes from the law results | The code of that `exit`, so a failed law can give 0 |
| A law is skipped, or a group exclude removes it | 2 | Can be 0 |
| A reset hook fails | 2, and later laws do not start | 2. With process isolation, later laws still run |
| A law class is outside `laws/`, or is abstract with no concrete subclass | Not detected. Other laws can give 0 | Not detected outside `laws/`. An abstract class in a `Law.php` file gives a warning and 1 |
| PHP cannot load the command, for example with no Composer autoloader | 255 | Does not apply |

Use the command in CI, and treat each code other than 0 as a failed build.
