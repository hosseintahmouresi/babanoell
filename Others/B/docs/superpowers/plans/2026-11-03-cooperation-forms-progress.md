# Cooperation form parity — execution ledger

## Scope and decisions

- User authorized next implementation stage after role workflow deployment. Close COOP-004/005 capabilities using actual reference WordPress form editor and local source, while retaining seven-service ownership. Do not change reference WordPress settings or any customer/financial record.
- Live reference editor read successfully: two editable option groups and 30 individual/legal/common/profile/document fields. Existing Panel has six hard-coded inputs. Reference only exposes visibility for files; new service can consistently enforce visibility for scalar fields too.
- Partners owns append-only form definitions/revisions and snapshots definition into new request data. Existing requests and removed option values remain untouched/readable. Defaults preserve prior service's name requirement; other reference controls become configurable, rather than silently imposing new requirements on old records.
- Admin/super_admin may publish definition; existing cooperation operators may not change site-wide form policy. Reader/create permissions expose only non-secret form definition. Optimistic revision rejects concurrent admin overwrites.
- Documents remains private file owner. Reference file types map to cooperation_* document catalog, with existing identity/license/contract types retained. Required documents are collected after profile registration and checked before review/approval; approved transition requires actual approved evidence. This staged protocol follows current independent owners, rather than storing file URLs in Partners.
- Panel renders individual/legal form and settings from authoritative definition, escapes metadata/values, preserves input errors and historical values. Core person/company identity remains structurally required. Hidden fields cannot be injected through API; definition supplied by client cannot override server snapshot.
- Maintain compatibility aliases full_name/trade_name/mobile/national_code/activity for current contracts/merchant creation and old client payloads. No guessed backfill of old data. No provider dispatch, OTP, signature, grant or payment needed for this stage.

## Tasks

1. Reference inspection and catalog mapping: complete (read-only; WordPress settings unchanged).
2. Complete: domain policy and append-only settings migration/repository, server validation/snapshot/revision/idempotency.
3. Complete: cooperation document policy/completion and workflow guards through actual Documents owner.
4. Complete: Panel settings/create/detail UI with individual/legal switch, field-level rules and operation retry protection.
5. Complete: focused and actual-owner SQL/HTTP/browser checks, parity evidence, versioned updater release and authorized native deployment after backup.

## Current implementation checkpoint

- Domain30fieldcatalog/legacyaliases/boundedoptions/requiredvisibility/snapshotpolicy implemented,17focusedchecksGREEN. Settings append-onlyrevisiontable and optimistic publication migration202611030001 (first table row preserves old name-only requirement), site admin publication only, API server snapshots and creation idempotency fingerprint; caller cannot forge applicant or definition.
- Documents added11reference cooperation types (existing identity/license/contract kept), owner-supplied visibility checked before IO and actual completion API. Required proof gates review and approved status; unavailable owner is503.6focusedpolicychecksGREEN.
- Panel dynamic individual/legal fields,30-mode admineditor, options, field errors, session-bound operation keys, frozen historical detail and document options implemented.8focusedviewchecksGREEN. No JS/CSS changes required; field mode select makes hidden/optional/required unambiguous.
- Initial actual seven-owner scenario (tests/integration/role-workflow.php --scenario=cooperation-form) passed59checks in build/test-results/cooperation-forms.json:9real Identity roles, adminCAS, data/option snapshots, forged field/owner denial, multipart evidence, missing/pending/outage guards, actual document approval+cooperationapproval, Panel editor and both request types/error retention. Added2historicaldetail checks after run; next run must include these.
- Existing role-workflow117 default remains independent; alternate scenario reuses only owned environment setup and gets separate report. No production deployment or live configuration change yet. Need register new scenario in runner, add further settings audit rollback/real Panel save checks, then versions/newrelease/fullsuite/browser/deploy/report.

## Release checkpoint — 10:37 UTC

