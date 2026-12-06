# Case Study 04: Finance, Bazar Expenses & Automated Meal Rate Engine

**Branch:** `feat/finance-api`  
**Status:** Completed & Verified  

---

## 1. Objectives & Implementation
In this phase, we implemented the core financial and accounting engine for FlatCrew:
- **Deposits Management (`DepositController` / `FinanceController`):**
  - `GET /api/deposits` — Tracks member financial contributions, filterable by `month_year`.
  - `POST /api/deposits` — Allows mess managers to record member cash/bKash/bank deposits.
- **Bazar & Utility Expenses (`BazarExpense`):**
  - `GET /api/expenses` — Retrieves daily market costs and utility bills.
  - `POST /api/expenses` — Records market expenses with categorical classification (`bazar`, `utility_market`, `others`) and optional receipt image uploads stored in public disk.
- **Monthly Fixed Utility Bills (`MonthlyBill`):**
  - `GET` & `PUT /api/bills` — Manages fixed flat utility costs (Electricity, Gas, Wi-Fi, Maid bill, etc.).
- **Automated Summary & Meal Rate Engine (`GET /api/finance/summary`):**
  - Calculates dynamic weighted meal rates (`Total Bazar Cost` / `Total Mess Meals`).
  - Distributes shared fixed utility costs and market expenses equally among active members.
  - Generates member-wise ledgers calculating `total_cost`, `total_deposit`, and net `balance` (`Receivable` or `Due`).

---

## 2. Verification
Tested via authenticated Postman requests (`Bearer Token`):
- Recorded member deposits (`POST /api/deposits`) and bazar expenses (`POST /api/expenses`) successfully with HTTP `201 Created`.
- Updated fixed utility bills (`PUT /api/bills`) with HTTP `200 OK`.
- Verified `GET /api/finance/summary?month_year=2026-12` returned accurate computed meal rates (`600.00`) and member balance ledgers (`Due` status).