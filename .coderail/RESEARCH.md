# Codebase Research: `comfy_pc_ftp_worker`

Research date: 2026-07-17  
Repository state: commit `48a343b`  
Scope: all tracked source, configuration templates, workflows, documentation, launchers, and repository history

## Executive summary

This repository implements a small self-hosted render service:

1. A browser UI submits image/video-generation jobs.
2. A PHP application on shared hosting stores users, projects, jobs, and events in SQLite.
3. A Python process on a GPU PC claims jobs over HTTPS.
4. The Python worker sends a mutated ComfyUI workflow to a local ComfyUI instance.
5. The worker uploads the generated image or video back to the PHP host.

Despite the repository name and documentation language, **FTP is not part of the runtime protocol**. FTP is only an operator deployment method for copying files to shared hosting. Browser, server, and worker communication uses HTTP(S); worker-to-ComfyUI communication uses local HTTP and WebSocket APIs (`worker_comfy.py:365-401`, `worker_comfy.py:1466-1766`).

The system is functional and contains several useful safeguards: session hardening, CSRF validation, HMAC-hashed worker tokens, per-user job filtering, parameterized SQL in most paths, cancellation race guards, worker heartbeats, watchdog logic, and defensive LTX workflow assertions. However, it is organized as a few large procedural files, has no automated test suite or dependency manifests, duplicates schema and validation logic, and relies heavily on heuristic workflow mutation.

The most important operational/security findings are:

- `download_installer.php` publicly streams a fixed ZIP without authentication. `SECURITY.md` says generated ZIPs may contain live `config.php` and `db.sqlite`; if that file is deployed as described, this route can disclose the complete installation (`download_installer.php:1-15`, `SECURITY.md:7-12`).
- Any authenticated user, including role `user`, can mint a worker token by downloading the worker ZIP. Worker tokens have global queue access, so this crosses the normal per-user isolation boundary (`download_worker.php:8-16,59-84`, `api.php:176-193,1494-1532`).
- Files under `outputs/` are deliberately web-accessible. Authorization exists in `api.php?action=job_file`, but knowing a direct `outputs/...` path bypasses it (`README.md:47-49`, `api.php:396-418`).
- `DISABLE_LEGACY_MASTER_LOGIN` is defined but never enforced. The shared config login remains active in addition to database users (`config.example.php:22-24,222-231`; login call sites in `app.php:12-49`, `admin.php:16-51`, `api.php:945-969`).
- The current installer is idempotent and does not reset existing users, but `README.md` and `SECURITY.md` both claim that every visit resets/deletes users. The operational documentation is stale (`install.php:27-31,136-143`, `README.md:62-69`, `SECURITY.md:14-19`).

## System context

```text
Browser
  |
  | HTTPS + PHP session + CSRF
  v
PHP shared hosting
  |- app.php / admin.php / security.php
  |- api.php
  |- db.sqlite
  |- uploads/  cache/  outputs/
  `- workflows/ and project_workflows/
          ^
          |
          | HTTPS polling + X-API-Token
          |
Python worker on GPU PC
  |- worker_comfy.py
  |- temporary per-job files
  `- local HTTP/WebSocket
          |
          v
Local ComfyUI
  |- installed models and custom nodes
  |- input/output directories
  `- prompt queue and history
