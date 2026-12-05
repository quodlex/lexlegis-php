# Protect your laws

The author of a change can make a failing law pass. The author can weaken the law, remove it or edit the CI (continuous integration) job. A coding agent that is told to "make CI green" can do the same. This guide makes a person approve each such change. The [specification](../../../lexlegis-spec/doc/spec/lexlegis.md#protection-of-laws) requires it.

The examples use GitHub. Statements about GitHub behavior are marked "(not verified)". They come from its documentation, and no trial of this project has proved them. Do the [trial](#trial) before you rely on them.

A local git hook does not meet the requirement, because the author of a change can skip it.

## Protected files

A change to a protected file needs the approval of a person. For a project with the default layout:

| Path | Why a change matters |
| --- | --- |
| `laws/` | The laws and their support code |
| `phpunit.xml`, `phpunit.dist.xml`, `phpunit.xml.dist` | The law suite. PHPUnit takes the first of these that exists, in this order, so a new file can replace yours |
| `composer.json`, `composer.lock` | The `Laws\` mapping, scripts and the installed lexlegis version |
| `.github/` | The law job, other workflows that can report a check with the same name, and the code owners file |
| Each lexlegis settings file, PHPUnit bootstrap file or script that the law job uses | It changes what runs |

Add each other file that the law job or PHPUnit reads. Examples are `.env.testing`, a bootstrap file in `tests/`, and `vendor/` if you commit it. If your layout differs, change the paths to match it.

## Setup

Copy [`protection/CODEOWNERS`](protection/CODEOWNERS) and [`protection/laws.yml`](protection/laws.yml). Replace the placeholders and merge them. Then turn on the settings. A person changes the host settings, not a coding agent.

1. Add the example lines at the **end** of `.github/CODEOWNERS`, because a later matching line replaces an earlier one (not verified). Replace `@your-org/law-approvers` with people who have write access, or with a team of such people. GitHub ignores an owner without write access (not verified). If your code owners file is in another place, move it to `.github/CODEOWNERS`, so that the `.github/` line protects it.
2. Protect each branch that receives merges, with a branch protection rule or a ruleset. Turn on "Require a pull request before merging", "Require review from Code Owners" and "Require status checks to pass before merging", with the law job as a required check. Keep force pushes off. These settings block a merge without them (not verified).
3. Turn on "Dismiss stale pull request approvals when new commits are pushed", so that new commits remove earlier approvals (not verified). Also turn on "Require approval of the most recent reviewable push", so that the person who pushed last cannot be the only approver (not verified).
4. Apply the rules to administrators. Turn on "Do not allow bypassing the above settings", and give no one a bypass (not verified).
5. Give each coding agent its own identity. It is not an approver, has no administrator rights and does not use a token of a person.
6. Have at least one approver who is not the author. An author cannot approve their own pull request (not verified), so a change that an approver writes needs a second person. A person who pushed a commit to a change is also its author. That person must not approve it. A project with one person cannot meet this with required code owner review.

To turn the protection off, a person turns these settings off.

## The law job

[`protection/laws.yml`](protection/laws.yml) runs `vendor/bin/lexlegis` on each pull request to `main`. A failed law or a law that did not run gives a [non-zero exit code](report.md#the-command), and the job fails (not verified).

- In the required status checks, select the check named `laws`. GitHub offers a check only after it has run once (not verified).
- List each protected branch under `branches`.
- If you have a CI workflow, you can add the job to it. Then check that the workflow has no path filter that can skip the job. Keep the job name unique (not verified).
- Set `php-version` to the PHP version of your project. The example uses 8.3, and `composer install` fails if your `composer.lock` needs a newer one.
- Add what your tests need, for example a database or an application key. Keep the permission read-only, and give the job no secrets.
- The job must be able to run `composer install`. The package is not on Packagist, so the runner must reach the path that your `composer.json` names.
- Keep the command in the workflow file. Do not move it into a script that is not protected. Do not add `--law`, because it skips other laws.

## Other code hosts

The needs are:

1. Name the people who must approve a change to each protected file.
2. Each branch that receives merges accepts changes only through a review request, with that approval and a passed law job.
3. A new commit removes earlier approvals.
4. No one can skip the rules, administrators included.
5. A coding agent cannot approve, administer the host or act as a person.
6. The approver is not the author.

A host that cannot enforce these needs does not meet the specification.

## Trial

Do this after setup, and again after you change the settings. Open a pull request for each case and never merge it. For the last case, push a harmless commit. The expected results are GitHub behavior (not verified).

| Case | Expected result | If it differs, examine |
| --- | --- | --- |
| Change a file in `laws/`, no approval | Merge blocked | The `/laws/` line, its owners, and "Require review from Code Owners" |
| Change the code owners file, no approval | Merge blocked | The `/.github/` line and the place of the file |
| Change the law job so that it does nothing, no approval | Merge blocked | The `/.github/` line and "Require review from Code Owners" |
| Approve, then push another protected change | Approval removed, merge blocked | "Dismiss stale pull request approvals when new commits are pushed" |
| Make a law fail, with approval | Merge blocked by the law job | "Require status checks to pass before merging" and the check named `laws` |
| Approve with the agent identity | Merge still blocked | The code owners list and the teams in it |
| Merge as an administrator without approval | Not possible | "Do not allow bypassing the above settings" and the bypass list |
| Push directly to the protected branch | Rejected | "Require a pull request before merging" and the branch name pattern |

If a case merges or can merge, the project is not protected.

## Limits

- An approval only shows that a person accepted the change. It does not show that the law is still strong.
- Code outside the protected files can change what a law tests. Examples are a fake that a law uses, or a rejection class that now covers more errors.
- A base law class outside `laws/` can lower the run limits. Review such changes, or protect those files.
- A law class outside `laws/` is not protected by the `laws/` line. The command runs [only laws in `laws/`](report.md#the-command).
- A person who controls the host settings can remove the protection. The package does not detect this.
- A person who pushed a commit to a change is also its author. GitHub may accept an approval from a person who pushed an earlier commit, but did not open the pull request and did not push last (not verified). The settings above do not stop this. The approver must check the commit list.
- The protection does not exist until the host settings are on. The code owners file alone blocks nothing.
- Because `composer.json` and `composer.lock` are protected, every dependency change needs an approver.
