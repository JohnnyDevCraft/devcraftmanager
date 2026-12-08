# OAuth

DevCraft Manager implements OAuth 2.0 with Laravel Passport.

## Identifier types

- `oauth_clients.id` is a **UUID (CHAR(36))** — Passport 13's default. Consequently `installation_oauth_grants.oauth_client_id` is a CHAR(36) UUID foreign key to `oauth_clients.id`.
- User and owner ids are **UUIDs (CHAR(36))** matching `users.id` (same character set and collation): `oauth_auth_codes.user_id`, `oauth_access_tokens.user_id`, `oauth_device_codes.user_id` and the polymorphic `oauth_clients.owner_id`. The published Passport migrations create these as integers; `2026_12_08_221217_convert_oauth_user_ids_to_uuid` converts them on existing and fresh installs. See [oauth-uuid-user-id-migration.md](oauth-uuid-user-id-migration.md) before deploying it.
- Access and refresh tokens are JWTs signed with the keys in `storage/oauth-*.key` (generate with `php artisan passport:keys`).

## Scopes

- `sync` — register, heartbeat and synchronize a DevCraft installation.
- `mcp:read` — read synchronized work, documents and status through MCP.
- `mcp:write` — queue directives through MCP.

Token lifetimes: access tokens 12 hours, refresh tokens 30 days (configured in `AppServiceProvider`).

## Desktop application flow (Authorization Code + PKCE)

The DevCraft desktop application is a **public client** — no confidential client secret is ever embedded in distributed desktop applications.

```shell
php artisan passport:client --public --name="DevCraft Desktop" --redirect_uri="http://127.0.0.1:53682/callback"
```

1. The desktop app generates a PKCE `code_verifier` and S256 `code_challenge`, then opens the system browser at `GET /oauth/authorize?client_id=…&redirect_uri=…&response_type=code&scope=sync mcp:read mcp:write&state=…&code_challenge=…&code_challenge_method=S256`.
2. The user signs in and approves the request on Manager's authorization screen.
3. The browser redirects to the local callback with `code` and `state`.
4. The desktop app exchanges the code at `POST /oauth/token` with `grant_type=authorization_code` and the `code_verifier`, then securely hands the resulting access + refresh tokens to the local DevCraft service.
5. The **DevCraft service refreshes credentials independently** of the desktop UI with `grant_type=refresh_token` at `POST /oauth/token`.

### Desktop client discovery

A desktop installation learns the public client id from the server it connects to, instead of shipping it:

```http
GET /api/v1/oauth/desktop-client
```

```json
{
  "client_id": "9f1c…",
  "authorize_url": "https://<app-domain>/oauth/authorize",
  "token_url": "https://<app-domain>/oauth/token",
  "redirect_uri": "http://127.0.0.1:53682/callback",
  "scopes": ["sync"],
  "pkce": "S256",
  "protocol_version": "1",
  "capabilities": []
}
```

- The endpoint is unauthenticated and throttled per IP (`DEVCRAFT_DESKTOP_CLIENT_REQUESTS_PER_MINUTE`, default 30).
- Set `DEVCRAFT_DESKTOP_CLIENT_ID` to the id printed by the `passport:client --public` command above. The URLs are built from `APP_URL`.
- It answers `404 {"message": "Desktop client is not configured."}` unless that id names an existing, non-revoked, public (no secret) client whose only redirect is `http://127.0.0.1:53682/callback`.
- It returns only the fields above: never secrets, users, installations or other clients.
- `capabilities` comes from `DEVCRAFT_SYNC_CAPABILITIES` (comma-separated, empty by default). Set `safe-full-sync` only once Full and Reconciliation sessions are safe (WI-129 problem 1); desktop installations run Full sync only when it is listed.

## Installation grant binding

When a service calls `POST /api/v1/installations/register`, Manager stores an `installation_oauth_grants` row binding:

- the installation,
- the authenticated user, and
- the OAuth **client id** the access token was issued to.

Every subsequent synchronization request must present a Passport token *and* the `X-Installation-Key` header. The `EnsureInstallationBound` middleware allows the request only when a non-revoked grant matches (installation, user, token's client id). Because refresh tokens re-issue access tokens for the **same client id**, the binding remains valid across token refreshes — and a token can never authorize access to a different installation, even one owned by the same user registered through a different client.

## Revocation and disconnect

- `POST /api/v1/installations/disconnect` marks the installation disconnected and revokes its grants. Live tokens are then refused by the grant check.
- Grants can also be revoked server-side (`revoked_at`); this blocks API access immediately, independent of token expiry.
- Standard Passport token revocation (`oauth_access_tokens.revoked`) applies as well; schedule `passport:purge` to clean up.

## MCP clients

`Mcp::oauthRoutes()` publishes OAuth 2.1 discovery (`/.well-known/oauth-authorization-server`, `/.well-known/oauth-protected-resource`) and dynamic client registration (`POST /oauth/register`), so remote MCP clients (Claude, etc.) can register themselves and run the same authorization-code flow. The `/mcp` endpoint is protected by `auth:api`; read tools additionally require `mcp:read` and write tools `mcp:write`.
