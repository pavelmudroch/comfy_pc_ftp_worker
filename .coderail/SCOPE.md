# Scope Summary

## Problem / Goal

Simplify the current PHP/SQLite and Python-worker application into a maintainable Linux-hosted render service. The code should be easy to explore, deploy, replace, and operate without preserving the legacy shared-hosting or Windows deployment model.

## Context

- The application will run on a GPU-equipped Linux backend server (BE).
- A separate reverse-proxy server (RP) is the only system allowed to reach BE.
- RP authenticates and authorizes users with Microsoft accounts.
- BE is not directly user-accessible and does not enforce its own login policy.
- The current repository is a PHP/SQLite HTTP job service, Python polling worker, and ComfyUI adapter. FTP might be used as deployment-only, or will be cloned from Git.
- Current maintainability problems include monolithic files, duplicated schema/auth/validation logic, heuristic workflow mutation, missing dependency manifests, and no automated tests.

## Selected Approach

- Treat RP as the external security boundary and BE as an internal application service.
- Use a shared application scope on BE. BE receives no user identity, performs no user authentication or authorization, and does not maintain per-user ownership or visibility.
- Replace the legacy shared-hosting/Windows deployment assumptions with a Linux container deployment.
- Refactor incrementally, preserving the current PHP/Python architecture and existing user-visible behavior rather than rewriting the product.
- Keep one modular application codebase, split into cohesive, deeply explorable modules rather than large mixed-responsibility files.
- Run separate web, render-worker, and ComfyUI containers. The web and worker processes use the application build; ComfyUI uses a separately pinned image managed by the same deployment.
- Support Podman only. Hide container orchestration behind one operator-facing installation entry point.
- Installation rebuilds the application image from the current source using the build cache, replaces only containers and obsolete images owned by this application, and starts the reconciled deployment.
- Persist the database, uploads, outputs, workflows, models, custom nodes, and logs outside replaceable containers.

## Why This Approach

It matches the intended network topology, removes redundant authentication and user-ownership machinery from BE, and reduces operational steps for a single-server GPU deployment. Incremental refactoring limits behavioral risk. Separate processes isolate web and GPU failures without requiring independently maintained products, while the installer keeps the operator experience simple.

## Alternatives Considered

- Preserve the current distributed PHP host and polling GPU worker: rejected because the new deployment puts the application and GPU capacity on BE, making the split and shared-hosting compatibility unnecessary.
- Rewrite the application while preserving only behavior: rejected in favor of incremental PHP/Python refactoring to reduce migration risk.
- Combine web, worker, and ComfyUI in one container: rejected because mixed runtimes and process supervision make maintenance, upgrades, and failure isolation harder.
- Keep ComfyUI externally managed: rejected because it prevents the intended one-command setup for new operators.
- Split the codebase into independently maintained services: rejected because it adds product and release complexity without an established scaling requirement.
- Keep BE authentication as defense in depth: rejected as a product requirement; RP is the designated authentication and authorization boundary.
- Forward Microsoft identity to BE for ownership or audit: rejected; all RP-authorized users intentionally share jobs and artifacts.
- Support Docker alongside Podman: rejected to keep the supported deployment surface narrow.
- Always remove build cache or blindly reuse an existing image: rejected; cached rebuilds reflect copied or cloned source while avoiding unnecessary rebuild cost.

## Constraints

- BE must accept application traffic only from RP at the network/infrastructure layer.
- Deployment targets Linux with Podman.
- GPU access and the supported ComfyUI environment must remain available to rendering workloads.
- Database, uploads, outputs, workflows, models, custom nodes, and logs must survive container replacement and reinstall.
- Deployment must support both a Git clone and a repository copied by FTP.
- Cleanup must be ownership-scoped and must not remove unrelated Podman containers or images.
- Existing user-owned worktree content must not be deleted by installation.
- Large or license-restricted models may require operator-provided files; deployment must not assume they can be redistributed.
- RP-to-BE network restriction is mandatory because BE intentionally has no application-layer access control.

## Non-goals

- Supporting shared PHP hosting.
- Supporting Windows launchers or Windows worker installation.
- Implementing Microsoft identity or user login on BE.
- Maintaining per-user jobs, artifact visibility, roles, or audit identity on BE.
- Supporting Docker as a tested deployment runtime.
- Introducing a distributed microservice platform without a demonstrated need.
- Redistributing models or other assets whose size or license makes bundling inappropriate.
- Defining detailed APIs, schemas, module paths, command syntax, or migration steps during scope definition.

## Open Questions

- Which currently visible features and workflows form the compatibility baseline for incremental refactoring?
- Which ComfyUI version, custom-node revisions, and model filenames should be pinned as the supported runtime set?
- How should required model assets be acquired or validated when they cannot be distributed with the repository?
- What Linux distribution, Podman version, NVIDIA driver/toolkit, and GPU topology form the supported host baseline?
- What retention and backup expectations apply to persistent jobs, artifacts, models, and logs?
- What availability behavior is expected during reinstall or upgrade?

## Readiness

Ready for specification. The product boundary, trust model, migration strategy, runtime ownership, container split, persistence, and installation policy are selected. The remaining questions are specification-level compatibility, dependency pinning, asset acquisition, host prerequisites, retention, and upgrade behavior.
