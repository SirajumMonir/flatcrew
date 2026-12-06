# Case Study 21: Finance Ledger Alignment, Member Settlement & Monthly Utility Bills UI

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Diagnosis & API Payload Gaps
Audit of `frontend/assets/js/finance.js` and `frontend/dashboard.html` against `FinanceController.php` uncovered four integration gaps:
1. **Summary & KPI Mismatch (`GET /api/finance/summary`):** `FinanceController@getMonthlySummary` returns `{ overview, members }`, whereas `finance.js` read flat `data.meal_rate`, `data.total_deposit`, `data.total_bazar`, and `data.my_balance` (`undefined`), leaving top KPI cards at `0.00 ৳` with no Member Settlement table.
2. **Missing Utility Bills UI (`GET /api/bills`, `PUT /api/bills`):** No panel existed in `#view-finance` for viewing or updating monthly fixed utilities (`electricity_bill`, `gas_bill`, `wifi_bill`, `maid_bill`, `other_fixed`).
3. **Deposit Form Hardcoded to Self (`POST /api/deposits`):** `depositForm` hardcoded `user_id: currentUser.id` instead of allowing the manager to select a flatmate via `GET /api/members` and specify `payment_method`.
4. **Expense Payload Mismatch (`POST /api/expenses`):** `finance.js` submitted `{ description, amount, date }` instead of `{ title, category, amount, date }` required by `FinanceController@storeExpense`.

---

## 2. Implementation Details
- **Dashboard Finance HUD (`frontend/dashboard.html`):**
  - Added `#financeMonthInput` (`type="month"`) billing cycle selector and quick telemetry chips (`#financeTotalMeals`, `#financeTotalUtilities`, `#financeCashInHand`).
  - Added `#depositMemberSelect` and `#depositMethodSelect` to `#depositForm` (4-column `#depositsTableBody`).
  - Added `#expenseCategory` (`bazar`, `utility_market`, `others`) to `#expenseForm` (5-column `#expensesTableBody`).
  - Added the **Monthly Utility Bills** panel: read-only utility tiles (`#billElectricityVal`, `#billGasVal`, `#billWifiVal`, `#billMaidVal`, `#billOtherVal`, `#billTotalVal`) visible to all operators plus manager-gated `#billsForm` (`[data-role="manager"]`, using `maid_bill`) with sibling `[data-role-notice="member"]` view-only banner.
  - Added the **Member Financial Settlement** full-width table (`#settlementTableBody`) displaying meals, meal cost, seat rent, shared utility, total cost, deposit, balance, and `RECEIVABLE`/`DUE` status in Paper-Ink Sakuga styling.
- **Finance Integration (`frontend/assets/js/finance.js`, `frontend/assets/js/rbac.js`):**
  - Updated `FinanceManager` to query `?month_year=` across `/finance/summary`, `/deposits`, `/expenses`, and `/bills`.
  - Fixed `fetchFinanceSummary()` to parse `res.overview` and locate `currentUser.id` inside `res.members`, updating KPI cards and rendering `renderSettlementTable(members)` with HTML escaping.
  - Implemented `fetchDepositMembers()` (`GET /api/members`), `fetchMonthlyBills()` (`GET /api/bills`), and `#billsForm` submission (`PUT /api/bills`).
  - Updated `depositForm` and `expenseForm` payloads (`title`, `category`, `user_id`, `payment_method`), using `showSakugaToast()` for all feedback (zero native `alert()`/`confirm()`).
  - Updated `RbacManager` transfer handler to refresh `FinanceManager` after role swap.

---

## 3. Verification Notes
- **Automated Feature Tests (`backend/tests/Feature/FinanceBillsAndSummaryTest.php`):**
  - Verified manager `PUT /api/bills`, cross-member `POST /api/deposits`, `POST /api/expenses` (`title` + `category`), `GET /api/finance/summary` math (`overview` & `members`), and member `403` protection on `PUT /api/bills`.
  - Executed `php artisan test` (from `backend/`): **14 passed (95 assertions)**.
- **Frontend Audits:**
  - `ZERO_DARK_REMNANTS`, `ZERO_NATIVE_DIALOGS`, and `ALL_JS_SYNTAX_OK` across `frontend/`.
- **Terminology Refactor Verification (`bua` → `maid` / `maid_bill`):**
  - Forward migration `2026_12_06_151000_rename_bua_to_maid_columns.php` renames `monthly_bills.bua_bill` to `maid_bill` and migrates `mess_settings.cooking_type` from `bua` to `maid`.
  - Full-stack audit confirmed zero `bua` / `bua_bill` references remain in active backend models/controllers/tests, frontend HTML/JS assets, `database.sql`, `README.md`, or documentation.

