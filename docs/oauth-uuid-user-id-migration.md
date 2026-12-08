# OAuth UUID user id migration: deploy, verify, recover

> Do not deploy to production without authorization. This guide describes what the operator does; nothing in
> WI-137 deploys or changes production.

Migration: `database/migrations/2026_12_08_221217_convert_oauth_user_ids_to_uuid.php`.

## What it fixes

`users.id` is a `char(36)` UUID, but the published Passport migrations created integer user and owner id columns.
MySQL rejects a UUID there (`SQLSTATE[01000] 1265 Data truncated for column 'user_id'`), so approving any OAuth
client (DevCraft SDLC or an MCP client) returns HTTP 500.

The migration converts these columns to match `users.id` (type, length, character set and collation):

| Column | Before | After |
|---|---|---|
| `oauth_auth_codes.user_id` | `bigint unsigned` NOT NULL | `char(36)` NOT NULL, index kept |
| `oauth_access_tokens.user_id` | `bigint unsigned` NULL | `char(36)` NULL, index kept |
| `oauth_device_codes.user_id` | `bigint unsigned` NULL | `char(36)` NULL, index kept |
| `oauth_clients.owner_id` | `bigint unsigned` NULL | `char(36)` NULL, `(owner_type, owner_id)` index kept |

How it protects data:

- **Preflight, before any change.** For each column that still needs converting, any non-null value in an integer
  column, or any value in a character column that is not the id of an existing user (or of the model named by
  `owner_type`), stops the migration. Nothing is changed. The error names the table, column and row count only.
  Without this check MySQL would silently turn a legacy integer such as `12` into the string `"12"`.
- **Re-runnable.** MySQL cannot roll back DDL. Columns already converted are skipped, so a run that stopped part way
  can be run again.
- It never deletes, nulls or rewrites rows. Users, OAuth clients (ids, secrets, revoked state) and tokens are kept.
- It refuses to run unless `users.id` is `char(36)` (MySQL).

Expected production content: every user-bound OAuth write has failed so far, so the three `user_id` columns should
hold only NULL (client-credentials tokens) and `owner_id` only NULL. Confirm this with the checks below.

## 1. Before merging: check whether merging deploys

If Forge deploys on push, **merging the pull request runs the migration**. Do steps 2 and 3 first.

- Forge, site, **Deployments** tab: check whether **Push to deploy** is on.
- On the same tab, read the deploy script and check whether it runs `$FORGE_PHP artisan migrate --force`.
  (Unverified for this site: the script is not in the repository.)

## 2. Back up first

Take a full database backup and confirm it restores **before** the migration runs.

- **Forge Database Backups** (server, **Backups** panel) are available on the Forge Business plan only. If the
  site has them, run a backup now and wait for it to finish.
- Otherwise, or as well, take a manual dump from the server (the site's **Commands** panel or SSH), using the
  credentials in the site's `.env`:

  ```shell
  mysqldump --single-transaction --routines --triggers -h "$DB_HOST" -u "$DB_USERNAME" -p "$DB_DATABASE" \
    | gzip > ~/backups/devcraftmanager-$(date +%Y%m%d-%H%M%S).sql.gz
  ```

  At minimum the dump must contain the `users` and `oauth_*` tables; a full dump is recommended.
- **Confirm it restores** into a scratch database, never the live one, then compare row counts and drop it:

  ```shell
  mysql -h "$DB_HOST" -u "$DB_USERNAME" -p -e 'CREATE DATABASE devcraftmanager_restore_check'
  gunzip < ~/backups/<file>.sql.gz | mysql -h "$DB_HOST" -u "$DB_USERNAME" -p devcraftmanager_restore_check
  # compare SELECT COUNT(*) for users and each oauth_* table in both databases, then:
  mysql -h "$DB_HOST" -u "$DB_USERNAME" -p -e 'DROP DATABASE devcraftmanager_restore_check'
  ```

Keep the dump off the web root and delete it once it is no longer needed: it contains password hashes and token ids.

## 3. Read-only pre-deploy checks

Run in a database client connected to production (these only read):

```sql
-- Column types, character set, collation and nullability.
SELECT table_name, column_name, column_type, character_set_name, collation_name, is_nullable
FROM information_schema.columns
WHERE table_schema = DATABASE()
  AND ((table_name = 'users' AND column_name = 'id')
    OR (table_name IN ('oauth_auth_codes', 'oauth_access_tokens', 'oauth_device_codes') AND column_name = 'user_id')
    OR (table_name = 'oauth_clients' AND column_name = 'owner_id'));

-- Stored ids per column. Expected: 0 everywhere.
SELECT 'oauth_auth_codes.user_id' AS col, COUNT(user_id) AS non_null FROM oauth_auth_codes
UNION ALL SELECT 'oauth_access_tokens.user_id', COUNT(user_id) FROM oauth_access_tokens
UNION ALL SELECT 'oauth_device_codes.user_id', COUNT(user_id) FROM oauth_device_codes
UNION ALL SELECT 'oauth_clients.owner_id', COUNT(owner_id) FROM oauth_clients;

SELECT VERSION();
```

Expected: `users.id` is `char(36)`; the four columns are `bigint unsigned` (or already `char(36)` with the same
collation as `users.id`); all counts are 0. Any non-zero count in an integer column will stop the migration: find out
where those rows came from before going on (see section 6).

Do not use `php artisan migrate --pretend` as a check. In pretend mode no query runs, so the migration cannot read
the live schema and the output does not show what a real run would do.

## 4. Run the migration

If the deploy script runs it, deploying does this step. Otherwise, from the site's **Commands** panel (runs in the
site root as the site user, no TTY, 5-minute limit):

