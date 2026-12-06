# Case Study 14: Community Chat Tab Redirection & Smooth Auto-Scroll Fix

**Branch:** `fix/chat-view-redirection`  
**Status:** Completed & Verified  
**Related:** [13-chat-media-upload-fix.md](13-chat-media-upload-fix.md)  

---

## 1. Problem Statement & Root Causes
After submitting a message or media upload inside `#view-chat` (`TRANSMIT`), the HUD unexpectedly reset back to `#view-overview` instead of keeping the operator in Community Chat:
1. **Unpersisted SPA View State (`frontend/dashboard.html`):** `#view-overview` was hardcoded as `.active` with no `localStorage` or URL hash persistence. Whenever a file-watching dev server (such as VS Code Live Server) detected new files written to `backend/storage/app/public/chat_media/` and reloaded the page, the UI defaulted back to Overview.
2. **Async Event Binding Window (`frontend/assets/js/chat.js`):** `ChatManager.init()` previously invoked `bindEvents()` after `await this.fetchMessages()`, leaving a window where early form submission could bypass `e.preventDefault()`.
3. **Instant Scroll & Undecoded Media Height (`frontend/assets/js/chat.js`):** `feedContainer.scrollTop = feedContainer.scrollHeight` jumped abruptly and ran before newly uploaded `<img>` attachments finished loading.

---

## 2. Implementation Summary
- **SPA View Persistence & Form Guard (`frontend/dashboard.html`):**
  - Added `activateView(targetId, updateHash)` and exposed `window.FlatcrewHUD = { activateView }`, persisting the active tab in `localStorage` (`flatcrew_active_view`) and URL hash via `history.replaceState` while restoring the saved view on `DOMContentLoaded` and `hashchange`.
  - Added `action="javascript:void(0);"` to `#chatForm` as a native fallback alongside `e.preventDefault()` and `e.stopPropagation()`.
- **Synchronous Binding & Smooth Auto-Scroll (`frontend/assets/js/chat.js`):**
  - Bound `ChatManager.bindEvents()` and `renderGifDrawer()` synchronously before `await this.fetchMessages()` (guarded by `eventsBound`).
  - Added `ChatManager.scrollToBottom(smooth = true)` using `scrollTo({ top: feedContainer.scrollHeight, behavior: "smooth" })` and attached one-time `load` listeners to unloaded `<img>` tags inside `#chatFeed`.
  - Updated `sendMessage()` to verify `#view-chat` remains active via `window.FlatcrewHUD?.activateView("view-chat")` and call `fetchMessages(true)` for smooth post-send scrolling.
- **Dev-Server Reload Exclusion (`.vscode/settings.json`):**
  - Added `liveServer.settings.ignoreFiles` excluding `**/backend/storage/**`, `**/backend/public/storage/**`, `**/backend/vendor/**`, and `**/*.log`.

---

## 3. Verification Notes
- **JS Syntax Check:** `node --check frontend/assets/js/chat.js` passed (exit code `0`).
- **Backend Test Suite:** `php artisan test` (from `backend/`) passed (**6 passed, 18 assertions**).
- **Expected UI Behavior:** Clicking **TRANSMIT** (text, image, GIF, or voice note) keeps `#view-chat` active, prevents page reload, and smoothly scrolls `#chatFeed` to the newest transmission even after image/GIF decoding completes.

