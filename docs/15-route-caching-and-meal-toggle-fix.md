# Case Study 15: Route Caching Handling & `/api/meals/toggle` 404 Fix

**Branch:** `fix/meal-toggle-route-cache`  
**Status:** Completed & Verified  

---

## 1. Diagnosis & Root Causes
1. **Unregistered Route (`backend/routes/api.php`):** `MealController@toggle` existed in `backend/app/Http/Controllers/Api/MealController.php`, and `frontend/assets/js/meals.js` requested `POST /api/meals/toggle`, but `Route::post('/meals/toggle', [MealController::class, 'toggle'])` was missing from `backend/routes/api.php` (confirmed by `php artisan route:list --path=api`).
2. **Laravel Route Cache Stale State:** When route or bootstrap caches (`php artisan route:cache` / `optimize`) are active, newly registered API routes continue returning `404 Not Found` until cleared via `php artisan route:clear` and `php artisan optimize:clear`.
3. **Frontend Paginator & Column Mismatch (`frontend/assets/js/meals.js`):**
   - `MealController@index` returns `{ status: 'success', meals: { data: [...] } }`, while `extractArray()` omitted `res.meals.data`.
   - `Meal` exposes `morning_meal`, `noon_meal`, and `night_meal`, while `meals.js` previously read `breakfast`, `lunch`, and `dinner` (`undefined`) and computed today's date in UTC instead of local time.

---

## 2. Execution Steps & Code Diffs
- **`backend/routes/api.php`:**
```diff
     // Meal Management Routes
     Route::get('/meals', [MealController::class, 'index']);
     Route::post('/meals', [MealController::class, 'storeOrUpdate']);
+    Route::post('/meals/toggle', [MealController::class, 'toggle']);
```
- **`frontend/assets/js/meals.js`:**
  - Updated `extractArray()` to parse `res.meals.data`.
  - Added `getLocalDateString()` and `getMealFlag()` to normalize `morning_meal`/`noon_meal`/`night_meal` (with fallback to `breakfast`/`lunch`/`dinner`) in `fetchTodayMealStatus()` and `fetchMonthlyMealRoster()`.
- **Cache Clearing:**
  - Executed `php artisan route:clear` and `php artisan optimize:clear` inside `backend/`.
- **Feature Tests (`backend/tests/Feature/MealToggleRouteTest.php`):**
  - Added 3 feature tests covering unauthenticated `401`, repeated `POST /api/meals/toggle` state flips (`200 OK`), cutoff-time enforcement (`400` for `member`, `200` bypass for `manager`), and invalid `meal_type` (`422`).

---

## 3. Verification Notes
- **`php artisan route:list --path=api`:** Confirmed `POST api/meals/toggle .. Api\MealController@toggle` among 18 registered API routes.
- **`php artisan test` (from `backend/`):** **9 passed (35 assertions)**.
- **`node --check frontend/assets/js/meals.js`:** Passed (exit code `0`).

