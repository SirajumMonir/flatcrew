/* Meal Manager, Back-Dated Control, Approval Queue & Matrix Roster Module */
const MealManager = {
  eventsBound: false,
  pendingTodayBySlot: {},
  selectedMonth: "",

  getCurrentMonth() {
    if (this.selectedMonth) return this.selectedMonth;
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    this.selectedMonth = `${year}-${month}`;
    return this.selectedMonth;
  },

  syncMonthInputs(month) {
    this.selectedMonth = month;
    const overviewInput = document.getElementById("overviewRosterMonth");
    if (overviewInput && overviewInput.value !== month) overviewInput.value = month;
    document.querySelectorAll("[data-roster-month-input]").forEach(input => {
      if (input.value !== month) input.value = month;
    });
  },

  async init() {
    this.syncMonthInputs(this.getCurrentMonth());
    const backdateInput = document.getElementById("backdateDateInput");
    if (backdateInput && !backdateInput.value) {
      backdateInput.value = this.getLocalDateString();
    }

    this.bindEvents();
    await Promise.all([
      this.fetchMealRequests(),
      this.fetchTodayMealStatus(),
      this.fetchMonthlyMealRoster(),
      this.fetchBackdateMembers()
    ]);
  },

  // Helper to safely extract array from any API response structure
  extractArray(res) {
    if (Array.isArray(res)) return res;
    if (res && Array.isArray(res.meals)) return res.meals;
    if (res && res.meals && Array.isArray(res.meals.data)) return res.meals.data;
    if (res && res.data && Array.isArray(res.data)) return res.data;
    if (res && res.data && Array.isArray(res.data.meals)) return res.data.meals;
    if (res && res.data && res.data.data && Array.isArray(res.data.data)) return res.data.data;
    return [];
  },

  getLocalDateString() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    const day = String(now.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
  },

  normalizeDate(value) {
    if (!value) return "";
    return String(value).slice(0, 10);
  },

  getMealFlag(record, apiKey, legacyKey) {
    if (!record) return 0;
    if (record[apiKey] !== undefined && record[apiKey] !== null) return record[apiKey];
    if (record[legacyKey] !== undefined && record[legacyKey] !== null) return record[legacyKey];
    return 0;
  },

  escapeHtml(text) {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#039;" };
    return String(text ?? "").replace(/[&<>"']/g, m => map[m]);
  },

  async fetchTodayMealStatus() {
    try {
      const todayStr = this.getLocalDateString();
      const res = await API_CONFIG.request(`/meals?date=${encodeURIComponent(todayStr)}&per_page=100`, "GET");
      const list = this.extractArray(res);
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      const todayMeal = list.find(m =>
        this.normalizeDate(m.date) === todayStr &&
        Number(m.user_id) === Number(currentUser.id)
      ) || { morning_meal: 0, noon_meal: 0, night_meal: 0 };

      this.updateMealButton("btn-breakfast", "BREAKFAST", this.getMealFlag(todayMeal, "morning_meal", "breakfast"), this.pendingTodayBySlot.morning_meal);
      this.updateMealButton("btn-lunch", "LUNCH", this.getMealFlag(todayMeal, "noon_meal", "lunch"), this.pendingTodayBySlot.noon_meal);
      this.updateMealButton("btn-dinner", "DINNER", this.getMealFlag(todayMeal, "night_meal", "dinner"), this.pendingTodayBySlot.night_meal);
    } catch (err) {
      console.error("Failed to fetch today's meal status:", err);
    }
  },

  updateMealButton(btnId, label, state, pendingRequestedState = undefined) {
    const btn = document.getElementById(btnId);
    if (!btn) return;

    const isActive = Number(state) === 1;
    const pendingBadge = pendingRequestedState !== undefined
      ? ` (⏳ REQ ${Number(pendingRequestedState) === 1 ? "ON" : "OFF"})`
      : "";

    btn.textContent = `${label}: ${isActive ? "ON 🟢" : "OFF 🔴"}${pendingBadge}`;
    btn.style.background = pendingRequestedState !== undefined
      ? "#fef3c7"
      : (isActive ? "#dbeafe" : "#ffe4ec");
    btn.style.borderColor = "var(--sk-ink)";
    btn.style.color = isActive ? "var(--sk-ink)" : "var(--sk-acc)";
  },

  notify(message, type = "info") {
    if (typeof window.showSakugaToast === "function") {
      window.showSakugaToast(message, type);
    } else {
      console.warn(`[Sakuga ${type}]`, message);
    }
  },

  async toggleMeal(mealType) {
    try {
      const todayStr = this.getLocalDateString();
      const res = await API_CONFIG.request("/meals/toggle", "POST", {
        meal_type: mealType,
        date: todayStr
      });
      await this.fetchMealRequests();
      await this.fetchTodayMealStatus();
      await this.fetchMonthlyMealRoster();

      if (res?.mode === "requested" || res?.status === "pending") {
        this.notify(res.message || "Meal change request sent for Manager approval.", "info");
      } else {
        if (typeof FinanceManager !== "undefined") {
          await FinanceManager.fetchFinanceSummary();
        }
        this.notify(`${mealType.toUpperCase()} status updated for ${todayStr}.`, "success");
      }
    } catch (err) {
      console.error("Failed to toggle meal:", err);
      this.notify(err?.data?.message || err?.message || "Failed to update meal status.", "error");
    }
  },

  async fetchBackdateMembers() {
    const select = document.getElementById("backdateUserSelect");
    if (!select) return;

    try {
      const res = await API_CONFIG.request("/members", "GET");
      const list = Array.isArray(res?.members) ? res.members : [];
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      if (list.length === 0) {
        select.innerHTML = `<option value="${currentUser.id || ""}">${this.escapeHtml(currentUser.name || "Current Operator")}</option>`;
        return;
      }

      select.innerHTML = list.map(m => {
        const selected = Number(m.id) === Number(currentUser.id) ? "selected" : "";
        return `<option value="${m.id}" ${selected}>${this.escapeHtml(m.name)} (Room: ${this.escapeHtml(m.room_no || "N/A")})</option>`;
      }).join("");

      await this.hydrateBackdateForm();
    } catch (err) {
      console.error("Failed to load back-date operator selector:", err);
    }
  },

  async hydrateBackdateForm() {
    const select = document.getElementById("backdateUserSelect");
    const dateInput = document.getElementById("backdateDateInput");
    const bfk = document.getElementById("backdateMorning");
    const lnc = document.getElementById("backdateNoon");
    const dnr = document.getElementById("backdateNight");
    if (!select || !dateInput || !bfk || !lnc || !dnr || !select.value || !dateInput.value) return;

    try {
      const res = await API_CONFIG.request(
        `/meals?date=${encodeURIComponent(dateInput.value)}&user_id=${encodeURIComponent(select.value)}&per_page=10`,
        "GET"
      );
      const list = this.extractArray(res);
      const rec = list.find(m =>
        this.normalizeDate(m.date) === dateInput.value &&
        Number(m.user_id) === Number(select.value)
      );

      bfk.checked = rec ? Boolean(Number(this.getMealFlag(rec, "morning_meal", "breakfast"))) : false;
      lnc.checked = rec ? Boolean(Number(this.getMealFlag(rec, "noon_meal", "lunch"))) : false;
      dnr.checked = rec ? Boolean(Number(this.getMealFlag(rec, "night_meal", "dinner"))) : false;
    } catch (err) {
      console.error("Failed to hydrate back-dated meal state:", err);
    }
  },

  async fetchMealRequests() {
    const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
    const isManager = currentUser.role === "manager";
    const todayStr = this.getLocalDateString();
    const slotLabels = {
      morning_meal: "BREAKFAST",
      noon_meal: "LUNCH",
      night_meal: "DINNER"
    };

    try {
      const statusParam = isManager ? "pending" : "all";
      const res = await API_CONFIG.request(`/meal-requests?status=${statusParam}`, "GET");
      const list = Array.isArray(res.meal_requests) ? res.meal_requests : [];

      this.pendingTodayBySlot = {};
      list.forEach(req => {
        if (
          req.status === "pending" &&
          Number(req.user_id) === Number(currentUser.id) &&
          this.normalizeDate(req.date) === todayStr
        ) {
          this.pendingTodayBySlot[req.meal_slot] = req.requested_state ? 1 : 0;
        }
      });

      const mgrBody = document.getElementById("mealRequestsTableBody");
      if (mgrBody && isManager) {
        if (list.length === 0) {
          mgrBody.innerHTML = `<tr><td colspan="5" style="padding:14px; text-align:center; color:var(--sk-ink-dim);">No pending meal requests in queue.</td></tr>`;
        } else {
          mgrBody.innerHTML = list.map(req => {
            const slotLabel = slotLabels[req.meal_slot] || req.meal_slot;
            const reqText = req.requested_state ? "ON 🟢" : "OFF 🔴";
            const opName = this.escapeHtml(req.user?.name || `Operator #${req.user_id}`);
            const room = req.user?.room_no ? ` (${this.escapeHtml(req.user.room_no)})` : "";
            return `
              <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
                <td style="padding: 10px 8px; font-weight: 600;">${opName}${room}</td>
                <td style="padding: 10px 8px; font-family: 'Orbitron', sans-serif; color: var(--sk-pri);">${this.escapeHtml(this.normalizeDate(req.date) || "-")}</td>
                <td style="padding: 10px 8px; font-family: 'Orbitron', sans-serif; font-size: 11px;">${slotLabel}</td>
                <td style="padding: 10px 8px; font-weight: 700;">${reqText}</td>
                <td style="padding: 10px 8px; text-align:right; white-space:nowrap;">
                  <button type="button" class="sakuga-btn sakuga-btn--sm meal-req-action" data-id="${req.id}" data-action="approve">APPROVE</button>
                  <button type="button" class="sakuga-btn sakuga-btn--danger sakuga-btn--sm meal-req-action" data-id="${req.id}" data-action="reject" style="margin-left:6px;">REJECT</button>
                </td>
              </tr>
            `;
          }).join("");

          mgrBody.querySelectorAll(".meal-req-action").forEach(btn => {
            btn.addEventListener("click", () => {
              this.reviewMealRequest(btn.getAttribute("data-id"), btn.getAttribute("data-action"));
            });
          });
        }
      }

      const memberBody = document.getElementById("myMealRequestsBody");
      if (memberBody && !isManager) {
        if (list.length === 0) {
          memberBody.innerHTML = `<tr><td colspan="4" style="padding:14px; text-align:center; color:var(--sk-ink-dim);">No meal change requests submitted yet.</td></tr>`;
        } else {
          memberBody.innerHTML = list.slice(0, 10).map(req => {
            const slotLabel = slotLabels[req.meal_slot] || req.meal_slot;
            const reqText = req.requested_state ? "ON 🟢" : "OFF 🔴";
            const statusColor = req.status === "approved"
              ? "var(--sk-ok)"
              : (req.status === "rejected" ? "var(--sk-acc)" : "var(--sk-warn)");
            return `
              <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
                <td style="padding: 10px 8px; font-family: 'Orbitron', sans-serif; color: var(--sk-pri);">${this.escapeHtml(this.normalizeDate(req.date) || "-")}</td>
                <td style="padding: 10px 8px; font-family: 'Orbitron', sans-serif; font-size: 11px;">${slotLabel}</td>
                <td style="padding: 10px 8px; font-weight: 700;">${reqText}</td>
                <td style="padding: 10px 8px; font-family: 'Orbitron', sans-serif; font-size: 10px; font-weight: 800; color: ${statusColor};">${this.escapeHtml(req.status.toUpperCase())}</td>
              </tr>
            `;
          }).join("");
        }
      }
    } catch (err) {
      console.error("Failed to fetch meal requests:", err);
    }
  },

  async reviewMealRequest(requestId, action) {
    if (!requestId || !action) return;
    try {
      const res = await API_CONFIG.request(`/meal-requests/${requestId}/${action}`, "PATCH");
      await Promise.all([
        this.fetchMealRequests(),
        this.fetchTodayMealStatus(),
        this.fetchMonthlyMealRoster(),
        this.hydrateBackdateForm()
      ]);
      if (typeof FinanceManager !== "undefined") {
        await FinanceManager.fetchFinanceSummary();
      }
      this.notify(res?.message || `Meal request ${action}d.`, action === "approve" ? "success" : "warning");
    } catch (err) {
      console.error(`Failed to ${action} meal request:`, err);
      this.notify(err?.data?.message || `Failed to ${action} request.`, "error");
    }
  },

  async fetchMonthlyMealRoster() {
    const primary = document.getElementById("overviewMealRoster");
    const containers = primary
      ? [primary]
      : Array.from(document.querySelectorAll("[data-meal-roster]"));
    if (containers.length === 0) return;

    const month = this.getCurrentMonth();

    try {
      const [mealsRes, membersRes] = await Promise.all([
        API_CONFIG.request(`/meals?month_year=${encodeURIComponent(month)}&per_page=500`, "GET"),
        API_CONFIG.request("/members", "GET")
      ]);

      const list = this.extractArray(mealsRes);
      const members = Array.isArray(membersRes?.members) ? membersRes.members : [];

      const operatorMap = new Map();
      members.forEach(m => {
        operatorMap.set(Number(m.id), {
          id: Number(m.id),
          name: m.name || `Operator #${m.id}`
        });
      });
      list.forEach(item => {
        const uid = Number(item.user_id);
        if (uid && !operatorMap.has(uid)) {
          operatorMap.set(uid, {
            id: uid,
            name: item.user?.name || `Operator #${uid}`
          });
        }
      });

      const operators = Array.from(operatorMap.values());
      if (operators.length === 0) {
        const emptyMsg = `<div style="padding:18px; text-align:center; color:var(--sk-ink-dim);">No active operators found in this flat.</div>`;
        containers.forEach(c => { c.innerHTML = emptyMsg; });
        return;
      }

      const dateMap = new Map();
      list.forEach(item => {
        const dateStr = this.normalizeDate(item.date || item.created_at);
        if (!dateStr) return;
        if (!dateMap.has(dateStr)) dateMap.set(dateStr, new Map());
        dateMap.get(dateStr).set(Number(item.user_id), item);
      });

      const dates = Array.from(dateMap.keys()).sort((a, b) => b.localeCompare(a));
      if (dates.length === 0) {
        const emptyMsg = `<div style="padding:18px; text-align:center; color:var(--sk-ink-dim);">No meal roster records found for ${this.escapeHtml(month)}.</div>`;
        containers.forEach(c => { c.innerHTML = emptyMsg; });
        return;
      }

      const tier1Ops = operators.map(op => `
        <th colspan="3">${this.escapeHtml(op.name)}</th>
      `).join("");

      const tier2Slots = operators.map(() => `
        <th>BFK</th>
        <th>LNC</th>
        <th class="matrix-op-end">DNR</th>
      `).join("");

      const renderCell = (record, apiKey, legacyKey, extraClass = "") => {
        if (!record) {
          return `<td class="${extraClass}"><span class="meal-pill meal-pill--off">OFF</span></td>`;
        }
        const isOn = Number(this.getMealFlag(record, apiKey, legacyKey)) === 1;
        return `<td class="${extraClass}"><span class="meal-pill ${isOn ? "meal-pill--on" : "meal-pill--off"}">${isOn ? "ON" : "OFF"}</span></td>`;
      };

      const rowsHtml = dates.map(dateStr => {
        const byUser = dateMap.get(dateStr);
        const cells = operators.map(op => {
          const rec = byUser.get(op.id);
          return [
            renderCell(rec, "morning_meal", "breakfast"),
            renderCell(rec, "noon_meal", "lunch"),
            renderCell(rec, "night_meal", "dinner", "matrix-op-end")
          ].join("");
        }).join("");

        return `
          <tr>
            <td class="matrix-sticky-col">${this.escapeHtml(dateStr)}</td>
            ${cells}
          </tr>
        `;
      }).join("");

      const tableHtml = `
        <table class="hud-matrix-table">
          <thead>
            <tr class="matrix-tier-1">
              <th rowspan="2" class="matrix-corner">DATE</th>
              ${tier1Ops}
            </tr>
            <tr class="matrix-tier-2">
              ${tier2Slots}
            </tr>
          </thead>
          <tbody>
            ${rowsHtml}
          </tbody>
        </table>
      `;

      containers.forEach(c => { c.innerHTML = tableHtml; });
    } catch (err) {
      console.error("Failed to fetch monthly meal roster:", err);
      const errMsg = `<div style="padding:18px; text-align:center; color:var(--sk-acc);">Failed to load meal matrix telemetry.</div>`;
      containers.forEach(c => { c.innerHTML = errMsg; });
    }
  },

  bindEvents() {
    if (this.eventsBound) return;
    this.eventsBound = true;

    ["breakfast", "lunch", "dinner"].forEach(type => {
      const btn = document.getElementById(`btn-${type}`);
      if (btn) {
        btn.addEventListener("click", () => this.toggleMeal(type));
      }
    });

    document.querySelectorAll("[data-roster-month-input]").forEach(input => {
      input.addEventListener("change", (e) => {
        if (e.target.value) {
          this.syncMonthInputs(e.target.value);
          this.fetchMonthlyMealRoster();
        }
      });
    });

    const backdateUser = document.getElementById("backdateUserSelect");
    const backdateDate = document.getElementById("backdateDateInput");
    if (backdateUser) {
      backdateUser.addEventListener("change", () => this.hydrateBackdateForm());
    }
    if (backdateDate) {
      backdateDate.addEventListener("change", () => this.hydrateBackdateForm());
    }

    const backdateForm = document.getElementById("backdateMealForm");
    if (backdateForm) {
      backdateForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const user_id = Number(backdateUser?.value);
        const date = backdateDate?.value;
        const morning_meal = Boolean(document.getElementById("backdateMorning")?.checked);
        const noon_meal = Boolean(document.getElementById("backdateNoon")?.checked);
        const night_meal = Boolean(document.getElementById("backdateNight")?.checked);

        if (!user_id || !date) {
          this.notify("Select both an operator and target date.", "warning");
          return;
        }

        try {
          const res = await API_CONFIG.request("/meals", "POST", {
            user_id,
            date,
            morning_meal,
            noon_meal,
            night_meal
          });
          await Promise.all([
            this.fetchMealRequests(),
            this.fetchTodayMealStatus(),
            this.fetchMonthlyMealRoster()
          ]);
          if (typeof FinanceManager !== "undefined") {
            await FinanceManager.fetchFinanceSummary();
          }
          this.notify(res?.message || `Meal entry saved for ${date}.`, "success");
        } catch (err) {
          console.error("Back-dated meal update error:", err);
          this.notify(err?.data?.message || err?.message || "Failed to save meal entry.", "error");
        }
      });
    }
  }
};

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    MealManager.init();
  }
});
