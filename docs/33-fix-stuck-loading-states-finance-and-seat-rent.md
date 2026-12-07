# Case Study 33: Fixing Stuck Loading States in Finance, Seat Rent & Member Panels

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Root Causes Diagnosed
1. **Missing Error-State Fallbacks (`finance.js`, `rbac.js`):** When `/api/finance/summary`, `/api/deposits`, `/api/expenses`, or `/api/members` encountered an error or cold-start failure, `catch` blocks logged to console without clearing initial placeholders (`"Loading operators..."` on `#seatRentInputsContainer`, `"Loading seat rents..."` on `#seatRentReadonlyBody`, `"Calculating ledger..."` on `#overviewSettlementBody`, `"SYNCING..."` on `#financeCycleBadge`, `"Loading flat operators..."` on `#lobbyMembersTableBody`).
2. **Stale `localStorage` Cycle Race Condition (`finance.js` vs `rbac.js`):** `FinanceManager.init()` previously hydrated `#financeStartDate`/`#financeEndDate` from `localStorage` *before* calling `/api/finance/summary`, sending stale query dates instead of receiving the flat's authoritative active cycle from the backend. Additionally, `RbacManager.syncCurrentUser()` did not trigger a ledger refresh when `/api/me` returned updated cycle dates.
3. **Missing Fetch Timeout & Submit Button Guards (`api.js`, `finance.js`):** `API_CONFIG.request()` lacked an `AbortController` timeout, and Finance forms (`#depositForm`, `#expenseForm`, `#billsForm`, `#seatRentForm`) lacked `try / finally` button guards.
4. **Schema-Column Resilience (`AuthController.php`, `FinanceController.php`):** Eager relation column selection assumed `billing_start_date`/`billing_end_date` existed unconditionally during rolling deploys.

---

## 2. Fixes Implemented
- **`frontend/assets/js/api.js`:** Added a 25-second `AbortController` timeout returning clean `{ status: 408, data: { message } }` and normalized network errors (`status: 0`) inside `try / catch / finally`.
- **`frontend/assets/js/finance.js`:**
  - Updated `FinanceManager.init()` to query `/api/finance/summary` cleanly without forcing stale `localStorage` dates first, always falling back to local default cycle bounds in `finally` if unavailable.
  - Added `renderFinanceSummaryErrorState()` and `catch` error states across `fetchFinanceSummary()`, `fetchDeposits()`, `fetchExpenses()`, and `syncCycleAndRefresh()`, surfacing failures via `showSakugaToast()` and protecting form submit buttons in `try / finally`.
- **`frontend/assets/js/rbac.js`:** Wrapped `init()` and `loadMembers()` with `#lobbyMembersTableBody` error rendering and triggered `FinanceManager.refreshAll()` inside `syncCurrentUser()` whenever `/api/me` returns updated `billing_start_date`/`billing_end_date`.
- **`backend/app/Http/Controllers/Api/AuthController.php` & `FinanceController.php`:** Guarded `billing_start_date`, `billing_end_date`, and `seat_rent` column reads/writes with `Schema::hasColumn(...)` so endpoints return clean JSON without `500` SQL errors even before migrations complete.

---

## 3. Verification Notes
- **Automated Test Suite (`php artisan test`):** **25 passed (314 assertions)**.
- **Route & CORS Check (`php artisan route:list --path=api`):** Confirmed `PUT /api/finance/billing-cycle`, `PUT /api/finance/seat-rents`, `DELETE /api/lobby`, `GET /api/members`, and `DELETE /api/members/{user}` registered under `auth:sanctum` with CORS `allowed_methods => ['*']`.
- **Frontend Audits & DOM Simulation (`node`):** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, `ZERO_DUPLICATE_IDS`, and `DOM_SIM_OK` verified across both healthy responses and `500` failure simulations with zero stuck `"Loading..."` placeholders.
