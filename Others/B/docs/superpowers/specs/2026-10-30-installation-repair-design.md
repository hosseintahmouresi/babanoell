# Installation-specific service authentication repair

## Intent and authorization

The user installed Loans 2.16.2 but has performed none of the previously requested manual hosting steps. They ask us to resolve those and deliver updater packages. Preserve the seven-service PHP architecture, installed data and all unrelated settings. Implementation choices are delegated; financial/provider operations are outside this configuration repair.

## Existing facts

Panel reported configured=false and loan contracts503. Earlier signed probes found empty keys in Loans/Documents/Finance; Identity/Partners/Integrations have one existing key. Local private configuration supplied by the user contains installation anchors; earlier local-only alignment filled four empty shared keys. ZIPs intentionally exclude private configuration/storage. PHP env loaders differ: Panel uses a returned array, Loans/Documents local globals, Finance getenv.

## Approaches considered

1. Put the plaintext shared key or entire private config into product ZIPs: reject; exposes secrets and could replace newer host settings.
2. Add network bootstrap/admin export endpoints to Identity and every owner: possible but creates a broader permanent secret-transfer surface and needs changes in already-correct services.
3. Selected engineering approach: finite installation-bound encrypted repair capsule in each of the four affected updater packages. Existing private installation material decrypts only that service's capsule. No new API or database access across services. An empty shared key is filled in a separate private override; existing nonempty host configuration wins.

## Behavior and boundaries

- Four targets: Loans, Documents, Finance, Panel. Existing key comes from supplied Identity settings, checked against other nonempty local keys. Do not rotate it, log it or place it in plaintext archives.
- Capsule plaintext contains only the shared key and fixed repair schema/service identity. Use Sodium XChaCha20-Poly1305 authenticated encryption; random24byte nonce, random16byte salt; Argon2id interactive KDF. AAD binds schema, service and context. No private material fingerprint permitting cheap offline password checks is published.
- Binding material: Panel's existing session encryption key; others their own database password plus service/database/user context. Require >=16-byte anchor and reject known placeholder strings at build time. A capsule remains a sensitive installation artifact; length/placeholder checks do not prove entropy, uniqueness or strength. Matching private material/context can decrypt the same capsule even on another installation. Never print anchors or publish a fast anchor fingerprint.
- At env load, a nonblank effective key wins. Otherwise parse fixed private `config/service-auth.local.php` as bounded JSON data after a fixed PHPexit guard (never require/execute it); otherwise decrypt the finite package JSON capsule with the supplied host's private material. Persist only the new key and provenance into that fixed file through a private0600 temporary file, flushed/closed before hardlink atomic no-clobber publication under a lock. Apply umask/chmod before plaintext writes; verify POSIX permission bits, with Windows retaining its host ACL behavior. Main private config is byte-for-byte untouched. If private material differs, missing Sodium, malformed/tampered capsule, symlink, unwritable directory or conflicting override: leave configuration unchanged; fail closed with a sanitized status. Do not suppress unrelated application startup errors.
- Preserve service auth mode, DB credentials, session/token keys, environment/provider flags. No env-wide overlay. No generating a fallback universal secret, disabling TLS/HMAC, or unauthenticated repair route.
- Protect the override and temporary variants in all four updaters/ReleaseTransaction or snapshot copying as applicable. Normal package builder must never select private files. Generic source envelope is empty `src/Platform/installation-repair-envelope.json`; populated envelopes require the builder's explicit personalization flag. Personalized capsules are generated only in a sanitized build snapshot, after explicitly reading authorized local configuration. Self-test private output is confined to that workspace's disposable probe tree, never to production source or archive files.
- On the first request after successful update, repair takes effect. The update request itself can still be using old loaded classes. No runtime shared-key exposure in status/browser/audit.
- Existing formulas, migrations, plans and customers unchanged. Later upgrades preserve the private override even after the capsule is no longer shipped.

## Broader manual-step audit

Classify prior guidance into code/config repair, already-installed runtime prerequisite, host-only operation, or acceptance exercise. Cron, server PHP extensions, webserver roots/rules and actual backup restore cannot be guaranteed by file deployment alone. Ask whether authenticated hosting management is available while proceeding independently. PDF dependency availability and SLA scheduling remain separately reported until verified; do not silently substitute traffic-driven scheduling for Cron or activate real providers/payments.

## Acceptance

Synthetic tests for all four loaders: empty-key repair; main file unchanged; unrelated settings/provider flags unchanged; later reload works after capsule removed; existing current/runtime keys win; wrong service/anchor/tampering/invalid format does not create override; no symlink overwrites; malformed override conflicts do not get replaced; no plaintext secret/anchor in capsule/ZIP; override excluded/protected. Real installation self-test decrypts capsules against supplied private material without connecting to user DB or printing it. Existing full runner and actual seven-updater/MariaDB rehearsal must pass on the final packages. Report tested local vs host-only evidence distinctly.

## Sources

- [PHP Sodium Argon2 KDF](https://www.php.net/manual/en/function.sodium-crypto-pwhash.php)
- [PHP authenticated XChaCha20-Poly1305](https://www.php.net/manual/en/function.sodium-crypto-aead-xchacha20poly1305-ietf-encrypt.php)
