# Case Study 22: Multi-Tenant Flat Isolation, Flat Invite Codes & Meal Approval Queue

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Architectural Objectives
Upgraded **Flatcrew // Tactical Command Center** into a multi-tenant SaaS architecture supporting isolated private flat lobbies (`FC-XXXXXX`) with strict role governance and a member meal-request approval workflow:
1. **Private Flat Rooms (`flats` + `flat_id` Tenant Scoping):** Every operator, setting, meal record, meal request, deposit, bazar expense, utility bill, and chat message is bound to a `flat_id`.
2. **Flat Lobby Onboarding (`register.html` & `AuthController@register`):**
   - **Create New Flat:** Generates a unique `FC-XXXXXX` invite code, creates the flat + default settings inside `DB::transaction()`, and assigns the creator `'manager'`.
   - **Join by Invite Code:** Validates `flat_code`, attaches the operator to that `flat_id`, and assigns `'member'`.
3. **Meal Change Request & Approval Queue (`meal_requests`):**
   - Regular `member` operators submit pending meal change requests (`202 Accepted`) instead of directly mutating `meals`.
   - Managers toggle directly (`200 OK`) and review pending requests via one-click **Approve** / **Reject** actions.

---

## 2. Backend Implementation
- **Database Schema & Models:**
  - `2026_12_06_203500_create_flats_table.php` & `App\Models\Flat` (`generateUniqueCode()`).
  - `2026_12_06_203600_add_flat_id_to_tenant_tables.php`: Adds indexed `flat_id` FKs to `users`, `mess_settings`, `meals`, `deposits`, `bazar_expenses`, `monthly_bills`, and `messages`, composite indexes `(flat_id, date)`, `(flat_id, created_at)`, unique `(flat_id, month_year)`, and backfills legacy single-tenant rows into `FC-0001`.
  - `2026_12_06_203700_create_meal_requests_table.php` & `App\Models\MealRequest`.
- **Middleware & Controller Scoping:**
  - `EnsureFlatMembership` (`'flat'` alias in `bootstrap/app.php`) ensures every authenticated tenant call has a valid `flat_id`.
  - Scoped `AuthController`, `MessSettingController`, `FinanceController`, `MessageController`, and `MealController` strictly to `$request->user()->flat_id`, rejecting cross-flat mutations (`deposits`, `manager/transfer`, `messages/{id}/pin`, `meal-requests/{id}/approve|reject`, `meals/toggle` target) with HTTP `403`.
- **Meal Request Endpoints (`backend/routes/api.php` & `MealController.php`):**
  - `POST /api/meals/toggle`: `manager` applies immediately (`mode: 'applied'`); `member` enforces cutoff time and upserts a `pending` `MealRequest` (`202`, `mode: 'requested'`).
  - `GET /api/meal-requests`: Returns flat queue for `manager`, or own requests for `member`.
  - `PATCH /api/meal-requests/{mealRequest}/approve` & `reject` (Manager-only, same `flat_id`): Atomically applies `requested_state` to `meals` on approval.

---

## 3. Frontend HUD Updates (Paper-Ink Sakuga UI)
- **`frontend/register.html`:** Added **CREATE NEW FLAT** vs **JOIN BY CODE** switcher (`mode`, `flat_name`, `flat_code`).
- **`frontend/dashboard.html` & `frontend/assets/js/rbac.js`:** Added header **LOBBY: `FC-XXXXXX`** badge with one-click **📋 COPY** invite code button and `showSakugaToast()` confirmation.
- **`frontend/dashboard.html` & `frontend/assets/js/meals.js`:**
  - Added `(⏳ REQ ON/OFF)` pending indicators on Overview meal buttons for member requests.
  - Added `#mealRequestsManagerPanel` (`[data-role="manager"]`) with one-click **APPROVE** / **REJECT** actions and `#myMealRequestsPanel` (`[data-role-notice="member"]`) request status tracker.

---

## 4. Verification Notes
- **Database Migrations (`php artisan migrate`):** Executed `create_flats_table`, `add_flat_id_to_tenant_tables` (including backfill to `FC-0001` & composite indexes), and `create_meal_requests_table` cleanly on MySQL.
- **API Routes (`php artisan route:list --path=api`):** Confirmed 24 tenant-scoped routes including `GET /api/meal-requests`, `PATCH /api/meal-requests/{mealRequest}/approve`, and `PATCH /api/meal-requests/{mealRequest}/reject`.
- **Automated Test Suite (`php artisan test`):** **17 passed (154 assertions)**, covering onboarding (`create` & `join`), strict cross-flat `403`/zero-leakage isolation across all endpoints, and member request → manager approve/reject meal workflow.
- **Frontend Audits:** `ALL_JS_SYNTAX_OK` (`node --check` on all `frontend/assets/js/*.js`) and `ZERO_NATIVE_DIALOGS`.

