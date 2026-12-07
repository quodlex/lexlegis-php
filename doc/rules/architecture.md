# Architecture rules (mandatory)

To deviate from a rule, write a new ADR first.

## Specification

- The package must follow the specification in `lexlegis-spec`.
- If the package cannot follow a requirement, change the specification first.

## Boundaries

- The core must not import Laravel or another application framework.
- A framework adapter is optional and loads only if the framework is present.
- The property testing library stays behind an interface that this project owns.

## Public API

- Keep the public API small.
- Each change to the public API needs an ADR.

## Simplicity

- Do not add an abstraction before a second real use exists.
- Do not add a dependency for a few lines of code.

## Environment

- Run PHP and Composer through the `php` service in `docker-compose.yml`.

---

**Verification tag:** `MRRNFU`
