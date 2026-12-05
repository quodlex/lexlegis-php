# ADR: A local script instead of CI, for now

## Status

ACCEPTED (2026-12-03)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The testing rules require the wallet case in CI. The project has no Git host yet.

## Decision

Until the project has a Git host, `bin/test` runs the tests on Laravel 12 and 13. Phase 2 adds the wallet case with and without Laravel.

## Consequences

Nothing forces a run of the script. Replace this ADR when the project has a host.