```

Additional outbound dependencies:

- PHP prompt translation calls Google GTX, `clients5.google.com`, and MyMemory fallbacks (`api.php:263-346`).
- Browser pages import Google Fonts.
- The worker optionally invokes `nvidia-smi` and `psutil` for telemetry (`worker_comfy.py:488-570`).

## Repository shape

At the researched commit the repository contains 65 tracked files, approximately 855 KB and 18,976 lines. Most complexity is concentrated in:

| File | Approx. lines | Responsibility |
|---|---:|---|
| `worker_comfy.py` | 1,953 | Worker configuration, control loop, ComfyUI integration, workflow mutation, and job execution |
| `api.php` | 1,810 | Schema management, JSON/file API, queue, auth helpers, cache, watchdog, and worker protocol |
| `app.php` | 1,350 | Login shell, HTML/CSS, and the browser SPA in one file |
| `admin.php` | 538 | Admin login, project/user CRUD API, and admin UI |
| `workflows/video_ltx2_3X_ui_workflow.json` | 5,060 | ComfyUI UI-format source workflow |
| `workflows/video_ltx2_3_flf2v_image_to_image.json` | 3,356 | ComfyUI UI-format FLF2V source workflow |

Repository history is unusually compressed:

- One initial commit on 2026-06-13 added 63 files and 17,951 lines.
- Ten subsequent commits were very small UI adjustments.
- One 2026-07-01 "sync current server version" commit changed 18 files with 1,588 insertions and 795 deletions.
- Two final commits generalized hard-coded Windows usernames/paths.
- All 14 commits are from one contributor.

This history provides little incremental design record. The current source is more authoritative than commit chronology or the legacy release notes.

## Top-level source map

### Web entry points

| Path | Role |
|---|---|
| `index.html` | Static landing page. Apache chooses it before `index.php` because of `DirectoryIndex index.html index.php comfy.php` (`.htaccess:1-2`). |
| `index.php` | PHP landing page with optional security headers; normally shadowed by `index.html` under the repository `.htaccess` order (`index.php:1-8`). |
| `comfy.php` | One-line alias that loads `app.php` (`comfy.php:1`). |
| `app.php` | Main authenticated application and embedded JavaScript UI. |
| `api.php` | Single action-dispatched backend for browser and worker calls. |
| `admin.php` | Admin-only user/project management, with its own `?ajax=` mini-API. |
| `security.php` | Admin-only path checks, worker-token listing/revocation, and deployment diagnostics. |
| `install.php` | Idempotent schema/directory setup and initial admin seed. |
| `download_worker.php` | Authenticated dynamic ZIP generator containing worker code, launchers, API URL, and a newly issued token. |
| `download_installer.php` | Public PHP proxy for a fixed installer ZIP under `downloads/`. |
| `config.example.php` | Contract for the untracked production `config.php`; also contains shared security/session/token helpers. |
| `.htaccess` | Directory index, direct-file deny rules, and response headers. |

### Worker and launchers

| Path | Role |
|---|---|
| `worker_comfy.py` | The actual GPU-PC worker. No CLI parser; all configuration is environment based. |
| `START_LOCAL_WINDOWS.bat` | Runs PHP's development server on `127.0.0.1:8788` and opens a browser. |
| `start_local_mac_linux.sh` | POSIX equivalent; accepts `PORT`, defaulting to 8788. |
| `download_worker.php` | Generates Windows launchers and embeds the worker token as `PZ_COMFY_TOKEN`. |

### Runtime/data directories

| Path | Role and access |
|---|---|
| `uploads/` | Server-side input images. Denied to direct HTTP access by its own `.htaccess`; served through `api.php`. |
| `outputs/` | Server-side render results. Intentionally has no `.htaccess`, so results can be played directly. |
| `cache/` | Dashboard snapshots, worker telemetry, command/restart queues, wake flags, and cleanup throttles. Direct HTTP access denied. |
| `tmp/` | Created by the installer and exposed as `TMP_DIR`, but not materially used by current PHP logic. |
| `tmp_worker/` | Script-relative Python worker temporary data. In a real worker installation this is on the GPU PC, not the web host. |
| `downloads/` | Fixed/generated packages. Direct HTTP access denied, but PHP download endpoints can read and stream files from it. |
| `workflows/` | ComfyUI API templates plus two UI-format authoring workflows. Direct HTTP access denied; API endpoints serve selected files. |
| `project_workflows/` | Project catalog import JSON and admin-uploaded per-project workflow files. |
| `docs/` | Historical Czech release/update notes, not a coherent current manual. |
| `tools/` | Three ad-hoc Puppeteer scripts tied to missing `/home/claude/...` files and binaries. |

## Authoritative runtime flow

### 1. Installation

1. Operator uploads the repository to PHP hosting.
2. `config.example.php` is copied to untracked `config.php`.
3. Operator sets the config login hash and worker-token pepper.
4. `install.php` checks PHP extensions, creates runtime directories, creates SQLite tables/indexes, imports default projects, and seeds the first admin (`install.php:34-156`).
5. Subsequent normal requests initialize/migrate schema again through `api.php::ensure_schema()` (`api.php:25-90`).

`install.php` returns HTTP 410 once users exist unless `?recheck=1` is used. Even recheck mode does not overwrite existing accounts (`install.php:20-31,136-143`).

### 2. Login and session creation

The application tries two credential sources:

1. Active rows in `comfy_users`, using `password_verify`.
2. A shared fallback login from `LOGIN_USERNAME` and `LOGIN_PASSWORD_HASH`.

Successful login regenerates the session, records user identity/role, and rotates the CSRF token (`config.example.php:222-231`). Login handling is independently duplicated in `app.php`, `admin.php`, and `api.php`.

### 3. Job creation

`create_job` and `create_jobs_batch`:

1. Require a session and CSRF token.
2. Enforce the per-IP creation rate limit.
3. Validate uploaded image MIME and size.
4. Clamp render settings.
5. Optionally translate Czech prompts to English.
6. Move images into `uploads/`.
7. Insert `pending` rows into `comfy_jobs`.
8. Touch worker-wake and dashboard-cache invalidation files.

Relevant code: `api.php:434-510,988-1157`.

Pending jobs can have their input/settings edited. Rerun copies retained input files into a new job (`api.php:1158-1351`).

### 4. Worker claim

The Python worker calls `worker_claim` with its worker ID and a long-poll duration. PHP:

1. Opens a transaction.
2. Scans up to 500 oldest pending rows.
3. Selects an untargeted job or one matching the worker ID/prefix.
4. Atomically updates it from `pending` to `processing`.
5. Returns the public job representation, including authenticated input URLs.

Relevant code: `api.php:1494-1532`; client call: `worker_comfy.py:465-478`.

The implementation processes one job at a time in one worker process. Multiple worker processes can operate concurrently through the shared queue.

### 5. Worker render

For each claimed job, `process_job()`:

1. Creates `tmp_worker/job_<id>_<timestamp>/`.
2. Ensures ComfyUI is reachable, optionally starting it.
3. Downloads one or two input images from `api.php?action=job_file`.
4. Uploads those images to local ComfyUI through `/upload/image`.
5. Loads the project workflow, default remote workflow, cached remote workflow, or local fallback.
6. Mutates prompt, dimensions, seed, steps, CFG, frame count, model names, image nodes, camera text, and output settings.
7. Submits the graph to ComfyUI `/prompt`.
8. Monitors `/ws`, with `/queue` and `/history/<prompt_id>` polling fallback.
9. Discovers generated image/video entries in ComfyUI history.
10. Downloads the result through ComfyUI `/view`.
11. Uploads it as multipart field `video` to `api.php?action=upload_result`.
12. Removes the per-job temporary directory.

Relevant code: `worker_comfy.py:630-1464,1466-1766,1803-1923`.

The worker's second daemon thread reports heartbeat/GPU/RAM/ComfyUI state and consumes start/restart commands (`worker_comfy.py:292-359`).

### 6. Progress, cancellation, and completion

Observed job-state sequence:

```text
pending
  -> processing
  -> uploading       (input to ComfyUI)
  -> queued
  -> generating
  -> downloading     (result from ComfyUI)
  -> uploading       (result to PHP host)
  -> done

