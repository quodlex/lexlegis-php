# ADR: Shrink in this project, not in the library

## Status

ACCEPTED (2026-12-03)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The trial showed weak shrinking in the library. The library cannot count candidate runs (RS-7), and it cannot remove a skipped step from the report (RS-5).

## Decision

The library only generates sequences and stops at the first failure. `Internal\Shrink` makes the shorter sequences and smaller values. This extends [ADR 0001](0001-build-on-a-property-testing-library.md).

## Consequences

The shrinker uses no random numbers, so the same seed gives the same result. A change to it can change the reported steps. The project maintains it.
