# Case Study 31: Zero-Cost Production Deployment Guide & Pre-Flight Config

**Branches:** `dev`, `main`  
**Status:** Production-Ready, Verified & Synced  

---

## 1. Zero-Cost Architecture Overview
- **Frontend (`frontend/`):** Static HTML/CSS/JS hosted on **Vercel** (or Netlify) using [vercel.json](../frontend/vercel.json) and environment-aware [api.js](../frontend/assets/js/api.js).
- **Backend API (`backend/`):** Laravel 13 API containerized via [Dockerfile](../backend/Dockerfile) (`php:8.3-apache`) + [docker-entrypoint.sh](../backend/docker-entrypoint.sh), hosted on **Render.com Free Web Service**.
- **Database:** External Cloud MySQL (**TiDB Cloud Serverless** or **Aiven Free Tier MySQL**) with TLS enabled (`MYSQL_ATTR_SSL_CA`).

---

## 2. Pre-Deployment Code Configurations Applied
1. **Environment-Aware Frontend Resolver (`frontend/assets/js/api.js` & `chat.js`):**
   - Automatically targets `http://127.0.0.1:8000/api` on `localhost`, `127.0.0.1`, `[::1]`, or `file:` sessions.
   - Uses `window.FLATCREW_API_URL` if injected, or falls back to `PROD_API_BASE_URL` (`https://flatcrew-api.onrender.com/api`) in production.
   - Added `API_CONFIG.getOrigin()` and `API_CONFIG.resolveMediaUrl()` so uploaded chat images/audio resolve cleanly against the active backend origin, plus safe JSON/proxy error parsing.
2. **Containerized Backend (`backend/Dockerfile`, `docker-entrypoint.sh`, `.dockerignore`):**
   - Built on `php:8.3-apache` matching `composer.json` (`php: ^8.3`) with `pdo_mysql`, `pdo_sqlite`, `mbstring`, `bcmath`, `gd`, `zip`, `opcache`, and Apache `mod_rewrite`.
   - `docker-entrypoint.sh` dynamically rewrites Apache to listen on Render's `$PORT`, runs `php artisan storage:link`, warms `config:cache` & `route:cache`, executes `php artisan migrate --force`, and starts `apache2-foreground`.
3. **CORS, Proxies & Health Check (`backend/config/cors.php`, `bootstrap/app.php`, `routes/api.php`):**
   - `cors.php` parses comma-separated `FRONTEND_URL` values cleanly alongside localhost dev origins (or `*` when unset).
   - `bootstrap/app.php` enables `$middleware->trustProxies(at: '*')` for HTTPS termination behind Render's proxy.
   - `GET /api/health` returns unauthenticated `200 OK` JSON telemetry (`{"status":"ok","service":"flatcrew-api","timestamp":"..."}`).
4. **Static Hosting (`frontend/vercel.json`) & CI (`.github/workflows/ci.yml`):**
   - Configured `cleanUrls`, `/` -> `/index.html`, and security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`).
   - Added GitHub Actions workflow running `php artisan test` (PHP 8.3) and `node --check` on every push/PR to `dev` and `main`.

---

## 3. Step-by-Step Deployment Guide

### Step 1: Provision Free Cloud MySQL (TiDB Cloud Serverless or Aiven)
1. **TiDB Cloud Serverless (Free Tier):** Create a cluster, set a root password, and open **Connect** to copy `Host`, `Port` (`4000`), `Username`, `Password`, and `Database` (`flatcrew` or `test`). TiDB uses public CA TLS certificates, available in Debian/Render at `/etc/ssl/certs/ca-certificates.crt`.
2. **Aiven Free MySQL:** Create a Free MySQL service, copy `Host`, `Port`, `User`, `Password`, `Database` (`defaultdb`), and download `ca.pem` (if using Aiven's custom CA, paste/mount it or use TiDB Cloud for zero-file system CA TLS).

### Step 2: Deploy Backend API (`backend/`) on Render.com
1. Create a **New Web Service** connected to your GitHub repository (`main` branch).
2. Configure Build & Runtime settings:
   - **Root Directory:** `backend`
   - **Runtime:** `Docker`
   - **Instance Type:** `Free`
   - **Health Check Path:** `/api/health`
3. Add **Environment Variables** in Render:
   - `APP_NAME=Flatcrew`
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_KEY=` *(generate locally with `php artisan key:generate --show`)*
   - `APP_URL=https://YOUR-RENDER-SERVICE.onrender.com`
   - `APP_TIMEZONE=Asia/Dhaka`
   - `FRONTEND_URL=https://YOUR-VERCEL-APP.vercel.app`
   - `DB_CONNECTION=mysql`
   - `DB_HOST=<cloud-mysql-host>`
   - `DB_PORT=<4000-or-mysql-port>`
   - `DB_DATABASE=<db-name>`
   - `DB_USERNAME=<db-user>`
   - `DB_PASSWORD=<db-password>`
   - `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt`
   - `SESSION_DRIVER=array`
   - `CACHE_STORE=database`
   - `LOG_CHANNEL=stderr`
4. Deploy and verify `https://YOUR-RENDER-SERVICE.onrender.com/api/health` returns `200 OK`.

### Step 3: Deploy Frontend (`frontend/`) on Vercel
1. Update `PROD_API_BASE_URL` in `frontend/assets/js/api.js` with your exact Render URL (e.g., `https://YOUR-RENDER-SERVICE.onrender.com/api`) and push to `main`.
2. On **Vercel**, import the GitHub repository with:
   - **Root Directory:** `frontend`
   - **Framework Preset:** `Other` (static site)
   - **Build Command:** *(leave empty)*
   - **Output Directory:** `.`
3. Deploy, copy your live Vercel domain (e.g. `https://flatcrew.vercel.app`), and ensure `FRONTEND_URL` in Render matches it exactly (no trailing slash).

> **Free-Tier Ephemeral Disk Note:** Render's free tier container disk resets across restarts/redeploys. Persistent database state stays safe in Cloud MySQL, while newly uploaded chat media images/audio live cleanly during container uptime (future upgrade: point `FILESYSTEM_DISK` to Cloudflare R2 / S3 if persistent file storage is needed).

---

## 4. Verification Notes
- **Automated Test Suite (`php artisan test`):** **23 passed (284 assertions)** including `HealthAndCorsConfigTest` (`GET /api/health`, `GET /up`, and CORS headers).
- **API Routes (`php artisan route:list --path=api`):** Confirmed 31 active routes.
- **Frontend Audits:** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, and `ZERO_DUPLICATE_IDS`.
