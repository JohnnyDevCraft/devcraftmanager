# Synchronization

The synchronization API lives under `/api/v1` and is authenticated with a Passport token carrying the `sync` scope plus the `X-Installation-Key` header (see [oauth.md](oauth.md)). The full request/response shapes are in [openapi.yaml](openapi.yaml).

## Endpoints

- `POST /api/v1/installations/register` — create or re-register the installation and bind the OAuth grant.
- `GET  /api/v1/installations/current` — the installation as Manager sees it.
- `POST /api/v1/installations/heartbeat` — liveness, aggregate counts, versions.
- `GET  /api/v1/sync/cursors` — per-entity cursors (epoch + last applied revision) so the service knows where to resume.
- `POST /api/v1/sync/sessions` — open a session (`Full`, `Incremental` or `Reconciliation`).
- `PUT  /api/v1/sync/sessions/{sessionId}/batches/{batchNumber}` — upload one batch of records for one entity type.
- `POST /api/v1/sync/sessions/{sessionId}/complete` — close the session.
- `GET  /api/v1/directives/pending` — directives awaiting execution.
- `POST /api/v1/directives/{directiveId}/acknowledge` — acknowledge receipt.
- `POST /api/v1/directives/{directiveId}/events` — report execution progress/outcome.
- `POST /api/v1/installations/disconnect` — disconnect and revoke grants.

## Entity types and ordering

Batches are uploaded in dependency order:

`projects` → `repo_groups` → `repos` → `work_items` → `work_item_projects` → `features` → `feature_docs` → `feature_logs`

A record referencing a parent that has not been synchronized fails the batch with `422`.

## Record envelope

```json
{
  "source_id": "9c2f6f3e-0a44-4f7e-9f1c-0d2b7f6e1a11",
  "source_revision": 42,
  "deleted": false,
  "data": { "…entity fields, snake_case…" }
}
```

- `source_id` — the DevCraft GUID, stable for the record's lifetime.
- `source_revision` — a monotonically increasing revision. Manager applies a record only when its revision is greater than the stored one, making uploads idempotent and order-tolerant.
- Parent references are sent as source ids: `project_source_id`, `repo_group_source_id`, `work_item_source_id`, `feature_source_id`, `repo_source_id`.
- Deletions send `"deleted": true` (optionally with `deleted_at`); Manager records a tombstone and soft deletes the row.

### Example: full synchronization session

```json
POST /api/v1/sync/sessions
{ "client_request_id": "1f1e…", "sync_type": "Full", "source_epoch": "7b3a…" }

PUT /api/v1/sync/sessions/{id}/batches/1
{
  "entity_type": "projects",
  "payload_hash": "<sha256 of records json>",
  "records": [
    {
      "source_id": "aaaa…",
      "source_revision": 7,
      "data": {
        "name": "DevCraft Manager",
        "description": "Central dashboard.",
        "remote_repo_url": "https://github.com/JohnnyDevCraft/DevCraft.Manager",
        "architecture": "# Architecture\n…",
        "discovery": "# Discovery\n…",
        "theme": null,
        "design": null,
        "standards": "# Standards\n…",
        "model": "# Model\n…",
        "governance": "# Governance\n…"
      }
    }
  ]
}

PUT /api/v1/sync/sessions/{id}/batches/2
{
  "entity_type": "feature_docs",
  "payload_hash": "…",
  "records": [
    {
      "source_id": "bbbb…",
      "source_revision": 12,
      "data": {
        "feature_source_id": "cccc…",
        "type": "Spec",
        "file_name": null,
        "contents": "# Spec\n\nThe feature shall…",
        "content_hash": "<sha256 of contents>"
      }
    }
  ]
}

POST /api/v1/sync/sessions/{id}/complete
{}
```

## Guarantees

- **Idempotent requests.** Re-sending a session start with the same `client_request_id` returns the same session; re-sending a batch number with the same `payload_hash` is acknowledged without reprocessing; a duplicate batch number with *different* content is rejected with `409`.
- **Transactional batches.** Each batch is applied in a database transaction; a failed batch changes nothing.
- **Recovery after connection failure.** After a drop, the service re-sends the session start (same `client_request_id`), continues with the next batch, and completes. `GET /sync/cursors` reports what was applied.
- **Source epoch reconciliation.** Cursors are bound to a `source_epoch`. An incremental batch against a different epoch is rejected with `409`; a Full/Reconciliation session adopts the new epoch and resets the cursor.
- **Deletion synchronization.** Explicit deletions tombstone the record. After a *completed* Full/Reconciliation snapshot, records of the synchronized entity types that the snapshot did not mention are tombstoned and soft deleted. Incremental sessions never reconcile deletions.
- **Tombstones win.** A record whose revision is at or below its tombstone's revision is never recreated by a stale request.
- **Document efficiency.** `feature_docs` carry a SHA-256 `content_hash`, verified server-side. Unchanged documents (same revision) are skipped — contents are not retransmitted on every polling cycle; only new or changed documents are uploaded after the initial full synchronization.
- **Limits.** `devcraft.sync.max_batch_records` (default 500) and `devcraft.sync.max_document_bytes` (default 5 MB) are configurable; oversized payloads are rejected with `422`. Large datasets are paginated across numbered batches.
- **Isolation.** Sessions, batches, records and directives are always scoped to the authenticated installation; cross-installation access returns `404`/`403`.
- **Byte fidelity.** The global string-trimming middleware is disabled for `api/v1/sync/*`, so document contents survive byte-for-byte (verified by hash).
