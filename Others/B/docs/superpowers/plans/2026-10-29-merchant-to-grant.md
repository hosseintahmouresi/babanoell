# Merchant-to-Grant Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to execute inline. The user authorized completion of the next package.

**Goal:** Close confirmed handoff gaps and make the merchant-to-grant path understandable, permission checked and reproducibly tested.

**Architecture:** Loans evaluates frozen rules and fetches readiness from owner APIs. Panel renders a shared case journey. A disposable local database exercises actual SQL without installed data.

**Tech Stack:** Existing PHP services, PDO, HTML/CSS and progressive JavaScript; optional disposable MariaDB Windows ZIP runtime for integration tests.

**Spec:** [Stage-two design](../specs/2026-10-29-merchant-to-grant-design.md)

## Global Constraints

- Preserve all seven services and their database ownership.
- No copied production config, live data, provider execution or deployment.
- Readiness is authenticated, scoped, read-only and fail-closed for unknown prerequisites.
- Contract status, subject, kind, revision and frozen mode are checked; inactive requirements are respected.
- No guessed provider success status or fabricated credit score.
- Tests run in the existing isolated runner; integration database lifecycle uses an owned temporary directory and loopback.

## Review Focus

- Signed old revision with a newer pending/cancelled revision.
- Wrong subject, malformed owner response, unavailable services and explicit permission denial.
- Merchant retry, invalid CSRF and unexpected API failure without lost operation identity.
- Concurrent local record change after readiness inspection.
- Keyboard/mobile operation, escaping case data and usable non-JavaScript fallbacks.

## Task 1 — Prerequisites and contract handoff

**Files:** Loans Domain `CaseReadiness.php`, Service `CaseReadinessService.php`, `ContractContext.php`, HTTP `PartnersClient.php`, `public/index.php`, repository grant checks; tests `case-readiness.php`.

**Interfaces:** `CaseReadiness::evaluate(array $loan, ?array $documents, ?array $contracts): array`; service loads owner responses. Public read-only `/api/v1/requests/{id}/readiness`. ContractContext produces canonical frozen-policy context.

- [x] Write failing behavioral tests for required/disabled contracts, latest revision, wrong subject, missing/malformed owners and mobile mapping.
- [x] Implement policy and owner-client reads, expose scoped endpoint, and use readiness in grant.
- [x] Preserve existing grant request metadata while adding server-generated evidence; guard expected row version at the SQL update.
- [x] Run tests and record remaining external-transaction limitations.

## Task 2 — Case journey and merchant intake

**Files:** Panel Loans `CaseJourney.php`, support operation-key helper, role detail modules, `LoansModule.php`, Bank detail, `panel.js`, `panel.css`, tests `case-journey.php`.

**Interfaces:** Shared renderer consumes the readiness API and maps trusted action codes to role-specific paths; no server permissions originate in browser data.

- [x] Reproduce missing contract link/progress and retry key behavior in rendering tests.
- [x] Add compact phase strip, explicit blockers and safe next actions with unknown/error states.
- [x] Add progressively enhanced intake steps and preserve operation key across retry; keep draft/non-JS submission usable.
- [x] Verify HTML and responsive/keyboard behavior in a local fixture page using actual renderer/assets.

## Task 3 — Disposable database scenario and delivery

**Files:** Integration tooling/fixtures under `tools/testing/` and `tests/integration/`; stage report; parity catalog evidence updates.

- [x] Initialize a temporary loopback database following official MariaDB ZIP documentation; no Windows service installation.
- [x] Exercise actual migrations and repository/services through a synthetic merchant-to-grant scenario, including blocked and repeated grant cases.
- [x] Run all existing/new isolated tests and syntax checks; review the complete change independently.
- [x] Update matrix evidence without marking real provider or production behavior as accepted; publish the report and repeatable commands.
