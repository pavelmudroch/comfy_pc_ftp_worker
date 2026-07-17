## Problem Statement

The application works as a PHP/SQLite job service and a Python ComfyUI worker, but it is difficult to maintain and is built around a deployment model that no longer applies. Authentication, schema management, validation, and UI behavior are duplicated across large procedural files. The worker is Windows-oriented, workflow mutation is heuristic and hard to test, dependencies are not pinned, and there is no automated test suite.

The target environment is one GPU-equipped Linux backend server behind a separate reverse proxy. The reverse proxy is the only permitted client of the backend and owns Microsoft authentication and authorization. The backend should therefore operate as a shared render service, without user accounts or per-user data isolation, and should be installable and replaceable through a predictable Podman deployment.

## Goal

Deliver a maintainable Linux-hosted render service that preserves the useful job-submission, queue, project/workflow, rendering, monitoring, cancellation, rerun, and artifact behaviors of the current application while:

- removing the obsolete shared-hosting, Windows-worker, backend-login, and per-user ownership model;
- separating web, render-worker, and ComfyUI processes into managed containers;
- placing cohesive application behavior behind small, testable module interfaces;
- pinning application and ComfyUI dependencies;
- persisting all operational data outside replaceable containers; and
- providing one idempotent Podman installation and upgrade entry point.

## Solution Overview

Retain PHP/SQLite for the web application and Python for ComfyUI orchestration, but reorganize both runtimes into modules rather than rewriting the product in another stack.

The deployment will contain three containers:

1. **Web** serves the browser UI and browser API only. Its host port is bound to the backend address reachable by the reverse proxy.
2. **Render worker** consumes jobs through an internal worker API, prepares validated workflow graphs, controls rendering, and uploads results.
3. **ComfyUI** is reachable only from the render worker on a private Podman network and uses a separately pinned image.

The web container exposes distinct public and internal listeners. Browser routes are available only on the reverse-proxy-facing listener. Claim, progress, heartbeat, control, and result-upload routes are available only on the private listener. This preserves a simple HTTP boundary between PHP and Python without exposing worker privileges to reverse-proxy users or relying on application tokens.

All authorized users share one queue, project catalog, and artifact set. The backend does not receive identity headers, create login sessions, implement roles, or filter records by user. Network controls and the reverse proxy remain mandatory because the public backend surface intentionally has no application-layer authentication.

An operator runs one installation command from a Git clone or copied source tree. The installer validates the host, builds the application image from current source, reconciles systemd-managed Podman units, runs database migrations, starts the deployment, and performs readiness checks. Reinstallation uses build cache, replaces only application-owned resources, and preserves bind-mounted state.

## Requirements

1. The browser must retain the current supported job behaviors: single-image image-to-video, first/last-frame video, supported still-image editing projects, batch creation of up to 40 jobs, pending-job editing, rerun, cancellation, deletion, clear-finished, progress display, job details, and result playback/download.
2. Prompt translation, camera/style/resolution presets, advanced render settings, target-worker selection, project workflow selection, telemetry display, and ComfyUI/worker control must remain available where they are supported by the current application.
3. The backend must not provide login, logout, user administration, roles, per-user job ownership, per-user visibility, identity audit fields, or a legacy master login.
4. All browser-authorized users must see and manage the same jobs, projects, workflows, artifacts, and worker controls.
5. The backend must ignore and must not persist identity headers supplied by the reverse proxy.
6. Browser writes must remain protected by strict input validation, method checks, upload limits, and same-origin response policy, but must not depend on a backend login session or CSRF token.
7. The backend public listener must expose only browser UI and browser API routes. Worker claim, worker update, result upload, heartbeat, diagnostics that reveal internal details, and raw workflow delivery must not be routable on this listener.
8. The internal listener must be attached only to the private application network and must not publish a host port.
9. ComfyUI must be attached only to the private application network and must not publish a host port by default.
10. The render worker must process one job at a time per worker container. The queue design must continue to permit additional explicitly configured worker containers later without changing job semantics.
11. Job claiming must remain transactional so a job can be claimed by at most one worker.
12. Job state transitions must be explicit and validated. The supported lifecycle is:

    ```text
    pending -> processing -> uploading_input -> queued -> generating
            -> downloading_result -> uploading_result -> done

    pending or active -> cancelled
    active -> error
    ```

