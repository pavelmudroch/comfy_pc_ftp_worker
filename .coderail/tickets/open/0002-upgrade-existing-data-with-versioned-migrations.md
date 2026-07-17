---
id: 0002
slug: upgrade-existing-data-with-versioned-migrations
title: Upgrade Existing Data with Versioned Migrations
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T09:35:04Z
dependencies: 0001
---

# Upgrade Existing Data with Versioned Migrations

Replace request-time schema creation and scattered DDL with ordered SQLite migrations that can safely adopt an existing installation without losing jobs, events, projects, settings, or artifact references.

## Tasks

1. [x] Add legacy database migration fixtures
2. [x] Implement the migration runner and schema versioning
3. [x] Migrate the current schema and command queues
4. [x] Remove runtime DDL from application paths
5. [x] Add migration backup and failure readiness behavior
6. [x] Return stable migration-not-ready responses from all migration-dependent public endpoints
7. [ ] Preserve UTC timestamps for database-backed worker commands

## Task details

### 1. Add legacy database migration fixtures

Create representative databases for a fresh install and the current production-shaped schema.

Expected outcome:

- Fixtures include jobs in every lifecycle state, events, projects, worker data, settings, and shared file references.
- Tests assert exact preservation requirements before implementation.
- Repeat and interrupted migration scenarios are represented.

Validation:

- Fixture setup is deterministic.
- Tests fail when a job, event, project, setting, or artifact reference is dropped.

### 2. Implement the migration runner and schema versioning

Add one database bootstrap responsible for PDO configuration, migration discovery, locking, and version recording.

Expected outcome:

- Migrations execute in deterministic numeric order.
- Applied versions are recorded once.
- SQLite uses WAL mode and a bounded busy timeout.
- Concurrent migration attempts cannot both mutate the schema.

Validation:

- Fresh, repeat, out-of-order, unknown-version, and concurrent-run tests pass.
- Transactional migration failure leaves no applied version marker.

### 3. Migrate the current schema and command queues

Represent the current schema as migrations and replace file-based worker command/restart queues with transactional database records.

Expected outcome:

- Existing application data upgrades in place.
- Worker commands cannot be lost through unlocked file read-modify-write races.
- Legacy user/token/ownership data remains available for rollback but is not prematurely removed.

Validation:

- Legacy fixtures preserve all required records and relationships.
- Concurrent command enqueue/consume tests do not lose or duplicate commands.

### 4. Remove runtime DDL from application paths

Delete duplicated `CREATE TABLE` and swallowed `ALTER TABLE` behavior from request and helper code.

Expected outcome:

- Only the migration subsystem owns schema changes.
- Web and worker requests fail readiness clearly when migrations are pending or failed.
- Runtime requests never need DDL permissions after startup.

Validation:

- Source checks find no schema-changing SQL outside migrations and migration tests.
- Requests against an outdated schema return a stable not-ready response.

### 5. Add migration backup and failure readiness behavior

Provide a reusable pre-migration backup operation for non-additive changes and expose migration health.

Expected outcome:

- Non-additive migrations require a timestamped SQLite backup in persistent storage.
- Backup creation failure prevents migration.
- Failed or pending migrations prevent render readiness.

Validation:

- Backup, restore, backup-failure, and failed-migration integration tests pass.
- Restored fixtures retain referenced artifacts and return to the original schema state.

### 6. Return stable migration-not-ready responses from all migration-dependent public endpoints

Finding:

- `DatabaseNotReadyException` is converted to the stable `database_not_ready` response only inside the API dispatcher. A pending or failed schema can therefore make `download_worker.php` fail with an unhandled exception, make `security.php` render an empty token list after its helper swallows the exception, and make the login pages report a generic login failure. API actions that do not open the database, such as `me`, can return success while the schema is pending.

Expected outcome:

- Every public endpoint that depends on migration-managed state reports the same explicit not-ready condition until migrations have completed successfully.
- No endpoint treats unavailable migration-managed state as an empty successful result or an unrelated application error.

Validation:

- With both pending and failed migration fixtures, verify API, worker-control, worker-download, security-token, and login flows expose a stable not-ready response and do not issue tokens or mutate state.
- After migrations complete, verify those flows retain their existing successful behavior.

### 7. Preserve UTC timestamps for database-backed worker commands

Finding:

- SQLite stores `comfy_worker_commands.created_at` with `datetime('now')`, which is UTC without an offset. `DatabaseCommandQueue::publicCommand()` passes that value to `strtotime()` without a timezone and then emits it with `gmdate()`. On a host whose PHP `date.timezone` is not UTC, both `created_ts` and `created_at` are shifted by the host offset, unlike the former file queue which used `time()` and `gmdate()` directly.

Expected outcome:

- Command and restart request payloads serialize `created_ts` and `created_at` from the actual SQLite UTC creation time regardless of PHP's configured timezone.
- The existing command request response shape remains compatible.

Validation:

- Under a non-UTC PHP timezone, enqueue a command and assert its response timestamp and epoch match the UTC `created_at` value stored in SQLite.
- Confirm restart and ordinary worker-command responses retain their timestamp values in UTC.

## References

- `.coderail/SPEC.md` — Data model and migration requirements 20–23.
