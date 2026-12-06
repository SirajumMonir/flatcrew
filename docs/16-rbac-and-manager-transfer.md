# Case Study 16: Role-Based Access Control (RBAC) & Manager Transfer System

**Branch:** `feat/rbac-and-manager-transfer`  
**Status:** Completed & Verified  

---

## 1. Objectives & Diagnosis
- The `users` table already defined `role ENUM('manager', 'member')`, and `AuthController@register` assigned `'manager'` to the first registered operator and `'member'` to subsequent users.
- However, `FinanceController@storeExpense` lacked a manager check, no reusable middleware enforced manager-only routes, `messages` had no `is_pinned` column/pin endpoint, and `PUT /api/manager/transfer` + frontend role gating were unimplemented.

---

## 2. Backend Implementation
- **Notice Board Pin Schema (`backend/database/migrations/2026_12_06_133200_add_is_pinned_to_messages_table.php`, `backend/app/Models/Message.php`):**
  - Added `is_pinned` (`boolean`, default `false`) to `messages` with `Schema::hasColumn` guard and `Message::$fillable` / boolean cast.
- **Manager Middleware (`backend/app/Http/Middleware/EnsureManagerRole.php`, `backend/bootstrap/app.php`):**
  - Created `EnsureManagerRole` returning `403` JSON when `$request->user()?->role !== 'manager'` and registered the `'manager'` alias in `bootstrap/app.php`.
- **Route Protection (`backend/routes/api.php`):**
  - Applied `manager` middleware to `PUT /api/settings`, `POST /api/deposits`, `POST /api/expenses`, `PUT /api/bills`, `PATCH /api/messages/{message}/pin`, and `PUT /api/manager/transfer`.
  - Kept all `GET` read routes, `POST /api/meals`, `POST /api/meals/toggle`, and `POST /api/messages` accessible to all authenticated members.
- **Endpoints (`AuthController.php`, `FinanceController.php`, `MessageController.php`):**
  - Added `AuthController@members` (`GET /api/members`) returning active flat members.
  - Added `AuthController@transferManager` (`PUT /api/manager/transfer`) validating `new_manager_id`, rejecting self-transfer or inactive members (`422`), and swapping roles atomically inside `DB::transaction()`.
  - Added manager role check in `FinanceController@storeExpense`.
  - Updated `MessageController@index` to return `pinned_messages` alongside paginated chat history, and added `MessageController@togglePin` (`PATCH /api/messages/{message}/pin`).

---

## 3. Frontend HUD Implementation
- **RBAC & Manager Transfer (`frontend/assets/js/rbac.js`, `frontend/dashboard.html`):**
  - Syncs operator profile via `GET /api/me` on dashboard load and updates `#roleBadge` (`CLEARANCE: MANAGER ⚡` vs `CLEARANCE: MEMBER`).
  - Gates `[data-role="manager"]` forms (`#messSettingsForm`, `#depositForm`, `#expenseForm`, `#managerTransferPanel`) and shows `[data-role-notice="member"]` view-only notices for members.
  - Implements inline two-step Sakuga confirmation inside `#managerTransferPanel` (no native `alert()` or `confirm()`) and refreshes permissions + chat pin controls immediately on transfer.
- **Notice Board Pins (`frontend/assets/js/chat.js`, `frontend/assets/css/sakuga-fx.css`, `frontend/assets/js/fx.js`):**
  - Renders `#pinnedNoticesBar` for pinned notices and manager-only `📌 PIN` / `📌 UNPIN` buttons on messages.
  - Added `.sakuga-toast--success` styling in `sakuga-fx.css` and `success` variant support in `showSakugaToast()`.

---

## 4. Verification Notes
- **Migration:** `php artisan migrate` ran `2026_12_06_133200_add_is_pinned_to_messages_table` cleanly.
- **Routes:** `php artisan route:clear` and `php artisan route:list --path=api` verified all 21 API routes, including `PUT api/manager/transfer`, `GET api/members`, and `PATCH api/messages/{message}/pin`.
- **Feature Tests (`backend/tests/Feature/RbacAndManagerTransferTest.php`):**
  - `php artisan test` (from `backend/`): **12 passed (71 assertions)** covering member `403` denials, member read/chat access, manager mutations + notice pinning, and atomic manager role transfer + permission revocation.
- **JS Syntax:** `node --check` passed on `frontend/assets/js/rbac.js`, `frontend/assets/js/chat.js`, and `frontend/assets/js/fx.js`.