- Expanded actual cooperation scenario now passes 72 checks, including actual Panel publication/create/error/detail, audit failure rollback and retry. Shared cross-service test passes45 checks; focused tests Partners17/Documents6/Panel8 passed.
- Immutable rc1 contains Partners1.10.0(75entries), Documents1.21.0(84), Panel2.24.0/UI2.15.0(74); all7native validators passed. Package selection excludes tests, runtime, private settings and vendor. Aggregate3ZIP952384bytes/SHAe7198dbc7ac46d7d44fc83ac258df76775df9b9c4d2c7c637da8305fdb3b26a6; nested hashes verified.
- Full61-script run in progress. Original role117 passes and SQL12passes. Two old test assertions needed maintenance: Partners migration count7→8 plus expected version202611030001; cache legacy2.15 guard is conditional when current version differs. Both targeted reruns pass; no packaged code changed. Preserve first full report and record corrected reruns before final acceptance. COOP004/005 matrix regenerated with scoped verified_local evidence; parity3checks pass.
- Fresh native DA backup /home/noeelir/backups/backup-Nov-03-2026-2.tar.gz,151.7MiB,600,parent700,HEAD200/lastModified10:32:05UTC. No restore or independent stream verification performed. Documents updater authenticates, candidate84files/0pendingmigrations valid; not applied yet. No stage settings/customer data writes on production.

## Environment

- No AGENTS.md found, no Git metadata. Use current authorized workspace and owned isolated test runtimes; never installed configuration/storage as test fixtures.
- Existing role runtime can host a separate cooperation scenario with actual Identity/Partners/Documents services and generated accounts. Native browser Panel45702..., WordPress7b949..., DA58d..., updaterb964... authenticated as available; admin credentials only in browser, never persisted.

## Final completion — 2026-11-03

- rc1 superseded by immutable rc2 after fixing ReleaseBuilder's old blanket no-new-migration claim. Manifest now declares included migrations and directs only pending versions to run. Added tooling regression; no service business logic changed after rc1. Full suite rerun on rc2 passed61scripts/688lint/0fail; roles117/cooperation72/updater103/69migrations allGREEN,2realPDFdownloads. Reports preserve first-run2staleassertionfailures separately; final report cooperation-forms-verified.json is a fresh complete run, not a merged result. Deleted unused rerun helper.
- Final rc2 aggregate952401bytes/SHA537ca018c8ab037b6459553ca52858028e39722cb80c531b6c43db4f8613c9e3,3nestedhasheschecked. All230selectedsourcefiles match final3archives plus3manifests. Final helpers and QA store no production credentials.
- Native Documents84files/0migrations, Partners75/1migration, Panel74/0migrations all explicit success. Docs rc1 had been applied earlier; rc2 was then installed to synchronize final manifest. Partnersrc1 was previewed only, never applied. Final versionsDocs1.21.0/Partners1.10.0/Panel2.24.0/UI2.15.0.
- Live settings editor30fields and2groups; unchanged-value publication1→2 succeeded and allvaluescomparedidentical. Authenticated GET settings/individual/legal/existingdetail200, type-specificfields and3legacydocoptions correct. Production customer/payment/OTP/signature data untouched; WP settings unchanged/unimported.
- Live7health200,5HMACmetadata200,4retiredinstaller403; all4privateoverrides600,PDFvendorpresent,solemanaged*/5Cron and SLA11:10:04UTC success. Backup2mode600,parent700,151.7MiB; no restore claim.
- DOM desktop1440/twocolumn/nohorizontaloverflow andmobile390/onecolumn/329pxfields verified. Integrated browser screenshots after viewport changes are inconsistent with current DOM; do not deliver diagnostic screenshots as visual acceptance evidence. A paused requestAnimationFrame screenshot was cancelled by navigation; no host mutation or outstanding browser action remains. Final page restored to settings and viewport1440.
- Final report docs/cooperation-forms-result.fa.md; old host/role reports point to it, testing guide and COOP004/005 matrix updated. Remaining3explicitgaps MARKET004/PAY006/REPORT005; next proposedstage marketfilters, not started.
