# ADR: The prototype has no command, exit codes or JSON

## Status

SUPERSEDED (2026-12-04) by [ADR 0008](0008-command-names.md)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The specification requires a command that returns its exit codes, and a JSON report.

## Decision

The prototype ships without them, as a temporary deviation.

## Consequences

The prototype does not conform to specification 0.1. The documentation must say so. A later plan adds the command.
