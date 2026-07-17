---
id: 0009
slug: upgrade-and-roll-back-without-losing-state
title: Upgrade and Roll Back without Losing State
status: open
created_at: 2026-07-17T07:51:56Z
updated_at: 2026-07-17T07:51:56Z
dependencies: 0008
---

# Upgrade and Roll Back without Losing State

Extend the operator workflow with safe upgrades, backups, ownership-scoped cleanup, and documented rollback while preserving active and persistent application state.

## Tasks

1. [ ] Add upgrade and rollback failure-path tests
2. [ ] Implement source identity and immutable release selection
3. [ ] Implement guarded upgrade with backup and migration
4. [ ] Implement rollback and restore workflow
5. [ ] Implement ownership-scoped retention and cleanup

## Task details

### 1. Add upgrade and rollback failure-path tests

Exercise upgrades against populated persistent state and injected failures.

Expected outcome:

- Tests cover compatible and non-compatible migrations, build failure, backup failure, readiness failure, active render, rollback, and copied source without Git.
- Unrelated Podman resources and user files are included as preservation assertions.

Validation:

- Every failure leaves either the old release healthy or a clear recoverable stopped state.
- No test permits silent data loss.

### 2. Implement source identity and immutable release selection

Identify builds by Git commit or deterministic source-content digest.

Expected outcome:

- Application image tags are immutable and traceable to source.
- The current and previous release identities are persisted outside containers.
- Unchanged source reuses build cache without selecting a stale image.

Validation:

- Git and copied-source builds produce stable identities.
- A source change changes release identity.

### 3. Implement guarded upgrade with backup and migration

Add `bin/install --upgrade` orchestration.

Expected outcome:

- Upgrade validates first, stops new claims, waits for the grace period, backs up SQLite, builds, migrates, reconciles units, and waits for health.
- Failed backup or migration prevents activation of the new release.
- Persistent directories and configuration are never replaced.

Validation:

- Populated-state upgrade tests preserve jobs, projects, artifacts, models, workflows, logs, and settings.
- Interrupted upgrade can be resumed safely.

### 4. Implement rollback and restore workflow

Provide a documented operator path back to the previous image and matching database.

Expected outcome:

- Backward-compatible rollback reselects the previous immutable images.
- Incompatible rollback requires explicit restoration of the matching automatic backup.
- Rollback never silently applies an old binary to an incompatible schema.

Validation:

- Both rollback modes return the stack to healthy state in acceptance tests.
- Artifact references remain valid after restore.

### 5. Implement ownership-scoped retention and cleanup

Remove only obsolete resources owned by this application.

Expected outcome:

- Cleanup selects by exact application labels and preserves the current/previous releases.
- No broad Podman prune command is used.
- Backup and log retention are bounded and configurable without deleting active data.

Validation:

- Unrelated containers, images, networks, volumes, files, and worktree content survive cleanup.
- Dry-run output identifies every candidate before deletion.

## References

- `.coderail/SPEC.md` — Installation, upgrade, rollback, persistence, and cleanup requirements.
