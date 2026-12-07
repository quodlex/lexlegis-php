# Replay and shrinking

A failure message shows a seed. To run the same sequences again, set `LEXLEGIS_SEED`:

```sh
LEXLEGIS_SEED=48213 vendor/bin/phpunit --testsuite laws --filter BalanceNeverNegativeLaw
```

Remove the variable after you fix the fault. While it is set, every execution tests the same sequences.

Replay needs the same code, library version, packages, PHP version, limits and stored state. Your own random numbers or clock can break it. Laravel laws seed fake data; see [factories and fake data](reset.md#factories-and-fake-data). A `Gen::choice()` closure must return values in a stable order, for example with an explicit sort on a database query.

## Shrinking

After a failure, the library repeats the sequence once. Then it removes steps and makes input values smaller while the same failure stays. When that finds nothing more, it removes a step and moves a later integer up or down by an integer of the removed step. The result is not always the shortest one.

Shrinking starts at most 1000 runs. Each run calls your setup, actions and reset hooks again, so an effect that a reset cannot undo repeats.
