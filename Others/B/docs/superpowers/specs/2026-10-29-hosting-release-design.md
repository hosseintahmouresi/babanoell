# Hosting release acceptance

The user authorized the next acceptance stage and requested updater-ready files whenever installation is supported. Preserve the existing seven PHP services and their owner databases. No redesign or provider feature is introduced.

## Approach and scope

Use reproducible sanitized release building plus actual updater and MariaDB rehearsal in owned temporary installations. This extends the previous local policy tests with deployment evidence. A remote staging rehearsal depends on a separate address/access supplied by the user; it cannot be inferred from local preview or production settings. Do not deploy to production or read installed secrets.

Alternatives considered: shipping the existing two archives alone omits five service dependencies; direct production deployment lacks staging evidence. The chosen approach ships seven separate service ZIPs and a host runbook, with concrete local acceptance and explicit remote conditions. This is an implementation choice within the user's instruction to proceed.

## Acceptance

- Each archive uses its service prefix and the manifest format accepted by that actual updater. No installed settings, runtime state, backups, vendor, test fixture or installer is included. SQL is allowed only for reviewed Integrations migrations.
- Build refuses reused output locations and exposes hashes and validation results. Rebuilding does not silently overwrite delivered artifacts.
- Actual migrations run for all database-owning services on separate disposable databases; second execution is empty.
- Actual ReleaseTransaction applies each archive to owned temporary code roots, preserves generated private settings/runtime sentinels, updates version metadata and supports the documented recovery state.
- Real loopback HTTP checks exercise installed health, authentication boundaries and inter-service communication using generated local credentials only. No external provider call is allowed; all service URLs are local and payout flags remain off.
- ZIP validation, files-after-apply hashes and protected-state preservation are required before delivery. Tests and exact limitations are recorded in Persian.
- Updater ZIPs target an existing installation. They do not replace the web installer for a blank host. All old migrations are included; required migration execution depends on the installed baseline.

## Delivery

Versioned individual ZIPs, a convenience bundle containing those ZIPs (not uploaded directly to an updater), checksums, machine-readable release/acceptance results and a Persian runbook. Production acceptance remains conditional on host PHP/modules, HTTPS, private storage denial, backups, actual owner/provider behavior and existing-case review.
