# Case Study 34: Clean Database Fresh Reset & Render Cold-Start Wake-Up Loader

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Clean Database Fresh Reset (`php artisan flatcrew:fresh-reset`)
- **Command (`backend/app/Console/Commands/FreshResetCommand.php`):**
  - Registers `flatcrew:fresh-reset {--force : Skip interactive confirmation prompt}`.
  - Safely toggles `Schema::disableForeignKeyConstraints()` / `Schema::enableForeignKeyConstraints()` inside a `try / finally` block and truncates all 13 tenant & auth tables in child-to-root order (`personal_access_tokens`, `message_reactions`, `message_reads`, `messages`, `flat_join_requests`, `meal_requests`, `meals`, `deposits`, `bazar_expenses`, `monthly_bills`, `mess_settings`, `users`, `flats`) without touching Laravel's `migrations` table.
  - Purges uploaded files from `Storage::disk('public')` across `chat_media/` and `receipts/`.
- **Production Usage (Render Shell):**
  ```sh
  php artisan flatcrew:fresh-reset --force
  ```

---

## 2. Render Cold-Start Wake-Up Loader (`"Waking up the server..."`)
- **Styling (`frontend/assets/css/sakuga-fx.css`):** Added Paper-Ink Sakuga overlay styles (`.sakuga-wakeup-overlay`, `.sakuga-wakeup-card`, `.sakuga-wakeup-bar`, `.sakuga-wakeup-bar__fill`, `sakugaWakeScan`, `.is-hidden`, and `.is-online`) respecting `prefers-reduced-motion`.
- **Health Polling & Slow-Call Tracking (`frontend/assets/js/api.js`, `auth.js`):**
  - Added `ServerWakeupManager` inside `api.js` (loaded first across `index.html`, `register.html`, and `dashboard.html`).
  - Automatically polls `GET /api/health` on `DOMContentLoaded`. Fast responses (< 1.5s, such as localhost or already-warm containers) remain hidden with zero UI flicker; responses taking > 1.5s reveal `"Waking up the server, please hold tight..."` with a live elapsed counter and animated progress bar until `200 OK`, then display `"Server Online!"` and fade out smoothly (showing `RETRY LINK` if max wait of 65s is exceeded).
  - Tracks non-health `API_CONFIG.request()` calls exceeding 1.5 seconds (with a 45s cold-start timeout) so mid-session spin-ups also surface the loader cleanly until resolved.
  - Hardened `auth.js` login submission button states (`CONNECTING...` + `try / finally` restore).

---

## 3. Verification Notes
- **Automated Test Suite (`php artisan test`):** **26 passed (333 assertions)** including `FreshResetCommandTest`, confirming full table truncation across all 13 tables, `chat_media`/`receipts` cleanup, intact `migrations` table, and clean fresh re-registration.
- **Artisan CLI:** `php artisan list flatcrew` confirmed `flatcrew:fresh-reset` registration.
- **Frontend Audits & Simulation:** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, `ZERO_DUPLICATE_IDS`, and Node `ServerWakeupManager` simulation passed (`WAKEUP_MANAGER_OK https://flatcrew.onrender.com/api`).