13. Terminal jobs must not return to active states, and a late worker update or upload must not overwrite cancellation.
14. Job settings must be normalized through one shared PHP validation module used by single create, batch create, pending update, and rerun.
15. Workflow project definitions must declare their input mode, workflow template, supported settings, output type, and explicit node/input mappings.
16. Runtime workflow preparation must use a project-specific adapter and validated mappings. Generic title, class-name, or value-shape mutation may remain only as a temporary compatibility fallback with a warning and fixture coverage; it must not silently patch unknown graphs.
17. Prepared workflows must be validated before submission for required inputs, model references, output nodes, dimensions, frame count, and project-specific invariants such as LTX image-hold wiring.
18. Model and custom-node requirements must be represented by a committed machine-readable manifest. The deployment must report every missing or incompatible asset before accepting render work.
19. Models that cannot be redistributed must be operator-provided in the persistent models directory. Installation must validate them but must not download them without an explicitly configured, license-compatible source.
20. The application must use versioned, ordered SQLite migrations with a schema-version table. Migrations must run once, transactionally where SQLite permits, before web and worker readiness.
21. Migration from an existing database must preserve jobs, events, projects, file references, and render settings. Legacy user, token, rate-limit, and ownership columns/tables may remain during the first compatible migration but must no longer affect runtime behavior.
22. A pre-migration SQLite backup must be created in persistent storage before any non-additive migration. A failed migration must prevent the new deployment from becoming ready.
23. SQLite must reside on a local bind-mounted filesystem and continue to use WAL mode and a bounded busy timeout.
24. Database, uploads, outputs, project workflows, worker temporary/cache data needed across restarts, ComfyUI models, ComfyUI custom-node state, ComfyUI inputs/outputs, and application logs must be stored outside replaceable containers.
25. Job deletion and retention cleanup must remove only files no longer referenced by another job. Cleanup must not traverse outside configured storage roots.
26. Failed jobs must retain enough evidence to diagnose the failure: job events, the prepared workflow, and relevant worker log correlation. Temporary input copies may be deleted after this evidence is persisted.
27. Application and worker logs must include a timestamp, component, severity, and job ID when applicable. Logs must be written to host-persistent storage and may also be emitted to stdout for systemd/journald.
28. The application image must be reproducibly built from a committed container definition and pinned dependency manifests. The same image must support the web and render-worker commands.
29. The ComfyUI image and required custom-node revisions must be pinned immutably. Upgrades to either must be explicit source changes, not floating-tag pulls during installation.
30. The supported deployment runtime is Podman with systemd management. Docker and podman-compose compatibility are not required.
31. The operator entry point must be a non-interactive `sudo bin/install` command, with `--help`, `--check`, and `--upgrade` behavior documented.
32. A normal install or upgrade must:
    1. validate prerequisites and configuration;
    2. create missing persistent directories without replacing existing contents;
    3. build the application image from current source using cache;
    4. install or update application-owned systemd/Podman definitions;
    5. run migrations;
    6. replace and start only application-owned containers;
    7. wait for web, worker, and ComfyUI readiness; and
    8. remove only obsolete images carrying this application's ownership label.
33. The installer must work from both a Git checkout and a source tree copied without `.git`.
34. The installer must not reset, delete, or overwrite an existing database, uploads, outputs, workflows, models, custom nodes, logs, configuration, or unrelated Podman resources.
35. Configuration must live outside the source tree in one root-readable environment file. Installation may create it from an example only when it does not already exist.
36. Secrets must not be embedded in images, generated worker packages, command-line arguments visible to other users, or committed files.
37. Readiness must distinguish process availability from render readiness. The public service may start while assets are incomplete, but job creation must be disabled with actionable diagnostics until database, worker, ComfyUI, workflows, models, and custom nodes are ready.
38. Shutdown must stop new claims, allow a configurable grace period for an active render, and then terminate containers without corrupting SQLite state.
39. Documentation must describe the reverse-proxy trust boundary, required network restriction, host prerequisites, persistent paths, installation, upgrade, backup/restore, asset provisioning, logs, health checks, and rollback.
40. Legacy shared-hosting installers, worker ZIP generation, Windows launchers, backend security/login pages, public installer archives, and FTP runtime terminology must be removed after equivalent Linux deployment behavior is available.
41. The repository must have explicit top-level boundaries for public web files, non-public PHP code, the render worker, ComfyUI integration, shared project definitions, container/deployment definitions, operator commands, and tests. Container build contexts must include only the components they require.
42. `bin/test` must run the default automated suite on a conventional Linux machine without a GPU, NVIDIA software, ComfyUI, models, root access, or Podman. It must use temporary state and local fake services for external protocols.
43. GPU and container-runtime acceptance checks must be explicit opt-in modes and must not make the default CPU-only suite fail or silently skip coverage.

