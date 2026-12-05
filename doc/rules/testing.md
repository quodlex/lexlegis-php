# Testing rules (mandatory)

To deviate from a rule, write a new ADR first.

## Levels

- Unit tests cover pure logic, with no framework and no database.
- Integration tests run real law classes through PHPUnit.
- The wallet case runs in CI (continuous integration) with Laravel and without it.

## PRD, user story and test

- A PRD states each requirement as a user story with Given, When and Then acceptance criteria.
- Each user story maps to at least one integration test.
- The plan has a table that maps each story to its test file.
- A phase is complete only when those tests exist and pass.

## Bug fixes

- Write a failing test first, then fix the bug.

---

**Verification tag:** `CKZOJV`
