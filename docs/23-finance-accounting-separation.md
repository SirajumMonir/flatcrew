# Case Study 23: Finance Accounting Separation (Meal Deposit Pool vs. Monthly Utility Bills)

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Accounting Diagnosis
Previously, `FinanceController@getMonthlySummary` deducted `total_fixed_utilities` and `shared_market_cost` from `total_deposit` inside `mess_cash_in_hand`, and folded `shared_utility + seat_rent` directly into each member's `balance`. This blended fixed overhead with the daily Meal Deposit Pool.

---

## 2. Two-Bucket Accounting Rules Enforced

### Bucket 1: Meal Deposit Pool & Market Expenses
- **Total Meal Deposit Pool (`total_deposit`):** Sum of all flat member deposits for `month_year`.
- **Total Market Expense (`total_bazar_cost`):** Sum of `bazar` category expenses for `month_year`.
- **Remaining Meal Cash (`remaining_meal_cash` / `mess_cash_in_hand`):** Strictly `Total Deposits - Total Market Expenses` (utility bills never reduce Meal Cash).
- **Meal Rate (`meal_rate`):** Strictly `Total Market Expenses / Total Flat Meals` (utility bills never affect Meal Rate).
- **Individual Meal Balance (`meal_balance`):** `Member Deposit - (Member Total Meals × Meal Rate)`.

### Bucket 2: Separate Monthly Utility Bills & Seat Rent
- **Total Utility Pool (`total_utility_pool`):** `total_fixed_utilities` (`electricity_bill + gas_bill + wifi_bill + maid_bill + other_fixed`) + non-bazar shared market expenses (`shared_market_cost`).
- **Per-Member Utility Share (`per_member_utility_share`):** `total_utility_pool / active_member_count` (shared across all active flatmates including the manager).
- **Utility + Rent Due (`utility_and_rent_due`):** `shared_utility + seat_rent`, reported distinctly alongside `meal_balance` (with `net_balance` retained for reference).

---

## 3. UI & Verification Summary
- **Top HUD KPI Cards (`frontend/dashboard.html`, `frontend/assets/js/finance.js`):**
  - Displays 5 crisp KPI cards: **Total Meal Deposit Pool** (`#totalDeposit`), **Total Market Expense** (`#totalBazar`), **Remaining Meal Cash** (`#remainingMealCash`), **Current Meal Rate** (`#mealRate`), and **My Meal Balance** (`#myBalance`).
- **Finance Telemetry & Utility Bills (`#view-finance`):**
  - Displays `MEALS`, `REMAINING MEAL CASH`, `UTILITY POOL`, and `PER-MEMBER UTILITY` (`#financeUtilityShare` & `#billPerMemberShareVal`), keeping all read logs transparent to flat members while gating mutations (`#depositForm`, `#expenseForm`, `#billsForm`) to `manager`.
  - Updated `#settlementTableBody` to display **Meal Balance** (`DEPOSITED - MEAL COST`) and **Utility + Rent Due** (`UTILITY SHARE + SEAT RENT`) in separate columns.
- **Verification:**
  - `php artisan test` (`FinanceBillsAndSummaryTest` + full suite): **17 passed (169 assertions)**, verifying `remaining_meal_cash`, `meal_rate`, and `meal_balance` remain invariant when utility bills increase.
  - `ALL_JS_SYNTAX_OK` and `ZERO_NATIVE_DIALOGS`.

