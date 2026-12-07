# Case Study 32: Shared Billing Cycle Sync, Seat Rent Allocation & Hard Lobby/Member Purge

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Functional Fixes & Lifecycle Upgrades

### 1. Flat-Wide Billing Cycle Synchronization
- **Migration & Model (`2026_12_07_124000_add_billing_cycle_to_flats_table.php`, `Flat.php`):** Added nullable `billing_start_date` and `billing_end_date` columns on `flats` with `date:Y-m-d` casts.
- **Backend (`FinanceController@updateBillingCycle`, `@resolveBillingCycle`, `AuthController.php`):**
  - Added manager-only `PUT /api/finance/billing-cycle` to persist the active billing cycle range on `flats` (also kept synced when `PUT /api/bills` submits range dates).
  - Updated `resolveBillingCycle()` so default dashboard queries without explicit date parameters resolve the flat's persisted `billing_start_date` and `billing_end_date`, ensuring every member sees the manager's active cycle.
  - Included `billing_start_date` and `billing_end_date` in `AuthController` `flat` payloads (`/register`, `/login`, `/me`, `/manager/transfer`).
- **Frontend (`finance.js`, `rbac.js`):** Hydrated `#financeStartDate` and `#financeEndDate` from the server's flat billing cycle, and wired manager cycle changes to `PUT /api/finance/billing-cycle`.

### 2. Per-Member Seat Rent Allocation & Settlement Integration
- **Backend (`FinanceController@updateSeatRents`, `AuthController@members`):** Added manager-only `PUT /api/finance/seat-rents` accepting `rents: [{ user_id, seat_rent }]`, validating same-`flat_id` membership (`403` cross-flat) and feeding `seat_rent` directly into Overview Settlement (`utility_and_rent_due` and `net_balance`).
- **Frontend (`dashboard.html`, `finance.js`):** Added `#seatRentPanel` inside `#view-finance` with `#seatRentForm` inputs for `[data-role="manager"]` and a read-only `#seatRentReadonlyBody` schedule for members.

### 3. Manager "Delete Lobby" (Full Cascade Purge)
- **Backend (`DELETE /api/lobby` — `AuthController@deleteLobby`):** Requires confirmation matching the active `flat_code`. Atomically revokes all flat user Sanctum tokens, cleans `/storage/` chat media and expense receipts, deletes tenant child tables (`message_reactions`, `message_reads`, `messages`, `meal_requests`, `meals`, `deposits`, `bazar_expenses`, `monthly_bills`, `mess_settings`, `flat_join_requests`), hard-deletes all `User` records belonging to the lobby (plus unassigned pending-only applicants tied solely to that lobby), and deletes the `Flat` record—freeing all Gmail addresses for future registration.
- **Frontend (`dashboard.html`, `rbac.js`):** Added `#deleteLobbyPanel` (`[data-role="manager"]`) in `#view-members` with an inline typed invite-code confirmation flow (`#deleteLobbyConfirmInput` + `#confirmDeleteLobbyBtn`, zero native `confirm()`/`prompt()`).

### 4. Hard-Purge Kicked Members (Immediate Email Reuse)
- **Backend (`DELETE /api/members/{user}` — `AuthController@removeMember`):** Replaced soft detachment (`flat_id = null, status = 'inactive'`) with transactional revocation of all tokens, `/storage/` media cleanup, and `$user->delete()` (cascading user-linked rows cleanly), immediately freeing the removed member's email for fresh registration or joining another lobby.

---

## 2. Verification Notes
- **Migrations:** `2026_12_07_124000_add_billing_cycle_to_flats_table` verified via PHPUnit `RefreshDatabase` (local XAMPP MySQL service on `127.0.0.1:3306` was offline; Render `docker-entrypoint.sh` executes `php artisan migrate --force` automatically on deploy).
- **Automated Test Suite (`php artisan test`):** **25 passed (314 assertions)** covering cross-member billing cycle sync, seat rent allocation, hard-purged kicked member email reuse, and full cascade `DELETE /api/lobby` verification.
- **API Routes (`php artisan route:list --path=api`):** Confirmed 34 active routes.
- **Frontend Audits:** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, and `ZERO_DUPLICATE_IDS`.
