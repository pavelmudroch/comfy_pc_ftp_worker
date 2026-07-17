---
id: 0008
slug: install-and-operate-the-stack-through-bin-commands
title: Install and Operate the Stack through Bin Commands
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0007
---

# Install and Operate the Stack through Bin Commands

Provide the documented `bin/` operator interface and systemd Quadlet deployment so a copied source tree or Git checkout can be installed, started, inspected, and stopped predictably.

## Tasks

1. [ ] Add disposable-host command acceptance tests
2. [ ] Implement shared command helpers and preflight
3. [ ] Implement image build and Quadlet reconciliation
4. [ ] Implement idempotent installation and startup
5. [ ] Implement stop, status, and logs commands

## Task details

### 1. Add disposable-host command acceptance tests

Specify command behavior in an Ubuntu 24.04 disposable VM or equivalent systemd environment.

Expected outcome:

- Tests cover `--help`, path-independent execution, Git and copied source, first install, repeat install, and common preflight failures.
- Test fixtures include unrelated Podman resources that must remain untouched.
- Commands are exercised non-interactively.

Validation:

- Acceptance tests fail on prompts, broad prune behavior, or current-directory assumptions.

### 2. Implement shared command helpers and preflight

Create small `bin/` entry points backed by private `deploy/lib/` helpers.

Expected outcome:

- `bin/check` and `bin/install --check` validate systemd, rootful Podman, NVIDIA CDI, ports, storage, configuration, image pins, and assets.
- Commands resolve repository root from their executable path.
- Concurrent installation is prevented by a filesystem lock.

Validation:

- Read-only checks do not create or mutate deployment state.
- Each failed prerequisite reports one actionable error and nonzero status.

### 3. Implement image build and Quadlet reconciliation

Add `bin/build` and application-owned system-level Quadlet definitions.

Expected outcome:

- Builds use cache and immutable source-derived tags.
- Every owned image, container, network, and unit has the application label.
- Quadlets define public binding, private network, mounts, GPU, health, and restart behavior.

Validation:

- Reconciliation updates changed definitions without touching unrelated resources.
- Generated units pass systemd verification and start the expected image tags.

### 4. Implement idempotent installation and startup

Make `sudo bin/install` and `bin/start` create/reconcile the complete environment.

Expected outcome:

- Missing host directories and example configuration are created without overwriting existing content.
- Migrations run before readiness.
- Install waits for component liveness and reports render readiness separately.
- Repeating install with unchanged source is safe.

Validation:

- First, repeat, and copied-source installations pass.
- Existing database, artifacts, models, logs, and configuration remain byte-for-byte intact where no migration is required.

### 5. Implement stop, status, and logs commands

Complete the stable operator interface.

Expected outcome:

- `bin/stop` performs graceful stack shutdown.
- `bin/status` summarizes units, containers, listeners, liveness, and readiness.
- `bin/logs` selects components and does not print environment secrets.

Validation:

- Commands work from outside the repository.
- Status reflects degraded components accurately.
- Stop preserves persistent state and honors the active-render grace period.

## References

- `.coderail/SPEC.md` — Requirements 30–38, Repository structure, and Installation.
