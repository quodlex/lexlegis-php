# ADR: Laravel adapter names

## Status

ACCEPTED (2026-12-03)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

Each public API change needs an ADR. The [Laravel PRD](../specs/spec-laravel-adapter.md#public-api) defines the names.

## Decision

Accept `Lexlegis\\Laravel\\Law`, `$this->app`, `createApplication()` and `connections()`.

## Consequences

These names can change only through a new ADR.
