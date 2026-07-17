---
id: 0004
slug: render-supported-projects-with-deterministic-adapters
title: Render Supported Projects with Deterministic Adapters
status: open
created_at: 2026-07-17T07:51:55Z
updated_at: 2026-07-17T07:51:55Z
dependencies: 0001
---

# Render Supported Projects with Deterministic Adapters

Replace global and heuristic workflow mutation with versioned project contracts and deterministic adapters for LTX i2v, LTX first/last-frame, Flux.2 edit, and FireRed edit.

## Tasks

1. [ ] Add workflow contract and adapter fixtures
2. [ ] Define versioned project contracts
3. [ ] Implement deterministic adapters for all supported projects
4. [ ] Extract and test the ComfyUI protocol client
5. [ ] Implement render coordination and failure diagnostics

## Task details

### 1. Add workflow contract and adapter fixtures

Turn the four current runtime templates into stable fixtures with expected graph mutations and validation failures.

Expected outcome:

- Tests assert exact prompt, image, dimensions, seed, steps, CFG, frame, model, and output mappings.
- LTX image-hold wiring has explicit invariants.
- Unknown or incompatible graphs fail instead of being silently guessed.

Validation:

- Every supported project has success and malformed-template cases.
- Tests detect mutation of the wrong node or input.

### 2. Define versioned project contracts

Create machine-readable project definitions under `projects/definitions/`.

Expected outcome:

- Each contract declares adapter/version, input mode, output type, template, supported settings, logical node mappings, and required assets.
- PHP and Python validate the same contract shape.
- Invalid project uploads cannot become active.

Validation:

- Contract schema tests cover all required fields and incompatible combinations.
- All four committed definitions validate.

### 3. Implement deterministic adapters for all supported projects

Build a fresh graph from each template using only declared mappings and compatible model sets.

Expected outcome:

- Adapters have one stable interface and no mutable module-global overrides.
- ComfyUI object information may select only an explicitly compatible model.
- Any temporary heuristic fallback emits a warning and has fixture coverage.

Validation:

- Adapter fixture tests pass for all normalized settings.
- Repeated and concurrent builds do not mutate cached templates or each other.

### 4. Extract and test the ComfyUI protocol client

Encapsulate upload, prompt submission, WebSocket monitoring, polling fallback, cancellation, history parsing, output download, and readiness.

Expected outcome:

- Protocol details are isolated from job orchestration.
- Timeouts and malformed responses produce typed failures.
- WebSocket loss falls back to polling without duplicating submission.
- A local fake ComfyUI implements every protocol endpoint needed by the default CPU-only suite.

Validation:

- Fake HTTP/WebSocket tests cover success, fallback, timeout, cancellation, missing output, and interrupted transfer.

### 5. Implement render coordination and failure diagnostics

Compose the worker API client, adapter, and ComfyUI client into one-job orchestration.

Expected outcome:

- One worker process handles one job at a time.
- Progress follows the specified lifecycle.
- Failed jobs retain events, prepared workflow, and correlated logs before temporary input cleanup.

Validation:

- Coordinator tests cover success, cancellation at each checkpoint, ComfyUI failure, server failure, and cleanup.
- `bin/test` completes a fixture-driven fake render for each project type without a GPU, model files, or real ComfyUI.

## References

- `.coderail/SPEC.md` — Requirements 15–19 and Workflow contract.
