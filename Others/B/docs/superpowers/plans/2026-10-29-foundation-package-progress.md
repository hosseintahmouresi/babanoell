# SDD ledger — plan: docs/superpowers/plans/2026-10-29-foundation-package.md

## Authorization and rulings

- User requested execution of the first package proposed in the project assessment.
- Ruling: execute in the existing local folder — no Git metadata exists, so a Git worktree cannot be created without introducing an unrelated repository.
- Ruling: the isolated runner copies only allow-listed code to an owned system-temp directory — installed configs and uploaded/private/backup files must not be test inputs.
- Ruling: retain the previous sum-of-order-values behavior across all case statuses and relabel the cards accurately — changing which statuses represent a sale is a separate product decision.
- Ruling: new dashboard month uses the existing documented UTC persistence convention and Asia/Tehran Jalali display. A staging check of imported legacy timestamps remains necessary.
- Ruling: DashboardService accepts Principal instead of a preassembled nullable scope — permission checks stay testable and explicit denies survive global allow; authenticated Partners membership IDs are merged server-side.
- Ruling: historical release-number/count assertions were replaced by version-format/migration-identity invariants; a report test that only asserted a historical version was removed rather than preserved as a brittle check.
- Ruling: the updater fixture now carries a complete valid manifest; tampered code and private configuration/storage bundles are explicitly rejected, with no production validation weakened.
- Pre-flight: Task 1 discovers top-level service test scripts, so Task 2's new scripts are automatically included; Task 3 integrity tests are included explicitly by the root runner.

## Baseline

- Main suites from prior assessment: 418 tests, 412 passed, 6 failed; independent scripts: 31 total, 6 failing due to stale paths/version checks or unnecessary DB bootstrap.
- Production code has not yet been changed for this package.

## Progress

- Task 1: complete; isolated full run initially exposed a case-insensitive Storage namespace exclusion. Added reproducer, fixed exclusion, and verified all Documents scripts. Final root run is green.
- Task 2: complete; RED reproduced old 1209 -> 1000 truncation. GREEN: 9 Loans dashboard checks and 6 Panel checks, including real PDO SQLite aggregation, denies, Nowruz, exact decimal rendering and unknown data handling.
- Task 3: complete; 105 capabilities and explicit coverage of all extracted reference IDs. Inventory and matrix checks pass.

## Final verification and review

- `php tools/test.php --lint --report=build/test-results/foundation-verification.json`: 42 scripts, zero failing checks; 644 PHP files, zero syntax failures.
- One explicit skip: checking installed Documents storage policy in a snapshot with runtime storage excluded. Real temporary-storage protection tests pass.
- PowerShell wrapper: 14 scripts, zero failures for Panel plus project integrity checks.
- Independent read-only reviewer ran 23 targeted checks and found no material issues or required fixes. Optional unused `merchantGrade(float)` helpers remain as pre-existing cleanup, outside the functional change.
- No Git commit/worktree was created, no live data was changed and no deployment was performed. Release packaging and MySQL/UTC/browser/provider validation remain staging work.
