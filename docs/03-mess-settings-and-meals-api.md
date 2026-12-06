# Case Study 03: Mess Settings & Daily Meal Management API

**Branch:** `feat/mess-meal-api`  
**Status:** Completed & Verified  

---

## 1. Objectives & Implementation
In this phase, we built the core operational logic for mess configuration and daily meal scheduling:
- **Mess Settings Management (`MessSettingController`):**
  - `GET /api/settings` — Retrieves active mess rules (auto-initializes default settings if none exist).
  - `PUT /api/settings` — Allows users with the `manager` role to configure `mess_mode` (`normal` / `ramadan`), `cooking_type` (`maid` / `self`), `breakfast_weight`, and `meal_cutoff_time`.
- **Daily Meal Management (`MealController`):**
  - `GET /api/meals` — Lists daily meal records with eager-loaded user details (`user:id,name,room_no`), filterable by `date` and `user_id`.
  - `POST /api/meals` — Allows members to toggle their `morning_meal`, `noon_meal`, and `night_meal` preferences, enforcing `meal_cutoff_time` restrictions for same-day updates (with manager override support).

---

## 2. Technical Issue & Resolution Log

### Issue: Mass Assignment Exception (`500 Internal Server Error`)
- **Symptom:** Calling `GET /api/settings` on an empty database returned an HTTP `500 Internal Server Error`.
- **Root Cause:** `MessSettingController@index` triggered `MessSetting::create([...])` to seed default settings, but the `MessSetting` and `Meal` Eloquent models lacked `$fillable` attribute arrays and relationship definitions.
- **Resolution:** Added explicit `$fillable` properties, boolean/decimal type casts, and Eloquent `belongsTo(User::class)` relationships to both `MessSetting.php` and `Meal.php` models.

---

## 3. Verification
Verified all endpoints via authenticated PowerShell `Invoke-RestMethod` requests using Sanctum Bearer tokens:
- `GET /api/settings` returned HTTP `200 OK` with initialized default configuration.
- `POST /api/meals` persisted daily meal toggles (`morning_meal`, `noon_meal`, `night_meal`) for `2026-12-05`.
- `GET /api/meals?date=2026-12-05` returned HTTP `200 OK` with the saved meal records.