# SFT TOPUP — Render (other-phone Gmail) + TiDB deploy plan

Prepared, NOT deployed. Code: PHP 8.3 + Apache (Docker), MySQL via PDO.

## What was patched for Render
- `config.php`: DB creds + SITE_URL from env; DB_PORT + TiDB TLS (`DB_SSL_CA`) in PDO DSN.
- `config.secrets.php`: env-only stub (old hardcoded values removed from this package — rotate the old SFT PAY store key + DB password, they were inside the zip).
- `healthz.php`: returns `ok` (no DB) for keep-alive ping.
- `Dockerfile`: php:8.3-apache, pdo_mysql/curl/gd/mbstring/zip/bcmath, rewrite/headers/deflate/expires, listens on Render `$PORT`.
- `.github/workflows/keep-alive.yml`: ping healthz + `cron-sync.php?secret=...` every 10 min (GitHub secret `CRON_SECRET`). Public repo = unlimited Actions minutes; no secrets in code.
- `reset-admin.php` excluded from Docker image.

## SFT PAY payment (already integrated as "OmniPay")
- Create: `POST https://sftpay.onrender.com/api/v1/payment`, header `X-API-KEY` = store key from env `OMNIPAY_API_KEY` (server-side only), returns `payment_link`.
- Webhook: `webhook.php?order_id=<ref>` — body is NOT trusted; code re-verifies via `GET /api/v1/invoices/{id}` with the store key before crediting (idempotent claim tables exist). Note: no HMAC signature check in topup webhook; server-side re-verify covers it.
- Admin > Settings > Payment Gateway: choose OmniPay/SFT PAY. SecurePay/ZinuPay code also present — leave keys empty to disable.

## Exact next steps (account creation)
1. Other-phone Gmail (saifsft13631363@gmail.com): Continue with Google on render.com -> new workspace (own 750 free hours).
2. Same Gmail: Continue with Google on tidbcloud.com -> Starter cluster, AWS Oregon, $0 spending limit, database `sft_topup`, SQL user; note host/port 4000/user/password (password only into Render env).
3. Import schema: `SFT_TOPUP_ALL_IN_ONE_DATABASE.sql` (45 tables) into TiDB via mysql client with SSL. Check MySQL-isms: TiDB is MySQL-compatible; watch `ON DUPLICATE KEY`, fulltext, and any `ENGINE=` clauses during import.
4. GitHub repo (public for free Actions) from this folder; connect Render Web Service (Docker) to it.
5. Render env from `.env.example` (real values only in Render dashboard). `SITE_URL` = the new onrender URL.
6. Set admin `cron_secret` (Admin > Catalog Sync) + same value as GitHub secret `CRON_SECRET`.
7. Create/rotate SFT PAY store for topup, put its API key in Render env `OMNIPAY_API_KEY`; test small deposit end-to-end (create -> pay -> webhook -> balance) before announcing.
8. Uploads: Render disk is ephemeral — avatars/banners/music uploads vanish on redeploy. Move uploads to DB/object storage or accept loss; assets/ (8.7MB logos) ship in image.
9. SFTFF UID check: set `SFTFF_API_KEY` env when sftuid is back; empty = check button hidden/broken.

## Blockers / risks
- Hardcoded secrets were in the zip (DB pass + SFT PAY store key): rotate both before go-live.
- No admin seed data in SQL dump (settings only): first admin must be created (check TOPUP_INSTALL_BN.md).
- Mail (Mailjet/OTP) keys empty: email OTP/login mail will not send until configured.
- Provider keys empty (FreeUniPin/Bay2Game): catalog sync/auto-delivery off until keys set.