Any active state -> cancelled
Any processing failure -> error
```

The worker throttles progress writes to reduce hosting rate limits (`worker_comfy.py:411-463`). Cancellation is polling based; it is checked at checkpoints and about every 60 seconds while watching a prompt. PHP prevents later worker updates from changing a cancelled job back to a non-cancelled state (`api.php:1533-1617`).

### 7. Dashboard and cleanup

The UI primarily reads a scoped dashboard snapshot. PHP caches snapshots under `cache/dashboard_<scope-hash>.json` for approximately 6-12 seconds (`api.php:697-729`).

Finished/error/cancelled jobs are auto-purged according to `AUTO_PURGE_FINISHED_AFTER_HOURS`, default 48 hours (`config.example.php:30-31`). Input files remain while referenced by any job, enabling rerun; orphan cleanup skips very recent files (`api.php:520-581`).

## Complete API surface

Dispatcher: `api.php?action=<name>` (`api.php:939-1809`).

### Public/session bootstrap

| Action | Method | Auth | Effect |
|---|---|---|---|
| `login` | POST JSON | Public | Authenticates DB or config user; creates session and CSRF token (`api.php:945-969`). |
| `logout` | Any/GET | Public/current session | Destroys session (`api.php:970-973`). |
| `me` | GET | Public | Returns session/auth/role/CSRF state (`api.php:974-976`). |
| `has_users` | GET | Public | Reports whether an active user exists (`api.php:1364-1367`). |

### Browser writes

All require a logged-in session and CSRF. Job-specific actions also call `can_access_job`.

| Action | Input | Effect |
|---|---|---|
| `translate_prompt` | JSON | Calls external translation providers (`api.php:977-987`). |
| `create_jobs_batch` | Multipart `images[]` | Creates up to 40 jobs; partial success is possible (`api.php:988-1047`). |
| `create_job` | Multipart `image`, optional `image2` | Creates one job (`api.php:1048-1157`). |
| `rerun_job` | JSON | Copies inputs and creates a new job (`api.php:1158-1235`). |
| `update_pending_image` | Multipart | Replaces input only while pending (`api.php:1236-1274`). |
| `update_pending_job` | JSON | Replaces prompt/settings only while pending (`api.php:1275-1351`). |
| `cancel_job` | JSON | Marks an active owned job cancelled (`api.php:1436-1452`). |
| `delete_job` | JSON | Deletes owned job, events, and files (`api.php:1453-1471`). |
| `clear_finished` | POST | Deletes the caller's terminal jobs (`api.php:1472-1493`). |
| `request_comfy_start`, `request_comfyui_start`, `start_comfy` | JSON | Three aliases that queue a `start_comfy` command (`api.php:1715-1726`). |
| `request_worker_restart` | JSON | Queues a worker restart request (`api.php:1727-1736`). |
| `cleanup_uploads` | POST | Removes orphaned server uploads (`api.php:1792-1799`). |

### Session-or-worker reads

`require_any()` accepts either a browser session or worker token. Worker-token callers and admin sessions receive global job visibility; normal users are scoped to their own rows (`api.php:159-209`).

| Action | Effect |
|---|---|
| `job_file` | Streams an authorized input, second input, or output (`api.php:1352-1363`). |
| `projects` | Lists active projects (`api.php:1368-1372`). |
| `default_workflow` | Streams the default API workflow JSON (`api.php:1373-1381`). |
| `project_workflow` | Streams an active project's workflow (`api.php:1382-1396`). |
| `dashboard_cached` | Returns a cached scoped dashboard (`api.php:1397-1404`). |
| `dashboard` | Returns a live scoped dashboard (`api.php:1405-1411`). |
| `jobs` | Returns scoped jobs (`api.php:1412-1422`). |
| `job_detail` | Returns one authorized job and up to 80 events (`api.php:1423-1435`). |
| `diagnostics` | Checks DB, directories, workflows, and worker state (`api.php:1652-1704`). |
| `stats` | Returns worker statistics and triggers watchdog checking (`api.php:1705-1714`). |

### Worker-token protocol

| Action | Method/input | Effect |
|---|---|---|
| `worker_claim` | POST JSON | Long-polls and atomically claims a pending job (`api.php:1494-1532`). |
| `update_job`, `update_progress` | POST JSON | Updates status/progress/node/error and appends events (`api.php:1533-1572`). |
| `check_cancel` | POST JSON | Reports cancellation state (`api.php:1573-1581`). |
| `upload_result` | Multipart `video` | Stores output and marks job done (`api.php:1584-1619`). |
| `sync_stats` | POST JSON | Writes aggregate and per-worker telemetry (`api.php:1620-1651`). |
| `worker_control` | POST JSON | Heartbeat plus command/restart consumption (`api.php:1737-1791`). |
| `worker_ping` | POST | Token/liveness check (`api.php:1800-1805`). |

## Admin API

`admin.php?ajax=<action>` is behind a file-level admin session check. Every POST action uses a shared CSRF check (`admin.php:9-51,89-182`).

| Action | Method | Effect |
|---|---|---|
| `list_projects` | GET | Lists every project. |
| `list_users` | GET | Lists user metadata without password hashes. |
| `delete_project` | POST JSON | Deletes project row and workflow file. |
| `toggle_project` | POST JSON | Flips project active state. |
| `save_project` | POST multipart | Inserts/updates project and optional validated JSON workflow. |
| `delete_user` | POST JSON | Deletes a user; no last-admin or self-delete guard is present. |
| `save_user` | POST JSON | Inserts/updates bcrypt-backed user and propagates username changes to jobs. |

## SQLite data model

Database: `db.sqlite`, with WAL and busy timeout configuration. The database, `-wal`, and `-shm` files are ignored by Git and blocked by `.htaccess`.

| Table | Purpose |
|---|---|
| `comfy_jobs` | Core queue and job state: prompts, file references, settings JSON, Comfy prompt ID, worker targeting, ownership, state/progress/error, and timestamps (`install.php:95-121`). |
| `comfy_events` | Append-only per-job event/audit log (`install.php:122`). |
| `rate_limits` | Per-IP job-creation timestamps (`install.php:123`). |
| `comfy_users` | Username, bcrypt hash, role, active state, and login metadata (`install.php:124`). |
| `comfy_worker_tokens` | HMAC token hash, label, issuer, active/expiry state, and last-seen client metadata (`install.php:125`, `config.example.php:35-103`). |
| `comfy_projects` | Project name, input type, workflow path, settings JSON, active state, and ordering (`install.php:48-85`). |
| `comfy_login_failures` | IP/username timestamps for login throttling (`config.example.php:257-282`). |

Schema ownership is fragmented:

- `install.php` defines the complete fresh schema.
- `api.php::ensure_schema()` repeats it and performs ad-hoc `ALTER TABLE` migrations.
- `admin.php` repeats project/user DDL.
- `app.php` repeats user-table DDL.
- `config.example.php` lazily creates token/login-failure tables.

There is no migration version table or migration tool. Existing databases are upgraded only when the relevant runtime path executes.

## Filesystem and transient state

### Web host

| Location | Contents | Lifecycle |
|---|---|---|
| `uploads/input_<timestamp>_<random>.<ext>` | Original/cropped user input images | Retained while referenced by jobs; orphan cleanup is reference based. |
| `outputs/job_<id>_<timestamp>_<random>.<ext>` | Uploaded render results | Retained until job deletion/auto-purge; direct web access is allowed. |
| `cache/dashboard_<sha1>.json` | Per-scope dashboard snapshots | 6-12 second TTL and periodic pruning. |
| `cache/.dashboard_buster` | Cache invalidation timestamp | Touched after material state changes. |
| `cache/wake_worker.flag` | Hint that work is available | Removed when a worker claims a job. |
| `cache/stats.json` | Aggregate/latest telemetry | Overwritten by workers. |
| `cache/stats_workers.json` | Per-worker heartbeat, GPU, RAM, and Comfy state | Entries older than 24 hours are pruned. |
| `cache/worker_restart_requests.json` | Pending restart requests | Read/modified by worker control calls; approximately one-hour TTL. |
| `cache/worker_commands.json` | Pending commands such as `start_comfy` | Read/modified by worker control calls; approximately one-hour TTL. |
| `cache/worker_watchdog_last.txt` | Watchdog throttle | Limits repeated watchdog work. |
| `cache/privacy_cleanup.flag` | Cleanup throttle | Limits automatic cleanup frequency. |
| `project_workflows/<id>_<slug>.json` | Admin-uploaded project workflow | Deleted with the project. |
| `downloads/ComfyW_AUTOINSTALACE_CISTA.zip` | Optional fixed installer package | Not present in Git; publicly streamed by PHP if deployed. |

JSON cache writes use temp-file plus rename (`api.php:609-620`), which protects individual file replacement. Multi-request read-modify-write operations are not locked, so concurrent updates to command/restart maps can overwrite each other.

### GPU PC

| Location | Contents | Lifecycle |
|---|---|---|
| `<worker-dir>/tmp_worker/job_<id>_<timestamp>/` | Downloaded inputs and copied result | Always removed in `process_job()` finally block, including failures (`worker_comfy.py:1809-1813,1920-1923`). |
| `<worker-dir>/tmp_worker/ltx23_i2v_template.web-cache.json` | Last remotely downloaded default workflow | Overwritten on a successful refresh; no expiry. |
| ComfyUI input directory | Worker-uploaded source images | Retention is controlled by ComfyUI/operator, not this worker. |
| ComfyUI output directory | Native generated outputs | Worker downloads but does not delete these files. |
| ComfyUI queue/history/database | Prompt state and history | External to this repository. |

## Workflow inventory

### Runtime API workflows

| File | Purpose | Important nodes/models |
|---|---|---|
| `workflows/ltx23_i2v_template.json` | LTX 2.3 one-image image-to-video | 46 API nodes; checkpoint `ltx-2.3-22b-dev-fp8.safetensors`; `LoadImage` 269; protected image-hold nodes `320:288`, `320:296`, bypass node `320:302`; `SaveVideo` 75. |
| `workflows/ltx23_flf2v_template.json` | LTX first/last-frame video ("2 PICT") | 34 API nodes; first/last `LoadImage` nodes 31 and 39; `SaveVideo` 68; same LTX checkpoint. |
| `workflows/flux2_edit_template.json` | Flux.2 Dev still-image editing | `UNETLoader` with `flux2_dev_fp8mixed.safetensors`, Flux guidance/scheduler nodes, turbo LoRA switch, `SaveImage` 9. |
| `workflows/firered_edit_template.json` | FireRed Image Edit 1.1 still-image editing | FireRed transformer, Qwen edit encoders, Lightning-LoRA controls, `SaveImage` 9. |

The root `ltx23_i2v_template.json` is byte-for-byte identical to `workflows/ltx23_i2v_template.json`. It is redundant and not the runtime path used by `default_workflow`.

### UI-format authoring workflows

| File | Purpose |
|---|---|
| `workflows/video_ltx2_3X_ui_workflow.json` | Native ComfyUI UI export containing the `320:*` LTX i2v subgraph from which the API workflow appears to derive. |
| `workflows/video_ltx2_3_flf2v_image_to_image.json` | Native ComfyUI UI export containing the `129:*` FLF2V subgraph. |

These two files are not loaded by PHP or the worker. They are source/reference artifacts. Equivalent UI exports for Flux.2 and FireRed are not present.

### Project catalog

`project_workflows/projects_ltx23_update.json` contains four importable project definitions:

1. `ltx23_i2v`
2. `ltx23_flf2v`
3. `flux2_edit`
4. `firered_edit`

Each definition supplies a workflow path, input type, default settings, and node-role mapping used by the application/worker. It is imported into `comfy_projects` by install/runtime schema code.

## Worker internals

`worker_comfy.py` is a 1,953-line procedural module with two trivial exception classes and no domain classes.

### Main function groups

| Area | Functions/lines |
|---|---|
| Configuration and workflow path resolution | `worker_comfy.py:35-108` |
| Activity, restart, and watchdog state | `worker_comfy.py:120-192` |
| ComfyUI process start/control | `worker_comfy.py:194-290,616-628,1768-1801` |
| Worker heartbeat/control thread | `worker_comfy.py:292-359` |
| Remote PHP API client | `worker_comfy.py:365-486` |
| GPU/RAM/Comfy telemetry | `worker_comfy.py:488-628` |
| Input download/normalization/upload | `worker_comfy.py:630-687` |
| Comfy object/model introspection | `worker_comfy.py:689-781` |
| LTX-specific workflow protection | `worker_comfy.py:747-923` |
| Workflow loading and caching | `worker_comfy.py:926-994` |
| Generic workflow patching | `worker_comfy.py:996-1464` |
| Prompt submission/watch/history/output | `worker_comfy.py:1466-1766` |
| Per-job orchestration | `worker_comfy.py:1803-1923` |
| Main poll loop | `worker_comfy.py:1924-1953` |

### Configuration

Important environment variables include:

- Remote server: `PZ_COMFY_API`, `PZ_COMFY_TOKEN`, `PZ_COMFY_WORKFLOW_URL`, `PZ_COMFY_WORKFLOW`, `PZ_WORKER_ID`.
- Local ComfyUI: `COMFY_BASE`, `PZ_COMFY_START_CMD`, `PZ_COMFY_START_CWD`, `PZ_COMFY_EXE`, `PZ_COMFY_EXTRA_ARGS`, `PZ_COMFY_FORCE_SAFE_START`.
- Polling/control: `PZ_COMFY_POLL`, `PZ_COMFY_LONGPOLL`, `PZ_COMFY_STATS`, `PZ_COMFY_RESTART_EXIT_CODE`, `PZ_WORKER_WATCHDOG_SECONDS`, and control-loop intervals.

Defaults are Windows oriented. `API_BASE` defaults to the original author's public host, and `COMFY_BASE` defaults to `http://127.0.0.1:8000` (`worker_comfy.py:41-48`). Generated worker ZIP launchers override the API URL/token.

