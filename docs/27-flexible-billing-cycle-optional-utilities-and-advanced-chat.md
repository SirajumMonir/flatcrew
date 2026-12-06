# Case Study 27: Flexible Billing Cycle, Optional Utilities & Advanced Community Chat

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Architectural Enhancements

### 1. Flexible Billing Cycle in Finance Ledger
- **Database & Model (`2026_12_07_012500_add_billing_cycle_and_other_note_to_monthly_bills_table.php`, `MonthlyBill.php`):** Added nullable `start_date`, `end_date`, and `other_note` columns to `monthly_bills`.
- **Backend (`FinanceController@resolveBillingCycle`):** Upgraded `/api/deposits`, `/api/expenses`, `/api/bills`, and `/api/finance/summary` to resolve arbitrary `start_date` and `end_date` windows (e.g., `2026-12-06` to `2027-01-16`) via SQL/SQLite-safe `whereDate` range queries, while normalizing exact calendar months (`YYYY-MM-01..month_end`) to `YYYY-MM` for 100% backward compatibility.
- **Frontend (`dashboard.html`, `finance.js`):** Replaced the single-month filter bar in `#view-finance` with `#financeStartDate`, `#financeEndDate`, quick preset `#financeMonthInput`, `#financeCycleApplyBtn`, and `#financeCycleBadge`, syncing all telemetry, tables, and utility updates dynamically.

### 2. Optional "Other" Utility Bill Field
- **Validation (`FinanceController@updateMonthlyBills`):** Changed `other_fixed` validation to `nullable|numeric|min:0` (normalizing `null`/empty inputs to `0.00`) and added optional `other_note` (`nullable|string|max:120`).
- **Frontend (`#billsForm` in `dashboard.html` & `finance.js`):** Removed `required` from `#billOtherInput`, labeled it optional, added `#billOtherNoteInput` and `#billOtherNoteBadge`, and sent `null` cleanly when `#billOtherInput` is left blank.

### 3. Advanced Community Chat (Edit/Delete, Pinning, Seen By & Reactions)
- **Schema & Models:**
  - `2026_12_07_012600_add_edited_at_to_messages_table.php` (`messages.edited_at`)
  - `2026_12_07_012700_create_message_reads_table.php` & `MessageRead.php` (flat-scoped read receipts)
  - `2026_12_07_012800_create_message_reactions_table.php` & `MessageReaction.php` (flat-scoped emoji reactions)
- **API Endpoints (`routes/api.php`, `MessageController.php`):**
  - `PATCH /api/messages/{message}` & `DELETE /api/messages/{message}`: Strictly owner + same-`flat_id` gated (sets `edited_at`; deletes attached `/storage/...` media on delete).
  - `PATCH /api/messages/{message}/pin`: Moved from `manager`-only middleware to flat-scoped auth middleware so any authenticated user in the flat can pin/unpin notices (`403` cross-flat).
  - `POST /api/messages/read` & `GET /api/messages?mark_read=1`: Tracks per-operator views and hydrates `seen_by` arrays strictly within `flat_id`.
  - `POST /api/messages/{message}/reactions`: Toggles validated emoji reactions (`👍`, `❤️`, `😂`, `🔥`, `😮`, `🙏`) and returns aggregated `reaction_summary`.
- **Frontend (`chat.js`, `dashboard.html`):** Integrated Paper-Ink inline edit/delete confirmation controls, notice pin toggles, interactive emoji reaction pills + picker, live `✓✓ Seen by` receipts on active `#view-chat` viewing, and polling guard while inline-editing.

---

## 2. Verification Notes
- **Automated Test Suite (`php artisan test`):** **19 passed (229 assertions)**, verifying multi-month custom finance cycles (`2026-12-06..2027-01-16`), nullable `other_fixed`, owner-only edit/delete, flat-scoped pin/unpin, read receipts, emoji reactions, and strict cross-flat `403` isolation.
- **API Routes (`php artisan route:list --path=api`):** Confirmed 26 active routes.
- **Frontend Audits:** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, and `ZERO_DUPLICATE_IDS`.

