---
id: 0006
slug: isolate-browser-and-worker-api-surfaces
title: Isolate Browser and Worker API Surfaces
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0004, 0005
---

# Isolate Browser and Worker API Surfaces

Expose browser behavior only on the reverse-proxy-facing listener and privileged worker protocol only on the private listener, while preserving end-to-end queue processing and authorized artifact delivery.

## Tasks

1. [ ] Add listener isolation tests
2. [ ] Implement listener-aware routing and stable errors
3. [ ] Move worker protocol to the internal surface
4. [ ] Serve artifacts only through validated application routes
5. [ ] Harden public browser request handling

## Task details

### 1. Add listener isolation tests

Create a route matrix for public, internal, and forbidden actions.

Expected outcome:

- Tests enumerate browser UI/API, worker protocol, health, diagnostics, workflow, and artifact routes.
- Every internal route is asserted unavailable on the public listener.
- Public browser routes needed by the UI remain available.

Validation:

- Route tests fail if a worker action is accidentally registered publicly.
- Internal listener tests run without publishing a host port.

### 2. Implement listener-aware routing and stable errors

Separate public and internal route registration at bootstrap.

Expected outcome:

- Route availability is determined by listener configuration, not caller-supplied headers.
- Unknown and forbidden routes return non-revealing stable errors.
- Internal diagnostics do not leak host paths or secrets.

Validation:

- Spoofed host/forwarding headers cannot switch route surfaces.
- Public route enumeration exposes no worker-only action.

### 3. Move worker protocol to the internal surface

Update claim, progress, cancellation, result upload, heartbeat, command, workflow, and readiness calls together.

Expected outcome:

- The Python client uses only the private service endpoint.
- Transactional claim and terminal-state rules remain intact.
- Application worker tokens are no longer needed inside the private network.

Validation:

- Fake-worker integration completes a job through the internal listener.
- Worker calls to the public listener fail.

### 4. Serve artifacts only through validated application routes

Remove direct web-server access to outputs and authorize paths through job/file relationships.

Expected outcome:

- `uploads/` and `outputs/` are outside `www/`.
- Artifact responses validate type, existence, and safe path.
- Playback/download behavior remains compatible.

Validation:

- Direct storage paths return unavailable.
- Traversal, stale reference, wrong artifact type, and valid range/download tests pass.

### 5. Harden public browser request handling

Retain protection appropriate to an unauthenticated backend behind the reverse proxy.

Expected outcome:

- Writes enforce exact methods, content types, size limits, normalized input, and configured same-origin policy.
- Identity and forwarding headers are ignored by domain code.
- Errors do not expose internal filesystem or stack details.

Validation:

- Invalid method, origin, body, upload, and identity-header tests pass.
- Existing supported browser flows pass through the public listener.

## References

- `.coderail/SPEC.md` — Requirements 7–9 and Public and internal APIs.
