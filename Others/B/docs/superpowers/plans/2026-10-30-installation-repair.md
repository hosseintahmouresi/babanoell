# Installation Repair Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans for inline implementation. Steps use checkbox syntax.

**Goal:** Deliver four updater ZIPs that fill only missing service-auth keys on this installation without manual private-file edits.

**Architecture:** Finite encrypted capsules, bound to each service's existing private installation material, consumed locally by env loaders; private override persists across future code updates. Owner HTTP boundaries and all auth modes remain intact.

**Tech Stack:** PHP8.2+, Sodium Argon2id/XChaCha20-Poly1305, existing seven updaters, isolated MariaDB11.4.5 runner.

**Spec:** [Installation repair design](../specs/2026-10-30-installation-repair-design.md).

## Global constraints

- No plaintext production key/anchor in archives, logs, documents or browser output.
- No rewriting main private settings, user data, formulas, provider flags or auth policy.
- Protect `config/service-auth.local.php`; a conflicting/nonempty installation value wins.
- Generic source envelope empty; personalization only inside sanitized release snapshot.
- Preserve false/unavailable status for host-only work not verified.

## Review focus

- Runtime env precedence differs across all four loaders; test each in a fresh PHP process.
- A saved private override must survive ordinary later packages and absent capsules.
- Symlink, malformed overrides, simultaneous requests and unwritable config must not overwrite another file.
- Wrong installation or copied package must not provision a universal key.
- Packaging and nested test snapshots must exclude newly introduced private overrides.

## Task1: Private repair and env integration

Files: new four `src/Platform/InstallationRepair.php` and empty `installation-repair-envelope.json`; four `config/env.php`; four UpdateTool/ReleaseTransaction protection lists; three services' two SSO secret readers; `tools/testing/TestWorkspace.php`; `tests/installation-repair.php`; `tools/test.php`.

Interface: `InstallationRepair::resolve(string $root,string $service,array $local,string $effectiveSecret=''): array` returns `secret` and sanitized `status`; `seal(string $service,array $local,string $secret): array` used by build/test only. Fixed target and envelope paths, no arbitrary input path.

- [x] Write synthetic regression tests, run RED: missing4 implementations; then4 loader failures; then4 protection failures and generic build failure.
- [x] Implement capsule crypto, private persistence and loader precedence;54checksGREEN.
- [x] Test private-file protection, wrong-private-material/tampered/invalid capsules and no-secret outputs. Fresh loader runtime-empty case is set inside the child PHP process because Windows environment blocks do not reliably preserve empty variables.
- [x] Discovered SSO readers bypassing effective config, watched3SSO regressions fail, corrected6 readers;61checksGREEN and independent review confirmed both findings resolved.
- [x] Extended synthetic acceptance: missingSodium, disabledhardlinks, failedwrite-lock creation,3 simultaneous first requests/service and no temporary plaintext residue.69checksGREEN. Windows environment lacks WSL/Linux; POSIXpermissions and Unixsymlink behavior not claimed.

## Task2: Personalized package and release acceptance

Files: `tools/release-repair.php`; version/release notes four targets; final release report under docs.

Interface: builder reads explicit authorized project private configuration, validates one existing shared key/anchors, creates sanitized TestWorkspace, inserts only encrypted capsules there, invokes existing ReleaseBuilder and self-tests all four capsules. Output new immutable release directory with standard per-service ZIPs, manifest and hashes.

- [x] Build rc1 personalized ZIPs; all4 exact-private-material self-tests and all7 updater validators and decompressed-entry plaintext scans passed. Only encrypted capsules personalized; no main private config copied. Not yet delivered; final code review pending.
- [x] rc1 superseded after SSO fix. rc2 rebuilt with same4capsule self-tests,7updater validators and full entry scans passing. Full isolated runner started against rc2. Hosting rehearsal enhanced: preserveprivate override sentinel through actual updater, then replace only installed disposable capsule with synthetic fixture after checking candidate manifest; coldHTTP must persistkey, preservemainfile and acceptvalidHMAC. Actual supplied-material self-test separate; never connect real DB or use real key in local HTTP cluster.
- [x] Independent design and code reviews complete: SSO/P2test prerequisites resolved;69focusedchecks pass. Test label corrected to distinguish Panelpublicconfigured metadata from3ownerHMACchecks. No blocking production-code finding; Unixsymlink/unprivileged0600tests remain an explicit OS acceptance limitation.
- [x] Full rc2 run exited0:51scripts,670lintfiles,0failures;119hosting checks/68migrations;12SQLscenario checks. Current69focused tests independently rerun0failures after stronger per-worker response assertion. Fixed-copy hostingreport saved. Package nonpersonalized source comparison matched347files; aggregate bundle's4nestedZIPhashes verified.
- [x] Prior manual requirements audited in `docs/installation-repair-update.fa.md`; four affectedZIPs and bundle+shortreadme ready. No remote update applied. Hostmanagement question has no response; Cron/servermodules/PDF acceptance remain explicitly unresolved, not autoenabled or falselymarkedcomplete.

No Git repository exists; no commits/worktree are possible in this folder. Do not manufacture one for this task.
