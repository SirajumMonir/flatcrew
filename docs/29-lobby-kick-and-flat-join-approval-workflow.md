# Case Study 29: Manager Lobby Kick & Flat Join Approval Workflow

**Branches:** `dev`, `main`  
**Status:** Completed, Verified & Synced  

---

## 1. Security & Onboarding Enhancements

### 1. Flat Join Request Approval Workflow
- **Database & Models (`2026_12_07_015000_create_flat_join_requests_table.php`, `FlatJoinRequest.php`, `User.php`, `Flat.php`):** Added `flat_join_requests` (`flat_id`, `user_id`, `status` [`pending`|`approved`|`rejected`], `reviewed_by`, `reviewed_at`) with indexed lookup on `['flat_id', 'status']` and `['user_id', 'status']`.
- **Pending Onboarding (`AuthController@register` & `@login`):**
  - When registering in `mode = join` with a valid `flat_code`, the applicant is created unassigned (`flat_id = null`, `role = 'member'`, `status = 'inactive'`) alongside a `pending` `FlatJoinRequest`, and no dashboard token is issued (`pending_approval: true`).
  - `AuthController@login` checks `!$user->flat_id || $user->status !== 'active'` and returns `403` with explicit `join_status` (`pending`, `rejected`, or `removed`) until approved.
- **Manager Review Endpoints (`AuthController@joinRequests`, `@approveJoinRequest`, `@rejectJoinRequest`):**
  - Strictly protected by `auth:sanctum`, `flat`, and `manager` middleware with explicit cross-flat `403` guards.
  - `approveJoinRequest` attaches the applicant to `$manager->flat_id` as an `active` `member`; `rejectJoinRequest` declines the request and preserves blocked access.

### 2. Manager Lobby Member Removal (Kick) & Strict Middleware Enforcement
- **Middleware (`EnsureFlatMembership.php`):** Tightened to require both `$user->flat_id` **and** `$user->status === 'active'`, returning `403` on all tenant routes if revoked or unapproved.
- **Instant Access Revocation (`DELETE /api/members/{user}` — `AuthController@removeMember`):**
  - Verifies same `flat_id` and blocks self-kick (`422`).
  - Atomically deletes all `$user->tokens()`, clears `flat_id = null`, resets `role = 'member'`, and sets `status = 'inactive'`, immediately isolating the removed operator from meal rosters, finance ledgers, and community chat.

### 3. Paper-Ink Sakuga UI/UX
- **`frontend/register.html` & `frontend/assets/js/auth.js`:** Displays a `#pendingApprovalPanel` ("⏳ PENDING MANAGER APPROVAL") after invite-code submission and surfaces login `403` approval/decline/kick statuses via `showSakugaToast()`.
- **`frontend/dashboard.html` & `frontend/assets/js/rbac.js`:** Added `🛡️ Lobby & Members` (`#view-members`) housing `#lobbyMembersPanel` (active flat roster with inline two-step `REMOVE` -> `CONFIRM KICK / CANCEL` for `[data-role="manager"]`), `#joinRequestsPanel` (Manager-only `APPROVE` / `REJECT` queue), and live `#pendingJoinBadge` notifications.

---

## 2. Verification Notes
- **Local Migrations (`php artisan migrate --force`):** Applied `2026_12_07_015000_create_flat_join_requests_table` cleanly (19/19 migrations `[Ran]`).
- **Automated Test Suite (`php artisan test`):** **21 passed (272 assertions)** covering invite-code pending registration, `403` login blocks, manager approve/reject, lobby kick token revocation, and cross-flat `403` isolation.
- **API Routes (`php artisan route:list --path=api`):** Confirmed 30 active routes.
- **Frontend Audits:** `ALL_JS_SYNTAX_OK`, `ZERO_NATIVE_DIALOGS`, and `ZERO_DUPLICATE_IDS`.
