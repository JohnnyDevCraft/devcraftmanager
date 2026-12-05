# Resend and Laravel Forge setup for verification email

> Do not change production DNS, Resend keys, Forge settings or deployments without authorization.

This guide takes DevCraft Manager from "no outgoing mail" to "verification email delivered through Resend by a queue
worker on Laravel Forge". Follow it top to bottom.

- **Documentation checked:** 2026-12-05, against the official Resend, Laravel 13 and Laravel Forge documentation listed
  in [Sources](#sources). No Forge dashboard or Resend account was available while writing, so every screen label comes
  from the documentation, not from a live screen. Labels that could not be confirmed are listed in
  [Not verified](#not-verified).
- **Code it matches:** `App\Notifications\QueuedVerifyEmail`, `.env.example` and `config/queue.php` on the branch that
  added this guide.

## How it works

1. A user registers, or presses **Resend verification email** on the notice page or the resend link on the profile page.
2. `User::sendEmailVerificationNotification()` queues `App\Notifications\QueuedVerifyEmail` on the `database` queue
   after the database transaction commits. The web request does not wait for Resend.
3. A queue worker picks up the job, builds the standard signed link from `APP_URL` (valid for 60 minutes from the moment
   the worker sends it) and hands the email to Laravel's `resend` mail transport.
4. If Resend fails, the job is retried after 10 seconds and again after 60 seconds. After the third failure it moves to
   the `failed_jobs` table and one log entry is written: `Verification email failed permanently`.
5. If the user verified before the worker ran, nothing is sent. If the user was deleted, the job is dropped.

**Note on Resend's own Laravel instructions.** Resend's guide installs `resend/resend-laravel`, and the sample
`config/services.php` on resend.com/laravel reads `RESEND_KEY`. This app does neither: it uses `resend/resend-php` with
Laravel's built-in `resend` transport, and its `config/services.php` reads `RESEND_API_KEY`. Set `RESEND_API_KEY` only.

Password reset email is not queued. It is sent during the request and goes through Resend as soon as `MAIL_MAILER=resend`.

## Placeholders

Values that were not known when this guide was written are shown as placeholders. Replace each with your real value.
Never commit the real values.

| Placeholder | Meaning | Example shape |
| - | - | - |
| `<forge-server>` | The Forge server that hosts DevCraft Manager | the server name shown in Forge |
| `<manager-site>` | The DevCraft Manager site on that server | usually the site's domain |
| `<app-domain>` | The public host users open in the browser | `manager.example.com` |
| `<sending-subdomain>` | The subdomain you verify in Resend for sending | `mail.example.com` |
| `<sender-address>` | The From address, on the verified (sub)domain | `no-reply@mail.example.com` |
| `<sender-name>` | The From name | `DevCraft Manager` |
| `<sending-key>` | The Resend API key you create in section 2 | shown once by Resend |
| `<php>` | The site's PHP CLI binary | `php8.4` |

**PHP version.** This app targets PHP 8.4, so `<php>` is `php8.4`. Confirm it on the site's **Settings** page in Forge
before running commands. In deploy scripts use `$FORGE_PHP`, which Forge sets to the site's PHP binary.

---

## 1. Resend account and sending domain

Goal: a verified sending (sub)domain and a sender address on it.

### 1.1 Choose what to verify

Resend recommends sending from a subdomain (for example `<sending-subdomain>`) rather than your root domain. It keeps
the reputation of transactional mail separate and leaves your existing mailbox records alone. If you verify only the
subdomain, the sender address must be on that subdomain.

### 1.2 Add the domain

1. Sign in to Resend.
2. Open **Domains** and choose **Add Domain**.
3. Enter `<sending-subdomain>`.
4. Choose a region close to the Forge server (`us-east-1`, `eu-west-1`, `sa-east-1` or `ap-northeast-1`). Changing the
   region later means deleting the domain and adding it again.
5. Leave the custom return path at its default (`send`) unless you have a reason to change it. It cannot be changed
   later.
6. Open the domain's **Records** tab. Keep this tab open for 1.3.

### 1.3 Add the DNS records Resend supplies

Add **exactly** the records the Records tab shows, at your DNS provider. Do not copy records from this guide; they are
here so you know what to expect.

| Purpose | Typical record | Notes |
| - | - | - |
| Return path (bounces) | `MX` on `send.<sending-subdomain>`, priority 10 | Lives on the `send` label, so it does not touch your root MX |
| SPF | `TXT` on `send.<sending-subdomain>` | Separate from your root SPF; do not merge it into the root SPF record |
| DKIM | `TXT` on `resend._domainkey.<sending-subdomain>` | Copy the long value exactly |

Domains created recently may be given `CNAME` records instead of the `MX` + `TXT` pair. A `CNAME` cannot share a name
with other records, and if your DNS provider is Cloudflare the records must be **DNS only** (grey cloud), not proxied.

**Keep existing DNS and mail working.**

- Do not delete or edit existing records on your root domain, especially `MX`, root `TXT` SPF and existing DKIM.
- If a record with the same name already exists, stop and check before replacing it.

### 1.4 Add DMARC

If `<sending-subdomain>` (or its parent domain) has no DMARC record yet, add a monitoring-only one:

| Type | Name | Value |
| - | - | - |
| `TXT` | `_dmarc.<sending-subdomain>` | `v=DMARC1; p=none; rua=mailto:<a mailbox you read>;` |

After a few weeks of clean reports move to `p=quarantine`, then `p=reject`. If the parent domain already has DMARC,
it covers the subdomain; leave it as it is.

### 1.5 Verify

1. Back on the domain page in Resend, choose **Verify DNS Records** (or the verify action shown).
2. Wait. Verification often finishes within 15 minutes and can take up to 72 hours.
3. Expected result: the domain status is `verified`. `pending` means wait; `failed`, `partially_failed` or
   `temporary_failure` means compare each record with the Records tab again.
4. Leave open and click tracking off. Verification links do not need them.

### 1.6 Sender address and name

| Variable | Value |
| - | - |
| `MAIL_FROM_ADDRESS` | `<sender-address>` (must be on `<sending-subdomain>`) |
| `MAIL_FROM_NAME` | `"<sender-name>"` (quote it if it has spaces) |

You set these in Forge in section 3.

### 1.7 Test-domain and plan limits

- Until your own domain is verified, Resend's shared `resend.dev` sender can only send to your own Resend account
  address. Anything else returns 403. Do not run production on it.
- Resend's test recipients (`delivered@resend.dev`, `bounced@resend.dev`) work for a quick check and count against your
  quota. `@example.com` addresses are rejected with 422.
- The free plan allows 100 emails a day and 3,000 a month (received email counts too). The daily quota resets at midnight UTC. Over quota, Resend
  rejects the send; the job ends in `failed_jobs` and you retry it after the reset (section 7.6).
- The API allows 10 requests per second per team. Verification mail will not come close.

---

## 2. Sending API key

Goal: one least-privilege key, stored only in the Forge environment.

1. In Resend open **API Keys** and choose **Create API Key**.
2. Name it after its use, for example `devcraft-manager-production`.
3. Permission: **Sending access** (not Full access).
4. Domain: restrict it to `<sending-subdomain>`.
5. Create the key. Resend shows it **once**. Copy it straight into the Forge environment editor (section 3). Do not
   paste it into chat, tickets, Git, `.env.example`, screenshots or this guide.

Resend's documentation names **Sending access** exactly; the other option is described as full API access.

**Storage.** The key lives in exactly one place: the site's environment in Forge, as `RESEND_API_KEY`. That is the only
key variable this app reads (`config/services.php`). Do not create `RESEND_KEY`.

**Rotation.** Resend keys do not expire. Rotate at least every 90 days, and at once if a key may have leaked:

1. Create a new key as above.
2. Put it in Forge as `RESEND_API_KEY`, save, rebuild the config cache and restart the workers (section 3.4).
3. Send a test (section 7.3).
4. Delete the old key in Resend.

---

## 3. Forge environment

Goal: the site's environment has the mail, URL and queue values, the config cache is rebuilt and the worker sees them.

### 3.1 Open the environment editor

1. Sign in to Forge and open `<forge-server>`.
2. Open the site `<manager-site>`.
3. Open the site's **Settings** tab, then **Environment** in its sidebar.

### 3.2 Set these variables

Change or add only these lines. Leave every other line as it is (database, `APP_KEY`, Passport, `DEVCRAFT_*` and so on).

| Variable | Value | Why |
| - | - | - |
| `APP_ENV` | `production` | Production behavior; check it is already set |
| `APP_DEBUG` | `false` | Never show stack traces or config to visitors; `.env.example` defaults to `true` for local use |
| `APP_URL` | `https://<app-domain>` | The exact public origin: `https`, the final host after any redirect (with or without `www` exactly as users end up), no trailing slash or path. Verification links are built from it. |
| `MAIL_MAILER` | `resend` | Laravel's built-in Resend transport |
| `RESEND_API_KEY` | `<sending-key>` | The only key variable |
| `MAIL_FROM_ADDRESS` | `<sender-address>` | On the verified domain |
| `MAIL_FROM_NAME` | `"<sender-name>"` | Quoted if it has spaces |
| `QUEUE_CONNECTION` | `database` | The worker reads jobs from the `jobs` table |
| `DB_QUEUE_RETRY_AFTER` | `90` | Must stay above the worker timeout of 60 (section 5) |

`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` and `MAIL_PASSWORD` are not used by the `resend` mailer. You can leave them.

> **Passkeys warning.** The passkey relying party ID is the host part of `APP_URL` (`config/fortify.php`). If you
> change the host (for example from a temporary domain to `<app-domain>`, or adding or removing `www`), passkeys
> registered under the old host stop working and users must sign in another way and register them again. Changing only
> the scheme from `http` to `https` keeps the host the same. Settle the final host before users register passkeys.

### 3.3 Save

1. Choose **Save**.
2. If Forge offers to cache the config and restart queue workers when saving, tick both.
3. If it does not, run section 3.4 yourself.

### 3.4 Rebuild the config cache and restart workers

Run from the site's **Commands** tab. On a zero-downtime site (section 4.3) start each command with `cd current && `.

```bash
php8.4 artisan config:cache
php8.4 artisan queue:restart
```

Expected result: `INFO  Configuration cached successfully.` and `INFO  Broadcasting queue restart signal.`

Workers load config once at start, so any change to `.env` needs `queue:restart` or the worker keeps the old values.

### 3.5 Check the config without printing secrets

```bash
php8.4 artisan config:show mail.default
php8.4 artisan config:show mail.from
php8.4 artisan config:show app.url
php8.4 artisan config:show queue.default
php8.4 artisan tinker --execute 'echo filled(config("services.resend.key")) ? "resend key: set" : "resend key: MISSING";'
```

Expected result: `resend`, your sender address and name, `https://<app-domain>`, `database`, and `resend key: set`.
Do not run `config:show services`, `env` or `cat .env` where output is shared; they print the key.

---

## 4. Queue backend and safe deploys

Goal: the queue tables exist and a deploy installs the new dependency, migrates and rebuilds caches in the right order.

### 4.1 Queue tables

The `jobs`, `job_batches` and `failed_jobs` tables come from the existing migration
`0001_01_01_000002_create_jobs_table.php`. This feature adds no migration. Check they exist:

```bash
php8.4 artisan migrate:status | grep create_jobs_table
```

Expected result: the migration shows `Ran`. If it shows `Pending`, the next deploy's `migrate --force` creates the
tables.

`queue:restart` stores its signal in the cache. This app uses `CACHE_STORE=database`, which persists across processes,
so the signal reaches the worker.

### 4.2 Deploy order

A safe deploy runs, in this order:

1. `composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader` (installs `resend/resend-php`)
2. `npm ci && npm run build` (if your script builds assets on the server)
3. `php artisan migrate --force`
4. `php artisan config:cache`, `route:cache`, `view:cache` (or `php artisan optimize`)
5. Restart queue workers (section 6)

### 4.3 Tell which deployment mode the site uses

Open the site's **Deployments** tab and look at the deploy script:

| You see | Mode |
| - | - |
| `$CREATE_RELEASE()` and `$ACTIVATE_RELEASE()` | Zero-downtime. The server has `releases/` and a `current` symlink in the site directory. |
| `cd /home/forge/<manager-site>` then `git pull` | Regular (in place) |

You can also check from **Commands**: `ls` in the site root shows `current` and `releases` on a zero-downtime site.
Zero-downtime is the default for new Forge sites and cannot be switched on for an existing site.

### 4.4 Commands for each mode

| Task | Regular | Zero-downtime |
| - | - | - |
| Run Artisan from **Commands** | `php8.4 artisan …` | `cd current && php8.4 artisan …` |
| PHP in the deploy script | `$FORGE_PHP artisan …` | `$FORGE_PHP artisan …` (after `$CREATE_RELEASE()`, before or after `$ACTIVATE_RELEASE()` as section 6 shows) |
| `.env` location | site directory | site directory, symlinked into each release by Forge |

---

## 5. Persistent queue worker

Goal: exactly one worker for this site, supervised by Forge, using the right connection, queue and timeouts.

No scheduler is needed for verification email. (The scheduler is still recommended for `passport:purge`; see
[deployment.md](deployment.md).)

### 5.1 Check `pcntl`

The job timeout only works when PHP has the `pcntl` extension. From **Commands**:

```bash
php8.4 -m | grep pcntl
```

Expected result: `pcntl`. If nothing prints, a hung request to Resend is not cut off at 30 seconds; raise it with Forge
support or your server image before relying on the worker.

### 5.2 Create the worker

1. Open the site `<manager-site>` and its **Processes** tab.
2. Choose **Add background process**.
3. Choose the **Queue worker** tab (not **Custom**).
4. Fill in the form:

| Field | Value | Why |
| - | - | - |
| PHP Version | PHP 8.4 (match the site) | Same PHP as the site |
| Queue Connection | `database` | `QUEUE_CONNECTION` |
| Queue | `default` | The app's default queue name |
| Number of Processes | `1` | One worker is enough and avoids duplicates |
| Timeout | `60` | Must sit between the job timeout (30) and `DB_QUEUE_RETRY_AFTER` (90) |
| Tries | `3` | Matches the notification; the notification's value wins anyway |
| Backoff | leave at default (`0`) | The notification sets 10 s then 60 s |
| Sleep | `3` | Seconds to wait when the queue is empty |
| Rest | leave at default | |
| Memory | leave at default | |
| Environment | leave empty | The worker reads the site's `.env` |
| Force | **off** | Do not process jobs while the site is in maintenance mode |

5. Check the command preview. It should look like:

```bash
php8.4 artisan queue:work database --queue=default --sleep=3 --timeout=60 --tries=3
```

6. Choose **Create background process**.

**The timing rule.** `30 s` (job timeout) `< 60 s` (worker `--timeout`) `< 90 s` (`DB_QUEUE_RETRY_AFTER`). If you
change one, keep the order, or a slow job can be picked up twice.

### 5.3 Directory, user and release path

- Forge runs the worker as the site user (normally `forge`) from the site directory.
- On a zero-downtime site the worker must run the **current** release. After each deploy, `$RESTART_QUEUES()` (section 6)
  makes it pick up the new release.

### 5.4 Status, logs, restart, stop

| Task | How |
| - | - |
| Status | The site's **Processes** tab lists the worker; the server's background processes list shows it too |
| Logs | `/home/forge/.forge/daemon-<id>.log` on the server (Forge notes this directory differs when the site uses user isolation), or the process's log view in Forge |
| Graceful restart (after deploy or env change) | `php8.4 artisan queue:restart`; each worker finishes its current job, exits and Supervisor starts it again |
| Hard restart | `sudo -S supervisorctl restart daemon-<id>:*` |
| Stop | Delete the background process in Forge. Jobs stay in the `jobs` table until a worker runs again. |

**No duplicate workers.** Keep one worker for this queue. Before adding one, check the site's **Processes** tab and
the server's list. Two workers are safe for correctness but make logs harder to follow.

---

## 6. Restart workers on every deploy

Goal: the worker always runs the code and config of the latest deploy, without touching other sites.

Edit the site's own deploy script in the **Deployments** tab. Do not paste a whole script from here; make only the
change shown.

### 6.1 Zero-downtime sites

Make sure `$RESTART_QUEUES()` runs after `$ACTIVATE_RELEASE()`.

Before (shape only; your script may differ):

```bash
$CREATE_RELEASE()

cd $FORGE_RELEASE_DIRECTORY

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader
$FORGE_PHP artisan optimize
$FORGE_PHP artisan migrate --force

$ACTIVATE_RELEASE()
```

After:

```bash
$CREATE_RELEASE()

cd $FORGE_RELEASE_DIRECTORY

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader
$FORGE_PHP artisan optimize
$FORGE_PHP artisan migrate --force

$ACTIVATE_RELEASE()

$RESTART_QUEUES()
```

`$RESTART_QUEUES()` restarts this site's Laravel queue workers only.

### 6.2 Regular sites

Add the restart as the last line:

```bash
$FORGE_PHP artisan queue:restart
```

It signals this application's workers through its own cache, so other sites are not affected.

### 6.3 After environment changes

Saving the environment alone restarts nothing. Rebuild the config cache and restart the workers (section 3.4) every
time you change `.env`.

### 6.4 Rollback keeps queued jobs

Jobs are rows in the database, not files in a release. Rolling back to an earlier release (Forge keeps the last few
zero-downtime releases), or a failed deploy, does not remove waiting or failed jobs. After a rollback, run
`queue:restart` so the worker runs the restored code. A release from before this feature has no `QueuedVerifyEmail`
class, so its worker would fail those jobs: if you roll back that far, stop the worker first and start it again after
redeploying this feature; the jobs wait in the table.

---

## 7. End-to-end smoke test

Goal: prove each stage separately. Know the difference between:

- **Accepted:** Resend's API returned success. The job is gone from `jobs`, and Resend's **Logs** shows a `200` request.
- **Delivered:** Resend's **Emails** page shows `delivered`, meaning the receiving mail server took it.
- **Received:** you see it in the inbox. Resend cannot see spam-folder placement.

### 7.1 Deploy

Deploy the branch through Forge. Expected result: the deployment succeeds and the site loads at `https://<app-domain>`.

### 7.2 Check the moving parts

```bash
php8.4 artisan config:show mail.default      # resend
php8.4 artisan config:show app.url           # https://<app-domain>
php8.4 -m | grep pcntl                       # pcntl
```

And the worker is listed and running in the site's **Processes** tab.

### 7.3 Register a controlled account

1. In a private browser window open `https://<app-domain>/register`.
2. Register with a mailbox you control (not an `@example.com` address).
3. Expected result: you land on the verification notice, which asks you to click the link in the verification email.
   It does not claim an email was sent; "A new verification email is on its way" appears only after you press resend.

### 7.4 Watch the job

```bash
php8.4 artisan tinker --execute 'echo DB::table("jobs")->count()." waiting, ".DB::table("failed_jobs")->count()." failed";'
```

Expected result: `0 waiting, 0 failed` within a few seconds (the worker picked it up). Then check the worker log for a
`DONE` line for `App\Notifications\QueuedVerifyEmail`.

### 7.5 Check Resend, the inbox and the link

1. Resend **Logs**: a `POST /emails` with status `200` (accepted).
2. Resend **Emails**: the message moves to `delivered`.
3. Your inbox: the email from `<sender-name> <sender-address>` arrives. Check spam if not.
4. Hover the button. The link starts with `https://<app-domain>/email/verify/` and has `expires=` and `signature=`.
5. Click it while signed in. Expected result: you land on the dashboard and can open verified pages.

### 7.6 Resend for an unverified account

1. Register a second controlled account, do not click the link.
2. On the notice page press **Resend verification email**. Expected result: "A new verification email is on its way.
   It can take a few minutes to arrive." and a second email.
3. On **Settings → Profile** press the resend link. Expected result: "A new verification email is on its way to your
   email address."
4. Use the newest email's link. Each email has its own valid link until it expires (60 minutes after the worker sent
   it).

### 7.7 Investigate and retry a failure

```bash
php8.4 artisan queue:failed                  # lists failed jobs with their UUID
php8.4 artisan queue:retry <uuid>            # or: queue:retry all
```

The app writes one entry per permanently failed email to `storage/logs/laravel.log`:

```text
Verification email failed permanently {"user_id":"…","notification":"App\\Notifications\\QueuedVerifyEmail","exception":"Symfony\\Component\\Mailer\\Exception\\TransportException","provider_error_type":"validation_error","provider_status":403}
```

Use `provider_status` and `provider_error_type` with the table below. Fix the cause first, then retry. A retried job
gets three fresh attempts and a fresh link.

> **Logs can contain addresses.** The app's own entry has no address, link or key. Laravel's exception report (one
> `ERROR` entry per failed attempt, three per email) and `failed_jobs.exception` store Resend's error message, which
> can name the recipient address or the domain, for example "The <domain> domain is not verified". Treat
> `storage/logs` and `failed_jobs` as personal data, and do not paste `queue:failed` output or failed-job dumps into
> public tickets or chats. Neither contains the API key or the signed link. Production PHP
> should have `zend.exception_ignore_args=On` so stack traces carry no argument values; check with
> `php8.4 -i | grep exception_ignore_args`.

### 7.8 Troubleshooting

| Symptom | Likely cause | Fix |
| - | - | - |
| Worker log shows `TypeError: Resend::client(): Argument #1 ($apiKey) must be of type string, null given` | `RESEND_API_KEY` is missing from the environment, or the config was cached before it was added | Add it, `config:cache`, `queue:restart`, `queue:retry all` |
| `provider_status` 401 right after setup | `RESEND_API_KEY=` is present but empty, so the request goes out with no key | Fill in the key, `config:cache`, `queue:restart`, `queue:retry all` |
| `provider_status` 401 (`missing_api_key`, `restricted_api_key`, "API key is invalid") | Wrong, deleted or full-access-only mismatch key | Create a sending key (section 2), update Forge, restart, `queue:retry` |
| 403 `validation_error` "domain is not verified" | Sender not on a verified domain, or domain still pending | Finish section 1.5; make `MAIL_FROM_ADDRESS` use `<sending-subdomain>` |
| 403 "You can only send testing emails to your own email address" | Still using `resend.dev` as sender | Use your verified domain |
| 422 `invalid_parameter` / `missing_required_field` | Malformed `MAIL_FROM_ADDRESS` or name | Fix the value, quote the name |
| 429 `rate_limit_exceeded` | Burst of sends | Retries usually clear it |
| 429 `daily_quota_exceeded` / `monthly_quota_exceeded` | Plan quota used | Wait for the reset (midnight UTC) or upgrade, then `queue:retry all` |
| 500 / 503 `application_error` / `service_unavailable` | Resend outage | Retries usually clear it; otherwise `queue:retry` later |
| Wrong sender shown | Old config cached | `config:show mail.from`, then `config:cache` + `queue:restart` |
| Link is `http://` or the wrong host | `APP_URL` wrong, or worker not restarted after changing it | Fix `APP_URL`, `config:cache`, `queue:restart`, resend |
| Clicking a fresh link gives **403** | Host or scheme mismatch (link signed for one host, browser ends on another, for example `www`), or a proxy (below) | Make `APP_URL` the exact final origin; restart workers |
| Clicking gives **403** after an hour | Link expired | Resend from the notice page |
| Clicking gives **429 Too Many Requests** | Fortify's route limit (6 a minute per user) covers both the notice-page resend and link clicks; many quick resends can briefly block a click | Wait a minute and click again |
| **Resend verification email** gives **429**, or the profile page says "Too many requests" | The app allows each user 6 resends a minute and 20 a day, shared by the notice and profile pages | Wait; the daily allowance resets 24 hours after the first counted resend |
| Jobs stay in `jobs` and nothing sends | Worker stopped, wrong connection or queue | Check the **Processes** tab; connection `database`, queue `default`; restart |
| Jobs grow in `failed_jobs` | Provider error | Read `provider_status`; fix; `queue:retry all` |
| A job seems stuck for about 90 s then retries | It timed out (30 s) and waited for `retry_after` | Expected; check network to Resend and `pcntl` |
| Two copies of one email | See "Duplicate sends" below | Rare and harmless; both links work |
| No email and no job | `MAIL_MAILER` still `log` | The email is in `storage/logs/laravel.log`; set `resend` |

**Proxy or CDN in front of the site.** No proxy is configured in the app (`bootstrap/app.php` has no `trustProxies`).
If Cloudflare (orange cloud), a load balancer or another proxy ends TLS and forwards plain HTTP, Laravel sees `http`
and every signed link fails with 403. Check:

1. Look at your DNS: an orange-cloud record in Cloudflare, or the domain pointing at a load balancer rather than the
   Forge server IP, means a proxy.
2. From your machine run `curl -sI https://<app-domain> | grep -i -E 'server|cf-ray|via'`. `cf-ray`, `via` or a
   `server: cloudflare` header means a proxy.

If there is one, add trusted proxies in `bootstrap/app.php` inside `withMiddleware` (restrict `at:` to the proxy's
addresses where you can), deploy, then test a link again:

```php
$middleware->trustProxies(at: '*');
```

**Duplicate sends.** Laravel's built-in Resend transport sends no idempotency key. If Resend accepts an email but the
worker dies or loses the response before marking the job done, the retry sends a second email. The window is small and
both links work. If duplicates are ever seen in practice, the `resend/resend-laravel` package's transport can send an
idempotency key; it needs care because a retry builds a new link and Resend rejects a reused key with a different body.

**Resend volume.** The notice page and the profile page share one allowance per user: 6 resends a minute and 20 a day,
plus the email sent at registration. One user cannot send more than about 21 verification emails a day. Keep this in
mind on the free plan's 100 a day.

---

## 8. Future notifications, final checklist and healthy state

### 8.1 Reusing the setup

Any new email notification can use the same mailer, queue and worker:

1. `php artisan make:notification <Name> --no-interaction`.
2. Implement `Illuminate\Contracts\Queue\ShouldQueueAfterCommit`, use `Queueable`.
3. Set `public int $tries`, `public int $timeout` (keep it under 60) and `public array $backoff`.
4. Pass IDs, not secrets, into the constructor; add a `failed()` method that logs IDs and provider status only, like
   `QueuedVerifyEmail::failed()`.
5. Test it with `tests/Support/FakeResendTransporter.php`.

No new Forge, Resend or environment setup is needed.

### 8.2 Final checklist

- [ ] Resend domain `<sending-subdomain>` is `verified`; DMARC exists
- [ ] Sending-access key restricted to that domain is stored only in Forge as `RESEND_API_KEY`
- [ ] Forge environment: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<app-domain>`, `MAIL_MAILER=resend`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`,
      `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=90`
- [ ] `config:cache` and `queue:restart` run after the change; `config:show` checks pass; key reported as set
- [ ] `jobs` and `failed_jobs` tables exist
- [ ] One queue worker: `database`, `default`, 1 process, timeout 60, tries 3, sleep 3, force off
- [ ] `pcntl` present; `zend.exception_ignore_args=On`
- [ ] Deploy script restarts workers (`$RESTART_QUEUES()` or `queue:restart`)
- [ ] No proxy in front, or trusted proxies configured
- [ ] Smoke test passed: accepted, delivered, received, link verified, resend from both pages

### 8.3 Healthy state

- `jobs` is empty or drains within seconds.
- `failed_jobs` is empty.
- No `Verification email failed permanently` entries in the log.
- Resend **Emails** shows recent messages as `delivered`.
- New users verify within minutes of registering.

---

## Sources

Checked 2026-12-05. Forge pages carry no "last updated" date.

**Resend**
- Laravel: https://resend.com/laravel, https://resend.com/docs/send-with-laravel
- Domains: https://resend.com/docs/dashboard/domains/introduction, https://resend.com/docs/add-a-domain,
  https://resend.com/docs/dashboard/domains/manage-domains, https://resend.com/docs/dashboard/domains/regions,
  https://resend.com/docs/dashboard/domains/custom-return-path, https://resend.com/docs/dashboard/domains/dmarc,
  https://resend.com/docs/dashboard/domains/tracking
- DNS: https://resend.com/docs/guides/dns/cloudflare,
  https://resend.com/docs/knowledge-base/how-do-i-avoid-conflicting-with-my-mx-records
- API keys: https://resend.com/docs/create-an-api-key, https://resend.com/docs/knowledge-base/how-to-handle-api-keys
- Limits and testing: https://resend.com/docs/knowledge-base/account-quotas-and-limits,
  https://resend.com/docs/api-reference/rate-limit,
  https://resend.com/docs/knowledge-base/what-email-addresses-to-use-for-testing,
  https://resend.com/docs/knowledge-base/403-error-resend-dev-domain
- Errors and status: https://resend.com/docs/api-reference/errors, https://resend.com/docs/webhooks/event-types,
  https://resend.com/docs/dashboard/emails/idempotency-keys

**Laravel 13**
- Mail (Resend driver): https://laravel.com/docs/13.x/mail
- Queues (workers, timeouts, `retry_after`, failed jobs, Supervisor): https://laravel.com/docs/13.x/queues
- Notifications (queued, after commit, `shouldSend`): https://laravel.com/docs/13.x/notifications
- Email verification: https://laravel.com/docs/13.x/verification
- Trusted proxies: https://laravel.com/docs/13.x/requests#configuring-trusted-proxies

**Laravel Forge**
- New Forge overview: https://laravel.com/blog/everything-you-need-to-know-about-the-new-forge-laravel-vps
- Environment variables: https://laravel.com/forge/docs/sites/environment-variables
- Background processes: https://laravel.com/forge/docs/resources/background-processes
- Queues: https://laravel.com/forge/docs/sites/queues
- Deployments: https://laravel.com/forge/docs/sites/deployments
- Commands: https://laravel.com/forge/docs/sites/commands
- PHP: https://laravel.com/forge/docs/servers/php

## Not verified

These could not be confirmed without a Forge dashboard, a Resend account or the production server. Check each when you
reach it.

1. The exact labels on Forge's environment save options (cache config, restart queues), and whether they are offered.
2. The verbatim default Forge deploy script for this site, including whether it runs `migrate --force`, `optimize` or
   an asset build. Edit your own script rather than copying section 6.
3. Forge's rollback screen and mechanics; the docs only say kept releases allow a quick rollback.
4. The default values of the Forge queue worker form, and the exact labels for viewing logs, restarting and deleting a
   background process.
5. The working directory Forge gives a queue worker on a zero-downtime site (`current` is implied, not stated).
6. Whether `storage` is shared between releases by default on zero-downtime sites.
7. Whether the **Commands** tab runs in the site root or in `current` on zero-downtime sites (this guide assumes the
   site root, hence `cd current &&`).
8. An explicit Forge indicator for zero-downtime mode (section 4.3 uses the script and directory layout).
9. Whether the Forge server's PHP CLI has `pcntl` and `zend.exception_ignore_args=On`.
10. Which DNS record set (`MX` + `TXT`, or `CNAME`) Resend will issue for your domain, and the exact label of the verify
    button.
11. The format of Resend API keys (examples start with `re_`) and the exact label of the full-access permission.
12. No live email, DNS, Resend or Forge check was made. Production delivery has not been tested.
