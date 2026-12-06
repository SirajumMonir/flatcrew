/* Finance, Utility Bills & Settlement Ledger API Integration Module */
const FinanceManager = {
  eventsBound: false,

  getCurrentMonth() {
    const input = document.getElementById("financeMonthInput");
    if (input && input.value) return input.value;
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    return `${year}-${month}`;
  },

  getTodayDate() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    const day = String(now.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
  },

  async init() {
    const monthInput = document.getElementById("financeMonthInput");
    if (monthInput && !monthInput.value) {
      monthInput.value = this.getCurrentMonth();
    }
    this.bindEvents();
    await Promise.all([
      this.fetchDepositMembers(),
      this.refreshAll()
    ]);
  },

  async refreshAll() {
    await Promise.all([
      this.fetchFinanceSummary(),
      this.fetchDeposits(),
      this.fetchExpenses(),
      this.fetchMonthlyBills()
    ]);
  },

  async fetchDepositMembers() {
    const select = document.getElementById("depositMemberSelect");
    if (!select) return;

    try {
      const res = await API_CONFIG.request("/members", "GET");
      const list = Array.isArray(res.members) ? res.members : [];
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      if (list.length === 0) {
        select.innerHTML = `<option value="${currentUser.id || ""}">${this.escapeHtml(currentUser.name || "Current Operator")}</option>`;
        return;
      }

      select.innerHTML = list.map(m => {
        const selected = Number(m.id) === Number(currentUser.id) ? "selected" : "";
        return `<option value="${m.id}" ${selected}>${this.escapeHtml(m.name)} (Room: ${this.escapeHtml(m.room_no || "N/A")})</option>`;
      }).join("");
    } catch (err) {
      console.error("Failed to fetch deposit members:", err);
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
      if (currentUser.id) {
        select.innerHTML = `<option value="${currentUser.id}">${this.escapeHtml(currentUser.name || "Current Operator")}</option>`;
      }
    }
  },

  async fetchFinanceSummary() {
    const month = this.getCurrentMonth();
    try {
      const res = await API_CONFIG.request(`/finance/summary?month_year=${encodeURIComponent(month)}`, "GET");
      const overview = res.overview || res.data?.overview || res;
      const members = Array.isArray(res.members) ? res.members : (res.data?.members || []);
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      const mealRateEl = document.getElementById("mealRate");
      if (mealRateEl && overview.meal_rate !== undefined) {
        mealRateEl.textContent = `${Number(overview.meal_rate).toFixed(2)} ৳`;
      }

      const totalDepositEl = document.getElementById("totalDeposit");
      if (totalDepositEl && overview.total_deposit !== undefined) {
        totalDepositEl.textContent = `${Number(overview.total_deposit).toFixed(2)} ৳`;
      }

      const totalBazarEl = document.getElementById("totalBazar");
      const bazarTotal = overview.total_bazar_cost ?? overview.total_bazar;
      if (totalBazarEl && bazarTotal !== undefined) {
        totalBazarEl.textContent = `${Number(bazarTotal).toFixed(2)} ৳`;
      }

      const remainingMealCash = Number(
        overview.remaining_meal_cash ?? overview.mess_cash_in_hand ?? ((overview.total_deposit || 0) - (bazarTotal || 0))
      );
      const remainingCashEl = document.getElementById("remainingMealCash");
      if (remainingCashEl) {
        remainingCashEl.textContent = `${remainingMealCash.toFixed(2)} ৳`;
        remainingCashEl.style.color = remainingMealCash < 0 ? "var(--sk-acc)" : "var(--sk-ok)";
      }

      const myRecord = members.find(m => Number(m.user_id) === Number(currentUser.id));
      const myMealBalance = myRecord
        ? Number(myRecord.meal_balance ?? myRecord.balance ?? 0)
        : Number(overview.my_balance ?? 0);
      const balanceEl = document.getElementById("myBalance");
      if (balanceEl) {
        balanceEl.textContent = `${myMealBalance.toFixed(2)} ৳`;
        balanceEl.style.color = myMealBalance < 0 ? "var(--sk-acc)" : "var(--sk-ok)";
      }

      const mealsChip = document.getElementById("financeTotalMeals");
      if (mealsChip && overview.total_meals !== undefined) {
        mealsChip.textContent = Number(overview.total_meals).toFixed(2);
      }

      const utilityPool = Number(overview.total_utility_pool ?? overview.total_fixed_utilities ?? 0);
      const utilChip = document.getElementById("financeTotalUtilities");
      if (utilChip) {
        utilChip.textContent = `${utilityPool.toFixed(2)} ৳`;
      }

      const perMemberUtility = Number(overview.per_member_utility_share ?? 0);
      const utilShareChip = document.getElementById("financeUtilityShare");
      if (utilShareChip) {
        utilShareChip.textContent = `${perMemberUtility.toFixed(2)} ৳`;
      }
      const billShareEl = document.getElementById("billPerMemberShareVal");
      if (billShareEl) {
        billShareEl.textContent = `${perMemberUtility.toFixed(2)} ৳`;
      }

      const cashChip = document.getElementById("financeCashInHand");
      if (cashChip) {
        cashChip.textContent = `${remainingMealCash.toFixed(2)} ৳`;
        cashChip.style.color = remainingMealCash < 0 ? "var(--sk-acc)" : "var(--sk-ok)";
      }

      this.renderSettlementTable(members);
    } catch (err) {
      console.error("Failed to fetch finance summary:", err);
    }
  },

  renderSettlementTable(members) {
    const targets = Array.from(document.querySelectorAll("tbody[data-settlement-body]"));
    const legacy = document.getElementById("settlementTableBody");
    if (legacy && !targets.includes(legacy)) targets.push(legacy);
    if (targets.length === 0) return;

    if (!Array.isArray(members) || members.length === 0) {
      const emptyHtml = `<tr><td colspan="9" style="padding:14px; text-align:center; color:var(--sk-ink-dim);">No active members found for this billing cycle.</td></tr>`;
      targets.forEach(tbody => { tbody.innerHTML = emptyHtml; });
      return;
    }

    const rowsHtml = members.map(m => {
      const mealBal = Number(m.meal_balance ?? m.balance ?? 0);
      const isDue = mealBal < 0 || m.meal_status === "Due";
      const badgeBg = isDue ? "#ffe4ec" : "#d1fae5";
      const badgeColor = isDue ? "var(--sk-acc)" : "var(--sk-ok)";
      const badgeLabel = isDue ? "DUE" : "RECEIVABLE";
      const utilShare = Number(m.shared_utility || 0);
      const seatRent = Number(m.seat_rent || 0);
      const utilRentDue = Number(m.utility_and_rent_due ?? (utilShare + seatRent));

      return `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 10px 8px; font-weight: 600;">${this.escapeHtml(m.name)} <span style="color:var(--sk-ink-dim); font-size:11px;">(${this.escapeHtml(m.room_no || "N/A")})</span></td>
          <td style="padding: 10px 8px; text-align:right;">${Number(m.total_meals || 0).toFixed(2)}</td>
          <td style="padding: 10px 8px; text-align:right;">${Number(m.meal_cost || 0).toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; text-align:right; color: var(--sk-warn); font-weight: 700;">${Number(m.total_deposit || 0).toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; text-align:right; color: ${badgeColor}; font-weight: 800;">${mealBal.toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; text-align:right;">${utilShare.toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; text-align:right;">${seatRent.toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; text-align:right; color: var(--sk-acc); font-weight: 700;">${utilRentDue.toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; text-align:center;">
            <span style="display:inline-block; padding:2px 8px; border:1.5px solid var(--sk-ink); background:${badgeBg}; color:${badgeColor}; font-family:'Orbitron',sans-serif; font-size:9px; font-weight:800;">${badgeLabel}</span>
          </td>
        </tr>
      `;
    }).join("");

    targets.forEach(tbody => { tbody.innerHTML = rowsHtml; });
  },

  async fetchDeposits() {
    const tbody = document.getElementById("depositsTableBody");
    if (!tbody) return;

    const month = this.getCurrentMonth();
    try {
      const res = await API_CONFIG.request(`/deposits?month_year=${encodeURIComponent(month)}`, "GET");
      const list = res.deposits || res.data || [];

      if (!Array.isArray(list) || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" style="padding:12px; color:var(--sk-ink-dim);">No deposit records found for ${this.escapeHtml(month)}.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map(item => `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 10px 8px;">${this.escapeHtml(item.user?.name || `User #${item.user_id}`)}</td>
          <td style="padding: 10px 8px; font-size: 12px; color: var(--sk-ink-dim);">${this.escapeHtml(item.payment_method || "Cash")}</td>
          <td style="padding: 10px 8px; color: var(--sk-warn); font-weight: 700;">${Number(item.amount).toFixed(2)} ৳</td>
          <td style="padding: 10px 8px; color: var(--sk-ink-dim); font-size: 12px;">${this.escapeHtml(item.date || item.created_at?.split("T")[0] || "-")}</td>
        </tr>
      `).join("");
    } catch (err) {
      console.error("Failed to fetch deposits:", err);
    }
  },

  async fetchExpenses() {
    const tbody = document.getElementById("expensesTableBody");
    if (!tbody) return;

    const month = this.getCurrentMonth();
    const categoryLabels = {
      bazar: "BAZAR",
      utility_market: "UTILITY",
      others: "OTHERS"
    };

    try {
      const res = await API_CONFIG.request(`/expenses?month_year=${encodeURIComponent(month)}`, "GET");
      const list = res.expenses || res.data || [];

      if (!Array.isArray(list) || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="padding:12px; color:var(--sk-ink-dim);">No expenses recorded for ${this.escapeHtml(month)}.</td></tr>`;
        return;
      }

      tbody.innerHTML = list.map(item => {
        const title = item.title || item.description || item.items || "Bazar";
        const cat = categoryLabels[item.category] || (item.category || "BAZAR").toUpperCase();
        return `
          <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
            <td style="padding: 10px 8px; font-weight: 500;">${this.escapeHtml(title)}</td>
            <td style="padding: 10px 8px; font-family: 'Orbitron', sans-serif; font-size: 9px; font-weight: 700; color: var(--sk-ink-dim);">${this.escapeHtml(cat)}</td>
            <td style="padding: 10px 8px; color: var(--sk-pri); font-weight: 700;">${Number(item.amount).toFixed(2)} ৳</td>
            <td style="padding: 10px 8px; font-size: 13px;">${this.escapeHtml(item.user?.name || `User #${item.user_id}`)}</td>
            <td style="padding: 10px 8px; color: var(--sk-ink-dim); font-size: 12px;">${this.escapeHtml(item.date || item.created_at?.split("T")[0] || "-")}</td>
          </tr>
        `;
      }).join("");
    } catch (err) {
      console.error("Failed to fetch expenses:", err);
    }
  },

  async fetchMonthlyBills() {
    const month = this.getCurrentMonth();
    try {
      const res = await API_CONFIG.request(`/bills?month_year=${encodeURIComponent(month)}`, "GET");
      const bills = res.bills || res.data || {};

      const elec = Number(bills.electricity_bill || 0);
      const gas = Number(bills.gas_bill || 0);
      const wifi = Number(bills.wifi_bill || 0);
      const maid = Number(bills.maid_bill || 0);
      const other = Number(bills.other_fixed || 0);
      const total = elec + gas + wifi + maid + other;

      const setText = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = `${val.toFixed(2)} ৳`;
      };
      const setInput = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.value = val.toFixed(2);
      };

      setText("billElectricityVal", elec);
      setText("billGasVal", gas);
      setText("billWifiVal", wifi);
      setText("billMaidVal", maid);
      setText("billOtherVal", other);
      setText("billTotalVal", total);

      setInput("billElectricityInput", elec);
      setInput("billGasInput", gas);
      setInput("billWifiInput", wifi);
      setInput("billMaidInput", maid);
      setInput("billOtherInput", other);
    } catch (err) {
      console.error("Failed to fetch monthly bills:", err);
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

  escapeHtml(text) {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#039;" };
    return String(text ?? "").replace(/[&<>"']/g, m => map[m]);
  },

  bindEvents() {
    if (this.eventsBound) return;
    this.eventsBound = true;

    const monthInput = document.getElementById("financeMonthInput");
    if (monthInput) {
      monthInput.addEventListener("change", () => this.refreshAll());
    }

    const depositForm = document.getElementById("depositForm");
    if (depositForm) {
      depositForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
        const memberSelect = document.getElementById("depositMemberSelect");
        const methodSelect = document.getElementById("depositMethodSelect");
        const user_id = Number(memberSelect?.value || currentUser.id);
        const payment_method = methodSelect?.value || "Cash";
        const amount = parseFloat(document.getElementById("depositAmount").value);
        const date = document.getElementById("depositDate").value || this.getTodayDate();

        try {
          await API_CONFIG.request("/deposits", "POST", {
            user_id,
            payment_method,
            amount,
            date
          });
          depositForm.reset();
          if (memberSelect && user_id) memberSelect.value = String(user_id);
          const dateInput = document.getElementById("depositDate");
          if (dateInput) dateInput.value = this.getTodayDate();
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
        const title = document.getElementById("expenseDesc").value.trim();
        const category = document.getElementById("expenseCategory")?.value || "bazar";
        const amount = parseFloat(document.getElementById("expenseAmount").value);
        const date = document.getElementById("expenseDate").value || this.getTodayDate();

        try {
          await API_CONFIG.request("/expenses", "POST", {
            title,
            category,
            amount,
            date
          });
          expenseForm.reset();
          const dateInput = document.getElementById("expenseDate");
          if (dateInput) dateInput.value = this.getTodayDate();
          await this.refreshAll();
          this.notify("Expense logged successfully!", "success");
        } catch (err) {
          console.error("Expense Error:", err?.data || err);
          this.notify(this.extractError(err, "Failed to log expense."), "error");
        }
      });
    }

    const billsForm = document.getElementById("billsForm");
    if (billsForm) {
      billsForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const month_year = this.getCurrentMonth();
        const payload = {
          month_year,
          electricity_bill: parseFloat(document.getElementById("billElectricityInput").value || 0),
          gas_bill: parseFloat(document.getElementById("billGasInput").value || 0),
          wifi_bill: parseFloat(document.getElementById("billWifiInput").value || 0),
          maid_bill: parseFloat(document.getElementById("billMaidInput").value || 0),
          other_fixed: parseFloat(document.getElementById("billOtherInput").value || 0)
        };

        try {
          await API_CONFIG.request("/bills", "PUT", payload);
          await this.refreshAll();
          this.notify(`Utility bills updated for ${month_year}!`, "success");
        } catch (err) {
          console.error("Utility Bills Error:", err?.data || err);
          this.notify(this.extractError(err, "Failed to update utility bills. Manager clearance required."), "error");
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
