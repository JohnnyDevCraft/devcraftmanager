# Directives

A directive is a persisted instruction queued for one DevCraft installation. Manager never executes anything itself: the DevCraft service fetches pending directives on its synchronization cycle and processes them with its local workflow and automation rules, then reports what actually happened.

## Types

- `MarkWorkItemReady` — requires a Work Item target.
- `RerunWorkItemInit` — requires a Work Item target.
- `RunFeature` — requires a Feature target.
- `MoveFeature` — requires a Feature target and a valid `target_status`.
- `UnblockFeature` — requires a Feature target.
- `ReturnFeature` — requires a Feature target and a valid `target_status`.
- `CompleteFeature` — requires a Feature target.
- `AddFeatureComment` — requires a Feature target and `instructions`.
- `ProvideInstructions` — requires a Work Item or Feature target and `instructions`.
- `DismissWorkItemError` — requires a Work Item target.

## Lifecycle

```
Pending ─▶ Acknowledged ─▶ InProgress ─▶ Completed | Failed | Rejected
   │                                        
   └──────────▶ Expired / Canceled
```

- Queuing requires `remote_directives_enabled` on the installation and the `manage` ability (Owner/Administrator/Operator).
- **Idempotency**: `(installation_id, idempotency_key)` is unique; re-submitting the same key returns the existing directive.
- **Staleness rejection**: when `expected_status` or `expected_source_revision` is supplied and the target has moved on, the directive is refused instead of queued. The web UI and MCP tools send the status the issuer was looking at.
- **Expiry**: directives carry `expires_at` (default 24 h, `devcraft.directives.default_ttl_minutes`). Overdue directives transition to `Expired` and are not delivered. Queued directives survive outages — they are simply delivered on the next successful poll within their lifetime.
- Every status change is recorded as an append-only `directive_events` row, deduplicated by `(directive_id, source_event_id)` when the source supplies event ids.
- Every queued directive is audited (`audit_logs`, action `directive.queued`).

## Service contract

Fetch work:

```json
GET /api/v1/directives/pending
{ "data": [ { "id": "…", "type": "RunFeature", "feature_source_id": "cccc…", "status": "Pending", "instructions": null, "target_status": null, "idempotency_key": "…", "expires_at": "…" } ] }
```

Acknowledge, then report progress and the final outcome:

```json
POST /api/v1/directives/{id}/acknowledge
{}

POST /api/v1/directives/{id}/events
{ "source_event_id": "e1…", "new_status": "InProgress", "occurred_at": "2026-12-04T15:00:01Z" }

POST /api/v1/directives/{id}/events
{
  "source_event_id": "e2…",
  "new_status": "Completed",
  "message": "Feature moved to Clarification.",
  "result": { "feature_status": "Clarification" },
  "occurred_at": "2026-12-04T15:00:09Z"
}
```

A directive the local workflow refuses should be reported with `new_status: "Rejected"` and a message; a failure with `new_status: "Failed"`. Manager reflects whatever the service reports — a queued directive is never presented as completed until the service says so, and the resulting Work Item/Feature state only changes when the next synchronization uploads it.
