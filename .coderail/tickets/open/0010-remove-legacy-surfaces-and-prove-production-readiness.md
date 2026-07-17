---
id: 0010
slug: remove-legacy-surfaces-and-prove-production-readiness
title: Remove Legacy Surfaces and Prove Production Readiness
status: open
created_at: 2026-07-17T07:51:56Z
updated_at: 2026-07-17T07:51:56Z
dependencies: 0009
---

# Remove Legacy Surfaces and Prove Production Readiness

Finish the migration by removing replaced shared-hosting, authentication, Windows, worker-package, and FTP artifacts; update operator documentation; and prove the supported Linux deployment with real end-to-end renders.

## Tasks

1. [ ] Run end-to-end migration and render acceptance tests
2. [ ] Remove replaced legacy code and deployment artifacts
3. [ ] Finalize frontend extraction and shared settings experience
4. [ ] Write architecture and operator documentation
5. [ ] Complete production-readiness validation

## Task details

### 1. Run end-to-end migration and render acceptance tests

Exercise the complete supported path on the target GPU host before deleting compatibility files.

Expected outcome:

- A legacy database upgrades through `bin/install --upgrade`.
- Single, first/last-frame, batch, edit, rerun, cancel, delete, and retention flows work through the reverse-proxy-facing surface.
- `bin/test` covers the complete fake-render path on CPU-only Linux.
- `bin/test --gpu` completes one real render for each of the four project definitions on the target host.

Validation:

- Each render produces a non-empty artifact of the expected type and a terminal `done` state.
- Restart, upgrade, and rollback preserve jobs and artifacts.
- The GPU tier never runs implicitly from the default suite.

### 2. Remove replaced legacy code and deployment artifacts

Delete only surfaces explicitly made obsolete by the completed deployment.

Expected outcome:

- Login/user/token/security pages, installer and worker ZIP generation, Windows launchers, shared-hosting `.htaccess` assumptions, duplicate root workflow, and FTP runtime terminology are gone.
- Legacy database tables remain only where the migration/rollback policy still requires them.
- No removed entry point is referenced by runtime code or documentation.

Validation:

- Source and route checks find no legacy surface.
- Public route enumeration contains only supported browser behavior.

### 3. Finalize frontend extraction and shared settings experience

Complete readable frontend boundaries without redesigning supported workflows.

Expected outcome:

- Public PHP entry points remain minimal.
- CSS, JavaScript, templates, queue UI, project settings, readiness, telemetry, and controls are separated by responsibility.
- Missing assets disable creation with actionable, non-sensitive diagnostics.

Validation:

- Browser/API acceptance tests cover the supported interaction set.
- `www/` contains no non-public modules or runtime state.

### 4. Write architecture and operator documentation

Replace stale shared-hosting instructions with the supported deployment contract.

Expected outcome:

- Documentation covers trust boundary, firewall/bind expectations, prerequisites, directories, configuration, assets, install, upgrade, backup/restore, rollback, health, logs, shutdown, and troubleshooting.
- It states that direct backend access is unsupported and that users share all data.
- Executable command examples match `bin/`.

Validation:

- A clean-host operator can follow the documentation without undocumented steps.
- Documentation links and command examples resolve.

### 5. Complete production-readiness validation

Run the final clean install and operational failure matrix on Ubuntu 24.04, Podman 5+, systemd, and NVIDIA CDI.

Expected outcome:

- Clean install, repeated install, copied-source install, upgrade, rollback, backup/restore, restart, graceful stop, missing-asset diagnosis, and ownership-scoped cleanup pass.
- Default CPU, explicit container, and explicit GPU suites pass in their supported environments.
- Exact ComfyUI image, custom-node commits, and model requirements are recorded.

Validation:

- `cr ticket validate` succeeds.
- `bin/test` passes on conventional Linux without GPU or Podman.
- The final `bin/test --containers` and `bin/test --gpu` gates pass in their supported environments.

## References

- `.coderail/SPEC.md` — Delivery sequence, Out of Scope, and final validation gate.