### Workflow mutation strategy

The worker supports heterogeneous workflow exports by combining:

1. Placeholder replacement such as `__POSITIVE_PROMPT__`, `__IMAGE_FILENAME__`, and dimension placeholders.
2. Node IDs for known LTX graphs.
3. `class_type`, node title, field name, filename extension, and value-shape heuristics.
4. ComfyUI `/object_info` introspection to repair model filename choices.
5. LTX-specific post-patch assertions for image-hold wiring.

`auto_patch_workflow_nodes()` is the largest and most fragile region (`worker_comfy.py:1076-1271`). It can make new workflows work without explicit adapters, but broad string/title matching can silently patch the wrong input or fail to patch an unfamiliar graph.

Per-project workflow override is implemented by temporarily replacing the module-global `load_workflow` function during `build_workflow()` (`worker_comfy.py:1843-1858`). Current processing is single-threaded, but this is fragile global-state coupling.

## Security and trust model

### Existing controls

- Session cookie: custom name, strict mode, HttpOnly, SameSite=Lax, Secure on HTTPS (`config.example.php:150-168`).
- CSRF: header/form token checked with `hash_equals` (`config.example.php:180-186`).
- Passwords: bcrypt hashes through PHP password APIs.
- Worker tokens: random `pzwrk_...` values, HMAC-SHA256 at rest, expiry/revocation metadata (`config.example.php:35-103`).
- Login throttle: 12 failures per 15 minutes per IP.
- Job creation throttle: 200 per hour per IP.
- Non-admin users: scoped to `user_id` or matching legacy username rows (`api.php:186-209`).
- Sensitive extensions/config/DB/docs/workflows: blocked by root/subdirectory `.htaccess`.
- Job cancellation: terminal-state race protection.
- Uploaded paths: `safe_join` checks and extension/MIME validation.

