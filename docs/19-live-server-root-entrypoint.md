# Case Study 19: Live Server Document Root & Root Entrypoint Redirect

**Branch:** `chore/live-server-entrypoint`  
**Status:** Completed & Verified  

---

## 1. Problem Statement
Opening `http://127.0.0.1:5500` in VS Code Live Server displayed the workspace root directory listing (`backend`, `docs`, `frontend`) instead of launching the Flatcrew frontend application, because no `liveServer.settings.root` or root `index.html` existed.

---

## 2. Implementation Steps
- **VS Code Live Server Root (`.vscode/settings.json`):**
  - Added `"liveServer.settings.root": "/frontend"` while preserving `"liveServer.settings.ignoreFiles"` (`backend/storage/**`, `backend/public/storage/**`, `backend/vendor/**`, `*.log`) so `http://127.0.0.1:5500/` serves `frontend/index.html` directly without exposing backend files.
- **Root Redirect Fallback (`index.html`):**
  - Created `c:\xampp\htdocs\flatcrew\index.html` using `<meta http-equiv="refresh" content="0; url=./frontend/index.html">`, `window.location.replace("./frontend/index.html")`, and a Paper-Ink fallback link so XAMPP (`http://localhost/flatcrew/`) or other root static servers also launch the terminal cleanly.

---

## 3. Verification Notes
- **JSON Validation:** `Get-Content .vscode\settings.json -Raw | ConvertFrom-Json` succeeded (`VSCODE_SETTINGS_JSON_OK`).
- **Asset Path Resolution:** Verified every `assets/css/...` and `assets/js/...` reference in `frontend/index.html`, `frontend/register.html`, and `frontend/dashboard.html` resolves inside `frontend/` (`ALL_FRONTEND_ASSETS_EXIST`).
- **Note for Live Server:** Restart Live Server once if it is already running so VS Code reloads `.vscode/settings.json` (`"liveServer.settings.root": "/frontend"`).