## Implementation Decisions

### Application boundaries

- **HTTP bootstrap/router:** creates request context, enforces public-versus-internal route exposure, parses input, and converts domain errors to stable JSON responses. It contains no queue or storage logic.
- **Configuration:** loads and validates typed settings from environment. Missing required settings are startup errors rather than silent defaults.
- **Database and migrations:** owns PDO creation, pragmas, transaction helpers, schema versions, and migration execution. Runtime requests do not issue DDL.
- **Job repository:** provides persistence operations and atomic claim/update primitives. SQL and row mapping stay behind this interface.
- **Job service:** owns creation, batch semantics, editing, rerun, cancellation, deletion, retention, and the state-transition rules.
- **Job settings:** is the single normalization and validation module for prompts and render parameters.
- **Artifact store:** owns safe path generation, MIME/size checks, reference-aware deletion, streaming, and persistent diagnostic artifacts.
- **Project catalog:** owns project CRUD, project-definition validation, workflow lookup, and readiness reporting.
- **Dashboard/telemetry:** builds shared-scope snapshots and worker health without user-scoped cache keys.
- **Translation client:** encapsulates provider order, timeouts, and explicit fallback reporting.
- **Worker API client:** is the Python boundary for claim, progress, cancellation, heartbeat, workflow acquisition, and result upload.
- **Workflow adapters:** one adapter per supported project family converts normalized job settings into a workflow graph and validates the result.
- **ComfyUI client:** encapsulates upload, prompt submission, WebSocket/poll fallback, cancellation, history parsing, result download, and readiness checks.
- **Render coordinator:** owns one-job orchestration and cleanup using the API client, workflow adapter, artifact diagnostics, and ComfyUI client.

These modules are intentionally deep: HTTP handlers and the main worker loop should coordinate stable interfaces rather than contain validation, SQL, workflow graph heuristics, or protocol details.

### Repository structure

Use this target layout:

```text
bin/                    Operator commands: install, build, start, stop, status, logs, check, test
www/                    Web document root; only public PHP entry points and static assets
web/
  src/                  Non-public PHP application and domain modules
  templates/            Server-rendered PHP templates
  migrations/           Ordered SQLite migrations
  config/               Application and web-server runtime configuration
render-worker/
  src/render_worker/    Python package: coordinator, API client, ComfyUI client, adapters
  requirements.in       Direct Python dependencies
  requirements.lock     Fully pinned Python dependencies
comfyui/
  Containerfile         ComfyUI image built from a digest-pinned upstream
  custom-nodes.lock     Required custom-node repositories and commit revisions
  assets.json           Required model filenames, hashes when available, and mount targets
projects/
  definitions/          Versioned project contracts
  workflows/            Runtime API workflow templates
containers/
  app/Containerfile     Shared web/migration/render-worker application image
  app/entrypoints/      Container-only process entry points
  web/                  Public/internal listener and health-check configuration
deploy/
  quadlet/              Systemd Quadlet templates
  env.example           Documented deployment configuration
  lib/                  Private implementation shared by commands in bin/
tests/
  web/                  PHP unit and integration tests
  render-worker/        Python unit and protocol tests
  deploy/               Container and installer tests
  fixtures/             Database, workflow, API, and protocol fixtures
docs/                   Architecture and operator documentation
```

Directory ownership rules:

- `www/` is the only web document root. It must not contain configuration, domain modules, migrations, workflow source, logs, uploads, outputs, or other runtime state.
- `web/` owns all PHP behavior that is not a minimal public entry point or static browser asset.
- `render-worker/` owns render orchestration and the Python integration with ComfyUI. Its importable package uses the underscore name `render_worker`.
- `comfyui/` owns only the reproducible ComfyUI image and asset/custom-node contract. ComfyUI source, models, and runtime state are not vendored into the repository.
- `projects/` is declarative input shared by web validation and render-worker adapters; it must not contain executable application logic.
- `containers/` describes image assembly and in-container process configuration. It must not duplicate operator lifecycle logic from `bin/`.
- `deploy/` contains deployment templates and private shell helpers. Files under `deploy/lib/` are not direct operator entry points.
- `bin/` contains small, stable executable commands. They validate arguments and delegate to shared helpers rather than embedding large shell implementations.
- `tests/` mirrors component boundaries. Cross-component fixtures live in `tests/fixtures/`, not in production directories.
- Generated files and persistent runtime data never live in tracked source directories. Local development state uses one ignored directory; installed state uses the documented host paths.