### Material risks

#### 1. Conditional installer archive disclosure - high

`download_installer.php` has no session or token check and streams `downloads/ComfyW_AUTOINSTALACE_CISTA.zip` (`download_installer.php:1-15`). The directory `.htaccess` blocks direct requests, but the PHP script bypasses that protection by reading the file server-side. `SECURITY.md` explicitly says generated packages in `downloads/` contain production `config.php` and `db.sqlite` (`SECURITY.md:7-12`).

The file is absent from Git, so the repository checkout itself is not leaking it. A deployed installation becomes vulnerable if that expected ZIP is present with the documented contents.

#### 2. User-to-worker privilege expansion - high in untrusted multi-user deployments

`download_worker.php` checks only `authenticated`, not admin role (`download_worker.php:8-16`). It then creates a new worker token and places it in the ZIP launcher (`download_worker.php:59-84`).

A worker token receives global job access (`api.php:176-193`), can claim arbitrary pending jobs, download their input images, update state, and upload results. Therefore role `user` is not an isolation boundary if users are allowed to download worker packages.

This may be intentional for a trusted household/team deployment, but conflicts with the presence of per-user job scoping and should be treated as a trust-model decision, not an implementation detail.

#### 3. Public output paths - high for private media

`outputs/` intentionally lacks deny rules because playback uses web-accessible files (`README.md:47-49`). API authorization protects `job_file`, but direct relative output paths are not access controlled. Filenames include random data, reducing guessability but not protecting copied URLs, logs, browser history, or referrers.

