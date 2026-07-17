---
id: 0002
slug: upgrade-existing-data-with-versioned-migrations
title: Upgrade Existing Data with Versioned Migrations
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0001
---

# Upgrade Existing Data with Versioned Migrations

Replace request-time schema creation and scattered DDL with ordered SQLite migrations that can safely adopt an existing installation without losing jobs, events, projects, settings, or artifact references.

## Tasks

1. [ ] Add legacy database migration fixtures
2. [ ] Implement the migration runner and schema versioning
3. [ ] Migrate the current schema and command queues
4. [ ] Remove runtime DDL from application paths
5. [ ] Add migration backup and failure readiness behavior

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

## References

- `.coderail/SPEC.md` — Data model and migration requirements 20–23.
