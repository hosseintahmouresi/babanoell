# Noel Foundation Package Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement this plan task-by-task in this session. The user authorized execution of the proposed first package.

**Goal:** Deliver a sourced parity matrix, an isolated repeatable test command, and accurate role-scoped dashboards.

**Architecture:** Keep all seven services. Aggregate request statistics inside Loans using its existing visibility filter; return a small response through a read-only API. Panel consumes and validates that response. Run tests from a sanitized temporary snapshot.

**Tech Stack:** PHP 8.3 CLI, PDO MySQL in deployment, PDO SQLite for isolated query tests, PowerShell wrapper; no new production library.

**Spec:** [Approved-scope design](../specs/2026-10-29-foundation-package-design.md)

## Global Constraints

- No installed configuration, live database, private file or provider mutation.
- Retain PHP and the seven-service boundary; Panel never queries a database.
- New endpoint uses `loans.requests.read` and the same visibility scope as request listing.
- Preserve existing order-value semantics across all statuses; explicitly label it as order value.
- Use UTC storage timestamps and a half-open Jalali month in Asia/Tehran.
- Unknown/incomplete data must never be shown as zero or a valid merchant grade.
- Git is unavailable in this copy: retain an implementation ledger and do not create a repository implicitly.

## Review Focus

1. More than 1000 visible cases and another user's cases: exact counts without leakage.
2. A deny scope must override own-record, membership and global allow scopes.
3. UTC instants immediately before/at Jalali month boundaries and Esfand/New Year.
4. Decimal Rial values, absent/malformed fields and service failure.
5. Test isolation must exclude installed secrets, reject unsafe roots and clean up only its own temporary snapshot.

## Task 1: Repeatable isolated test execution

**Files:** Create `tools/test.ps1`, `tools/test.php`, `tools/testing/TestWorkspace.php`, `tests/tooling.php`, `docs/testing.fa.md`; adjust stale tests under each service's `tests/`.

**Interfaces:** `TestWorkspace::create(string $projectRoot): self`, `root(): string`, `close(): void`; `php tools/test.php [--lint] [--service=<name>] [--report=<path>]`. PowerShell wrapper discovers PHP extensions without changing php.ini.

- [x] Write behavioral tests for copying allowed code, excluding local settings/storage/dumps, retaining required assets, and restricting cleanup to the owned snapshot.
- [x] Run `tests/tooling.php` and record the expected failure before implementation.
- [x] Implement snapshot and subprocess runner; eliminate DB bootstrap from the standalone access-policy test.
- [x] Correct outdated version/count assertions to validate contracts and migration uniqueness, not frozen historical releases. Repair sibling-service paths in standalone tests.
- [x] Build a valid hash manifest for the updater fixture and keep tamper/traversal rejection tests.
- [x] Run all existing core and independent test scripts in the snapshot; list every failure and resolve failures within this task's test-infrastructure scope.

## Task 2: Accurate scoped dashboard statistics

**Files:** Create Loans `src/Domain/DashboardPeriod.php`, `src/Service/DashboardService.php`, `tests/dashboard-summary.php`; modify `src/Repository/PdoLoanRepository.php` and `public/index.php`. Create Panel `src/Loans/DashboardSummary.php`, `tests/dashboard-summary.php`; modify both role modules.

**Interfaces:** `DashboardPeriod::current(DateTimeImmutable $now): array`; repository `dashboardSummary(?array $scope, string $fromUtc, string $toUtc): array`; `DashboardService::summary(Principal $principal, array $merchantIds = [], ?DateTimeImmutable $now = null): array`; `GET /api/v1/dashboard/summary`; Panel `DashboardSummary::load(LoansClient $client, string $bearer): array` and exact-money formatting helpers.

- [x] Write tests that exercise real SQL over 1205+ synthetic rows, own/membership/global/deny scopes, empty results, decimal values and bounded follow-up rows.
- [x] Write boundary tests with literal UTC expectations, including year rollover; run and observe missing behavior.
- [x] Implement aggregation with the repository's existing visibility SQL, parameterized dates and one bounded follow-up query.
- [x] Wire the permission-checked endpoint before generic request routes; no user-supplied identity or scope.
- [x] Test actual Panel role rendering using the real HTTP client with a fake transport: values above 1000, malformed response, unavailable service and no N+1 page requests.
- [x] Replace only dashboard computation/display paths; preserve the rest of each role module.
- [x] Run the complete suite and syntax validation; document endpoint/deployment order and monetary/calendar semantics.

## Task 3: Sourced feature parity matrix

**Files:** Create `tools/parity-inventory.php`, `docs/parity/feature-matrix.json`, `docs/parity/feature-matrix.fa.md`, `docs/parity/reference-inventory.json`, `docs/parity/README.fa.md`; add integrity checks to `tests/parity.php`.

**Interfaces:** Each matrix item has `id`, `area`, `capability`, `roles`, `legacy_evidence`, `current_evidence`, `status`, `priority`, `acceptance`. Inventory output includes baseline version and source hash plus extracted hooks/settings/menu symbols.

- [x] Extract actual shortcodes, AJAX hooks, admin routes and plan settings from the reference plugin; inspect their source and current equivalents.
- [x] Author granular matrix rows with stable IDs and acceptance criteria; explicitly distinguish static evidence from runtime acceptance.
- [x] Validate evidence paths, row IDs, status vocabulary and inventory regeneration; reject dangling evidence and silently omitted reference capabilities.
- [x] Publish the matrix and a first backlog ordered by user-visible dependency and risk.

## Final verification and review

- [x] Run root isolated suite and lint; inspect JSON counts and all failures/skips.
- [x] Review scope isolation, API access, month boundaries, money handling and frontend error behavior.
- [x] Have one independent reviewer examine the completed changes, as required by the inline execution skill; fix material findings and rerun affected checks.
- [x] Update the ledger and assessment with completed work and remaining runtime limitations; provide concise results and links.
