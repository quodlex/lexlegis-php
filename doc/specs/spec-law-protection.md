# Law protection PRD

Status: Draft · Owner: Andy Beak · Last updated: 2026-12-04

Rules read: testing `CKZOJV`, architecture `MRRNFU`.

The guide, the examples and their tests are built. The host trial is not done, so this PRD is not accepted. Specification 0.1 requires that CI enforces the approval. This package cannot test that, and the guide has a known limit for a person who pushed an earlier commit. "APV" means "assumption pending validation".

## Problem and goal

A law is useful only while it still states the rule and still runs. The author of a code change can make a failing law pass. The author can weaken the law, lower a limit, remove it from the test suite or edit the CI job. A coding agent that is told to "make CI green" can do the same. The developer cannot trust a green result unless a person approved each such change.

Goal: a developer follows one setup guide, and after that no change that can weaken the laws merges without the approval of a person.

The specification section [Protection of laws](../../../lexlegis-spec/doc/spec/lexlegis.md#protection-of-laws) defines the rule. This document adds what the PHP package gives the developer.

Success criteria:

- A developer can complete the setup from the guide alone.
- In a trial repository, every case in LP-4 gives the stated result.

Users: the PHP developer who writes and runs laws. Coding agents that change code in the same repository are secondary users.

## Scope

### In scope

- A setup guide.
- An example code owners file and an example CI workflow.
- The list of protected files.
- A trial that shows that the protection works.
- The limits of the protection.

### Out of scope

| Topic | Document |
|---|---|
| How a developer writes a law, and where laws live | `spec-law-authoring.md` |
| Run loop and run limits | `spec-execution.md` |
| Reset hooks | `spec-reset.md` |
| Seeds, replay, shrinking | `spec-replay-shrinking.md` |
| Report, exit codes and the command that returns them | `spec-reporting.md` |
| Laravel setup | `spec-laravel-adapter.md` |

The package does none of these:

- Ship a local git hook. The specification says that a hook [is not sufficient](../../../lexlegis-spec/doc/spec/lexlegis.md#protection-of-laws).
- Call a code host API or check host settings.
- Generate or edit files in the developer's project.
- Detect that a change made a law weaker. A person judges that in review.

### Priority

- Must: LP-1 to LP-3.
- Next: LP-4, then LP-5. LP-5 is cut first.

## Terms

| Term | Meaning |
|---|---|
| Protected file | A file whose change needs the approval of a person |
| Approver | A person who can give that approval. Not a bot or agent account |
| Law job | The CI job that runs the laws |
| Setup guide | The document this PRD specifies |

## Requirements

All behavior and file names here are APV. The guide and examples live in the package under `doc/guide/` as `law-protection.md`, `protection/CODEOWNERS` and `protection/laws.yml`. This feature adds no public PHP API.

The examples use GitHub. Statements about GitHub behavior come from knowledge of its documentation and are **not verified for this project**. The trial in Unit 0 must prove them before the guide states them as fact.

### LP-1 Know which files to protect

As a developer, I want a complete list of protected files, so that I leave no easy way to weaken a law.

The list for a project with the default layout:

| Path | Why a change matters |
|---|---|
| `laws/` | The laws and their support code |
| `phpunit.xml`, `phpunit.dist.xml`, `phpunit.xml.dist` | The law suite. PHPUnit takes the first of these that exists |
| `composer.json`, `composer.lock` | The `Laws\` mapping, scripts, and the installed lexlegis version |
| `.github/` | The law job, other workflows that can report a check with the same name, and the code owners file |
| Any other lexlegis settings file, PHPUnit bootstrap file or script that the law job uses | It changes what runs |

The specification names `laws/`, the lexlegis configuration and the CI file. Treating the PHPUnit and Composer files as configuration, and protecting the code owners file, is APV. No sibling PRD defines a separate file for lexlegis settings. `spec-execution.md` puts the run limits in law classes. A PRD that adds a settings file must add it to this list.

- Given the setup guide, when the test reads it, then it shows each path above with its reason.
- Given the guide, when a developer reads it, then it says to add each other file that the law job or PHPUnit reads.
- Given the example code owners file and a fixture project.
  When the test matches each protected file, then each file has an approver.

### LP-2 Require approval from a person

As a developer, I want the code host to block unapproved protected changes, so that an author cannot skip the rule.

The guide must tell the developer to:

1. Add the example code owners lines at the **end** of the code owners file, because a later matching line replaces an earlier one. Name approvers who have write access.
2. Protect each branch that receives merges: require a pull request, require review from code owners, and require the law job to pass.
3. When new commits arrive, dismiss earlier approvals.
4. Apply the rules to administrators, and allow no bypass.
5. Give coding agents an identity that is not an approver, has no administrator rights and does not use a person's token.
6. Have at least one approver who is not the author. A project with one person cannot meet this with required code owner review, because the author cannot approve their own pull request.

Acceptance criteria:

- Given the guide, when a developer reads it, then it covers all six items.
- Given the guide, when a developer reads it, then it says that a local git hook does not meet the requirement.
- Given the example code owners file, when the test reads it, then it has one line for each fixed path in the LP-1 table.
- Given the example code owners file, when the test reads it, then the `.github/` line covers the file itself.
- Given the example file, when the test reads it, then each owner is `@your-org/law-approvers`, and the guide says to replace it with people.
- Given the guide, when a developer reads it, then it also states the needs without GitHub terms, for other code hosts.
- Given the guide, when a developer reads it, then it says that a host that cannot enforce the needs does not meet the specification.

### LP-3 Run the laws in CI so that a failure blocks the merge

As a developer, I want a CI job that fails when laws fail or do not run, so that a broken law blocks the merge.

The example job runs `vendor/bin/lexlegis`, which `spec-reporting.md` defines. It returns the [specification exit codes](../../../lexlegis-spec/doc/spec/lexlegis.md#exit-codes).

- Given a passing law, when the test runs the command of the example job, then the exit code is 0.
- Given the faulty [wallet case](../../../lexlegis-spec/doc/conformance/wallet.md), when the test runs that command, then the exit code is 1.
- Given no law class, when the test runs that command, then the exit code is 2.
- Given the example workflow, when the test reads it, then it runs on each pull request to a protected branch.
- Given the example workflow, when the test reads it, then it has no path filter and no job condition.
- Given the example workflow, when the test reads it, then it ignores no failure (no `continue-on-error`, no `|| true`).
- Given the example workflow, when the test reads it, then the command is in the workflow file, not in an unprotected script.
- Given the example workflow, when the test reads it, then the command has no `--law` option, because it skips other laws.

The guide must give the exact job name to select as the required check.

### LP-4 Prove that the protection works

As a developer, I want a short trial to run after setup, so that I do not believe in protection that is switched off.

The guide gives these cases. The developer opens a pull request that is never merged.

| Case | Expected result |
|---|---|
| Change a file in `laws/`, no approval | Merge blocked |
| Change the code owners file, no approval | Merge blocked |
| Change the law job so that it does nothing, no approval | Merge blocked |
| Approve, then push another protected change | Approval removed, merge blocked |
| Make a law fail, with approval | Merge blocked by the law job |
| Approve with the agent identity | Merge still blocked |
| Merge as an administrator without approval | Not possible |
| Push directly to the protected branch | Rejected |

- Given the guide, when a developer reads it, then it lists each case with its expected result.
- Given the guide, when a developer reads it, then it names the host setting to examine for each case that differs.
- Given a case that merges or can merge, when a developer reads the guide, then the guide says that the project is not protected.

### LP-5 Know the limits

As a developer, I want to know what the protection does not stop, so that I review the right things.

The guide must say:

- An approval only shows that a person accepted the change. It does not show that the law is still strong.
- Code outside the protected files can change what a law tests. Examples are a fake that a law uses, or a rejection class that now covers more errors.
- A base law class outside `laws/` can lower the run limits. Review such changes, or protect those files.
- A person who controls the host settings can remove the protection. The package does not detect this.
- The protection does not exist until the host settings are on. The code owners file alone blocks nothing.
- A person who pushed a commit to a change is also its author and must not approve it. GitHub may not enforce this (not verified).
- Protecting `composer.json` and `composer.lock` means that every dependency change needs an approver.

Acceptance criteria:

- Given the guide, when a developer reads it, then a "Limits" section states each point above.
- Given a law class that lives outside `laws/`, when a developer reads the guide, then the guide says it is not protected by the `laws/` line. `spec-law-authoring.md` defines discovery.

## Non-functional requirements

- Security: this feature guards against an author, human or agent, who weakens a law. It does not guard against a host administrator or a stolen approver account. Examples must give the CI job read-only repository permission and must hold no secrets.
- Reliability: a law job that does not run must block the merge, not pass it (LP-3, LP-4). Whether a skipped required check passes on the host is a Unit 0 question.
- Performance and scale: no target. Nothing is measured.
- Privacy: not applicable. This feature stores and sends no data.
- Observability: the blocked merge and the law job result on the pull request. The report is in `spec-reporting.md`.
- Boundaries: no framework import, no new dependency, no public API.
- Rollout: a developer must merge the code owners file and the workflow first, then turn on the required settings. To roll back, a person turns the settings off. The guide says both.

## UX and design

The interface is documentation and two example files. There is no graphical interface or design system, so visual accessibility and responsive layout do not apply.

- Flow:
  1. Copy the two files.
  2. Replace the placeholders.
  3. Merge.
  4. Turn on the settings.
  5. Do the LP-4 trial.
- Existing code owners file: add the lines at the end.
- Existing CI workflow: add the law job. The `.github/` line protects it.
- One-person project: see LP-2 item 6.
- Other code host: see LP-2. Other directory layout: see LP-1.
- Writing: plain, short, numbered steps for a developer or a coding agent. A person, not an agent, changes the host settings.

## Stakeholders and acceptance

Andy Beak is author, engineer and the only sign-off. Acceptance: every story has a passing integration test, and a recorded LP-4 trial gave every expected result.

## Phases

| Unit | Stories | Depends on | Risk | Done when |
|---|---|---|---|---|
| 0. Host trial, with draft example files | LP-2, LP-4 | A trial repository with a second person | High. GitHub behavior is unverified | Each LP-4 case is recorded, or the guide is changed to match what happened |
| 1. Law job | LP-3 | `spec-reporting.md` Unit 1 (the command), `spec-law-authoring.md` (discovery) | Medium. The command does not exist yet | LP-3 tests pass |
| 2. Guide and examples | LP-1, LP-2, LP-5 | Units 0 and 1 | Low | Their tests pass |
| 3. Trial section | LP-4 | Units 0 and 2 | Low | LP-4 test passes and the trial is repeated from the guide text |

The `rasuvaeff/property-testing-core` library affects this document only through LP-3, which needs a working run of the wallet case. That the library supports it is APV. The trial in [ADR 0001](../adr/0001-build-on-a-property-testing-library.md) covers the risk.

## Testing and traceability

Integration tests run through PHPUnit, as the [testing rules](../rules/testing.md) require. LP-3 tests run real law classes with the command read from the example workflow. The other tests check the shipped files against a fixture project. **An automated test cannot show that the code host blocks a merge.** The manual trials of Unit 0 and Unit 3 cover that. The tests do not replace them.

The acceptance criteria in each story are the Given/When/Then scenarios. No unit tests are necessary.

| Story | Level | Integration test file (proposed) | Key scenarios |
|---|---|---|---|
| LP-1 | Integration | `tests/Integration/Protection/ProtectedFilesTest.php` | Each protected fixture file has an owner, also a nested law file. The guide lists each path |
| LP-2 | Integration | `tests/Integration/Protection/CodeOwnersExampleTest.php` | Required paths exist. No later line removes an owner. Placeholders. Six items. Other hosts |
| LP-3 | Integration | `tests/Integration/Protection/LawJobTest.php` | Exit 0, 1 (wallet), 2 (zero laws). No path filter, condition or ignored failure |
| LP-4 | Integration, plus manual end to end | `tests/Integration/Protection/TrialGuideTest.php` | The guide has each case and result. The manual trial shows the host behavior: block, stale approval, agent, administrator, direct push |
| LP-5 | Integration | `tests/Integration/Protection/LimitsGuideTest.php` | The guide has each limit |

## Assumptions and open questions

Decided by the owner on 2026-12-03. These replace the APV mark on the same points:

- A change that an approver writes also needs a second person.

Decided by the specification: the `laws/` directory, approval by a person for the three kinds of file, enforcement by CI, and that a local hook is not sufficient.

APV, each with the recommended answer used above:

1. "Lexlegis configuration" includes the PHPUnit and Composer files, including `composer.lock`.
2. The whole of `.github/` is protected, not only the law workflow.
3. The package ships examples for GitHub only, with host-neutral needs for others.
4. The package ships a guide and examples, and no command that checks the setup.
5. A change that an approver writes also needs a second person. A one-person project has no way to meet this with the GitHub setup above.
6. The guide and example locations under `doc/guide/`.
7. Text and pattern checks on the shipped files count as the integration test for the guide stories ([ADR 0009](../adr/0009-guide-text-tests.md)).
8. `spec-reporting.md` supplies a command with the specification exit codes.
9. The GitHub behavior in LP-2 and LP-4.