```shell
$FORGE_PHP artisan migrate --force
```

(`php8.4 artisan migrate --force` if `$FORGE_PHP` is not set.)

Each column change rebuilds its table (`ALGORITHM=COPY`): OAuth writes to that table wait for a moment. These tables
are small, so expect seconds. Sign-ins are failing until this runs anyway.

## 5. Verify

1. Re-run the column query from section 3: all four columns are `char(36)` with the character set and collation of
   `users.id`; nullability is as in the table at the top; `SHOW INDEX FROM oauth_clients` still lists
   `oauth_clients_owner_type_owner_id_index`.
2. In DevCraft SDLC, connect to Manager: the browser approval now redirects back to the app instead of HTTP 500.
3. Confirm the installation registers and an incremental sync completes (dashboard shows the installation and a
   recent sync). Leave it running past a token refresh if possible.
4. Optional: connect an MCP client and call a read tool.

## 6. If the migration stops or fails

- **Preflight abort** (`Cannot convert the OAuth identifier columns safely; nothing was changed. …`): no column
  changed. The message names each table, column and row count. Inspect those rows, decide what they are, and fix the
  cause deliberately (for example, a test row that can be removed), then run `migrate --force` again. The migration
  never guesses which user a legacy integer belonged to.
- **Failure part way through DDL** (for example a lost connection): columns converted before the failure stay
  converted. Fix the cause and run `migrate --force` again: converted columns are skipped.
- **`users.id` is not char(36)**: the schema is not what this migration expects; stop and investigate.

## 7. Recovery

- `php artisan migrate:rollback` is **blocked in production** (`DB::prohibitDestructiveCommands()` in
  `AppServiceProvider`) and is not the recovery path. The migration's `down()` also refuses while any UUID is stored,
  because reverting would truncate it.
- To return to the previous state, restore the backup from section 2 (into the live database, during a maintenance
  window). This loses every database write made after the backup, including OAuth sign-ins, tokens and synchronized
  data. Desktop installations then need to reconnect.
- Rolling back the code without the database is safe: the old code works with the converted columns, but sign-ins
  still fail on any column left as an integer.

## Known limitations

- **MCP scopes:** MCP discovery and registration advertise only `mcp:use`, while the tools require `mcp:read` or
  `mcp:write`. A client that requests only `mcp:use` can sign in, but every tool call is refused. Clients that request
  `mcp:read` explicitly work (covered by `tests/Feature/Mcp/McpOAuthFlowTest.php`). Recommended follow-up Work Item;
  not changed here.
- **Device authorization:** the device grant routes are registered, but no device approval screens are set up. The
  `oauth_device_codes.user_id` column is converted and tested through Passport's repository.
- **Live SDLC behavior** is verified only by automated tests until the operator deploys and connects.
- **MySQL versions:** tested on MySQL 8.4. MySQL 8.0 uses the same statements but was not run.
- Production facts not checked from the repository: the types and contents of `oauth_device_codes.user_id` and
  `oauth_clients.owner_id`, the MySQL version and collation, Push to deploy, the deploy script and the Forge plan.
  Section 3 checks them.

## Running the MySQL tests locally

The default test run uses in-memory SQLite, which cannot show this defect. To run the suite on MySQL, point it at a
**disposable** database on a server you control, never the `devcraftmanager` development database (the test
bootstrap refuses it):

```shell
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=devcraftmanager_test \
DB_USERNAME=root DB_PASSWORD= DB_EXPECT_DRIVER=mysql php artisan test
```

The upgrade tests create and drop `<DB_DATABASE>_upgrade`, so the user needs `CREATE` and `DROP`. CI runs the same
way against `devcraftmanager_test`. `tests/Feature/OAuthFlowTest.php` regenerates `storage/oauth-*.key`; back up
local keys first.
