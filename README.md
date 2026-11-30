# Ako Memo – Nextcloud App

Ako Memo is a free flashcard app (spaced repetition) as a native
Nextcloud app: adaptive review algorithms (SM2, FSRS, Leitner),
multi-device sync, no telemetry – all data stays on your own
Nextcloud infrastructure.

## What this repository contains

1. **The sync server as a working prototype (PHP).**
   It manages the relational database and provides the
   sync API (LMW protocol: last-write-wins with tombstones,
   bulk transfer, sync sessions, device registration).
   It is installable and covered by PHPUnit tests.

2. **The specification** for the remaining modules of the app:
   web client, review algorithms, REST API, dashboard,
   import/export.

3. **Static UI mocks** of the planned views.

4. **A Docker setup** for starting the Nextcloud environment and
   running the tests.

## Sync server

It serves as the reference for the sync concept: the standalone
Ako desktop app (a separate project) already synchronizes with
exactly this Nextcloud backend. The code in this repository is
traceable end to end – from the table structure through the sync
services to the API.

Compiled binaries of the client are available on request –
open [this issue](https://github.com/ol-i/ako-memo-nc/issues/1)
if you would like to test the sync.

## Contents

- [`lib/`](./lib) – PHP source code of the Nextcloud app
  (sync services, controllers, data layer, migrations)
- [`tests/`](./tests) – PHPUnit tests (sync services, controllers,
  auth guards, EntityService)
- [`appinfo/`](./appinfo) – app metadata and routes (sync API)
- [`compose.yaml`](./compose.yaml) + [`scripts/`](./scripts) –
  Docker setup: start the Nextcloud environment, enable the app,
  run the tests
- [`docs/SPEC.md`](./docs/SPEC.md) – architecture specification:
  data model (with ER diagrams), REST API design, sync protocol,
  algorithms, web client requirements, roadmap
- [`docs/SPEC-Sync.md`](./docs/SPEC-Sync.md) – sync protocol in detail
  (LMW, timestamps, entity formats, conflict resolution)
- [`docs/ui-mocks/`](./docs/ui-mocks/) – static UI mocks of the
  planned views (Memo, Training, Template, Stats)

## Development and tests

The tests require a Nextcloud environment (OCP classes). The
repository includes a Docker setup:

```bash
cp .env.example .env   # adjust the password
scripts/bootstrap-nextcloud.sh        # start Nextcloud, enable the app
scripts/run-phpunit-in-container.sh   # run PHPUnit inside the container
```

Nextcloud then runs at `http://localhost:8080`.

### VS Code Dev Container

If you do not have PHP or Docker Compose set up locally, you can open the
repository directly in a [VS Code Dev Container](https://code.visualstudio.com/docs/devcontainers/containers).
The container is based on the official `nextcloud:34-apache` image: it
installs Composer, enables the app, applies migrations, and runs the test
suite on first start. No local PHP installation required.

## Target platform

- **Nextcloud:** 34
- **Server:** PHP ≥ 8.2 (OCP interfaces)
- **Web client (planned):** Vue 3 + Vite (the standard of the
  official Nextcloud apps)

## License

to be decided (open source)
