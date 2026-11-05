# SDD ledger — plan: docs/superpowers/plans/2026-10-29-merchant-to-grant.md

- Authorization: user requested the next package after the foundation delivery.
- Baseline: previous root run 42 scripts, zero failures; 644 PHP syntax checks pass. No Git metadata in this local copy.
- Confirmed gaps: contract-context reads `mobile` while repository exposes `mobile_number`; grant route has no required-contract signature gate; merchant create form generates a different idempotency key on each POST.
- Ruling: preserve existing status workflow and provider boundaries; do not guess ICS24 report semantics. Model pending verification as a blocker with the proper bank action.
- Ruling: contract evidence is read through Partners and recorded by ID/revision/hash. This does not claim a distributed transaction across services.
- Task 1: complete. Scoped readiness, current identity proof, latest contract revision/hash, authorized mode conversion and grant CAS/evidence implemented. Archived cases without a grant do not claim completion.
- Task 2: complete. Shared role detail journey, progressive intake, payload-bound retry identity and birth-date preservation implemented. Read-only contract controls verified. Served assets are platform.js/platform.css; panel.* mirrors retain corresponding changes.
- Task 3: complete. Disposable MariaDB scenario applies all 26 migrations and passes 12 checks. Final project run: 45 scripts, zero failures; 654 PHP syntax checks, zero failures. One explicit installed-storage static skip; temporary storage protection tests pass independently.
- Database findings: normalized missing merchant_access_mode consistently; draft updates advance row_version, compare-and-set against workflow races, and roll back on audit failure. These SQL regressions were reproduced before fixes and now pass.
- Browser: synthetic fixture exercised wizard navigation, uncertain 503 retry, preserved birthday selection, mobile name layout and five-step journey. Actual browser widths varied with the host (390px earlier, 311px final); no claim of a full desktop device matrix.
- Independent final review: no concrete Critical/Important/Minor findings; readiness 26/26 and journey 12/12 also run by reviewer. Parent verified full suite independently.
- Delivery: versioned Loans 2.16.0 and Panel 2.23.0 (UI 2.14.0) ZIPs with regenerated manifests, verified by their actual UpdateTool::plan and PackageIntegrity validators. No apply/deploy executed.
- Parity: evidence added for nine related capabilities; statuses intentionally unchanged because local synthetic checks do not establish complete live-provider parity.
- Final result: [Persian delivery report](../../merchant-to-grant-result.fa.md). External owner/provider staging acceptance and distributed consistency remain explicit boundaries.