The initial operator command set is:

| Command | Responsibility |
|---|---|
| `bin/install` | First install, idempotent reconciliation, preflight, and `--upgrade` |
| `bin/build` | Build the application and ComfyUI images from current source |
| `bin/start` | Start/reconcile the managed environment and wait for liveness |
| `bin/stop` | Gracefully stop the managed environment |
| `bin/status` | Show unit, container, listener, and readiness state |
| `bin/logs` | Read component logs without exposing secrets |
| `bin/check` | Read-only host, configuration, asset, network, and GPU preflight |
| `bin/test` | Run CPU-only tests by default; opt into container or GPU acceptance modes |

Commands must work regardless of the caller's current directory by resolving the repository root from their own path. Installation-only migration and cleanup operations remain internal helpers rather than additional public commands.

### Public and internal APIs

- Keep JSON response shapes and existing browser action names during the first refactor where doing so avoids unnecessary frontend churn.
- Replace session-derived scope with a single application scope.
- Remove `login`, `logout`, `me`, `has_users`, user administration, worker-token administration, and worker-package endpoints.
- Move worker actions to the internal listener. Existing worker action names may be retained initially, but public routing configuration must make them unreachable.
- Serve output files through the public artifact endpoint after validating the job/file relationship. Do not expose the output storage directory through the web server.
- Use stable error codes in addition to human-readable messages so the UI and worker do not parse message text.
- Keep long polling for job claims. It is sufficient for one host and avoids introducing a queue dependency.

### Data model and migration

- Add a schema-version table and a migration runner protected by an installation lock.
- Keep current job and event identifiers to preserve artifact references and UI behavior.
- Add explicit columns or validated event data for current state, state timestamp, worker instance, and diagnostic workflow path where current fields are insufficient.
- Treat legacy `user_id` and username values as migration-only metadata. New jobs have no owner and all repository queries omit ownership predicates.
- Preserve legacy user/token tables through the first deployment so rollback remains possible; remove them only in a later migration after the rollback window.
- Store project adapter identity and project-definition version so the worker can choose a deterministic adapter.
- Replace cache-file command queues with database-backed worker commands to avoid unlocked read-modify-write loss.
- Keep dashboard caching only if profiling shows it remains necessary after removing per-user snapshots. Cache invalidation must be atomic.

### Workflow contract

Each project definition must resolve to a contract equivalent to:

```text
project id
adapter id and version
input mode: one-image | first-last-image
output type: image | video
workflow template
supported normalized settings
explicit logical role -> node id/input name mappings
required model/custom-node assets
project-specific validation rules
```

- Existing LTX i2v, LTX first/last-frame, Flux.2 edit, and FireRed edit templates become committed test fixtures for their adapters.
- Adapter output is a fresh in-memory graph; no module-global function replacement or mutable cached template is permitted.
- Remote workflow replacement is removed from the normal render path. Project workflow changes are deployed or uploaded through the shared project-management surface and validated before activation.
- Model-name repair through ComfyUI object information may select only from an adapter-declared compatible set. It must fail clearly rather than substitute an arbitrary model.

### Frontend

- Preserve the current interaction model while extracting embedded CSS, JavaScript, and reusable PHP templates into independently readable assets.
- Remove login and role-dependent navigation.
- Replace admin-only project management with a shared settings/projects surface.
- Remove user management, token management, worker download, shared-hosting installer download, and `.htaccess` diagnostics.
- Show deployment readiness and actionable missing-asset diagnostics without exposing secrets or host filesystem paths.
- Continue polling initially; changing to server-sent events or another push mechanism is not required.

### Container deployment

- Use one application container definition with separate web, migration, and worker entry commands.
- Use an Apache or equivalent configuration with two listeners/vhosts: reverse-proxy-facing browser routes and private worker routes.
- Build a separate ComfyUI image definition from an upstream image pinned by digest, with required custom nodes pinned to commit revisions.
- Manage containers through system-level systemd Quadlet units. Apply a unique application label to every owned image, container, network, and volume-like resource.
- Bind mount operator-owned persistent directories rather than using anonymous volumes.
- Use a private Podman network for web-internal, worker, and ComfyUI traffic. Publish only the web public listener, bound to an explicitly configured backend address and port.
- Configure GPU access through NVIDIA CDI. Installation fails its preflight if the selected GPU device is unavailable to a test container.
- Add health checks for web liveness, web readiness, worker heartbeat, and ComfyUI object-info availability.
- The committed example environment file documents every setting and contains no deployable secret.

