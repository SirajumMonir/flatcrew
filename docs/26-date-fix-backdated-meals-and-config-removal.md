# Case Study 26: Local Date Normalization, Manager Back-Dated Meals & Mess Config Removal

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Root Causes & Architectural Changes

### 1. Local Date / Timezone Normalization (Fixing Off-by-One Day Shift)
- **Diagnosis:** `frontend/dashboard.html` used `new Date().toISOString().split("T")[0]` (converting `+06:00` midnight–6 AM timestamps back to yesterday's UTC date), `meals.js` omitted `date` in `POST /api/meals/toggle`, and `backend/config/app.php` defaulted `'timezone' => 'UTC'`.
- **Fixes:**
  - Replaced `toISOString()` in `frontend/dashboard.html` with local calendar `YYYY-MM-DD` formatting.
  - Updated `MealManager.toggleMeal()` (`frontend/assets/js/meals.js`) to pass explicit `date: this.getLocalDateString()` in `POST /api/meals/toggle`, and added `normalizeDate()` (`String(val).slice(0, 10)`) across meal lookups and request rendering.
  - Set `'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka')` in `backend/config/app.php`, normalized incoming `date` parameters with `Carbon::parse(...)->format('Y-m-d')` in `MealController.php`, and added `'date' => 'date:Y-m-d'` casts on `Meal.php` and `MealRequest.php`.

### 2. Manager Back-Dated Meal Updates
- **Backend (`MealController@storeOrUpdate` & `@toggle`):** Removed cutoff-time restrictions and allowed managers to update any past or current date across flat operators (`flat_id`-scoped), auto-approving matching pending `MealRequest`s on that `(user_id, date)`.
- **Frontend (`frontend/dashboard.html`, `frontend/assets/js/meals.js`, `frontend/assets/js/rbac.js`):** Added `#backdateMealPanel` (`[data-role="manager"]`) in `#view-meals` with operator selector (`#backdateUserSelect`), unrestricted date picker (`#backdateDateInput`), `BFK`/`LNC`/`DNR` checkboxes auto-hydrated from `/api/meals`, and **SAVE MEAL ENTRY** (`POST /api/meals`).

### 3. Complete Removal of "Mess Config & Cutoff" Feature
- Removed the `#messSettingsForm` / `#cutoffTimeInput` card from `frontend/dashboard.html` (`#view-meals`).
- Removed `fetchMessSettings()` and `#messSettingsForm` listeners from `frontend/assets/js/meals.js`.
- Removed `MessSetting` cutoff checks from `MealController@toggle`, removed `MessSettingController.php` and `/api/settings` routes from `backend/routes/api.php`, and decoupled `AuthController@register` and `FinanceController@getMonthlySummary` from `MessSetting`.

---

## 2. Verification Notes
- **Frontend Audits:** `ZERO_UTC_AND_CONFIG_REFS`, `ZERO_DUPLICATE_IDS`, `ZERO_NATIVE_DIALOGS`, and `ALL_JS_SYNTAX_OK`.
- **API Routes (`php artisan route:list --path=api`):** Confirmed 22 active routes (`GET/PUT /api/settings` removed).
- **Automated Test Suite (`php artisan test`):** **17 passed (175 assertions)**, covering exact local `YYYY-MM-DD` persistence, 5-day back-dated manager meal updates (`2026-12-02`), cross-flat `403` isolation, and zero cutoff blocking.

