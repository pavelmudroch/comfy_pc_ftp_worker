---
id: 0005
slug: operate-one-shared-queue-behind-reverse-proxy
title: Operate One Shared Queue behind Reverse Proxy
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0003
---

# Operate One Shared Queue behind Reverse Proxy

Change the backend from login- and ownership-scoped behavior to one shared application scope intended exclusively for access through the authenticating reverse proxy.

## Tasks

1. [ ] Add shared-scope security and behavior tests
2. [ ] Remove backend authentication and ownership enforcement
3. [ ] Convert project and worker controls to shared scope
4. [ ] Remove login and role-dependent frontend behavior
5. [ ] Update migration compatibility and cache scope

## Task details

### 1. Add shared-scope security and behavior tests

Specify the intentional trust model before removing legacy controls.

Expected outcome:

- Tests prove all requests operate without backend session, role, CSRF token, or identity header.
- Tests prove all jobs/projects are visible in one shared scope.
- Browser writes still enforce methods, input limits, and same-origin policy.

Validation:

- Supplied identity headers neither change behavior nor appear in persisted data.
- Legacy credentials do not authenticate or alter scope.

### 2. Remove backend authentication and ownership enforcement

Remove login/logout/session requirements, role checks, and owner predicates from runtime paths.

Expected outcome:

- Job and artifact operations use shared application scope.
- New records contain no meaningful user ownership.
- Legacy user and token data remains migration-only for rollback.

Validation:

- Shared-scope API tests pass with no cookies or credentials.
- Source checks find no runtime fallback to config or database users.

### 3. Convert project and worker controls to shared scope

Expose project management, telemetry, and worker controls consistently to reverse-proxy-authorized users.

Expected outcome:

- Project CRUD no longer depends on an admin role.
- Dashboard, telemetry, and controls use one shared dataset.
- Destructive operations retain explicit confirmation and validation.

Validation:

- HTTP tests cover shared project CRUD and worker control requests.
- No role-dependent response branch remains.

### 4. Remove login and role-dependent frontend behavior

Make the browser application open directly into the shared queue and settings surfaces.

Expected outcome:

- Login forms, logout actions, user management, and role navigation are absent.
- Existing queue, job, project, telemetry, and control interactions remain usable.
- Frontend requests no longer fetch or send backend CSRF/session state.

Validation:

- DOM-independent frontend tests cover initial load and representative writes.
- No browser request targets removed authentication actions.

### 5. Update migration compatibility and cache scope

Ensure old databases open safely under the shared model and remove user-specific cache behavior.

Expected outcome:

- Existing jobs become visible without rewriting artifact references.
- New jobs are ownerless.
- Dashboard cache keys and invalidation are application-wide.

Validation:

- Migrated legacy fixture and fresh database produce equivalent shared views.
- Cache tests cannot return an owner-filtered stale snapshot.

## References

- `.coderail/SPEC.md` — Requirements 3–6 and shared-scope assumptions.
