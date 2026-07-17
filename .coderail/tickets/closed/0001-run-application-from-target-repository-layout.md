---
id: 0001
slug: run-application-from-target-repository-layout
title: Run Application from Target Repository Layout
status: closed
created_at: 2026-07-17T07:51:47Z
updated_at: 2026-07-17T09:14:50Z
dependencies: 
close_reason: done
---

# Run Application from Target Repository Layout

Reorganize the current monolith into the specified `www/`, `web/`, `render-worker/`, `projects/`, `containers/`, `deploy/`, and `tests/` boundaries while keeping the existing application runnable. Establish dependency and test foundations that later tickets can extend.

## Tasks

1. [ ] Add characterization and structure tests
2. [ ] Establish PHP and Python module bootstraps
3. [ ] Move runtime code and assets into owned directories
4. [ ] Add typed configuration and dependency manifests
5. [ ] Implement the CPU-only test entry point

## Task details

### 1. Add characterization and structure tests

Capture the current boot behavior and enforce the target directory ownership rules before moving code.

Expected outcome:

- Tests cover PHP bootstrap, key browser/API entry points, Python worker import, and project/workflow JSON loading.
- A structure check rejects non-public application or runtime-state files under `www/`.
- Existing behavior has a baseline against which moves can be reviewed.

Validation:

- Characterization tests pass against the pre-move behavior.
- The structure check fails for a deliberately misplaced configuration fixture.
- All tracked workflow and project JSON files parse successfully.

### 2. Establish PHP and Python module bootstraps

Create stable bootstraps for non-public PHP modules and the importable `render_worker` Python package.

Expected outcome:

- Public PHP entry points load application code from `web/src/`.
- Worker startup imports from `render-worker/src/render_worker/`.
- Bootstraps resolve paths from their own location, not the caller's working directory.

Validation:

- PHP entry points boot from the repository root and another working directory.
- Python package imports without executing the polling loop.
- Missing required bootstrap files produce explicit startup errors.

### 3. Move runtime code and assets into owned directories

Move public files, non-public PHP code, worker code, project definitions, and workflow templates into the target boundaries without speculative refactoring.

Expected outcome:

- `www/` is the only document root and contains only public entry points/assets.
- PHP implementation resides under `web/`; Python implementation resides under `render-worker/`.
- Shared project contracts and workflow templates reside under `projects/`.
- Existing job UI and worker launch behavior continue through the new paths.

Validation:

- Characterization tests pass from the new locations.
- No production path references removed root-level source locations.
- A local PHP server using `www/` as document root serves the application.

### 4. Add typed configuration and dependency manifests

Centralize environment parsing and pin the worker's Python dependencies.

Expected outcome:

- PHP and Python configuration modules validate required values and types.
- Missing required settings fail startup instead of selecting deployment-specific defaults.
- Direct and transitive Python dependencies are recorded in committed input and lock files.

Validation:

- Tests cover valid, missing, malformed, and boundary configuration values.
- A clean environment can install the locked Python dependencies.
- No production URL, username, token, or Windows-specific path remains a hidden default.

### 5. Implement the CPU-only test entry point

Provide one shell entry point for all tests that can run without the production GPU environment.

Expected outcome:

- `bin/test` runs PHP, Python, JSON, structure, and local HTTP/protocol tests on conventional Linux.
- The command requires no GPU, NVIDIA software, Podman, root access, models, internet access, or real ComfyUI.
- Tests use isolated temporary state and fake external services.
- `.coderail/test.map` maps PHP, Python, project/workflow, and structure changes to targeted commands.
- The command works from any current directory and cleans temporary state on success or failure.

Validation:

- `cr ticket validate` accepts the ticket set.
- `bin/test` exits successfully on a CPU-only Linux host.
- Tests fail rather than silently skip when a required default-suite dependency is missing.

## References

- `.coderail/SPEC.md` — Repository structure, application boundaries, and testing decisions.
