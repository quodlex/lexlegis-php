# Reset

The core resets only the law object: each run gets a new one. All other state is reset by your hooks, `beforeRun()` and `afterRun()`, or by an adapter. See the [specification](../../../lexlegis-spec/doc/spec/lexlegis.md#reset).

Hooks can destroy data. Use a disposable test database.

## Facts about hooks

- `setUp()` and `tearDown()` do not run for each run. Use the hooks.
- If you override an inherited hook and do not call the parent, the inherited reset is gone.
- `afterRun()` runs after a failed `beforeRun()`, so it must work when `beforeRun()` stopped part way.
- `given()` runs one time more than the number of runs, to read the actions. The hooks run around it too.
- If a hook fails, every later law in the same PHP process stops. Another process does not.
- The PHPUnit `expect*()` methods for exceptions, output, the error log and deprecations do not work in a law. Assert in `check()`, or use `rejections()`.
- Mock expectations are verified after the last check and before `afterRun()`. Do not set or complete an expectation in `afterRun()`: it is not verified there.
- The hooks also run for each run of shrinking and replay, so a slow hook costs more.
- Put choice values that differ between runs in a `Gen::choice()` closure. For a fixed list, the library compares only its length between runs.

## Laravel

`Lexlegis\Laravel\Law` boots a new application for each run and wraps the run in a transaction on each connection in `connections()`. The default is your default connection. An empty list turns rollback off. The law stops if a named connection is already in a transaction, so do not use `RefreshDatabase` or `DatabaseTransactions` with it. Your transaction event listeners do not see this transaction. The law has no `artisan()` method, so a testing trait that calls it, such as `RefreshDatabase` or `DatabaseMigrations`, stops the law at boot. Cleanup callbacks and trait tear down methods run inside the transaction. On MySQL a schema statement there ends the transaction and stops the law. If a run escapes the transaction, the law stops. It cannot detect every escape, for example a raw `commit` followed by a raw `begin`.

Name every connection that your actions write to. On a connection that `connections()` does not name, writes stay, and after-commit callbacks of nested transactions can run too early.

Use `APP_ENV=testing` and a database that only tests use. The environment check cannot prove that the database is safe.

## Factories and fake data

Model factories work in a Laravel law. Their rows are rolled back, and each run starts with new `unique()` values. Static properties in your factory classes stay.

The library seeds fake data for each run ([ADR 0007](../adr/0007-fake-data-seed.md)). Runs differ from each other. A replay with `LEXLEGIS_SEED`, and shrinking, get the data of the original run. `mt_rand()`, `rand()`, `array_rand()` and `shuffle()` are seeded the same way. These values can still differ:

- Faker dates relative to now. They use the real clock, not the test clock. Give fixed dates.
- `random_int()`, `Str::random()`, UUIDs from Laravel and database IDs. Choose identifiers with `Gen::choice()` closures.
- Values drawn while the application boots.
- All values after your code calls `mt_srand()` or `fake()->seed()`, or discards a Faker generator that it created itself.

Set the test clock in `given()`. A plain `Lexlegis\Law` seeds nothing.

## After-commit work

After-commit callbacks and `afterCommit()` jobs on the `sync` queue run when your own transaction commits, or at once if you have none. They do not run if your transaction rolls back. The transaction of the library does not hold them back.

## What remains after a run

| Effect | What you can do |
| --- | --- |
| HTTP requests, mail, notifications | Fake them in `given()`, for example `Http::fake()` or `Mail::fake()` |
| Jobs on an external queue | Fake the queue. A `sync` job runs in the process, and only its writes to wrapped connections are undone |
| Files, search indexes, cache, session and Redis data outside the process | Delete or recreate them in a hook |
| Static properties, globals, singletons that outlive the application, environment variables, in-process caches | Restore them in a hook |
| Connections that `connections()` does not name, and stores without transactions | Name the connection, or reset the store in a hook |
| Writes by another process or connection | Use another isolation method |
| Auto-increment values and database sequences | Do not depend on ID values |
| Table changes and other statements that commit implicitly, raw transaction statements | Keep them out of actions |
| The real clock and the application's own random numbers (see factories and fake data) | Set the test clock in `given()`, inject a random source |
| Anything after a fatal error, `exit` or a killed process | Clean the state in `beforeRun()` |
