---
id: 0007
slug: run-the-complete-three-container-render-stack
title: Run the Complete Three-Container Render Stack
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0006
---

# Run the Complete Three-Container Render Stack

Package and run the web, render-worker, and ComfyUI components as an isolated Podman stack with pinned dependencies, persistent data, GPU access, health checks, and render readiness.

## Tasks

1. [ ] Add container and persistence smoke tests
2. [ ] Build the shared application image
3. [ ] Build the pinned ComfyUI image and asset contract
4. [ ] Connect the private network, GPU, and persistent storage
5. [ ] Implement component health, readiness, logging, and shutdown

## Task details

### 1. Add container and persistence smoke tests

Define the externally observable container contract before image work.

Expected outcome:

- Tests cover process startup, listener exposure, private DNS, mounts, permissions, restart persistence, and health endpoints.
- Tests distinguish liveness from render readiness.
- Public/internal route isolation runs against real containers.
- `bin/test --containers` runs CPU-compatible smoke tests using a fake ComfyUI service and no GPU.

Validation:

- Smoke tests detect a published ComfyUI/internal port.
- Database and artifact fixtures survive container replacement.
- Explicit container mode reports a clear prerequisite error when Podman is unavailable.

### 2. Build the shared application image

Create one reproducible application image with separate web, migration, and render-worker entry points.

Expected outcome:

- PHP/Python runtimes and dependencies are pinned.
- The image contains only required source and locked dependencies.
- Runtime application files are read-only except declared mounts.

Validation:

- All three application commands start from the same image digest.
- Image rebuild from unchanged source is reproducible within documented constraints.

### 3. Build the pinned ComfyUI image and asset contract

Pin upstream ComfyUI and custom-node revisions and describe required model assets.

Expected outcome:

- No floating image tag or custom-node branch is used.
- `assets.json` records model names, mount targets, and hashes where available.
- License-restricted models remain operator-provided.

Validation:

- Build fails on an unavailable pinned source.
- Asset validation reports every missing/incompatible item in one run.

### 4. Connect the private network, GPU, and persistent storage

Run components with only the required network and filesystem access.

Expected outcome:

- Only the public web listener binds to the configured backend address.
- Worker reaches internal web and ComfyUI by private service names.
- NVIDIA CDI provides the configured GPU to ComfyUI/worker as required.
- Database, artifacts, workflows, models, ComfyUI state, diagnostics, and logs use host mounts.

Validation:

- Host port inspection shows no internal or ComfyUI publication.
- GPU preflight succeeds in the render environment.
- Restart and container replacement preserve mounted state.

### 5. Implement component health, readiness, logging, and shutdown

Make operational state explicit and safe.

Expected outcome:

- Health covers web process, migration state, worker heartbeat, and ComfyUI object information.
- Job creation is disabled with actionable diagnostics until render-ready.
- Structured logs persist outside containers and correlate by job ID.
- Graceful shutdown stops claims and gives active work a configured grace period.

Validation:

- Missing model, stopped worker, failed migration, and unavailable ComfyUI produce distinct readiness results.
- Shutdown tests leave SQLite valid and do not claim another job.

## References

- `.coderail/SPEC.md` — Requirements 18, 24, 26–29 and Container deployment.
