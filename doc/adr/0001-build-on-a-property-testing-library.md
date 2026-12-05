# ADR: Build on an existing property testing library

## Status

ACCEPTED (2026-12-03), after the trial

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The package page of rasuvaeff/property-testing-core states that it supports random action sequences, shrinking and seeds. The package has few users. Nobody tested it for this project.

## Decision

Use it as the first candidate, behind an interface that this project owns. Accept this ADR only after a trial passes the wallet case with database rollback.

## Consequences

The project does not write its own sequence generator. If the library stops, the interface limits the replacement work.
