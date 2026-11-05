# Production Environment Alignment Plan

**Goal:** Align every live custom Babanoell service to `production` without breaking authentication, payments, or contract delivery.

**Architecture:** Change runtime environment settings on the hosted custom services only. Preserve database credentials, tokens, provider settings, and WordPress. Apply changes in dependency order, then verify the public health endpoints and login availability.

**Tech Stack:** PHP applications on shared hosting, service-specific `config/local.env.php`, DirectAdmin, browser health endpoints.

**Spec:** User request in this conversation: make all service environments consistent; production is the target because Finance is already production and the platform is active.

## Global Constraints

- Do not modify WordPress files, databases, or settings.
- Do not place credentials or secrets in release artifacts, logs, or this plan.
- Change only environment markers required for consistency; preserve all other runtime configuration.
- Do not enable provider transactions or authentication gates unless existing production settings demonstrate they are ready.
- Do not run test suites; use read-only health endpoints for post-change verification.

## Review Focus

- Identity production activation may fail closed or disable login if its auth environment and production gate are not configured.
- Partners production mode may send real contract OTP SMS instead of returning a test OTP.
- Finance production mode must remain active; changing it to staging could alter real financial workflows.
- Environment files are excluded from release ZIPs, so changes must use the live host configuration and survive later package updates.
- Every service must report healthy after the change; if a production gate is not ready, stop before changing that service and preserve access.

## Tasks

### Task 1: Inspect runtime configuration and production gates

- Identify the live configuration source and the environment marker for Panel, Identity, Loans, Documents, Partners, Finance, and Integrations.
- Inspect only the relevant non-secret settings; do not copy credentials or token values into local files or tool output.
- Confirm whether Identity can remain available in production with its current auth flags and whether Partners production SMS is configured.

### Task 2: Apply production environment markers

- Change `APP_ENV` to `production` for each service whose production prerequisites are already satisfied.
- Keep unrelated runtime settings unchanged.
- Preserve a reversible record of the prior environment labels without storing secrets.

### Task 3: Verify the live services

- Check the health endpoint for every custom service.
- Confirm all service and database dependencies report `ok` and all available environment fields report `production`.
- If a production gate blocks login or a dependent service, restore only the affected marker to its recorded prior value and report the exact blocker.