### Installation, upgrade, and rollback

- `bin/check` and `bin/install --check` perform the same read-only validation of systemd, rootful Podman, NVIDIA CDI, storage permissions, ports, configuration, image references, and required local model assets.
- `bin/install` performs first installation or idempotent reconciliation.
- `bin/install --upgrade` requires an existing installation, creates a timestamped database backup, builds the new application image, runs migrations, and replaces the units.
- Source identity uses the Git commit when available and a deterministic source-content digest otherwise.
- Images receive immutable local tags containing source identity. The previous application image and database backup remain available for rollback.
- Cleanup selects resources by the application ownership label and never uses broad prune commands.
- Rollback documentation identifies whether a database migration is backward compatible. A rollback across a non-backward-compatible migration requires restoring the matching automatic backup.
- Installation uses a filesystem lock so concurrent runs fail safely.

### Supported baseline and dependency policy

- The initial documented host baseline is Ubuntu Server 24.04 LTS, systemd, rootful Podman 5 or newer, NVIDIA drivers compatible with the selected ComfyUI image, and NVIDIA Container Toolkit/CDI.
- PHP and Python versions are pinned by the application base image.
- Python direct and transitive dependencies are locked. PHP should continue using standard extensions unless a dependency provides clear value; any Composer dependency must be committed with its lock file.
- The exact ComfyUI image digest, custom-node commits, and model filenames/hashes are selected and recorded during implementation after running the four supported workflow fixtures on the target GPU environment.

### Delivery sequence

1. Establish dependency manifests, test harnesses, typed configuration, migrations, and characterization tests around current behavior.
2. Extract PHP domain/storage modules and Python ComfyUI/workflow modules without changing deployment.
3. Introduce explicit workflow adapters and fixture validation for all supported projects.
4. Change runtime semantics to shared scope and remove backend authentication/ownership behavior.
5. Split public and internal API exposure and update the worker client.
6. Add application and pinned ComfyUI container builds, persistent storage layout, health checks, and Quadlet units.
7. Implement installation, upgrade, migration backup, readiness, and ownership-scoped cleanup.
8. Extract frontend assets, remove obsolete surfaces/artifacts, and replace legacy documentation.
9. Run migration, render, restart, upgrade, and rollback acceptance tests on the supported host baseline.

Each sequence step must leave the repository runnable and tested; removal of legacy deployment files happens only after their replacement is operational.

## Testing Decisions

Tests should exercise observable contracts and failure behavior rather than private function structure.

- `bin/test` is the required developer and CI entry point. Its default mode must run on ordinary Linux with PHP, Python, SQLite, and shell tooling only; it must not require a GPU, NVIDIA CDI, Podman, ComfyUI, model files, root privileges, or internet access.
- The default suite must create all databases, uploads, outputs, logs, and process state under a temporary directory and remove them on success or failure.
- Provide local fake HTTP/WebSocket implementations for the internal worker API, translation providers, and ComfyUI upload, prompt, queue, history, view, object-info, and cancellation endpoints. Fixtures must cover all four project contracts without executing inference.
- `bin/test --containers` may run CPU-compatible image, listener-isolation, mount, and Quadlet/static smoke checks when Podman is available. It must fail with a clear prerequisite message when explicitly requested but unavailable.
- `bin/test --gpu` is the separate target-host acceptance tier for NVIDIA CDI, pinned ComfyUI/custom nodes/models, and real renders. It must never run implicitly.
- Add PHP unit tests for job-setting normalization, state transitions, project-definition validation, artifact path safety, retention/reference logic, and migration ordering.
- Add PHP integration tests against a temporary SQLite database for single/batch creation, partial batch failure, pending edit, rerun, transactional claim, cancellation races, result upload, deletion, cleanup, shared visibility, and database-backed worker commands.
- Add routing tests proving browser routes are available on the public listener and every worker/internal route is unavailable there.
- Add tests proving no request or query requires identity, session, role, CSRF token, or owner fields after shared-scope migration.
- Add Python unit tests for each workflow adapter using the four committed workflow templates. Assert normalized inputs, exact mapped nodes, model compatibility, output discovery, and LTX-specific graph invariants.
- Add ComfyUI client tests with a local fake HTTP/WebSocket server for success, polling fallback, timeout, cancellation, malformed history, missing output, and interrupted upload/download.
- Add render-coordinator tests proving terminal-state safety, diagnostic workflow retention, temporary-file cleanup, and useful error propagation.
- Add migration fixtures representing a current production-shaped database. Verify preservation of jobs, events, projects, settings, and artifact references, plus safe repeat execution.
- Add container smoke tests for image startup, non-root application processes where practical, read-only application filesystem, writable bind mounts, listener isolation, and health endpoints.
- Add installer tests in a disposable Linux VM for first install, repeat install, copied source without `.git`, cached upgrade, failed migration, active-render shutdown, restart, ownership-scoped cleanup, and rollback.
- Add one acceptance render per supported project on the target GPU/ComfyUI baseline. Validate output type, non-empty artifact, final job state, progress/events, and restart persistence.
- Add backup/restore tests that restore SQLite together with referenced artifacts and return the application to ready state.

