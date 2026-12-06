# Case Study 13: Community Chat Multipart Media Upload Fix

**Branch:** `fix/chat-media-upload`  
**Status:** Completed & Verified  

---

## 1. Problem Statement & Root Causes
Direct file selection and multipart uploads from the Community Chat HUD (`#view-chat`) failed due to frontend/backend integration mismatches:
1. **Unbound File Picker Trigger (`frontend/dashboard.html` & `frontend/assets/js/chat.js`):** `#chatMediaFile` is hidden (`display: none`), and `#attachBtn` lacked a click listener to trigger `fileInput.click()`. Additionally, `chat.js` referenced a non-existent `#fileLabel` element instead of updating `#attachBtn`.
2. **Upload Error Parsing, Premature Reset & Native Alerts (`frontend/assets/js/chat.js`):** `ChatManager.sendMessage()` bypassed `API_CONFIG.request(..., true)`, cleared `#chatInput` and `#chatMediaFile` before request completion, inspected `err.message?.media?.[0]` instead of `err.data?.errors?.media?.[0]`, and called native `alert()`.
3. **Backend MIME & Origin Handling (`backend/app/Http/Controllers/Api/MessageController.php`):** `mimes` validation omitted `gif`, `ogg`, and `m4a`; extension detection was case-sensitive; and `asset('storage/...')` depended on `APP_URL` (`http://localhost:8000`) while the frontend targeted `http://127.0.0.1:8000`.

---

## 2. Execution Steps
- **Backend (`backend/app/Http/Controllers/Api/MessageController.php`):**
  - Expanded `media` validation to `jpeg,png,jpg,gif,webp,mp3,wav,ogg,webm,m4a` (max 5 MB) and `media_type` to `text,image,gif,audio`.
  - Added `resolveMediaType()` to classify `audio`, `gif`, and `image` case-insensitively using extension, MIME type, and explicit hint.
  - Stored relative `/storage/chat_media/...` paths for host-agnostic URL resolution.
- **Sakuga HUD Toast System (`frontend/assets/css/sakuga-fx.css`, `frontend/assets/js/fx.js`):**
  - Added `.sakuga-toast-container` and `.sakuga-toast` styles following Sakuga neon tokens (`#00f0ff`, `#ff0055`, `#f3e600`, `Orbitron`).
  - Implemented `window.showSakugaToast(message, type, duration)` in `fx.js`.
- **Frontend Chat Module (`frontend/assets/js/chat.js`, `frontend/dashboard.html`):**
  - Bound `#attachBtn` click to `#chatMediaFile.click()` and added `updateAttachButtonLabel()` so selected filenames appear directly on `#attachBtn`.
  - Expanded `#chatMediaFile` `accept` attribute to `image/*,audio/*,.gif,.ogg,.m4a`.
  - Refactored `ChatManager.sendMessage()` to call `API_CONFIG.request("/messages", "POST", formData, true)`, send accurate `media_type` (`image` / `gif` / `audio`), retain form state on error, clear inputs only on success, and surface errors via `showSakugaToast()`.
  - Resolved `/storage/...` media URLs in `fetchMessages()` dynamically from `API_CONFIG.BASE_URL`.
  - Bound `ChatManager.bindEvents()` and `renderGifDrawer()` synchronously before `await this.fetchMessages()` in `ChatManager.init()` (with `eventsBound` guard) so `#chatForm` submissions are always intercepted.
- **Active HUD Tab Persistence & Reload Safeguard (`frontend/dashboard.html`, `.vscode/settings.json`):**
  - Added `activateView()` in `dashboard.html` to persist the active section (`flatcrew_active_view` in `localStorage` + URL hash via `history.replaceState`) and restore `#view-chat` (or any active tab) across reloads.
  - Added `.vscode/settings.json` with `liveServer.settings.ignoreFiles` excluding `backend/storage/**` and `backend/public/storage/**` so uploading chat media does not trigger Live Server full-page reloads.

---

## 3. Verification Notes
- **Automated Feature Tests (`backend/tests/Feature/MessageMediaUploadTest.php`):**
  - Added 4 feature tests covering PNG image upload with caption, GIF upload, WAV voice-note upload, and `422` validation on empty/invalid uploads.
  - Executed `php artisan test` inside `backend/`: **6 passed (18 assertions)** (`ExampleTest`, `Tests\Unit\ExampleTest`, and all 4 `MessageMediaUploadTest` cases).
- **Frontend Syntax Validation:**
  - Executed `node --check frontend/assets/js/chat.js` and `node --check frontend/assets/js/fx.js` (exit code `0`).

