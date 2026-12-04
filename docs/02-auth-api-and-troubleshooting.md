# Case Study 02: Authentication API & Session Driver Resolution

**Branch:** `feat/auth-api`  
**Status:** Completed & Verified  

---

## 1. Objectives & Implementation
In this phase, we implemented a stateless, token-based RESTful Authentication system using **Laravel Sanctum**:
- **Role Auto-Assignment:** Implemented logic in `AuthController@register` so the first registered user automatically receives the `manager` role, while subsequent users default to `member`.
- **Endpoints Created:**
  - `POST /api/register` — Registers a new mess member/manager and issues a Sanctum Bearer token.
  - `POST /api/login` — Validates credentials, checks `active` account status, and returns an access token.
  - `GET /api/me` — Protected route returning the authenticated user's profile.
  - `POST /api/logout` — Revokes the current access token.

---

## 2. Technical Issue & Resolution Log

### Issue: Missing `sessions` Table (`SQLSTATE[42S02]`)
- **Symptom:** Accessing the root API server URL (`http://127.0.0.1:8000`) threw `QueryException: Base table or view not found: 1146 Table 'flatcrew_db.sessions' doesn't exist`.
- **Root Cause:** During migration cleanup, the default `sessions` table schema was removed, while `.env` still defaulted to `SESSION_DRIVER=database`.
- **Resolution:** Since FlatCrew operates as a stateless API backend using Sanctum tokens, we updated `.env` to use file-based session and cache drivers (`SESSION_DRIVER=file`, `CACHE_STORE=file`) and cleared the configuration cache (`php artisan config:clear`).

---

## 3. Verification
Tested `POST /api/register` via PowerShell `Invoke-RestMethod` with JSON payload. Confirmed HTTP `201 Created` response, database persistence in `users`, and valid Sanctum token generation.