#### 4. Legacy master-login flag is ineffective - medium

`DISABLE_LEGACY_MASTER_LOGIN` is set to true in the example config but has no reader. Every login surface continues to fall back to the shared config credentials. Operators cannot actually disable this path without code changes.

#### 5. Cache command queues can lose concurrent writes - medium

Atomic rename avoids partial JSON files, but command/restart maps use unlocked read-modify-write sequences. Concurrent PHP requests can both read the same old value and overwrite each other's changes (`api.php:609-620,745-772,773-886`).

#### 6. Worker failure evidence is ephemeral - medium operational impact

Per-job files are deleted even after failure and cleanup errors are ignored (`worker_comfy.py:1920-1923`). Logging is stdout-only. Several heartbeat/stats exceptions are swallowed or logged only at DEBUG while the configured level is INFO (`worker_comfy.py:110-115,292-359,600-628`).

#### 7. Unofficial translation dependencies - low/medium

Translation relies on unauthenticated public endpoints without an SLA. Failures fall back to the original prompt, so the job may continue with unexpected language rather than fail clearly (`api.php:263-346`).

## Engineering assessment

### What is done well

- The architecture fits cheap shared hosting: SQLite and outbound-only worker polling require no inbound connection to the GPU PC.
- Worker tokens are not stored in plaintext on the server.
- Job ownership checks are centralized enough to cover normal API reads/writes.
- Cancellation is guarded on both status update and final upload.
- File references are retained deliberately for reruns and cleaned using reference checks.
- Dashboard caching reduces repeated heavy SQLite work.
- Worker health, GPU stats, control commands, and long-render watchdog behavior are present.
- LTX i2v has explicit safeguards preventing generic mutation from corrupting critical image-hold nodes.
- All checked PHP, Python, JavaScript, and JSON files are syntactically valid.

