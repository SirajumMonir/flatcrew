/* Role-Based Access Control (RBAC), Manager Transfer, Lobby Kick & Join Approval HUD Module */
const RbacManager = {
  members: [],
  joinRequests: [],
  confirmKickId: null,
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

  escapeHtml(text) {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#039;" };
    return String(text ?? "").replace(/[&<>"']/g, m => map[m]);
  },

  async init() {
    this.applyPermissions();
    this.bindEvents();
    try {
      await this.syncCurrentUser();
      await this.loadMembers();
      if (this.isManager()) {
        await this.loadJoinRequests();
      }
    } catch (err) {
      console.error("RBAC initialization error:", err);
    }
  },

  async syncCurrentUser() {
    const prevUser = this.getCurrentUser();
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
        const prevStart = prevUser?.flat?.billing_start_date || "";
        const prevEnd = prevUser?.flat?.billing_end_date || "";
        const nextStart = res.user?.flat?.billing_start_date || "";
        const nextEnd = res.user?.flat?.billing_end_date || "";
        if (
          nextStart &&
          nextEnd &&
          (nextStart !== prevStart || nextEnd !== prevEnd) &&
          typeof FinanceManager !== "undefined" &&
          typeof FinanceManager.applyFlatCycleFromUser === "function"
        ) {
          FinanceManager.applyFlatCycleFromUser(res.user);
          await FinanceManager.refreshAll();
        }
      }
    } catch (err) {
      if (err?.status === 401 || err?.status === 403) {
        ["flatcrew_token", "flatcrew_user", "flatcrew_active_view", "auth_token", "user"].forEach(k => localStorage.removeItem(k));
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

    const pendingBadge = document.getElementById("pendingJoinBadge");
    if (pendingBadge && !isMgr) {
      pendingBadge.style.display = "none";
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

    try {
      const res = await API_CONFIG.request("/members", "GET");
      const list = Array.isArray(res.members) ? res.members : [];
      const currentUser = this.getCurrentUser();
      const candidates = list.filter(m => Number(m.id) !== Number(currentUser.id));

      this.members = list;
      this.renderLobbyMembersTable(list);

      if (select) {
        if (candidates.length === 0) {
          select.innerHTML = `<option value="">No other active members available</option>`;
          if (initBtn) initBtn.disabled = true;
        } else {
          select.innerHTML = `<option value="">Select successor operator...</option>` + candidates.map(m => `
            <option value="${m.id}">${this.escapeHtml(m.name)} (Room: ${this.escapeHtml(m.room_no || "N/A")})</option>
          `).join("");
          if (initBtn) initBtn.disabled = false;
        }
      }
    } catch (err) {
      console.error("Failed to load member roster:", err);
      if (select) {
        select.innerHTML = `<option value="">Failed to load members</option>`;
      }
      if (initBtn) {
        initBtn.disabled = true;
      }
      const lobbyBody = document.getElementById("lobbyMembersTableBody");
      if (lobbyBody) {
        lobbyBody.innerHTML = `<tr><td colspan="4" style="padding:14px; text-align:center; color:var(--sk-acc);">Failed to load flat operators.</td></tr>`;
      }
    }
  },

  renderLobbyMembersTable(membersList) {
    const tbody = document.getElementById("lobbyMembersTableBody");
    if (!tbody) return;

    if (!Array.isArray(membersList) || membersList.length === 0) {
      tbody.innerHTML = `<tr><td colspan="4" style="padding:14px; text-align:center; color:var(--sk-ink-dim);">No active operators in this lobby.</td></tr>`;
      return;
    }

    const currentUser = this.getCurrentUser();
    const isMgr = this.isManager();

    tbody.innerHTML = membersList.map(m => {
      const isMe = Number(m.id) === Number(currentUser.id);
      const isTargetManager = m.role === "manager";
      const roleColor = isTargetManager ? "var(--sk-acc)" : "var(--sk-pri)";

      let actionHtml = `<span style="font-size:10px; color:var(--sk-ink-dim);">LOCKED</span>`;
      if (isMgr && !isMe && !isTargetManager) {
        if (Number(this.confirmKickId) === Number(m.id)) {
          actionHtml = `
            <button type="button" class="sakuga-btn sakuga-btn--danger sakuga-btn--sm confirm-kick-btn" data-id="${m.id}" style="padding:3px 8px; font-size:9px;">CONFIRM KICK</button>
            <button type="button" class="sakuga-btn sakuga-btn--ghost sakuga-btn--sm cancel-kick-btn" data-id="${m.id}" style="padding:3px 8px; font-size:9px;">CANCEL</button>
          `;
        } else {
          actionHtml = `<button type="button" class="sakuga-btn sakuga-btn--danger sakuga-btn--sm kick-member-btn" data-id="${m.id}" style="padding:3px 8px; font-size:9px;">REMOVE</button>`;
        }
      } else if (isMe) {
        actionHtml = `<span style="font-family:'Orbitron',sans-serif; font-size:9px; color:var(--sk-ok); font-weight:800;">YOU</span>`;
      }

      return `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 10px 8px;">
            <div style="font-weight:700; color:var(--sk-ink);">${this.escapeHtml(m.name)}</div>
            <div style="font-size:11px; color:var(--sk-ink-dim);">${this.escapeHtml(m.email || "")}</div>
          </td>
          <td style="padding: 10px 8px; font-size:12px;">${this.escapeHtml(m.room_no || "N/A")}</td>
          <td style="padding: 10px 8px; font-family:'Orbitron',sans-serif; font-size:10px; font-weight:800; color:${roleColor};">${this.escapeHtml((m.role || "member").toUpperCase())}</td>
          <td style="padding: 10px 8px; text-align:right; white-space:nowrap;">${actionHtml}</td>
        </tr>
      `;
    }).join("");

    tbody.querySelectorAll(".kick-member-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        this.confirmKickId = Number(btn.getAttribute("data-id"));
        this.renderLobbyMembersTable(this.members);
      });
    });

    tbody.querySelectorAll(".cancel-kick-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        this.confirmKickId = null;
        this.renderLobbyMembersTable(this.members);
      });
    });

    tbody.querySelectorAll(".confirm-kick-btn").forEach(btn => {
      btn.addEventListener("click", async () => {
        const id = Number(btn.getAttribute("data-id"));
        await this.removeMember(id);
      });
    });
  },

  async loadJoinRequests() {
    if (!this.isManager()) return;
    const tbody = document.getElementById("joinRequestsTableBody");
    const badge = document.getElementById("pendingJoinBadge");

    try {
      const res = await API_CONFIG.request("/join-requests", "GET");
      const list = Array.isArray(res.join_requests) ? res.join_requests : [];
      const pendingCount = Number(res.pending_count ?? list.filter(r => r.status === "pending").length);
      this.joinRequests = list;

      if (badge) {
        if (pendingCount > 0) {
          badge.textContent = String(pendingCount);
          badge.style.display = "inline-block";
        } else {
          badge.style.display = "none";
        }
      }

      if (!tbody) return;
      if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" style="padding:14px; text-align:center; color:var(--sk-ink-dim);">No join requests for this flat yet.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map(req => {
        const name = this.escapeHtml(req.user?.name || `Applicant #${req.user_id}`);
        const email = this.escapeHtml(req.user?.email || "");
        const room = this.escapeHtml(req.user?.room_no || "N/A");
        const statusUpper = String(req.status || "pending").toUpperCase();

        const badgeColor = req.status === "approved"
          ? "var(--sk-ok)"
          : (req.status === "rejected" ? "var(--sk-acc)" : "var(--sk-warn)");

        const decisionHtml = req.status === "pending"
          ? `
            <button type="button" class="sakuga-btn sakuga-btn--sm approve-join-btn" data-id="${req.id}" style="padding:3px 8px; font-size:9px;">APPROVE</button>
            <button type="button" class="sakuga-btn sakuga-btn--danger sakuga-btn--sm reject-join-btn" data-id="${req.id}" style="padding:3px 8px; font-size:9px;">REJECT</button>
          `
          : `<span style="font-size:10px; color:var(--sk-ink-dim);">REVIEWED</span>`;

        return `
          <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
            <td style="padding: 10px 8px;">
              <div style="font-weight:700; color:var(--sk-ink);">${name}</div>
              <div style="font-size:11px; color:var(--sk-ink-dim);">${email}</div>
            </td>
            <td style="padding: 10px 8px; font-size:12px;">${room}</td>
            <td style="padding: 10px 8px; font-family:'Orbitron',sans-serif; font-size:9px; font-weight:800; color:${badgeColor};">${statusUpper}</td>
            <td style="padding: 10px 8px; text-align:right; white-space:nowrap;">${decisionHtml}</td>
          </tr>
        `;
      }).join("");

      tbody.querySelectorAll(".approve-join-btn").forEach(btn => {
        btn.addEventListener("click", () => this.reviewJoinRequest(Number(btn.getAttribute("data-id")), "approve"));
      });
      tbody.querySelectorAll(".reject-join-btn").forEach(btn => {
        btn.addEventListener("click", () => this.reviewJoinRequest(Number(btn.getAttribute("data-id")), "reject"));
      });
    } catch (err) {
      console.error("Failed to load flat join requests:", err);
      if (tbody) {
        tbody.innerHTML = `<tr><td colspan="4" style="padding:14px; text-align:center; color:var(--sk-acc);">Failed to load join requests.</td></tr>`;
      }
    }
  },

  async reviewJoinRequest(requestId, decision) {
    if (!requestId) return;
    try {
      const res = await API_CONFIG.request(`/join-requests/${requestId}/${decision}`, "PATCH");
      this.notify(res?.message || `Join request ${decision}d.`, decision === "approve" ? "success" : "info");
      await this.refreshLobbyAndModules();
    } catch (err) {
      console.error("Join Request Review Error:", err);
      this.notify(err?.data?.message || `Failed to ${decision} join request.`, "error");
    }
  },

  async removeMember(userId) {
    if (!userId) return;
    try {
      const res = await API_CONFIG.request(`/members/${userId}`, "DELETE");
      this.confirmKickId = null;
      this.notify(res?.message || "Member removed from flat lobby.", "success");
      await this.refreshLobbyAndModules();
    } catch (err) {
      console.error("Member Removal Error:", err);
      this.notify(err?.data?.message || "Failed to remove member from lobby.", "error");
    }
  },

  async refreshLobbyAndModules() {
    await this.loadMembers();
    if (this.isManager()) {
      await this.loadJoinRequests();
    }
    if (typeof FinanceManager !== "undefined") {
      await Promise.all([
        FinanceManager.fetchDepositMembers(),
        FinanceManager.refreshAll()
      ]);
    }
    if (typeof MealManager !== "undefined") {
      await Promise.all([
        MealManager.fetchBackdateMembers(),
        MealManager.fetchMealRoster(),
        MealManager.fetchMealRequests()
      ]);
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
          await this.loadMembers();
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

    const initDeleteLobbyBtn = document.getElementById("initiateDeleteLobbyBtn");
    const deleteLobbyBox = document.getElementById("deleteLobbyConfirmBox");
    const deleteExpectedCode = document.getElementById("deleteLobbyExpectedCode");
    const deleteConfirmInput = document.getElementById("deleteLobbyConfirmInput");
    const confirmDeleteLobbyBtn = document.getElementById("confirmDeleteLobbyBtn");
    const cancelDeleteLobbyBtn = document.getElementById("cancelDeleteLobbyBtn");

    if (initDeleteLobbyBtn && deleteLobbyBox) {
      initDeleteLobbyBtn.addEventListener("click", () => {
        if (!this.isManager()) {
          this.notify("Unauthorized. Manager clearance required.", "error");
          return;
        }
        const flatCode = this.getCurrentUser().flat?.flat_code || "";
        if (deleteExpectedCode) deleteExpectedCode.textContent = flatCode;
        deleteLobbyBox.style.display = "block";
        if (deleteConfirmInput) {
          deleteConfirmInput.value = "";
          deleteConfirmInput.focus();
        }
      });
    }

    if (cancelDeleteLobbyBtn && deleteLobbyBox) {
      cancelDeleteLobbyBtn.addEventListener("click", () => {
        deleteLobbyBox.style.display = "none";
        if (deleteConfirmInput) deleteConfirmInput.value = "";
      });
    }

    if (confirmDeleteLobbyBtn && deleteLobbyBox && deleteConfirmInput) {
      confirmDeleteLobbyBtn.addEventListener("click", async () => {
        const expected = String(this.getCurrentUser().flat?.flat_code || "").trim().toUpperCase();
        const entered = deleteConfirmInput.value.trim().toUpperCase();

        if (!entered || (expected && entered !== expected)) {
          this.notify(`Enter your exact flat invite code (${expected}) to confirm purge.`, "warning");
          return;
        }

        confirmDeleteLobbyBtn.disabled = true;
        try {
          const res = await API_CONFIG.request("/lobby", "DELETE", {
            confirm_code: entered
          });
          localStorage.removeItem("flatcrew_token");
          localStorage.removeItem("flatcrew_user");
          localStorage.removeItem("flatcrew_active_view");
          this.notify(res?.message || "Flat lobby permanently deleted.", "success");
          setTimeout(() => {
            window.location.href = "index.html";
          }, 600);
        } catch (err) {
          console.error("Delete Lobby Error:", err);
          const errMsg = err?.data?.errors?.confirm_code?.[0] || err?.data?.message || "Failed to delete lobby.";
          this.notify(errMsg, "error");
          confirmDeleteLobbyBtn.disabled = false;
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
