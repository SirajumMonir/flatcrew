# Case Study 30: Default Meal Status Fixed to OFF (`false` / `0`)

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Root Cause & Architectural Fixes

### 1. Default `ON` (`true` / `1`) Bug Across Backend & Frontend
- **Diagnosis:** Unrecorded meal slots (`morning_meal`, `noon_meal`, `night_meal`) defaulted to `ON` (`true` / `1`) in:
  - `meals` schema migration defaults (`default(true)`),
  - `MealController@toggle` (member `$currentState` fallback `true`; manager `firstOrCreate` `[1, 1, 1]`) and `MealController@approveRequest` (`firstOrCreate` `[1, 1, 1]`),
  - `frontend/assets/js/meals.js` (`getMealFlag()`, `fetchTodayMealStatus()`, `hydrateBackdateForm()`, and `renderCell()`), and
  - `frontend/dashboard.html` (`#backdateMorning`, `#backdateNoon`, `#backdateNight` `checked` attributes).

### 2. Default-`OFF` (`false` / `0`) Alignment
- **Migration & Model (`2026_12_07_020500_set_meal_defaults_to_false.php`, `Meal.php`):** Altered `morning_meal`, `noon_meal`, and `night_meal` column defaults to `false` (`0`) and added `$attributes` defaults on `Meal` so uninitialized records always default to `OFF`.
- **Controller (`MealController.php`):**
  - Updated member `toggle()` fallback `$currentState` to `false` so clicking an unrecorded slot submits `requested_state = true` (`⏳ REQ ON`) with `202 Accepted`, keeping the meal `OFF` until manager approval.
  - Updated manager `toggle()` and `approveRequest()` `Meal::firstOrCreate()` initializations to `0` across all three slots so toggling or approving one slot enables only that slot while leaving sibling slots `OFF`.
- **Frontend (`meals.js`, `dashboard.html`):**
  - Updated `getMealFlag()`, `fetchTodayMealStatus()`, and `hydrateBackdateForm()` fallbacks to `0` / `false`.
  - Updated Overview Matrix Roster `renderCell()` to render uninitialized operator cells as `OFF` (`meal-pill--off`) instead of `—`.
  - Removed initial `checked` attributes from `#backdateMorning`, `#backdateNoon`, and `#backdateNight`.

---

## 2. Verification Notes
- **Local Migration (`php artisan migrate --force`):** Applied `2026_12_07_020500_set_meal_defaults_to_false` cleanly.
- **Automated Test Suite (`php artisan test`):** **21 passed (275 assertions)**, confirming default `OFF` initialization, member `REQ ON` (`202`) -> manager approval transitions, and manager direct `OFF -> ON -> OFF` toggles.
- **Frontend Audits:** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, and `ZERO_DUPLICATE_IDS`.

