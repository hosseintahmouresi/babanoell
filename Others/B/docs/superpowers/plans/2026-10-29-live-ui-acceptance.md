# Live UI acceptance and confirmed regressions

User authorized comprehensive browser testing using already authenticated Panel and WordPress tabs, and supplied local database exports for necessary investigation. Preserve sessions; do not ask for credentials already provided. No real financial execution, binding contract signature, permission expansion or provider message is inferred from generic testing authorization.

## Scope

- Inspect all visible super-admin navigation and relevant subpages in the authenticated shared browser; compare the shared WordPress admin when available.
- Use existing clearly marked test records and read-only views first. Keep personal data, passwords, tokens and database row contents out of reports.
- Record actual route/status, rendering failures and interaction evidence. Reproduce confirmed bugs locally before product fixes.
- Initial confirmed regressions: Panel logs a CSP violation for Renderer inline chat handler; mobile menu click finishes closed because platform.js registers two opposite toggle handlers.
- Test calculators/forms with synthetic input and no provider execution. Test role boundaries in local isolated fixtures; use live roles only where accounts and a safe test workflow are available.

## Task 1 — Browser inspection

Inventory Panel routes and subroutes, inspect errors and navigation behavior, verify calculator and existing case/contract views; inspect WordPress admin from its actual shared authenticated tab. Capture sanitized QA evidence.

## Task 2 — Confirmed fixes

Write behavioral RED regressions for broken menu interaction and CSP-safe script output. Consolidate the menu toggle and move chat behavior to the served external JS, preserving the strict CSP. Investigate other concrete failures revealed by Task 1; avoid speculative redesign. Validate desktop and mobile interactions with actual assets.

## Task 3 — Verification and delivery

Run appropriate service and project tests, independent review, and actual browser checks. Bump Panel/UI version and build a new immutable updater candidate using the established release tooling. Validate actual updater compatibility and report live versus local test boundaries. Keep prior archives immutable and do not deploy a new package silently.
