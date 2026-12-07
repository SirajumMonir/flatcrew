const LOCAL_API_BASE_URL = "http://127.0.0.1:8000/api";
const PROD_API_BASE_URL = "https://flatcrew.onrender.com/api";
const API_REQUEST_TIMEOUT_MS = 45000;
const SLOW_WAKEUP_THRESHOLD_MS = 1500;
const HEALTH_POLL_INTERVAL_MS = 2500;
const HEALTH_POLL_MAX_MS = 65000;

function resolveApiBaseUrl() {
  if (typeof window !== "undefined") {
    if (window.FLATCREW_API_URL && typeof window.FLATCREW_API_URL === "string") {
      return window.FLATCREW_API_URL.replace(/\/+$/, "");
    }

    const { protocol, hostname } = window.location || {};
    const isLocalHost =
      protocol === "file:" ||
      hostname === "localhost" ||
      hostname === "127.0.0.1" ||
      hostname === "[::1]" ||
      hostname === "";

    if (isLocalHost) {
      return LOCAL_API_BASE_URL;
    }
  }

  return PROD_API_BASE_URL.replace(/\/+$/, "");
}

const ServerWakeupManager = {
  overlayEl: null,
  elapsedTimer: null,
  startTimestamp: 0,
  slowRequestCount: 0,
  bootAwakeDone: false,
  bootPromise: null,

  ensureOverlay() {
    if (typeof document === "undefined" || !document.body) return null;
    if (this.overlayEl && document.body.contains(this.overlayEl)) {
      return this.overlayEl;
    }

    let existing = document.getElementById("sakugaWakeupOverlay");
    if (!existing) {
      existing = document.createElement("div");
      existing.id = "sakugaWakeupOverlay";
      existing.className = "sakuga-wakeup-overlay is-hidden";
      existing.setAttribute("role", "status");
      existing.setAttribute("aria-live", "polite");
      existing.innerHTML = `
        <div class="sakuga-wakeup-card">
          <div class="sakuga-wakeup-tag" id="sakugaWakeupTag">TACTICAL LINK // COLD START</div>
          <div class="sakuga-wakeup-title" id="sakugaWakeupTitle">Waking up the server, please hold tight...</div>
          <div class="sakuga-wakeup-msg" id="sakugaWakeupMsg">
            Establishing connection with Flatcrew backend. Free-tier cold starts typically take 20–40 seconds.
          </div>
          <div class="sakuga-wakeup-bar">
            <div class="sakuga-wakeup-bar__fill"></div>
          </div>
          <div class="sakuga-wakeup-meta">
            <span id="sakugaWakeupElapsed">ELAPSED: 0s</span>
            <button type="button" id="sakugaWakeupRetryBtn" class="sakuga-btn sakuga-btn--sm" style="display:none;">RETRY LINK</button>
          </div>
        </div>
      `;
      document.body.appendChild(existing);

      const retryBtn = existing.querySelector("#sakugaWakeupRetryBtn");
      if (retryBtn) {
        retryBtn.addEventListener("click", () => {
          retryBtn.style.display = "none";
          this.bootAwakeDone = false;
          this.bootPromise = null;
          this.ensureServerAwake(true);
        });
      }
    }

    this.overlayEl = existing;
    return existing;
  },

  show(title = "Waking up the server, please hold tight...", msg = null, showRetry = false) {
    const overlay = this.ensureOverlay();
    if (!overlay) return;

    const titleEl = overlay.querySelector("#sakugaWakeupTitle");
    const msgEl = overlay.querySelector("#sakugaWakeupMsg");
    const tagEl = overlay.querySelector("#sakugaWakeupTag");
    const retryBtn = overlay.querySelector("#sakugaWakeupRetryBtn");

    overlay.classList.remove("is-online", "is-hidden");
    if (tagEl) tagEl.textContent = "TACTICAL LINK // COLD START";
    if (titleEl) titleEl.textContent = title;
    if (msgEl && msg) msgEl.textContent = msg;
    if (retryBtn) retryBtn.style.display = showRetry ? "inline-block" : "none";

    if (!this.startTimestamp) {
      this.startTimestamp = Date.now();
    }
    this.startElapsedCounter();
  },

  showOnlineAndHide() {
    const overlay = this.overlayEl;
    this.stopElapsedCounter();
    this.startTimestamp = 0;

    if (!overlay || overlay.classList.contains("is-hidden")) {
      return;
    }

    const tagEl = overlay.querySelector("#sakugaWakeupTag");
    const titleEl = overlay.querySelector("#sakugaWakeupTitle");
    const msgEl = overlay.querySelector("#sakugaWakeupMsg");
    const retryBtn = overlay.querySelector("#sakugaWakeupRetryBtn");

    overlay.classList.add("is-online");
    if (tagEl) tagEl.textContent = "TACTICAL LINK // ONLINE ⚡";
    if (titleEl) titleEl.textContent = "Server Online!";
    if (msgEl) msgEl.textContent = "Connection synchronized. Entering command interface...";
    if (retryBtn) retryBtn.style.display = "none";

    setTimeout(() => {
      overlay.classList.add("is-hidden");
    }, 320);
  },

  hideImmediately() {
    this.stopElapsedCounter();
    this.startTimestamp = 0;
    if (this.overlayEl) {
      this.overlayEl.classList.add("is-hidden");
    }
  },

  startElapsedCounter() {
    if (this.elapsedTimer) return;
    const update = () => {
      if (!this.overlayEl || !this.startTimestamp) return;
      const secs = Math.max(0, Math.floor((Date.now() - this.startTimestamp) / 1000));
      const el = this.overlayEl.querySelector("#sakugaWakeupElapsed");
      if (el) el.textContent = `ELAPSED: ${secs}s`;
    };
    update();
    this.elapsedTimer = setInterval(update, 1000);
  },

  stopElapsedCounter() {
    if (this.elapsedTimer) {
      clearInterval(this.elapsedTimer);
      this.elapsedTimer = null;
    }
  },

  async pingHealthOnce(timeoutMs = 10000) {
    if (typeof fetch !== "function") return true;
    const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
    const tid = controller ? setTimeout(() => controller.abort(), timeoutMs) : null;
    try {
      const res = await fetch(`${API_CONFIG.BASE_URL}/health`, {
        method: "GET",
        headers: { "Accept": "application/json" },
        signal: controller ? controller.signal : undefined
      });
      return res.ok;
    } catch {
      return false;
    } finally {
      if (tid !== null) clearTimeout(tid);
    }
  },

  async ensureServerAwake(forceShowLoader = false) {
    if (this.bootAwakeDone) return true;
    if (this.bootPromise) return this.bootPromise;
    if (typeof fetch !== "function" || typeof window === "undefined") {
      this.bootAwakeDone = true;
      return true;
    }

    this.bootPromise = (async () => {
      const startedAt = Date.now();
      let thresholdTimer = null;

      if (forceShowLoader) {
        this.show(
          "Waking up the server, please hold tight...",
          "Reconnecting to Flatcrew backend server..."
        );
      } else {
        thresholdTimer = setTimeout(() => {
          if (!this.bootAwakeDone) {
            this.show(
              "Waking up the server, please hold tight...",
              "Backend server is waking up from idle sleep. Free-tier boot takes ~20–40s."
            );
          }
        }, SLOW_WAKEUP_THRESHOLD_MS);
      }

      try {
        while (Date.now() - startedAt < HEALTH_POLL_MAX_MS) {
          const ok = await this.pingHealthOnce(10000);
          if (ok) {
            this.bootAwakeDone = true;
            if (thresholdTimer) clearTimeout(thresholdTimer);
            this.showOnlineAndHide();
            return true;
          }
          await new Promise(resolve => setTimeout(resolve, HEALTH_POLL_INTERVAL_MS));
        }

        if (thresholdTimer) clearTimeout(thresholdTimer);
        this.show(
          "Server is taking longer than expected.",
          "Render backend has not responded yet. Click Retry Link to keep waking it up.",
          true
        );
        return false;
      } finally {
        if (thresholdTimer) clearTimeout(thresholdTimer);
        this.bootPromise = null;
      }
    })();

    return this.bootPromise;
  },

  trackSlowCall() {
    let timer = null;
    let triggered = false;

    if (typeof document !== "undefined" && document.body) {
      timer = setTimeout(() => {
        triggered = true;
        this.slowRequestCount += 1;
        this.show(
          "Waking up the server, please hold tight...",
          "Waiting on backend response. Thank you for holding!"
        );
      }, SLOW_WAKEUP_THRESHOLD_MS);
    }

    return (succeeded = true) => {
      if (timer) clearTimeout(timer);
      if (triggered) {
        this.slowRequestCount = Math.max(0, this.slowRequestCount - 1);
        if (this.slowRequestCount === 0 && !this.bootPromise) {
          if (succeeded) {
            this.showOnlineAndHide();
          } else {
            this.hideImmediately();
          }
        }
      }
    };
  }
};

