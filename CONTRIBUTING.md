# Contributing

## Before you start

For a large change, open an issue first. To report a security problem, read [SECURITY.md](SECURITY.md) and do not open an issue.

You need Docker with Docker Compose. You do not need a local PHP.

## Run the tests

To run the tests with the installed packages:

```sh
docker compose run --rm php composer install
docker compose run --rm php vendor/bin/phpunit
```

Before you open a pull request, run the full check:

```sh
bin/test
```

It runs the tests on Laravel 12 and 13, then installs the package in new projects. If Composer reaches the GitHub rate limit, set `GITHUB_TOKEN`.

## Rules for a change

- Follow the [architecture rules](doc/rules/architecture.md) and the [testing rules](doc/rules/testing.md).
- For a bug fix, write a test that fails first.
- A change to the public API needs an ADR (architecture decision record) in `doc/adr/`.
- Add each new document to the [documentation index](doc/documentation_index.md).
- Add a line to [CHANGELOG.md](CHANGELOG.md) for each change that a user can see.
- Start the commit message with a type, such as `feat:`, `fix:`, `docs:` or `test:`.

When you contribute, you agree that your work has the [MIT license](LICENSE).
