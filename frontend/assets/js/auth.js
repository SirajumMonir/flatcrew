document.addEventListener("DOMContentLoaded", () => {
  const loginForm = document.getElementById("loginForm");

  if (loginForm) {
    loginForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      const email = document.getElementById("email").value;
      const password = document.getElementById("password").value;
      const errorMsg = document.getElementById("errorMsg");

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
      }
    });
  }
});
