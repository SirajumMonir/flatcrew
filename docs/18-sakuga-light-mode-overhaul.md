# Case Study 18: Sakuga-VFX Light Mode (Paper-Ink) Overhaul

**Branch:** `feat/sakuga-light-mode-overhaul`  
**Status:** Completed & Verified  

---

## 1. Design Philosophy & Token Architecture
Transitioned Flatcrew from dark cyberpunk surfaces (`#05070c` / `#0b0f18`) to the high-contrast **Light Mode / Paper-Ink Manga-Technical** design system inspired by `finktheartist/sakuga-vfx`:

| Token | Value | Role |
| :--- | :--- | :--- |
| `--sk-bg` | `#f4f2ec` | Warm manga-paper technical canvas |
| `--sk-card` | `#ffffff` | Clean white structural panel surface |
| `--sk-surface-alt` | `#eae6dc` | Recessed paper surface (feed, drawers, table headers) |
| `--sk-ink` | `#111318` | Deep charcoal/black ink for text & 2px panel borders |
| `--sk-ink-dim` | `#4f5969` | High-contrast secondary slate ink |
| `--sk-pri` | `#0066ff` | Sharp comic-tech cobalt primary accent |
| `--sk-acc` | `#e6004c` | Vibrant manga crimson-pink punch accent |
| `--sk-warn` | `#b45309` | Tactical amber highlight |
| `--sk-ok` | `#047857` | Sync-OK emerald indicator |

All Flatcrew alias variables (`--bg-card`, `--border-hud`, `--neon-cyan`, `--neon-pink`, `--accent-*`, `--text-*`, `--font-heading`) map directly to `--sk-*` in `frontend/assets/css/tokens.css`.

---

## 2. Component & View Updates
- **`frontend/assets/css/sakuga-fx.css` & `frontend/assets/css/layout.css`:**
  - Replaced dark grids with a crisp ink blueprint grid (`rgba(17, 19, 24, 0.06)` over `--sk-bg`).
  - Framed `.sakuga-panel`, `.sakuga-btn`, `.sakuga-input`, `.sakuga-toast`, and active `.nav-item` controls with `2px solid var(--sk-ink)` ink borders and hard `3px`/`4px` offset shadows.
  - Added `.sakuga-btn--danger`, `.sakuga-btn--ghost`, `.sakuga-btn--amber`, and `.sakuga-btn--sm` utility modifiers plus responsive `@media (max-width: 900px)` sidebar stacking.
- **`frontend/assets/js/fx.js`:**
  - Switched click and toast landing particle palettes (`createImpactBurst`) to high-contrast ink and punch colors (`#111318`, `#0066FF`, `#E6004C`, `#B45309`, `#047857`) with `#111318` particle outlines visible on paper backgrounds.
- **HTML & JS Views (`dashboard.html`, `index.html`, `register.html`, `chat.js`, `meals.js`, `finance.js`, `rbac.js`):**
  - Eliminated hardcoded dark canvas backgrounds (`#050811`, `#070b14`, `rgba(3,4,7,0.6)`) and white-on-white inline text (`#fff`), removed `filter: invert(0.9)` from `<audio>` players, and aligned chat bubbles, `#pinnedNoticesBar`, `#gifDrawer`, meal toggle buttons, and `#roleBadge` to `--sk-*` tokens without altering API bindings or RBAC logic.

---

## 3. Verification Notes
- **Dark-Mode Remnant Audit (`Select-String` across `frontend/`):** `ZERO_DARK_REMNANTS`.
- **Native Dialog Audit (`Select-String` across `frontend/`):** `ZERO_NATIVE_DIALOGS`.
- **JS Syntax Validation (`node --check` on `frontend/assets/js/*.js`):** `ALL_JS_SYNTAX_OK`.
- **Backend Regression Suite (`php artisan test` from `backend/`):** **12 passed (71 assertions)**.

