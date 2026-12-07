const LOCAL_API_BASE_URL = "http://127.0.0.1:8000/api";
const PROD_API_BASE_URL = "https://flatcrew.onrender.com/api";
const API_REQUEST_TIMEOUT_MS = 25000;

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
      if (timeoutId !== null) {
        clearTimeout(timeoutId);
      }
    }
  }
};
