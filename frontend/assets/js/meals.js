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
    if (res && res.data && Array.isArray(res.data)) return res.data;
    if (res && res.data && Array.isArray(res.data.meals)) return res.data.meals;
    if (res && res.data && res.data.data && Array.isArray(res.data.data)) return res.data.data;
    return [];
  },

  async fetchTodayMealStatus() {
    try {
      const res = await API_CONFIG.request("/meals", "GET");
      const list = this.extractArray(res);
      
      const todayStr = new Date().toISOString().split("T")[0];
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      const todayMeal = list.find(m => 
        (m.date === todayStr || m.created_at?.startsWith(todayStr)) && 
        (m.user_id === currentUser.id)
      ) || { breakfast: 1, lunch: 1, dinner: 1 };

      this.updateMealButton("btn-breakfast", "BREAKFAST", todayMeal.breakfast);
      this.updateMealButton("btn-lunch", "LUNCH", todayMeal.lunch);
      this.updateMealButton("btn-dinner", "DINNER", todayMeal.dinner);
    } catch (err) {
      console.error("Failed to fetch today's meal status:", err);
    }
  },

  updateMealButton(btnId, label, state) {
    const btn = document.getElementById(btnId);
    if (!btn) return;

    const isActive = Number(state) === 1;
    btn.textContent = `${label}: ${isActive ? "ON 🟢" : "OFF 🔴"}`;
    btn.style.background = isActive ? "rgba(0, 240, 255, 0.15)" : "rgba(255, 0, 85, 0.15)";
    btn.style.borderColor = isActive ? "var(--accent-cyan)" : "var(--accent-crimson)";
    btn.style.color = isActive ? "var(--accent-cyan)" : "var(--accent-crimson)";
  },

  async toggleMeal(mealType) {
    try {
      await API_CONFIG.request("/meals/toggle", "POST", { meal_type: mealType });
      await this.fetchTodayMealStatus();
      await this.fetchMonthlyMealRoster();
    } catch (err) {
      console.error("Failed to toggle meal:", err);
      alert(err.message || "Failed to update meal status.");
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
        <tr style="border-bottom: 1px solid rgba(0, 240, 255, 0.1);">
          <td style="padding: 10px 8px; color: var(--accent-cyan); font-family: 'Orbitron', sans-serif;">${item.date || item.created_at?.split("T")[0] || "-"}</td>
          <td style="padding: 10px 8px;">${item.user?.name || `Operator #${item.user_id}`}</td>
          <td style="padding: 10px 8px; text-align:center;">${Number(item.breakfast) === 1 ? '🟢' : '🔴'}</td>
          <td style="padding: 10px 8px; text-align:center;">${Number(item.lunch) === 1 ? '🟢' : '🔴'}</td>
          <td style="padding: 10px 8px; text-align:center;">${Number(item.dinner) === 1 ? '🟢' : '🔴'}</td>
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
        const cutoffTime = document.getElementById("cutoffTimeInput").value;

        try {
          await API_CONFIG.request("/settings", "PUT", { meal_cutoff_time: cutoffTime });
          alert("Mess settings & cutoff time updated successfully!");
        } catch (err) {
          console.error("Settings Update Error:", err);
          alert(err.message || "Failed to update settings. Manager clearance required.");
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