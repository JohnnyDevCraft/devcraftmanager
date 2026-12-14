# Synchronization

The synchronization API lives under `/api/v1` and is authenticated with a Passport token carrying the `sync` scope plus the `X-Installation-Key` header (see [oauth.md](oauth.md)). The full request/response shapes are in [openapi.yaml](openapi.yaml).

## Endpoints

- `POST /api/v1/installations/register` — create or re-register the installation and bind the OAuth grant.
- `GET  /api/v1/installations/current` — the installation as Manager sees it.
- `POST /api/v1/installations/heartbeat` — liveness, aggregate counts, versions.
- `GET  /api/v1/sync/cursors` — per-entity cursors (epoch + last applied revision) so the service knows where to resume.
- `GET  /api/v1/sync/inventory?entity_type=…&cursor=…&per_page=…` — every source id Manager holds for one entity type, with revision, epoch and state (`live`, `source-deleted`, `inferred-deleted`); no content. Keyset pages of up to 500; follow `meta.next_cursor` until it is null. Advertised as `sync-inventory`.
- `POST /api/v1/sync/sessions` — open a session (`Full`, `Incremental` or `Reconciliation`).
- `PUT  /api/v1/sync/sessions/{sessionId}/batches/{batchNumber}` — upload one batch of records for one entity type.
- `POST /api/v1/sync/sessions/{sessionId}/complete` — close the session. Optional `status` (`Completed`, `Partial`, `Failed`), `error_message`, and `coverage_complete` (see Guarantees).
- `GET  /api/v1/directives/pending` — directives awaiting execution.
- `POST /api/v1/directives/{directiveId}/acknowledge` — acknowledge receipt.
- `POST /api/v1/directives/{directiveId}/events` — report execution progress/outcome.
- `POST /api/v1/installations/disconnect` — disconnect and revoke grants.

## Entity types and ordering

Batches are uploaded in dependency order:

`projects` → `repo_groups` → `repos` → `work_items` → `work_item_projects` → `features` → `feature_docs` → `feature_logs`

A record referencing a parent that has not been synchronized fails the batch with `422`.

## Rejected records

A batch with an invalid record is rolled back and answers `422`. The body keeps Laravel's `message` and `errors` and adds the record's identity and a reason code:

```json
{
  "message": "Referenced projects record 6f1c… has not been synchronized.",
  "errors": { "project_source_id": ["Referenced projects record 6f1c… has not been synchronized."] },
  "entity_type": "repos",
  "source_id": "0b7e…",
  "reason": "missing_parent",
  "parent": { "entity_type": "projects", "source_id": "6f1c…" }
}
```

`reason` is `missing_parent` (with `parent`) or `invalid_record`. Messages never contain class names, document contents or credentials. Batch-level errors (unknown entity type, malformed envelope, batch size) keep the plain `message` and `errors` body.

Manager keeps one open rejection per installation, entity type and source id. It is closed only when that record is later accepted (including when it arrives at a revision Manager already holds) or deleted by the source; a later successful session alone does not close it. An unchanged child rejected for a missing parent is accepted when it is sent again after the parent arrives.

## Local-only projects

A project may be sent without a remote URL only when its data carries `"local_only": true`; the URL is then stored as null and the project shows as Local-only. Without the flag a missing or blank `remote_repo_url` is rejected as before. A non-blank URL is always stored (credentials removed), whatever the flag. Advertised as `local-only-projects`.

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

- **Idempotent requests.** Re-sending a session start with the same `client_request_id` returns the same session; re-sending a batch number with the same `payload_hash` is acknowledged without reprocessing; a duplicate batch number with *different* content is rejected with `409`. A batch that a server error left `Received` is processed when the same number and content are sent again.
- **Transactional batches.** Each batch is applied in a database transaction; a failed batch changes nothing.
- **Recovery after connection failure.** After a drop, the service re-sends the session start (same `client_request_id`), continues with the next batch, and completes. `GET /sync/cursors` reports what was applied.
- **Source epoch reconciliation.** Cursors and every synchronized row are bound to a `source_epoch`. An incremental batch against a different epoch is rejected with `409` and exactly `Source epoch changed for [type]; a full synchronization is required.`; a Full/Reconciliation session adopts the new epoch. Revisions are compared only within one epoch, so a record from a newly adopted epoch applies even at a same or lower revision. Manager keeps an epoch history per installation: the first session adopts its epoch, and an adopted new epoch supersedes the previous one. A session or batch under a superseded epoch is refused with `409` and exactly `This source epoch has been superseded by a newer one for this installation.` — clients must treat it as a plain conflict, not as an epoch change.
- **Session membership.** Every session records the source ids of the live records it receives, written or not. The membership is removed when the session finishes. When an installation starts a session, its unfinished sessions with no batch for 24 hours (`devcraft.sync.abandoned_session_hours`) are closed as Failed with `Abandoned: no activity for 24 hours`, without changing sync health; an active session's membership is never touched.
- **Deletion synchronization.** Explicit deletions (source tombstones) apply in every session type; a deletion older than the stored row (same epoch) changes nothing and never lowers a tombstone's revision. Manager infers a deletion only when all of these hold: the session is Full or Reconciliation, completes as `Completed`, every batch is `Processed`, and the complete request sends `"coverage_complete": true`. It then soft deletes live rows, of the entity types that had a batch, whose source ids the session did not receive, writing `inferred` tombstones. A row written by any session after this session started is never inferred deleted. A client may declare coverage only when every record it has sent before and still has is in the session; a held, omitted or excluded record forbids it. A client that omits the field never causes an inferred deletion. Incremental sessions never infer deletions.
- **Tombstones win, inferred ones yield.** A source tombstone blocks any live record at or below its revision. An inferred tombstone yields to a live record at the same or a higher revision: the row is restored with its Manager id, documents, logs, directives and history, and the tombstone is removed.
- **Project links.** Removing and re-adding a project link gives it a new source id; Manager reuses the existing row for the same work item and project when the record is newer, so the unique pair never raises an error. A stale copy of the old link cannot take the row back.
- **Partial sessions.** A session reported `Partial`, or reported `Completed` with a batch that was not `Processed`, is stored as `Partial`. It does not update `last_successful_sync_at` or clear `last_sync_error`; it records `last_partial_sync_at` and a message, counts as contact for connectivity, and shows with the open rejection count in the dashboard, the installation pages and MCP.
- **Document efficiency.** `feature_docs` carry a SHA-256 `content_hash`, verified server-side. Unchanged documents (same revision) are skipped — contents are not retransmitted on every polling cycle; only new or changed documents are uploaded after the initial full synchronization.
- **Limits.** `devcraft.sync.max_batch_records` (default 500) and `devcraft.sync.max_document_bytes` (default 5 MB) are configurable; oversized payloads are rejected with `422`. Large datasets are paginated across numbered batches.
- **Isolation.** Sessions, batches, records and directives are always scoped to the authenticated installation; cross-installation access returns `404`/`403`.
- **Byte fidelity.** The global string-trimming middleware is disabled for `api/v1/sync/*`, so document contents survive byte-for-byte (verified by hash).
