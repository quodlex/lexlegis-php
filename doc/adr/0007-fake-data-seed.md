# ADR: Seed fake data for each run of a Laravel law

## Status

ACCEPTED (2026-12-03)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

LV-7 requires the same fake data on replay. Shrinking also needs it: a failure that depends on fake data does not repeat with new data.

Faker draws from the global `mt_rand` generator of PHP. The action sequence comes from a separate generator in the property testing library. Destroying a Faker generator calls `mt_srand()` with a random seed. Each application builds one for `fake()`, and PHP destroys it at an unpredictable time.

## Decision

- The data seed of a run comes from the law seed and the number of the search run. The setup run is number 0.
- Every shrinking run, including the repeat, uses the number of the run that failed.
- The Laravel adapter calls `gc_collect_cycles()` and then `mt_srand()` after the boot and before `beforeRun()`. After the run it calls `mt_srand()` without a seed.
- A plain `Lexlegis\Law` is not seeded.

No public name changes. This is new public behavior.

## Consequences

- Runs of one execution get different fake data. A replay and shrinking get the same data. A factory does not change the action sequence.
- In a Laravel law, `mt_rand()`, `rand()`, `array_rand()` and `shuffle()` of the application are also repeatable.
- The data can still differ if code draws before the seed (a service provider at boot), calls `mt_srand()`, or destroys its own Faker generator during a run. The same applies if something keeps an application of an earlier run alive and releases it later.
- Faker date methods count from the real clock (`time()`), not from the Laravel test clock, so those values can differ.
- Without the garbage collection, the replay test failed with "did not repeat". It cost about 0.6 ms for each run of an empty fixture application. A large application can cost more.
