# ADR: Public API names

## Status

ACCEPTED (2026-12-03)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The architecture rules require an ADR for each public API change. The [law authoring PRD](../specs/spec-law-authoring.md) defines the signatures.

## Decision

- `Lexlegis\Law` with `given()`, `actions()`, `check()`, `rejections()` and `action()`.
- `runs()` and `maxActions()` set the limits, only in law code.
- `beforeRun()` and `afterRun()` are the reset hooks.
- `Lexlegis\Action::when()` declares availability.
- `Lexlegis\Gen::int()`, `bool()`, `string()` and `choice()`.
- Inputs are a map from name to generator.
- `LEXLEGIS_SEED` supplies a seed.

## Consequences

A search of `TestCase` and `Assert` in one installed copy of PHPUnit found no method with these names. Check again for each supported PHPUnit version.