const API_CONFIG = {
  LOCAL_API_BASE_URL,
  PROD_API_BASE_URL,
  BASE_URL: resolveApiBaseUrl(),

  getOrigin() {
    return this.BASE_URL.replace(/\/api\/?$/, "");
  },

  resolveMediaUrl(url) {
    if (!url) return "";
    if (/^https?:\/\//i.test(url)) return url;
    const cleanPath = String(url).startsWith("/") ? url : `/${url}`;
    return `${this.getOrigin()}${cleanPath}`;
  },

  getHeaders(isMultipart = false) {
    const headers = {
      "Accept": "application/json"
    };
    if (!isMultipart) {
      headers["Content-Type"] = "application/json";
    }
    const token = localStorage.getItem("flatcrew_token");
    if (token) {
      headers["Authorization"] = `Bearer ${token}`;
    }
    return headers;
  },

  async request(endpoint, method = "GET", data = null, isMultipart = false) {
    const options = {
      method,
      headers: this.getHeaders(isMultipart)
    };

    if (data) {
      options.body = isMultipart ? data : JSON.stringify(data);
    }

    const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
    if (controller) {
      options.signal = controller.signal;
    }
    const timeoutId = controller
      ? setTimeout(() => controller.abort(), API_REQUEST_TIMEOUT_MS)
      : null;

    const endSlowTrack = endpoint === "/health"
      ? () => {}
      : ServerWakeupManager.trackSlowCall();

    let requestSucceeded = false;
    try {
      const response = await fetch(`${this.BASE_URL}${endpoint}`, options);
      const rawText = await response.text();
      let result = {};
      if (rawText) {
        try {
          result = JSON.parse(rawText);
        } catch {
          result = { status: "error", message: rawText };
        }
      }

      if (!response.ok) {
        throw { status: response.status, data: result };
      }
      ServerWakeupManager.bootAwakeDone = true;
      requestSucceeded = true;
      return result;
    } catch (error) {
      console.error("API Error:", error);
      if (error && error.name === "AbortError") {
        throw {
          status: 408,
          data: { message: "Request timed out while waking server. Please retry." }
        };
      }
      if (error && typeof error.status === "number") {
        throw error;
      }
      throw {
        status: 0,
        data: { message: error?.message || "Network connection error. Check server status." }
      };
    } finally {
      endSlowTrack(requestSucceeded);
      if (timeoutId !== null) {
        clearTimeout(timeoutId);
      }
    }
  }
};

if (typeof document !== "undefined" && typeof document.addEventListener === "function") {
  document.addEventListener("DOMContentLoaded", () => {
    if (typeof window !== "undefined" && window.__FLATCREW_SKIP_WAKEUP_BOOT) return;
    ServerWakeupManager.ensureServerAwake(false);
  });
}
