# SonarQube Cloud issues and their resolution

This note lists the 31 issues that SonarQube Cloud reported, and how each one was resolved.
The gnhf run commits the changes. Find the commit with `git log -- <file>`.

| Count | Rule | Where | Resolution |
|---|---|---|---|
| 1 | docker:S6471 | `Dockerfile:1` | The image now creates the user `app` and ends with `USER app`. The compose commands still pass `--user`. |
| 1 | php:S4790 | `src/Internal/Command/Channel.php:24` | The result file name uses `hash('sha256', $class)`, not `md5`. |
| 1 | php:S4790 | `tests/Integration/Reporting/JsonReportTest.php:219` | The test compares `hash()` and `hash_file()` with `sha256`. |
| 2 | php:S836 | `src/Internal/Command/Recorder.php:52`, `:61` | Both loops moved into the static methods `testClasses()` and `reportProblems()`. Each variable is set in the method that uses it. |
| 4 | php:S3699 | `tests/Fixtures/laws/DatabaseLaw.php:138-140` | `write()` now returns the `bool` from `insert()`. The callers use a real value. |
| 22 | php:S3360 | Law fixtures in `tests/Fixtures/**` and `tests/e2e/**` | Not renamed. A law class must end in `Law` by design. `tests/Fixtures/**` was already excluded. `sonar.test.exclusions` now also lists `tests/e2e/**`. |

The full PHPUnit suite passes (532 tests). No `md5` remains in `src` or `tests`.
`crc32` in `src/Law.php` derives a seed. It is not a security hash, and Sonar does not report it.
