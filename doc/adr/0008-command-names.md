# ADR: Command names

## Status

ACCEPTED (2026-12-04)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The specification requires its exit codes and a JSON report. PHPUnit supplies neither. The architecture rules require an ADR for each public API change. The [reporting PRD](../specs/spec-reporting.md) defines the names.

## Decision

- The command is `vendor/bin/lexlegis`.
- Its options are `--configuration=<file>`, `--json=<file>` and `--law=<name>`.
- It runs the PHPUnit test suite named `laws`.
- Laws are in the `laws/` directory at the Composer root of the project. The command and the law find it there.

## Consequences

This ADR replaces [ADR 0005](0005-prototype-without-command.md).

The command reads PHPUnit events. Check them for each supported PHPUnit version.
