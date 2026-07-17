---
id: 0003
slug: preserve-job-lifecycle-through-modular-services
title: Preserve Job Lifecycle through Modular Services
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0002
---

# Preserve Job Lifecycle through Modular Services

Move job behavior behind focused PHP modules while preserving browser-visible creation, editing, queueing, rerun, cancellation, deletion, retention, and artifact behavior.

## Tasks

1. [ ] Add job lifecycle integration coverage
2. [ ] Implement shared job settings and state transition modules
3. [ ] Extract job repository and transactional claim logic
4. [ ] Extract artifact storage and retention behavior
5. [ ] Route browser and worker actions through the job service

## Task details

### 1. Add job lifecycle integration coverage

Describe current supported behavior against temporary SQLite and filesystem state.

Expected outcome:

- Tests cover single and 40-item batch creation, partial batch failure, pending edits, rerun, claim, progress, cancellation races, upload, deletion, and clear-finished.
- Tests assert reference-aware cleanup and terminal-state safety.
- API response compatibility is recorded.

Validation:

- A late progress update or result upload cannot revive a cancelled job.
- Two concurrent claims cannot receive the same job.
- Shared inputs survive until their final referencing job is removed.

### 2. Implement shared job settings and state transition modules

Centralize all render-setting normalization and legal state transitions.

Expected outcome:

- Single create, batch create, pending update, and rerun use one normalization contract.
- The state module implements the lifecycle specified in `SPEC.md`.
- Invalid settings and transitions return stable error codes.

Validation:

- Boundary and malformed setting tests pass.
- Every allowed and rejected state transition has table-driven coverage.

### 3. Extract job repository and transactional claim logic

Place job SQL and row mapping behind a repository used by the job service.

Expected outcome:

- Atomic claim semantics are explicit and isolated.
- Repository methods use bounded transactions and parameterized SQL.
- Handlers do not contain job SQL.

Validation:

- Concurrent claim and busy-database tests pass.
- Repository contract tests cover missing, stale, and terminal jobs.

### 4. Extract artifact storage and retention behavior

Centralize safe upload, stream, output, diagnostic, and cleanup operations.

Expected outcome:

- Storage roots and generated names cannot escape configured directories.
- MIME, extension, and size checks are applied consistently.
- Deletion and retention remove only unreferenced files.

Validation:

- Traversal, symlink, malformed upload, shared-reference, and retention-boundary tests pass.
- Failed cleanup is surfaced with a useful error or log entry.

### 5. Route browser and worker actions through the job service

Reduce existing action handlers to request parsing, service calls, and response mapping.

Expected outcome:

- Supported API and UI job flows preserve their current behavior.
- Domain errors map to stable JSON codes and appropriate HTTP status.
- Duplicate validation, SQL, and file mutation are removed from handlers.

Validation:

- Full lifecycle integration tests pass through HTTP entry points.
- Existing browser polling can consume the resulting response shapes.

## References

- `.coderail/SPEC.md` — Requirements 1, 10–14, 25 and application boundaries.
