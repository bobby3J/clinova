# Deployment — free, no card, five services

Chosen after Wasmer's WASI runtime turned out to crash on Windows before it could even be
verified locally (unimplemented syscall panic in `php/php -- -m`) — Render's Docker-based free
tier has none of that risk, since it's a standard container, not a WASM runtime still maturing
its platform support.

| Piece | Service | Why |
|---|---|---|
| Laravel API | [Render](https://render.com) — free Web Service, Docker | No card for free tier; runs the `Dockerfile` in this repo |
| Postgres database | [Supabase](https://supabase.com) — free Postgres, same project as Storage below | Originally Aiven MySQL (its "free-forever" tier was retired Nov 2026 — new free MySQL services stopped Nov 6, existing ones powered off + deleted Dec 21); moved to Supabase's free Postgres instead of paying, one less free-tier service with its own lifecycle to track |
| Sound + Slides file storage | [Supabase Storage](https://supabase.com) — 1GB free | No card; S3-compatible, so `config/filesystems.php`'s existing `s3` disk works against it unchanged. Backblaze B2 was tried first — see §2's note on why it was dropped |
| Admin + Student frontends | [Netlify](https://netlify.com) — 2 separate sites | No card; `netlify.toml` already in both `admin/` and `student/` |
| Slide deck (pptx/docx) → PDF conversion | [GitHub Actions](https://github.com/features/actions) on this repo | No card — public-repo Actions minutes are free and unlimited; runs LibreOffice on GitHub's own runner, fully isolated from Render's container |

I can't create any of these accounts myself — that part's on you. Once each exists, hand me the
credentials (paste into `.env`/Render's dashboard directly where possible, same practice as the
Gemini key) and I'll wire everything else.

## Quick reference — exactly what to hand me, per account

Create accounts in this order (each later step needs values from the one before it). Paste
values directly into the relevant dashboard where noted — never into chat — same practice as the
Gemini key.

1. **Supabase** (Postgres database + Storage) → give me: the Database connection values (host,
   port, database name, username, password — direct connection, not the pooler) and the Storage
   S3 values (Access Key ID, Secret Access Key, bucket name, region, S3-compatible endpoint URL).
   Same project for both.
2. **Render** (API) → nothing to give me *from* Render itself — instead, you paste the values
   from step 1 directly into Render's own env var dashboard (full list of which var gets which
   value is in render.yaml / step 3 below). Give me only: the resulting service URL once deployed
   (e.g. `https://clinova-api.onrender.com`).
3. **Netlify** (both frontends) → give me: the two resulting site URLs once both are deployed
   (e.g. `https://clinova-admin.netlify.app`, `https://clinova-student.netlify.app`) — I'll use
   these to update Render's `FRONTEND_URLS`/`SANCTUM_STATEFUL_DOMAINS`.

Full step-by-step for each, including exactly which Render env var each value maps to, below.

## 1. Supabase — Postgres database

1. In the same Supabase project used for Storage below, go to **Project Settings → Database**.
2. Copy the **direct connection** values (not the "Transaction pooler"/"Session pooler" ones — this
   app's traffic is low enough it doesn't need pgbouncer, and the pooler's host/port differ from
   the direct ones): host, port (5432), database name, username, password.
3. These five values go into Render's dashboard as `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
   `DB_USERNAME`, `DB_PASSWORD` (see `render.yaml` — they're marked `sync: false`, meaning Render
   requires typing them in by hand, it won't pull them from this file). `DB_CONNECTION=pgsql` and
   `DB_SSLMODE=require` are already set with real values in `render.yaml` — nothing to fill in for
   those two.

## 2. Supabase Storage — sound + Slides file storage

**Why Supabase and not Backblaze B2:** B2 was tried first — free, no card, S3-compatible, looked
like a clean fit. Two real problems surfaced in practice: (1) B2 gates a bucket's first switch to
*public* visibility behind a one-time card-verification charge, so a private bucket + presigned
reads was built instead; (2) presigned reads then failed consistently against B2's S3-compatible
API — confirmed with raw SDK calls bypassing Laravel entirely, confirmed the key's capabilities
were correct, never resolved to a clear client-side cause. See `api/docs/ARCHITECTURE.md`'s
"Deployment — `SOUNDS_DISK`" section for the full blow-by-blow. Moved to Supabase Storage instead —
same free-no-card S3-compatible shape, and critically, **public buckets are a normal first-class
option there** (not card-gated), which sidesteps the entire presigned-URL question.

1. Create a free account (GitHub or email, no card) — skip if step 1 above already created the
   project for the database.
2. Create a project (this also provisions the Postgres database step 1 above uses).
3. **Storage** → create a bucket (any name, e.g. `clinova-sounds`) — toggle **Public bucket** on.
   This only affects reads; uploads/deletes still require authorization via Supabase's RLS
   policies, so going public doesn't weaken write security.
4. **Project Settings → Storage → S3 Connection** — enable it. This generates an Access Key ID +
   Secret Access Key (shown once), and shows the S3-compatible endpoint + region.
5. Maps to Render env vars:
   - `AWS_ACCESS_KEY_ID` = the Access Key ID
   - `AWS_SECRET_ACCESS_KEY` = the Secret Access Key
   - `AWS_BUCKET` = your bucket name
   - `AWS_DEFAULT_REGION` = the region shown on the S3 Connection page, exact match — a region
     mismatch here signs requests incorrectly and every write fails with a generic-looking
     `SignatureDoesNotMatch`, confirmed live
   - `AWS_ENDPOINT` = the full S3-compatible endpoint URL
   - `AWS_USE_PATH_STYLE_ENDPOINT` = `true`
   - `SOUNDS_DISK` = `s3`
   - `MATERIALS_DISK` = `s3` — same bucket, same credentials, separate setting (StudyLibrary's
     Slides upload type, added 2026-10-29; see `config/filesystems.php`'s `materials_disk`)
   - `SUPABASE_PUBLIC_URL` = your project's bare URL, e.g. `https://<ref>.supabase.co` — **not**
     the S3-compatible endpoint's hostname (that one has a `storage.` subdomain the public-URL
     host doesn't). Required even on a public bucket: confirmed live that Supabase's
     S3-compatible endpoint 403s on a plain unsigned GET ("AccessDenied: Missing signature") —
     only this separate native public-object URL shape actually serves one. Without this var,
     `Sound::resolvedUrl()`/`StudyMaterial::resolvedFileUrl()` fall back to a URL that uploads
     fine but never plays/displays.

**Known caveat:** Supabase's free-tier projects pause after 7 days with zero *database* activity
(one-click resume from the dashboard, no data loss) — this now takes the whole app down, not just
Slides/Sound uploads, since the primary database lives here too.
`.github/workflows/supabase-keepalive.yml` pings it on a schedule to prevent this; real app traffic
would also keep it active on its own once there's enough of it.

## 3. Render — the API

1. Create a free account, connect your GitHub, pick the `bobby3J/clinova` repo.
2. Render should detect `render.yaml` and offer to create the blueprint — if not, create a new
   Web Service manually with: Environment = Docker, Dockerfile path = `api/Dockerfile`, Docker
   build context = `api/`, Root directory = `api`.
3. Fill in every env var `render.yaml` marks `sync: false`:
   - `APP_KEY` — generate one locally first: `php artisan key:generate --show` (prints it without
     writing to `.env`), paste the output in.
   - `APP_URL` — Render gives you the service's URL once created (e.g.
     `https://clinova-api.onrender.com`); come back and set this after the first deploy.
   - The five `DB_*` values from Supabase's Database settings (step 1).
   - The six B2/`AWS_*` values + `SOUNDS_DISK` + `MATERIALS_DISK` + `SUPABASE_PUBLIC_URL` (step 2).
   - `FRONTEND_URLS` and `SANCTUM_STATEFUL_DOMAINS` — placeholder for now
     (`https://placeholder.netlify.app`), real values come after step 4.
   - `GEMINI_API_KEY` — the same key already in your local `api/.env`.
4. Deploy. First boot runs migrations automatically (`docker/entrypoint.sh`) — if it crash-loops,
   check the logs; a migration failure there almost always means the `DB_*` values are wrong, not
   a code problem.
5. Confirm `https://<your-service>.onrender.com/up` returns 200.

**Known free-tier trade-off:** the service sleeps after ~15 minutes of no traffic; the next
request wakes it, taking 30-50s. Not a bug, just what free costs here — mention it if a demo's
first load seems to hang.

## 4. Netlify — both frontends

Two separate sites, same account, pointing at the same repo but different base directories.

**Both `netlify.toml` files proxy `/api/*` and `/sanctum/*` straight through to the Render API**,
hardcoded to `https://clinova-hzbk.onrender.com` — update that hostname in both files if your
Render service URL differs. This is load-bearing, not an optimization: Sanctum's CSRF flow sets an
`XSRF-TOKEN` cookie that the frontend has to read back out of `document.cookie` client-side (see
`src/lib/api.ts`'s `readXsrfTokenCookie()`) to send as the `X-XSRF-TOKEN` header. A cookie set by a
*different* origin (the bare Render URL) is never visible to `document.cookie` on the Netlify
page at all — that's the browser's same-origin policy, not a CORS/SameSite setting anything on the
server can relax. Confirmed broken for real in a browser (419 "CSRF token mismatch" on login)
*after* curl-based testing against the direct Render URL had falsely "passed" — curl pulls a
cookie straight out of its own jar and injects it as a header, which is exactly the cross-origin
read a real browser's JS can never do. Proxying through Netlify's own domain makes the browser's
actual request same-origin, so the cookie lands on this domain and `document.cookie` can read it.

**Admin:**
1. New site from Git → pick the repo → Base directory: `admin` (the rest comes from
   `admin/netlify.toml`: build command `npm run build`, publish `dist`, plus the two proxy
   redirects above).
2. Site configuration → Environment variables → add `VITE_API_URL` =
   `https://<this-site's-own-netlify-url>/api` and `VITE_API_ORIGIN` =
   `https://<this-site's-own-netlify-url>` — **this site's own domain, not Render's** (the proxy
   redirect is what actually reaches Render; pointing the frontend at Render directly defeats the
   whole point and brings back the cross-origin cookie problem).
3. Deploy. Note the resulting URL (e.g. `https://clinova-admin.netlify.app`) — if it differs from
   what's hardcoded in `admin/netlify.toml`'s redirects, that's fine (the redirect target is the
   *API*, not this site), but double check `VITE_API_URL`/`VITE_API_ORIGIN` match this site's own
   final URL exactly.

**Student:** same steps, Base directory `student`, same two env vars pointed at student's own
Netlify URL (not Render's, not admin's).

## 5. Close the loop — CORS and cookies

Both frontend URLs now exist — go back to Render and update:
- `FRONTEND_URLS` = `https://clinova-admin.netlify.app,https://clinova-student.netlify.app`
  (your real URLs, comma-separated, exact scheme/host, no trailing slash)
- `SANCTUM_STATEFUL_DOMAINS` = `clinova-admin.netlify.app,clinova-student.netlify.app`
  (host only, no scheme — same convention `SANCTUM_STATEFUL_DOMAINS` already uses locally)

Redeploy the API for these to take effect. These still matter even with the Netlify proxy in
place: Laravel sees the browser's real `Origin` header (Netlify relays it unchanged), and CORS/
Sanctum's stateful-domain check both key off that.

**Why `SESSION_SAME_SITE=none` + `SESSION_SECURE_COOKIE=true` (already set in `render.yaml`):**
left as `none`/`Secure` rather than tightened to `lax` now that the proxy makes requests look
same-origin to the browser — `None` is simply the more permissive setting (it still allows a
same-origin request to set/send the cookie fine), so there's no correctness reason to narrow it,
and leaving it means the API still works if anything ever calls it directly, unproxied.

## 6. Google Drive — slide deck conversion (pptx/docx → PDF)

Office-format Slides uploads are converted to PDF via the Google Drive API, chosen specifically so
LibreOffice's memory footprint never touches Render's free container. (This conversion step has
moved twice: it ran as a GitHub Actions workflow originally, until GitHub started requiring a
verified payment method before Actions can run at all; then briefly through CloudConvert's API,
whose free plan's 10 credits/day — about 5 Office→PDF conversions — proved too tight in practice.
Drive's free tier gives 5,000 requests/day/project with no card or Cloud Billing account needed at
all.) See `config/services.php`'s `google_drive` block and `ConvertSlideToPdfJob`, which uploads
the file with a Google-native target mimetype (which makes Drive convert it on upload), exports
that straight to PDF, and deletes the temporary Drive copy — no callback endpoint to secure.

**One-time setup**, producing three values for Render (`GOOGLE_DRIVE_CLIENT_ID`,
`GOOGLE_DRIVE_CLIENT_SECRET`, `GOOGLE_DRIVE_REFRESH_TOKEN`, all `sync: false` in `render.yaml`):

1. Create the project and OAuth client together via Google's **Personal mode** onboarding at
   [console.cloud.google.com/auth/overview/personal](https://console.cloud.google.com/auth/overview/personal)
   — no card needed, Drive API doesn't require Cloud Billing to be enabled. Personal mode is a
   distinct, simpler OAuth app type for apps only their own creator will authorize: no Branding
   page, no Testing/Publish step, and no 7-day refresh-token expiry to worry about (that trap only
   applies to the ordinary "External" app type — see below). When it asks for a client type, pick
   **Desktop app**; leave the "Use this client for an AI-powered agent" checkbox unchecked (that's
   for Workspace MCP server access, not relevant here). This step is one-time and not reversible —
   an existing External-type project can't be converted to Personal mode later, so if one was
   already started the wrong way, start a fresh project here instead of trying to fix it in place.
   One real constraint: only the Google account that created the Personal-mode project can ever
   authorize it (a different account gets `client_user_mismatch`), so use whichever Google account
   should own this long-term.
2. Enable the **Google Drive API** for that project (APIs & Services → Library).
3. Download the client ID and client secret for the OAuth client created in step 1 (APIs & Services
   → Credentials, if they weren't copied during onboarding).
4. Run a one-time authorization flow to get a refresh token. Google retired the old
   copy-paste "out-of-band" flow for most app types, so this uses the loopback-redirect flow
   instead — nothing actually needs to be listening on the port, the code just needs to be copied
   out of the browser's address bar. Open this in a browser (replace `<CLIENT_ID>`):
   `https://accounts.google.com/o/oauth2/v2/auth?client_id=<CLIENT_ID>&redirect_uri=http://localhost:8080&response_type=code&scope=https://www.googleapis.com/auth/drive.file&access_type=offline&prompt=consent`
   Sign in with the same Google account that created the project in step 1 (Personal mode only
   accepts that one account — anything else fails with `client_user_mismatch`). Since the app is
   unverified, Google shows a "Google hasn't verified this app" warning first — click **Advanced**
   → **Go to (your app name) (unsafe)**, then approve the
   `drive.file` permission. The browser then redirects to `http://localhost:8080/?code=...` and
   fails to load (nothing's listening there) — that's expected. Copy the `code` value straight out
   of the address bar (everything between `code=` and the next `&`), then exchange it for a refresh
   token:
   ```
   curl -X POST https://oauth2.googleapis.com/token \
     -d client_id=<CLIENT_ID> \
     -d client_secret=<CLIENT_SECRET> \
     -d code=<CODE_FROM_ADDRESS_BAR> \
     -d grant_type=authorization_code \
     -d redirect_uri=http://localhost:8080
   ```
   The JSON response's `refresh_token` is the long-lived value — it doesn't expire from normal use
   (only from 6 months of total inactivity, or manual revocation) and never needs repeating this
   flow again. `access_token` in that same response is short-lived and can be discarded;
   `ConvertSlideToPdfJob` requests a fresh one from the refresh token on every run.

One real limit worth knowing: Drive's export endpoint caps the *output* PDF at 10MB. Fine for
ordinary lecture slide decks; an unusually image-heavy one could exceed it, in which case the
material fails with a message telling the admin to split the deck or upload a PDF directly, rather
than a confusing raw error.

## Not yet verified

I don't have Docker available in this environment, so `api/Dockerfile` has been reviewed
carefully but never actually built end-to-end before being handed over — unlike nearly everything
else in this project, which was verified live before being called done. The first real build
happens on Render itself. If it fails, paste me the build log and I'll fix it from there.
