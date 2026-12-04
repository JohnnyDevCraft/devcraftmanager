# DevCraft SDLC Integration

This document defines the contract between DevCraft Manager and the existing [DevCraft SDLC](https://github.com/JohnnyDevCraft/DevCraftSdlc) product. The reference domain model is `src/DevCraft.Core/Domain/Entities.cs`, enumerations are in `src/DevCraft.Core/Domain/Enums.cs`, and relationships are in `src/DevCraft.Core/Data/DevCraftDbContext.cs`.

## Division of responsibility

DevCraft SDLC remains responsible for:

- Agent selection, agent configuration and workflow execution.
- Repository allocation and local automation.
- All authoritative workflow state and documentation.

DevCraft Manager:

- Receives synchronized copies of work data and documentation.
- Displays that information on a web dashboard and through MCP.
- Queues directives that the DevCraft service executes locally.
- Never executes agents and never bypasses DevCraft workflow restrictions. DevCraft SDLC can operate fully without Manager.

## Synchronized entities

| DevCraft entity | Manager table | Notes |
| --- | --- | --- |
| `Project` | `projects` | Including all seven documentation fields (`Architecture`, `Discovery`, `Theme`, `Design`, `Standards`, `Model`, `Governance`); repository URLs are stripped of embedded credentials. |
| `RepoGroup` | `repo_groups` | `path` may be omitted when local filesystem metadata is restricted. |
| `Repo` | `repos` | Working copies only; no repository contents or branch inventories. `CleanupFeatureId` maps to `cleanup_feature_source_id` (no FK). |
| `WorkItem` | `work_items` | `Dossier` and `InitPlan` are not synchronized. Error fields and dismissal semantics mirror the source (`LastErrorDismissed`). |
| `WorkItemProject` | `work_item_projects` | Writes vs Reference Only, `AddedBy`, `ChangedByAgent`. |
| `Feature` | `features` | Statuses exactly as defined by `FeatureStatus`; Repository Group is derived through the assigned Repo. |
| `FeatureDoc` | `feature_docs` | All `FileType` values preserved, including `Attachment` filenames; Manager adds `content_hash` and `content_size_bytes`. |
| `FeatureLog` | `feature_logs` | All comments and workflow logs; `AgentId`/`ReviewAgentId` references are dropped, with optional `author_name`/`author_type` display metadata instead. |

## Never synchronized

Agent configuration tables (`AgentSystem`, `AgentSystemModel`, `AgentThinkingLevel`), `Agent`, `ReviewAgent`, agent runs, agent personas/skills/governance associations, skills/standards/architecture/governance libraries and their project associations, project templates, situational awareness logs and summaries, personal contacts (`Person`), Trello watchers, and any credentials or secrets.

Project-specific documentation **is** synchronized even though the reusable libraries it may have originated from are excluded.

## Service loop

DevCraft services synchronize every 60 seconds. Each cycle:

1. Authenticate or refresh OAuth credentials ([oauth.md](oauth.md)).
2. `POST /api/v1/installations/heartbeat` with aggregate counts and versions.
3. Upload new and changed work data, Feature documents and Project documentation in a sync session ([synchronization.md](synchronization.md)).
4. Report deleted records and documents.
5. `GET /api/v1/directives/pending`, acknowledge and execute directives, and report outcomes as events ([directives.md](directives.md)).

## Attachments

`FeatureDoc` rows of type `Attachment` are synchronized with their original `FileName` and text contents, subject to the configured document size limit. If DevCraft later needs to transfer binary attachments, a dedicated authenticated upload/download contract must be added rather than treating binary content as text; Manager deliberately provides no arbitrary filesystem access.

## Versioning

- `protocol_version` is reported at registration/heartbeat; the API itself is versioned under `/api/v1`.
- `source_schema_version` reports the installation's local schema (schema 7+ provides `LastErrorAt`).
- Each installation reports a `source_epoch` (a GUID identifying its local database generation). Restoring or recreating the local database produces a new epoch, which forces a full synchronization before incrementals are accepted again.
