function clearAuthStorageKeys() {
  ["flatcrew_token", "flatcrew_user", "flatcrew_active_view", "auth_token", "user"].forEach(key => {
    localStorage.removeItem(key);
  });
}

function enforceCleanAuthForm(form) {
  if (!form) return;
  let userInteracted = false;
  const inputs = Array.from(form.querySelectorAll("input"));

  inputs.forEach(input => {
    input.addEventListener("input", () => {
      userInteracted = true;
    }, { once: true });
    input.addEventListener("keydown", () => {
      userInteracted = true;
    }, { once: true });
  });

  const wipeInputs = () => {
    if (userInteracted) return;
    form.reset();
    inputs.forEach(input => {
      if (input.type !== "hidden" && input.type !== "submit" && input.type !== "button") {
        input.value = "";
      }
    });
  };

  wipeInputs();
  setTimeout(wipeInputs, 120);
  window.addEventListener("pageshow", () => {
    userInteracted = false;
    wipeInputs();
    setTimeout(wipeInputs, 120);
  });
}

async function cleanupStaleAuthState() {
  const token = localStorage.getItem("flatcrew_token");
  if (!token) {
    clearAuthStorageKeys();
    return;
  }

  try {
    await API_CONFIG.request("/me", "GET");
  } catch (err) {
    if (err?.status === 401 || err?.status === 403) {
      clearAuthStorageKeys();
    }
  }
}

document.addEventListener("DOMContentLoaded", () => {
  const loginForm = document.getElementById("loginForm");
  const registerForm = document.getElementById("registerForm");

  enforceCleanAuthForm(loginForm);
  enforceCleanAuthForm(registerForm);
  cleanupStaleAuthState();

  if (loginForm) {
    loginForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const email = document.getElementById("email").value.trim();
      const password = document.getElementById("password").value;
      const errorMsg = document.getElementById("errorMsg");
      const submitBtn = loginForm.querySelector('button[type="submit"]');
      const originalText = submitBtn ? submitBtn.textContent : "";

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = "CONNECTING...";
      }

      try {
        errorMsg.textContent = "";
        const res = await API_CONFIG.request("/login", "POST", { email, password });

        localStorage.setItem("flatcrew_token", res.token);
        localStorage.setItem("flatcrew_user", JSON.stringify(res.user));

        window.location.href = "dashboard.html";
      } catch (err) {
        const message = err?.data?.message || "Login failed. Check credentials.";
        errorMsg.textContent = message;
        if (typeof window.showSakugaToast === "function") {
          const toastType = err?.data?.join_status === "pending" ? "warning" : "error";
          window.showSakugaToast(message, toastType);
        }
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = originalText || "ACCESS SYSTEM ⚡";
        }
      }
    });
  }
});