### Main maintainability problems

1. **Large mixed-responsibility files.** `api.php`, `app.php`, and `worker_comfy.py` each combine multiple layers and global state.
2. **Schema duplication.** Table definitions are copied across up to five files.
3. **Validation duplication.** Job setting clamps are repeated in batch create, single create, rerun, and pending update paths.
4. **Login duplication.** Three independent handlers implement nearly the same authentication sequence.
5. **Heuristic workflow mutation.** Support for new graphs depends on titles/class names rather than a validated adapter/schema.
6. **No formal migrations.** Runtime `CREATE TABLE IF NOT EXISTS` and swallowed `ALTER TABLE` exceptions replace versioned migration state.
7. **No automated tests.** No unit, integration, browser, or workflow fixture tests exist.
8. **No dependency manifests.** There is no Composer file, Python requirements/lock file, Node package manifest, or CI workflow.
9. **Dense embedded frontend.** `app.php` contains hand-compacted CSS/JS with extremely long lines, making review and change isolation difficult.
10. **Broad exception swallowing.** Several schema, telemetry, cleanup, and token helper failures become empty/default results.
11. **Stale/dead artifacts.** `RestartRequested`, an unused `functools` import, duplicate root workflow JSON, static `index.html`, and hard-coded Puppeteer scripts have unclear current ownership.

