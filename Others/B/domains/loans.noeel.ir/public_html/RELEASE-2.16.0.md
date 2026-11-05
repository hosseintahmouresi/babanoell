# Loans 2.16.0 — merchant-to-grant readiness

- Add scoped read-only case readiness and enforce document, current verification and latest required signed-contract evidence before grant.
- Preserve authorized contract-mode reissues; resolve contract mobile from `mobile_number`.
- Bind grant to the inspected row version and record server evidence in the local grant transaction.
- Make draft updates advance row version, reject concurrent workflow changes, and roll back if the audit write fails.
- Normalize the default merchant plan access mode consistently for persisted plans.

No new migration. Requires all existing migrations, Documents and Partners owner APIs. Deploy to staging before Panel 2.23.0. Existing verification flags without current identity proof require operational review. Synthetic providers and owner responses were used in local tests; no live-provider acceptance or deployment is implied.

Validation: 45 isolated test scripts, 654 PHP syntax checks; 12 checks on disposable MariaDB 11.4.5 with all 26 Loans migrations. Readiness policy: 26 checks. See the project merchant-to-grant report for boundaries and rollout steps.
