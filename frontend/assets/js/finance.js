/* Finance & Ledger API Integration Module */
const FinanceManager = {
  async init() {
    await this.refreshAll();
    this.bindEvents();
  },

  async refreshAll() {
    await Promise.all([
      this.fetchFinanceSummary(),
      this.fetchDeposits(),
      this.fetchExpenses()
    ]);
  },

  async fetchFinanceSummary() {
    try {
      const res = await API_CONFIG.request("/finance/summary", "GET");
      const data = res.data || res;

      if (data.meal_rate !== undefined) {
        document.getElementById("mealRate").textContent = `${Number(data.meal_rate).toFixed(2)} ৳`;
      }
      if (data.total_deposit !== undefined) {
        document.getElementById("totalDeposit").textContent = `${Number(data.total_deposit).toFixed(2)} ৳`;
      }
      if (data.total_bazar !== undefined) {
        document.getElementById("totalBazar").textContent = `${Number(data.total_bazar).toFixed(2)} ৳`;
      }
      if (data.my_balance !== undefined) {
        const balanceEl = document.getElementById("myBalance");
        balanceEl.textContent = `${Number(data.my_balance).toFixed(2)} ৳`;
        balanceEl.className = data.my_balance < 0
          ? "metric-value highlight-crimson"
          : "metric-value highlight-cyan";
      }
    } catch (err) {
      console.error("Failed to fetch finance summary:", err);
    }
  },

  async fetchDeposits() {
    const tbody = document.getElementById("depositsTableBody");
    if (!tbody) return;

    try {
      const res = await API_CONFIG.request("/deposits", "GET");
      const list = res.deposits || res.data || [];

      if (!Array.isArray(list) || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="3" style="padding:12px; color:var(--text-dim);">No deposit records found.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map(item => `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 10px 8px;">${item.user?.name || `User #${item.user_id}`}</td>
          <td style="padding: 10px 8px; color: var(--sk-warn); font-weight: 700;">${Number(item.amount).toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; color: var(--sk-ink-dim); font-size: 12px;">${item.date || item.created_at?.split("T")[0] || "-"}</td>
        </tr>
      `).join("");
    } catch (err) {
      console.error("Failed to fetch deposits:", err);
    }
  },

  async fetchExpenses() {
    const tbody = document.getElementById("expensesTableBody");
    if (!tbody) return;

    try {
      const res = await API_CONFIG.request("/expenses", "GET");
      const list = res.expenses || res.data || [];

      if (!Array.isArray(list) || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" style="padding:12px; color:var(--text-dim);">No bazar expenses recorded.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map(item => `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 10px 8px;">${item.description || item.items || "Bazar"}</td>
          <td style="padding: 10px 8px; color: var(--sk-pri); font-weight: 700;">${Number(item.amount).toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; font-size: 13px;">${item.user?.name || `User #${item.user_id}`}</td>
          <td style="padding: 10px 8px; color: var(--sk-ink-dim); font-size: 12px;">${item.date || item.created_at?.split("T")[0] || "-"}</td>
        </tr>
      `).join("");
    } catch (err) {
      console.error("Failed to fetch expenses:", err);
    }
  },

  notify(message, type = "info") {
    if (typeof window.showSakugaToast === "function") {
      window.showSakugaToast(message, type);
    } else {
      console.warn(`[Sakuga ${type}]`, message);
    }
  },

  extractError(err, fallback) {
    const fieldErrors = err?.data?.errors ? Object.values(err.data.errors).flat() : [];
    return fieldErrors[0] || err?.data?.message || err?.message || fallback;
  },

  bindEvents() {
    const depositForm = document.getElementById("depositForm");
    if (depositForm) {
      depositForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
        const amount = parseFloat(document.getElementById("depositAmount").value);
        const date = document.getElementById("depositDate").value || new Date().toISOString().split("T")[0];

        try {
          await API_CONFIG.request("/deposits", "POST", {
            user_id: currentUser.id,
            amount,
            date
          });
          depositForm.reset();
          await this.refreshAll();
          this.notify("Deposit recorded successfully!", "success");
        } catch (err) {
          console.error("Deposit Error:", err?.data || err);
          this.notify(this.extractError(err, "Failed to add deposit. Check manager permissions."), "error");
        }
      });
    }

    const expenseForm = document.getElementById("expenseForm");
    if (expenseForm) {
      expenseForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const description = document.getElementById("expenseDesc").value;
        const amount = parseFloat(document.getElementById("expenseAmount").value);
        const date = document.getElementById("expenseDate").value || new Date().toISOString().split("T")[0];

        try {
          await API_CONFIG.request("/expenses", "POST", {
            description,
            amount,
            date
          });
          expenseForm.reset();
          await this.refreshAll();
          this.notify("Bazar expense added successfully!", "success");
        } catch (err) {
          console.error("Expense Error:", err?.data || err);
          this.notify(this.extractError(err, "Failed to add bazar expense."), "error");
        }
      });
    }
  }
};

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    FinanceManager.init();
  }
});