### Test/tooling reality

The `tools/*.js` files are not a usable test suite:

- They depend on Puppeteer, but there is no `package.json`.
- They reference a hard-coded Chrome binary under `/home/claude/.cache/...`.
- They open missing `/home/claude/prev_*.html` files.
- No CI configuration invokes them.

Static validation performed during this research:

- Every PHP file passes `php -l`.
- `worker_comfy.py` compiles successfully.
- Every tracked workflow/project JSON parses successfully.
- Every `tools/*.js` file passes `node --check`.

This confirms syntax only, not runtime correctness.

## Documentation status

Authority order:

1. Current executable source and workflow JSON.
2. `project_workflows/projects_ltx23_update.json`.
3. `README.md` and `SECURITY.md`, except where contradicted by source.
4. `docs/*.txt` as historical context only.

`docs/` contains 21 Czech notes totaling about 301 lines. They were all added in the initial repository import and describe earlier LTX-only release/update packages. They do not mention Flux.2, FireRed, or photo editing. Some low-level LTX node claims remain accurate, but the directory is not a current architecture guide.

Known documentation drift:

- Installer reset warnings contradict current idempotent behavior.
- README describes `workflows/` as LTX templates even though photo-edit templates are present.
- The name and UI text still say "FTP worker mode" although no runtime FTP client exists.
- Security guidance recognizes sensitive ZIPs but does not identify that `download_installer.php` publicly proxies one.

## Deployment and runtime prerequisites

### Web host

- PHP 8+
- PDO and PDO SQLite
- Apache `.htaccess` support; expected modules include authorization and headers
- Writable repository runtime directories
- Sufficient PHP upload/body/time limits for images and up to 2 GB configured output size
- Optional `fileinfo` and cURL; code contains weaker/fallback paths without them
- Outbound HTTPS if prompt translation is enabled

### GPU PC

- Python 3
- Required package: `requests`
- Optional packages: `websocket-client` and `psutil`
- Local ComfyUI, default `127.0.0.1:8000`
- Correct custom nodes and model files for selected workflows
- Optional NVIDIA `nvidia-smi`
- External supervision capable of restarting worker exit code 75

The generated launcher is strongly Windows oriented. POSIX worker code paths exist, but path discovery and automatic ComfyUI start behavior are primarily designed around Windows installations.

## Recommended reading order

1. This file for system boundaries and data ownership.
2. `config.example.php:20-198` for deployment constants and security primitives.
3. `install.php:34-156` and `api.php:25-224` for schema/auth foundations.
4. `api.php:939-1809` for all browser/worker actions.
5. `worker_comfy.py:1924-1953` and `worker_comfy.py:1803-1923` for top-level runtime flow.
6. `worker_comfy.py:926-1464` for workflow acquisition and mutation.
7. `project_workflows/projects_ltx23_update.json` for project-to-workflow mappings.
8. The four API workflow templates under `workflows/`.
9. `app.php` and `admin.php` only after the backend contracts are understood.

## Open questions that static research cannot resolve

- What does the deployed `config.php` contain, and is `DISABLE_LEGACY_MASTER_LOGIN` expected to work?
- Is `downloads/ComfyW_AUTOINSTALACE_CISTA.zip` deployed in production, and what exactly is inside it?
- Are ordinary application users trusted to receive global worker credentials?
- Is unauthenticated direct output access an accepted product requirement?
- Does the production host honor every repository `.htaccess` directive?
- Which landing page is actually intended: `index.html` or `index.php`?
- Which ComfyUI version, custom-node revisions, and model filenames are supported as a tested set?
- What supervisor restarts the worker after exit code 75 or an unhandled crash?
- How many simultaneous workers/PHP-FPM requests are expected, and have cache queue races occurred?
- Are failed-job inputs/workflows/logs retained anywhere outside this code?
- Were UI-format source workflows for Flux.2 and FireRed omitted intentionally?

## Bottom line

This is not an FTP worker in the protocol sense. It is an HTTP-polled PHP/SQLite job service with a local ComfyUI adapter. Its strongest design choice is the simple deployment topology; its weakest areas are trust-boundary inconsistencies, public artifact handling, monolithic duplicated code, and untested heuristic workflow mutation.

Before treating it as a multi-user production service, the installer download path, worker-token authorization, output-file access model, and ineffective legacy-login flag need explicit product decisions and remediation. For a single trusted operator on controlled hosting, the existing architecture can work, but maintenance currently depends on careful manual testing and knowledge concentrated in the source rather than reliable tests or documentation.
