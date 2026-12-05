# Case Study 08: Dynamic Finance Metrics & Summary API Integration

**Branch:** `feat/frontend-finance`  
**Status:** Completed & Verified  

---

## 1. Objectives & Implementation
In this phase, we integrated the live financial telemetry cards on the Command Center dashboard with the Laravel Finance backend:
- **Modular Controller (`frontend/assets/js/finance.js`):**
  - Implemented `FinanceManager` to automatically fetch monthly financial summaries (`GET /api/finance/summary`) on dashboard load.
  - Dynamically hydrated key HUD metrics (`#mealRate`, `#totalDeposit`, `#totalBazar`, and `#myBalance`) with currency formatting (`৳`) and conditional status coloring (cyan for positive balance, crimson for due).
- **Dashboard Integration (`frontend/dashboard.html`):**
  - Linked `finance.js` into the core execution pipeline alongside `api.js` and `meals.js`.

---

## 2. Technical Issue & Resolution Log

### Issue: HTTP 404 Not Found on `GET /api/finances`
- **Symptom:** Initial dashboard load failed to populate financial metrics, logging a `404 Not Found` error in the browser console.
- **Root Cause:** Endpoint route mismatch—the client requested `/finances`, whereas `routes/api.php` exposes monthly aggregated metrics under `/finance/summary`.
- **Resolution:** Updated `FinanceManager.fetchFinanceSummary()` to target `/finance/summary`, resolving the 404 error and aligning frontend requests with the backend API contract.