The current repository has no reusable automated test framework; the existing JavaScript tools are ad hoc and must not be treated as coverage. Prefer the standard Python test runner or a small pinned test dependency, a lightweight PHP test harness suitable for pure modules and temporary SQLite integration, and shell-based container acceptance tests. Do not add browser automation until a user-critical flow cannot be covered through API and DOM-independent tests.

Update `.coderail/test.map` as test files are introduced:

- PHP domain, API, migrations, and templates map to the PHP unit/integration command.
- Python worker, workflow adapters, and workflow fixtures map to the Python unit command.
- Container, Quadlet, installer, and environment examples map to deployment smoke/static checks.
- Documentation-only changes remain path-independent unless executable examples are added.

Every ticket must pass the default CPU-only `bin/test` suite. The release validation gate additionally requires `bin/test --containers` and, on the supported Linux/GPU host, `bin/test --gpu` with successful renders for all four project definitions.

## Out of Scope

- Implementing Microsoft authentication, authorization, role mapping, or user audit identity on the backend.
- Supporting direct end-user access to the backend outside the reverse proxy.
- Supporting Docker, Docker Compose, Kubernetes, Windows containers, Windows worker launchers, shared PHP hosting, or a remote GPU PC.
- Replacing PHP/SQLite or Python with a new application stack.
- Introducing Redis, a message broker, or distributed scheduling.
- Supporting multi-host workers, high availability, or zero-downtime database migration.
- Redesigning ComfyUI itself or training models.
- Redistributing license-restricted or impractically large models.
- Adding new render project types beyond the four currently represented project definitions.
- Changing polling to WebSockets or server-sent events for browser updates.
- Preserving obsolete installer ZIP, worker ZIP, FTP deployment, legacy login, role, or per-user compatibility.
- Defining reverse-proxy Microsoft configuration or host firewall rules beyond documenting the required contract and bind address.

## Assumptions

- The reverse proxy strips untrusted forwarding headers, authenticates every browser request, and is the only network peer allowed to reach the backend public listener.
- All users authorized by the reverse proxy are mutually trusted to view and modify all application data and project configuration.
- The backend server uses Ubuntu Server 24.04 LTS, systemd, rootful Podman 5+, and NVIDIA CDI. Supporting another distribution may require installer changes.
- One backend host and one render-worker container are sufficient initially.
- Existing visible behavior is the compatibility baseline except for explicitly removed authentication, user administration, worker-download, security-page, and legacy deployment behavior.
- Existing production data, if migrated, fits on one local SQLite database and local persistent filesystem.
- Brief service interruption during upgrade is acceptable. An active render receives a grace period but zero-downtime upgrades are not required.
- A 48-hour default terminal-job retention remains acceptable and becomes configurable.
- The operator can legally acquire required models and can place them in the documented persistent directory.
- Exact ComfyUI/custom-node/model pins require validation on the target GPU environment and are not inferable from repository source alone.
- The reverse proxy provides TLS externally; the private backend listener may use plain HTTP on the restricted network.

## Further Notes

The most important security property is deployment topology, not a replacement backend login. Publishing the backend to an unrestricted network would violate this specification even if the application appears functional.

The current public installer archive route, ordinary-user worker-token minting, directly web-accessible outputs, and ineffective legacy-login flag disappear as consequences of the new trust and routing model rather than being patched independently.

The migration should favor reversible, behavior-preserving steps. Characterization tests and adapter fixtures should be added before splitting the monoliths so refactoring failures can be distinguished from intentional shared-scope and deployment changes.
