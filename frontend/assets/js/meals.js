/* Meal Manager & Tactical Roster Module */
const MealManager = {
  async init() {
    await Promise.all([
      this.fetchTodayMealStatus(),
      this.fetchMonthlyMealRoster(),
      this.fetchMessSettings()
    ]);
    this.bindEvents();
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

  getMealFlag(record, apiKey, legacyKey) {
    if (!record) return 1;
    if (record[apiKey] !== undefined && record[apiKey] !== null) return record[apiKey];
    if (record[legacyKey] !== undefined && record[legacyKey] !== null) return record[legacyKey];
    return 1;
  },

  async fetchTodayMealStatus() {
    try {
      const res = await API_CONFIG.request("/meals", "GET");
      const list = this.extractArray(res);

      const todayStr = this.getLocalDateString();
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      const todayMeal = list.find(m =>
        (m.date?.split("T")[0] === todayStr || m.created_at?.startsWith(todayStr)) &&
        (m.user_id === currentUser.id)
      ) || { morning_meal: 1, noon_meal: 1, night_meal: 1 };

      this.updateMealButton("btn-breakfast", "BREAKFAST", this.getMealFlag(todayMeal, "morning_meal", "breakfast"));
      this.updateMealButton("btn-lunch", "LUNCH", this.getMealFlag(todayMeal, "noon_meal", "lunch"));
      this.updateMealButton("btn-dinner", "DINNER", this.getMealFlag(todayMeal, "night_meal", "dinner"));
    } catch (err) {
      console.error("Failed to fetch today's meal status:", err);
    }
  },

  updateMealButton(btnId, label, state) {
    const btn = document.getElementById(btnId);
    if (!btn) return;

    const isActive = Number(state) === 1;
    btn.textContent = `${label}: ${isActive ? "ON 🟢" : "OFF 🔴"}`;
    btn.style.background = isActive ? "#dbeafe" : "#ffe4ec";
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
      await API_CONFIG.request("/meals/toggle", "POST", { meal_type: mealType });
      await this.fetchTodayMealStatus();
      await this.fetchMonthlyMealRoster();
      this.notify(`${mealType.toUpperCase()} status updated.`, "success");
    } catch (err) {
      console.error("Failed to toggle meal:", err);
      this.notify(err?.data?.message || err?.message || "Failed to update meal status.", "error");
    }
  },

  async fetchMonthlyMealRoster() {
    const tbody = document.getElementById("mealRosterTableBody");
    if (!tbody) return;

    try {
      const res = await API_CONFIG.request("/meals", "GET");
      const list = this.extractArray(res);

      if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="padding:14px; color:var(--text-dim); text-align:center;">No meal roster records found for this month.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map(item => `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 10px 8px; color: var(--sk-pri); font-weight: 700; font-family: 'Orbitron', sans-serif;">${item.date?.split("T")[0] || item.created_at?.split("T")[0] || "-"}</td>
          <td style="padding: 10px 8px;">${item.user?.name || `Operator #${item.user_id}`}</td>
          <td style="padding: 10px 8px; text-align:center;">${Number(this.getMealFlag(item, "morning_meal", "breakfast")) === 1 ? '🟢' : '🔴'}</td>
          <td style="padding: 10px 8px; text-align:center;">${Number(this.getMealFlag(item, "noon_meal", "lunch")) === 1 ? '🟢' : '🔴'}</td>
          <td style="padding: 10px 8px; text-align:center;">${Number(this.getMealFlag(item, "night_meal", "dinner")) === 1 ? '🟢' : '🔴'}</td>
        </tr>
      `).join("");
    } catch (err) {
      console.error("Failed to fetch monthly meal roster:", err);
      tbody.innerHTML = `<tr><td colspan="5" style="padding:14px; color:var(--accent-crimson); text-align:center;">Failed to load roster telemetry.</td></tr>`;
    }
  },

  async fetchMessSettings() {
    try {
      const res = await API_CONFIG.request("/settings", "GET");
      const settings = res.settings || res.data || res;

      const cutoffInput = document.getElementById("cutoffTimeInput");
      if (cutoffInput && settings.meal_cutoff_time) {
        cutoffInput.value = settings.meal_cutoff_time;
      }
    } catch (err) {
      console.error("Failed to fetch mess settings:", err);
    }
  },

  bindEvents() {
    ["breakfast", "lunch", "dinner"].forEach(type => {
      const btn = document.getElementById(`btn-${type}`);
      if (btn) {
        btn.addEventListener("click", () => this.toggleMeal(type));
      }
    });

    const settingsForm = document.getElementById("messSettingsForm");
    if (settingsForm) {
      settingsForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const rawCutoff = document.getElementById("cutoffTimeInput").value;
        const cutoffTime = rawCutoff && rawCutoff.length === 5 ? `${rawCutoff}:00` : rawCutoff;

        try {
          await API_CONFIG.request("/settings", "PUT", { meal_cutoff_time: cutoffTime });
          this.notify("Mess settings & cutoff time updated successfully!", "success");
        } catch (err) {
          console.error("Settings Update Error:", err);
          this.notify(err?.data?.message || err?.message || "Failed to update settings. Manager clearance required.", "error");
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