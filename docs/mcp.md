# MCP Server

DevCraft Manager exposes a remote MCP server at `POST /mcp`, built with Laravel MCP and authenticated with OAuth via Laravel Passport (see [oauth.md](oauth.md)). `Mcp::oauthRoutes()` provides OAuth 2.1 discovery and dynamic client registration, so standards-compliant MCP clients can connect with no manual client setup.

- Read tools require the `mcp:read` scope; write tools require `mcp:write`.
- Visibility follows the same `InstallationPolicy` as the dashboard: users only see installations they hold a role on, and only Owner/Administrator/Operator may queue directives.
- MCP and the web dashboard share `DirectiveService`, so validation, idempotency, staleness rejection, authorization and auditing are identical.
- Synchronized documentation, comments and logs are untrusted data; the server's instructions tell clients so, and no agent configurations, library content, shell execution or credentials are exposed.

## Read tools

- `list_systems` — connected installations with connectivity status.
- `get_system_status` — one installation: versions, heartbeats, sync timestamps, last sync error, and whether the last sync was partial (`last_sync_partial`, `last_partial_sync_at`, `last_partial_sync_message`) with the `open_rejection_count`. `list_systems` carries the same partial fields.
- `get_development_summary` — global or per-system counts of active/blocked work and features per workflow status.
- `list_projects`, `get_project` — projects and their repositories/active-work counts. A local-only project returns `remote_repo_url: null` and `local_only: true`.
- `get_project_documentation` — one documentation type (`architecture`, `discovery`, `theme`, `design`, `standards`, `model`, `governance`) or all of them.
- `list_repo_groups`, `list_repositories` — repository groups and working copies.
- `list_work_items`, `get_work_item` — work items with projects (writes vs reference-only), features, errors and workflow history.
- `list_features`, `get_feature` — features with branch, repo group, timing and history.
- `list_feature_documents` — document **metadata only** (type, filename, size, hash, sync time); contents are never bulk-returned.
- `get_feature_document` — one document's contents, type and synchronization timestamp, with bounded retrieval via byte `offset`/`length` for large documents.
- `get_feature_logs` — comments and workflow logs.
- `list_blockers` — blocked features (with latest Block log), blocked/erroring work items, repo cleanup failures.
- `list_directives`, `get_directive_status` — directive queues and per-directive event timelines.

## Write tools

Every write tool queues a persistent directive and returns:

```json
{ "directive_id": "…", "status": "Pending", "type": "RunFeature", "queued": true, "note": "…poll get_directive_status…" }
```

The reported status is the directive's **actual current status** — a queued directive is never reported as completed.

- `mark_work_item_ready`, `rerun_work_item_init`, `dismiss_work_item_error`
- `run_feature`, `advance_feature` (next lifecycle status), `move_feature`, `unblock_feature`, `return_feature`, `complete_feature`
- `add_feature_comment`
- `send_directive` — generic escape hatch for any supported directive type.

## Connecting

Point an MCP client at `https://<host>/mcp`. With dynamic client registration the client discovers `/.well-known/oauth-authorization-server`, registers itself, and sends the user through the authorization-code + PKCE flow. For manual testing: `php artisan mcp:inspector mcp` (supply a bearer token with the required scopes).
