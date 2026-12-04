# DevCraft Manager

DevCraft Manager is a centralized web dashboard for monitoring and managing development work occurring across multiple [DevCraft SDLC](https://github.com/JohnnyDevCraft/DevCraftSdlc) installations.

Each DevCraft installation keeps running exactly as it does today — selecting agents, executing workflows, allocating repositories and automating work locally. DevCraft Manager receives synchronized copies of that work, displays it in one place, and lets operators and AI assistants queue **directives** that the local DevCraft service executes under its own rules. Manager never runs an agent and never bypasses DevCraft's workflow restrictions.

## Capabilities

- **Global dashboard** across every connected installation: online/offline status, active and blocked work, pending and failed directives, recent activity.
- **Installation dashboards** with a Feature Board, Work Items, Projects, Repository Groups, Repositories, Blocked Work, Directives and Synchronization History.
- **Feature, Work Item and Project detail pages** including synchronized feature documents (spec, research, tasks, analysis, …), comments, workflow logs and all seven Project documentation fields, rendered as sanitized Markdown with source view and copy support.
- **Synchronization API** (`/api/v1`) for DevCraft services: registration, heartbeats, full/incremental/reconciliation sync sessions, chunked batches, deletions, tombstones and cursors.
- **Directives** queued from the web, the MCP server or the API, with idempotency, staleness rejection, expiry and a full event timeline.
- **Remote MCP server** (`/mcp`) exposing read tools (systems, projects, documentation, work items, features, documents, logs, blockers, directives) and write tools that queue directives — authenticated with OAuth via Laravel Passport.
- **OAuth 2.0** (authorization code + PKCE) for the DevCraft desktop application and MCP clients, with refresh tokens, revocation and per-installation grant binding.

## Technology

- Laravel 13 (PHP 8.4), MySQL (utf8mb4, UUID primary keys)
- Livewire 4 + Flux UI (responsive, light/dark themes)
- Laravel Passport (OAuth 2.1), Laravel MCP
- Pest test suite, Larastan static analysis

## Getting Started

```shell
composer setup          # install, migrate, build assets
php artisan migrate --seed   # optional: seeds a demo installation (test@example.com / password)
composer run dev        # serve with queue, logs and Vite
```

Create an OAuth client for the DevCraft desktop application (public, PKCE):

```shell
php artisan passport:client --public --name="DevCraft Desktop" --redirect_uri="http://127.0.0.1:53682/callback"
```

## Documentation

- [Architecture](docs/architecture.md)
- [Data Model](docs/data-model.md)
- [DevCraft Integration](docs/devcraft-integration.md)
- [OAuth](docs/oauth.md)
- [Synchronization](docs/synchronization.md)
- [Directives](docs/directives.md)
- [MCP Server](docs/mcp.md)
- [OpenAPI Specification](docs/openapi.yaml)
- [Deployment](docs/deployment.md)

## Testing

```shell
composer test       # pint check + phpstan + pest
php artisan test    # tests only
```

The suite includes a simulated DevCraft installation (`tests/Support/FakeDevCraftInstallation.php`) that drives the synchronization API end to end: registration, OAuth binding, full and incremental sync, deletions, document hashing, directives and recovery after interruption.
