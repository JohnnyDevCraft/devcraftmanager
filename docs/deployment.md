# Deployment

> Do not deploy to production without authorization.

## Requirements

- PHP 8.4, MySQL 8 (utf8mb4), Node 20+ for asset builds.
- HTTPS is required in production — OAuth tokens and synchronized content must never travel in clear text.

## Steps

1. `composer install --no-dev --optimize-autoloader && npm ci && npm run build`
2. Configure `.env`: `APP_URL` (https), database credentials, mail, and the `DEVCRAFT_*` limits if the defaults need tuning:
   - `DEVCRAFT_SYNC_MAX_BATCH_RECORDS` (default 500)
   - `DEVCRAFT_SYNC_MAX_DOCUMENT_BYTES` (default 5242880)
   - `DEVCRAFT_DIRECTIVE_TTL_MINUTES` (default 1440)
   - `DEVCRAFT_STALE_AFTER_MINUTES` (default 15)
   - `DEVCRAFT_DESKTOP_CLIENT_ID` — the public desktop client id from step 5, published by `GET /api/v1/oauth/desktop-client` (unset: the endpoint answers 404)
   - `DEVCRAFT_DESKTOP_CLIENT_REQUESTS_PER_MINUTE` (default 30) — per-IP limit for the discovery endpoint
   - `DEVCRAFT_SYNC_CAPABILITIES` (default empty) — comma-separated capabilities published to desktop installations. Set `safe-full-sync` only once WI-129 problem 1 (safe Full and Reconciliation sessions) has shipped
3. `php artisan migrate --force` — **back up the database first.** Some migrations change existing tables and MySQL cannot roll back DDL; `migrate:rollback` is blocked in production, so a restore is the recovery path. The OAuth UUID user id migration has its own checks and runbook: [oauth-uuid-user-id-migration.md](oauth-uuid-user-id-migration.md). If Forge **Push to deploy** is on, merging to `main` runs this step.
4. `php artisan passport:keys` — generate the OAuth signing keys (keep `storage/oauth-private.key` out of version control; it is gitignored).
5. Create the desktop OAuth client: `php artisan passport:client --public --name="DevCraft Desktop" --redirect_uri="http://127.0.0.1:53682/callback"` then set `DEVCRAFT_DESKTOP_CLIENT_ID` to the printed client id so desktop installations discover it (see [oauth.md](oauth.md#desktop-client-discovery)); re-run `php artisan config:cache` after changing it. Never embed confidential client secrets in distributed desktop applications.
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
7. Run a queue worker (`php artisan queue:work`) and the scheduler (`php artisan schedule:run` via cron) — schedule `passport:purge` to clean expired/revoked tokens.

## Email and queue worker

Verification email is sent through Resend by the queue worker. Before the first production deploy, follow
[RESEND-FORGE-SETUP.md](RESEND-FORGE-SETUP.md): it covers the Resend domain and API key, the Forge environment
(`MAIL_MAILER=resend`, `RESEND_API_KEY`, HTTPS `APP_URL`, `QUEUE_CONNECTION=database`), the queue worker values,
restarting workers on deploy, and an end-to-end smoke test.

## Operational notes

- Synchronization load is one heartbeat + one poll per installation per minute, plus incremental batches; size limits keep individual requests bounded.
- All directive state is persisted, so Manager restarts and installation outages do not lose queued directives.
- Monitor `sync_sessions` with status `Failed` and installations whose computed status is `Stale`/`Offline` — both surface on the dashboard.
- The test suite runs on in-memory SQLite by default and, in CI, again on MySQL 8.4 against `devcraftmanager_test`. Schema defects that only MySQL enforces (such as integer columns receiving UUIDs) need the MySQL run; see [oauth-uuid-user-id-migration.md](oauth-uuid-user-id-migration.md#running-the-mysql-tests-locally).
- Laravel Cloud is a convenient target (`cloud` CLI); any standard Laravel hosting works.
