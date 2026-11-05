# Hosting release plan

Spec: [Hosting release acceptance](../specs/2026-10-29-hosting-release-design.md).

User authorized inline execution and updater-ready delivery. No Git repository exists; work in the current source folder, rehearse mutations only on owned temporary snapshots. Do not create a repository or use production settings.

## Task 1 — Repeatable release construction

- [x] Write failing package tests for production file selection, private exclusions, service-specific manifest formats, validation and refusal to overwrite output.
- [x] Implement tools/release.php and release helper using sanitized TestWorkspace snapshots, the actual service UpdateTool/PackageIntegrity and a unique release directory.
- [x] Produce all seven candidate packages with versions from source and no automatic changes to existing delivered archives.

Interfaces: release index identifies service, version, ZIP, manifest, hash and migration list. Identity uses readArchive; Integrations requires string hashes as well as common manifest validation. Other services use plan.

## Task 2 — Installed deployment rehearsal

- [x] Extend owned temporary testing utilities only as needed to configure an isolated instance without exposing credentials.
- [x] Apply all six database schemas, verify repeat migrations and use actual ReleaseTransaction for all seven packages.
- [x] Verify installed files, private state, version lock, failed migration recovery and tampered-package rejection.
- [x] Start actual local PHP services with generated configuration and only loopback service URLs. Check readiness/health, login/me, denied unauthenticated operations and actual owner handoff where supported.
- [x] Diagnose confirmed failures with a regression before any source fix. Bump changed service versions only when production behavior changes.

Interfaces: the rehearsal consumes the release index and immutable ZIP hashes from Task 1; no package replacement during validation. A failing package is rejected and a new candidate directory is built after a fix.

## Task 3 — Verification and delivery

- [x] Run project suites and syntax checks, release tests, real database/HTTP rehearsal and independent final review.
- [x] Write the host runbook, release results and clear migration/rollback/deployment order. Separate local acceptance from remote staging/provider acceptance.
- [x] Register final candidate ZIPs and convenience bundle, with a report linking every individual artifact. Do not claim full WordPress feature parity.
