# ADR: Text checks test the guide stories

## Status

ACCEPTED (2026-12-04)

## RACI

| Who | Role | RACI |
| --- | --- | --- |
| Andy Beak | Author and sole engineer | R, A |

## Context

The testing rules say that integration tests run real law classes through PHPUnit. Some law protection stories ask only for a guide and example files. No law class can show them.

## Decision

For those stories, a PHPUnit test that checks the text of the shipped files is the integration test. The test of the law job also runs real laws with the command in the example workflow.

## Consequences

A text check cannot show that the guide is right, or that a code host blocks a merge. Only a manual trial shows that.
