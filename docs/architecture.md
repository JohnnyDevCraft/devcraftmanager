# Architecture

## Overview

DevCraft Manager is a Laravel monolith with three entry surfaces that share one service layer:

```
DevCraft Service ──(OAuth token + X-Installation-Key)──▶ /api/v1  ─┐
Browser (operator) ──(session auth)─────────────────────▶ Livewire ─┼─▶ Services ─▶ MySQL
AI assistant ──(OAuth token, mcp:read / mcp:write)──────▶ /mcp     ─┘
```

- **`/api/v1`** — the synchronization and directive-delivery API used by DevCraft services (see [synchronization.md](synchronization.md)).
- **Livewire pages** — the responsive dashboard, built from Livewire 4 single-file components with Flux UI, supporting light and dark themes.
- **`/mcp`** — a remote MCP server (Laravel MCP) for AI assistants (see [mcp.md](mcp.md)).

## Layers

### Services (`app/Services`)

- `Sync\SyncService` — sessions, batches, cursors, tombstones, deletion reconciliation. Per-entity mapping lives in `Sync\Appliers\*` (one applier per synchronized entity type).
- `Directives\DirectiveService` — the single path for queuing directives. Web pages, MCP tools and the REST API all call this service, so validation, authorization, idempotency, staleness rejection and auditing behave identically everywhere.
- `BlockerService` — derives the consolidated blocked-work view from synchronized state (work item statuses/errors, feature statuses/Block logs, repository cleanup failures). Manager never keeps a second authoritative blocker state.
- `DashboardService` — global metrics and recent activity.
- `AuditLogger` — append-only audit trail.

### Authorization

- `InstallationPolicy` defines three abilities: `view` (any role), `manage` (Owner/Administrator/Operator — may queue directives), `administer` (Owner/Administrator — settings, members, disconnect).
- Cross-installation isolation is enforced at every surface: queries are always scoped by installation id, and sync requests are bound to one installation by OAuth grant (see [oauth.md](oauth.md)).

### Models

All synchronized entities share the `SynchronizedEntity` concern (UUID keys, soft deletes, `installation()` relation, `forInstallation()` scope) and the common synchronized columns described in [data-model.md](data-model.md).

### Untrusted content

Synchronized documentation, comments and logs are treated as untrusted data. Markdown is rendered through `App\Support\Markdown`, which strips raw HTML and disables unsafe links. Long error texts are clamped in the UI so they cannot distort layouts.

## Key invariants

- DevCraft SDLC remains authoritative for all synchronized workflow state and documentation; Manager data is a read model.
- Manager never executes agents. Every write is a queued directive processed by the DevCraft service on its next synchronization cycle (≈60 s).
- Workflow history records only what the source reported; transitions observed during polling carry `occurred_at = null` rather than a fabricated time.
- Deletion reconciliation only happens after a complete authoritative snapshot (Full/Reconciliation session) or an explicit per-record deletion.
