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
        
        // Save Token & User Info
        localStorage.setItem("flatcrew_token", res.token);
        localStorage.setItem("flatcrew_user", JSON.stringify(res.user));

        // Redirect to Dashboard
        window.location.href = "dashboard.html";
      } catch (err) {
        errorMsg.textContent = err.data?.message || "Login failed. Check credentials.";
      }
    });
  }
});