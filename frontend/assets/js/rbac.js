/* Role-Based Access Control (RBAC) & Manager Transfer HUD Module */
const RbacManager = {
  members: [],
  eventsBound: false,

  getCurrentUser() {
    try {
      return JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
    } catch {
      return {};
    }
  },

  isManager() {
    return this.getCurrentUser().role === "manager";
  },

  async init() {
    this.applyPermissions();
    this.bindEvents();
    await this.syncCurrentUser();
    if (this.isManager()) {
      await this.loadMembers();
    }
  },

  async syncCurrentUser() {
    try {
      const res = await API_CONFIG.request("/me", "GET");
      if (res && res.user) {
        localStorage.setItem("flatcrew_user", JSON.stringify(res.user));
        const welcomeEl = document.getElementById("welcomeUser");
        if (welcomeEl && res.user.name) {
          const flatLabel = res.user.flat?.name ? ` • ${res.user.flat.name}` : "";
          welcomeEl.textContent = `Welcome back, Operator ${res.user.name} (Room: ${res.user.room_no || "N/A"})${flatLabel}`;
        }
        this.applyPermissions();
      }
    } catch (err) {
      if (err?.status === 401) {
        localStorage.removeItem("flatcrew_token");
        window.location.href = "index.html";
      } else {
        console.error("Failed to sync operator clearance:", err);
      }
    }
  },

  applyPermissions() {
    const user = this.getCurrentUser();
    const isMgr = user.role === "manager";

    const roleBadge = document.getElementById("roleBadge");
    if (roleBadge) {
      roleBadge.textContent = isMgr ? "CLEARANCE: MANAGER ⚡" : "CLEARANCE: MEMBER";
      roleBadge.style.borderColor = "var(--sk-ink)";
      roleBadge.style.color = isMgr ? "var(--sk-acc)" : "var(--sk-pri)";
    }

    const flatCodeDisplay = document.getElementById("flatCodeDisplay");
    if (flatCodeDisplay) {
      flatCodeDisplay.textContent = user.flat?.flat_code || "--";
    }

    document.querySelectorAll('[data-role="manager"]').forEach(el => {
      el.style.display = isMgr ? "" : "none";
    });

    document.querySelectorAll('[data-role-notice="member"]').forEach(el => {
      el.style.display = isMgr ? "none" : "block";
    });
  },

  async loadMembers() {
    const select = document.getElementById("newManagerSelect");
    const initBtn = document.getElementById("initiateTransferBtn");
    if (!select) return;

    try {
      const res = await API_CONFIG.request("/members", "GET");
      const list = Array.isArray(res.members) ? res.members : [];
      const currentUser = this.getCurrentUser();
      const candidates = list.filter(m => Number(m.id) !== Number(currentUser.id));

      this.members = candidates;

      if (candidates.length === 0) {
        select.innerHTML = `<option value="">No other active members available</option>`;
        if (initBtn) initBtn.disabled = true;
        return;
      }

      select.innerHTML = `<option value="">Select successor operator...</option>` + candidates.map(m => `
        <option value="${m.id}">${m.name} (Room: ${m.room_no || "N/A"})</option>
      `).join("");

      if (initBtn) initBtn.disabled = false;
    } catch (err) {
      console.error("Failed to load member roster:", err);
      select.innerHTML = `<option value="">Failed to load members</option>`;
    }
  },

  notify(message, type = "info") {
    if (typeof window.showSakugaToast === "function") {
      window.showSakugaToast(message, type);
    } else {
      console.warn(`[Sakuga ${type}]`, message);
    }
  },

  bindEvents() {
    if (this.eventsBound) return;
    this.eventsBound = true;

    const copyBtn = document.getElementById("copyFlatCodeBtn");
    if (copyBtn) {
      copyBtn.addEventListener("click", async () => {
        const code = this.getCurrentUser().flat?.flat_code;
        if (!code) {
          this.notify("Flat invite code unavailable.", "warning");
          return;
        }
        try {
          if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(code);
          } else {
            const temp = document.createElement("textarea");
            temp.value = code;
            document.body.appendChild(temp);
            temp.select();
            document.execCommand("copy");
            temp.remove();
          }
          this.notify(`Flat invite code copied: ${code}`, "success");
        } catch {
          this.notify(`Invite Code: ${code}`, "info");
        }
      });
    }

    const initiateBtn = document.getElementById("initiateTransferBtn");
    const confirmBox = document.getElementById("transferConfirmBox");
    const confirmText = document.getElementById("transferConfirmText");
    const confirmBtn = document.getElementById("confirmTransferBtn");
    const cancelBtn = document.getElementById("cancelTransferBtn");
    const select = document.getElementById("newManagerSelect");

    if (initiateBtn && confirmBox && select) {
      initiateBtn.addEventListener("click", () => {
        if (!this.isManager()) {
          this.notify("Unauthorized. Manager clearance required.", "error");
          return;
        }
        const targetId = select.value;
        if (!targetId) {
          this.notify("Select a flat member to transfer command to.", "warning");
          return;
        }
        const selectedName = select.options[select.selectedIndex]?.text || `Operator #${targetId}`;
        if (confirmText) {
          confirmText.textContent = `Confirm transfer of MANAGER clearance to ${selectedName}? You will become a MEMBER.`;
        }
        confirmBox.style.display = "block";
      });
    }

    if (cancelBtn && confirmBox) {
      cancelBtn.addEventListener("click", () => {
        confirmBox.style.display = "none";
      });
    }

    if (confirmBtn && confirmBox && select) {
      confirmBtn.addEventListener("click", async () => {
        const targetId = Number(select.value);
        if (!targetId) return;

        confirmBtn.disabled = true;
        try {
          const res = await API_CONFIG.request("/manager/transfer", "PUT", {
            new_manager_id: targetId
          });

          if (res && res.user) {
            localStorage.setItem("flatcrew_user", JSON.stringify(res.user));
          }
          confirmBox.style.display = "none";
          select.value = "";
          this.applyPermissions();
          if (typeof ChatManager !== "undefined") {
            await ChatManager.fetchMessages();
          }
          if (typeof FinanceManager !== "undefined") {
            await FinanceManager.refreshAll();
          }
          if (typeof MealManager !== "undefined") {
            await MealManager.fetchMealRequests();
            await MealManager.fetchBackdateMembers();
          }
          this.notify(res?.message || "Manager clearance transferred successfully.", "success");
        } catch (err) {
          console.error("Manager Transfer Error:", err);
          const errMsg = err?.data?.message || err?.data?.errors?.new_manager_id?.[0] || "Failed to transfer manager role.";
          this.notify(errMsg, "error");
        } finally {
          confirmBtn.disabled = false;
        }
      });
    }
  }
};

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    RbacManager.init();
  }
});

