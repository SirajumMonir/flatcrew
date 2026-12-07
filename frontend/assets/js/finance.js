/* Finance, Flat-Synced Billing Cycle, Seat Rent, Utility Bills & Settlement Ledger Module */
const FinanceManager = {
  eventsBound: false,
  cycleInitializedFromServer: false,
  isSyncingCycle: false,

  formatLocalDate(dateObj) {
    const year = dateObj.getFullYear();
    const month = String(dateObj.getMonth() + 1).padStart(2, "0");
    const day = String(dateObj.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
  },

  getDefaultCycleBounds() {
    const now = new Date();
    const year = now.getFullYear();
    const monthIdx = now.getMonth();
    const start = new Date(year, monthIdx, 1);
    const end = new Date(year, monthIdx + 1, 0);
    return {
      startDate: this.formatLocalDate(start),
      endDate: this.formatLocalDate(end)
    };
  },

  getTodayDate() {
    return this.formatLocalDate(new Date());
  },

  applyCycleDatesToInputs(startDate, endDate, cycleLabel = "") {
    if (!startDate || !endDate) return;
    const cleanStart = String(startDate).slice(0, 10);
    const cleanEnd = String(endDate).slice(0, 10);

    const startInput = document.getElementById("financeStartDate");
    const endInput = document.getElementById("financeEndDate");
    if (startInput) startInput.value = cleanStart;
    if (endInput) endInput.value = cleanEnd;

    const label = cycleLabel || `${cleanStart} → ${cleanEnd}`;
    const badge = document.getElementById("financeCycleBadge");
    if (badge) {
      badge.textContent = label;
    }
  },

  applyFlatCycleFromUser(user) {
    const start = user?.flat?.billing_start_date;
    const end = user?.flat?.billing_end_date;
    if (start && end) {
      this.cycleInitializedFromServer = true;
      this.applyCycleDatesToInputs(start, end);
    }
  },

  getBillingCycle() {
    const startInput = document.getElementById("financeStartDate");
    const endInput = document.getElementById("financeEndDate");
    const hasInputs = Boolean(startInput?.value && endInput?.value);

    if (!hasInputs && !this.cycleInitializedFromServer) {
      return {
        startDate: "",
        endDate: "",
        cycleLabel: "SYNCING...",
        queryString: ""
      };
    }

    const fallbackBounds = this.getDefaultCycleBounds();
    let startDate = startInput && startInput.value ? startInput.value : fallbackBounds.startDate;
    let endDate = endInput && endInput.value ? endInput.value : fallbackBounds.endDate;

    if (startDate > endDate) {
      [startDate, endDate] = [endDate, startDate];
      if (startInput) startInput.value = startDate;
      if (endInput) endInput.value = endDate;
    }

    const cycleLabel = `${startDate} → ${endDate}`;
    const badge = document.getElementById("financeCycleBadge");
    if (badge) {
      badge.textContent = cycleLabel;
    }

    const queryString = `start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}`;
    return { startDate, endDate, cycleLabel, queryString };
  },

  async init() {
    this.bindEvents();
    try {
      await this.fetchDepositMembers();
      // Fetch summary without forcing local dates first so the flat's active server cycle hydrates all members
      await this.fetchFinanceSummary();
      await Promise.all([
        this.fetchDeposits(),
        this.fetchExpenses(),
        this.fetchMonthlyBills()
      ]);
    } catch (err) {
      console.error("Finance initialization error:", err);
      this.notify(this.extractError(err, "Failed to initialize Finance Ledger."), "error");
    }
  },

  async refreshAll() {
    this.getBillingCycle();
    await Promise.all([
      this.fetchFinanceSummary(),
      this.fetchDeposits(),
      this.fetchExpenses(),
      this.fetchMonthlyBills()
    ]);
  },

  async syncCycleAndRefresh() {
    if (this.isSyncingCycle) return;
    this.isSyncingCycle = true;

    const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
    const startInput = document.getElementById("financeStartDate");
    const endInput = document.getElementById("financeEndDate");
    const applyBtn = document.getElementById("financeCycleApplyBtn");

    let startDate = startInput?.value || "";
    let endDate = endInput?.value || "";

    if (!startDate || !endDate) {
      const defaults = this.getDefaultCycleBounds();
      startDate = startDate || defaults.startDate;
      endDate = endDate || defaults.endDate;
    }
    if (startDate > endDate) {
      [startDate, endDate] = [endDate, startDate];
    }
    this.cycleInitializedFromServer = true;
    this.applyCycleDatesToInputs(startDate, endDate);

    if (applyBtn) applyBtn.disabled = true;
    try {
      if (currentUser.role === "manager") {
        const res = await API_CONFIG.request("/finance/billing-cycle", "PUT", {
          start_date: startDate,
          end_date: endDate
        });
        if (res?.flat) {
          currentUser.flat = { ...(currentUser.flat || {}), ...res.flat };
          localStorage.setItem("flatcrew_user", JSON.stringify(currentUser));
        }
        await this.refreshAll();
        this.notify(res?.message || `Billing cycle synced (${startDate} → ${endDate}).`, "success");
      } else {
        await this.refreshAll();
      }
    } catch (err) {
      console.error("Failed to sync billing cycle:", err);
      this.notify(this.extractError(err, "Failed to save flat billing cycle."), "error");
      await this.refreshAll();
    } finally {
      this.isSyncingCycle = false;
      if (applyBtn) applyBtn.disabled = false;
    }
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
      select.innerHTML = currentUser.id
        ? `<option value="${currentUser.id}">${this.escapeHtml(currentUser.name || "Current Operator")}</option>`
        : `<option value="">Unable to load operators</option>`;
    }
  },

  async fetchFinanceSummary() {
    const cycle = this.getBillingCycle();
    const qs = cycle.queryString ? `?${cycle.queryString}` : "";
    let loadedSuccessfully = false;

    try {
      const res = await API_CONFIG.request(`/finance/summary${qs}`, "GET");
      const overview = res.overview || res.data?.overview || res;
      const members = Array.isArray(res.members) ? res.members : (res.data?.members || []);
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      if (res.start_date && res.end_date) {
        this.cycleInitializedFromServer = true;
        this.applyCycleDatesToInputs(res.start_date, res.end_date, res.cycle_label);
      } else if (!this.cycleInitializedFromServer) {
        const defaults = this.getDefaultCycleBounds();
        this.cycleInitializedFromServer = true;
        this.applyCycleDatesToInputs(defaults.startDate, defaults.endDate);
      }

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
      this.renderSeatRentAllocation(members);
      loadedSuccessfully = true;
    } catch (err) {
      console.error("Failed to fetch finance summary:", err);
      const errMsg = this.extractError(err, "Failed to sync finance summary.");
      this.notify(errMsg, "error");
      this.renderFinanceSummaryErrorState(errMsg);
    } finally {
      if (!loadedSuccessfully && !this.cycleInitializedFromServer) {
        const defaults = this.getDefaultCycleBounds();
        this.cycleInitializedFromServer = true;
        this.applyCycleDatesToInputs(defaults.startDate, defaults.endDate);
      }
    }
  },

  renderFinanceSummaryErrorState(errMsg) {
    const safeMsg = this.escapeHtml(errMsg || "Unable to load ledger data.");
    const settlementBody = document.getElementById("overviewSettlementBody");
    if (settlementBody) {
      settlementBody.innerHTML = `<tr><td colspan="9" style="padding:14px; text-align:center; color:var(--sk-acc);">${safeMsg}</td></tr>`;
    }
    const inputsContainer = document.getElementById("seatRentInputsContainer");
    if (inputsContainer) {
      inputsContainer.innerHTML = `<div style="padding:12px; text-align:center; color:var(--sk-acc); font-size:12px;">${safeMsg}</div>`;
    }
    const readonlyBody = document.getElementById("seatRentReadonlyBody");
    if (readonlyBody) {
      readonlyBody.innerHTML = `<tr><td colspan="2" style="padding:12px; text-align:center; color:var(--sk-acc);">${safeMsg}</td></tr>`;
    }
  },

  renderSeatRentAllocation(members) {
    const inputsContainer = document.getElementById("seatRentInputsContainer");
    const readonlyBody = document.getElementById("seatRentReadonlyBody");

    if (!Array.isArray(members) || members.length === 0) {
      if (inputsContainer) {
        inputsContainer.innerHTML = `<div style="padding:12px; text-align:center; color:var(--sk-ink-dim);">No active members found.</div>`;
      }
      if (readonlyBody) {
        readonlyBody.innerHTML = `<tr><td colspan="2" style="padding:12px; text-align:center; color:var(--sk-ink-dim);">No active members found.</td></tr>`;
      }
      return;
    }

    if (inputsContainer) {
      inputsContainer.innerHTML = members.map(m => `
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:8px 6px; border-bottom:1px solid var(--sk-line-subtle);">
          <label for="seatRentInput_${m.user_id}" style="font-size:12px; font-weight:600; color:var(--sk-ink); flex:1;">
            ${this.escapeHtml(m.name)} <span style="font-size:10px; color:var(--sk-ink-dim);">(${this.escapeHtml(m.room_no || "N/A")})</span>
          </label>
          <input type="number" step="0.01" min="0" id="seatRentInput_${m.user_id}" class="sakuga-input seat-rent-input" data-user-id="${m.user_id}" value="${Number(m.seat_rent || 0).toFixed(2)}" style="width:120px; margin-bottom:0; padding:6px 8px; text-align:right;" required>
        </div>
      `).join("");
    }

    if (readonlyBody) {
      readonlyBody.innerHTML = members.map(m => `
        <tr style="border-bottom: 1px solid var(--sk-line-subtle);">
          <td style="padding: 8px; font-weight: 600;">${this.escapeHtml(m.name)} <span style="font-size:10px; color:var(--sk-ink-dim);">(${this.escapeHtml(m.room_no || "N/A")})</span></td>
          <td style="padding: 8px; text-align:right; font-weight:700; color:var(--sk-pri);">${Number(m.seat_rent || 0).toFixed(2)} ৳</td>
        </tr>
      `).join("");
    }
  },

  renderSettlementTable(members) {
    const primary = document.getElementById("overviewSettlementBody");
    const targets = primary
      ? [primary]
      : Array.from(document.querySelectorAll("tbody[data-settlement-body]"));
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

    const cycle = this.getBillingCycle();
    const qs = cycle.queryString ? `?${cycle.queryString}` : "";
    try {
      const res = await API_CONFIG.request(`/deposits${qs}`, "GET");
      const list = res.deposits || res.data || [];
      const activeLabel = res.cycle_label || cycle.cycleLabel;

      if (!Array.isArray(list) || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" style="padding:12px; color:var(--sk-ink-dim);">No deposit records found for ${this.escapeHtml(activeLabel)}.</td></tr>`;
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
      tbody.innerHTML = `<tr><td colspan="4" style="padding:12px; color:var(--sk-acc);">Failed to load deposits.</td></tr>`;
    }
  },

  async fetchExpenses() {
    const tbody = document.getElementById("expensesTableBody");
    if (!tbody) return;

    const cycle = this.getBillingCycle();
    const qs = cycle.queryString ? `?${cycle.queryString}` : "";
    const categoryLabels = {
      bazar: "BAZAR",
      utility_market: "UTILITY",
      others: "OTHERS"
    };

    try {
      const res = await API_CONFIG.request(`/expenses${qs}`, "GET");
      const list = res.expenses || res.data || [];
      const activeLabel = res.cycle_label || cycle.cycleLabel;

      if (!Array.isArray(list) || list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="padding:12px; color:var(--sk-ink-dim);">No expenses recorded for ${this.escapeHtml(activeLabel)}.</td></tr>`;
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
      tbody.innerHTML = `<tr><td colspan="5" style="padding:12px; color:var(--sk-acc);">Failed to load expenses.</td></tr>`;
    }
  },

  async fetchMonthlyBills() {
    const cycle = this.getBillingCycle();
    const qs = cycle.queryString ? `?${cycle.queryString}` : "";
    try {
      const res = await API_CONFIG.request(`/bills${qs}`, "GET");
      const bills = res.bills || res.data || {};

      const elec = Number(bills.electricity_bill || 0);
      const gas = Number(bills.gas_bill || 0);
      const wifi = Number(bills.wifi_bill || 0);
      const maid = Number(bills.maid_bill || 0);
      const other = Number(bills.other_fixed || 0);
      const otherNote = bills.other_note ? String(bills.other_note).trim() : "";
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

      const noteBadge = document.getElementById("billOtherNoteBadge");
      if (noteBadge) {
        noteBadge.textContent = otherNote ? `(${otherNote})` : "";
      }

      setInput("billElectricityInput", elec);
      setInput("billGasInput", gas);
      setInput("billWifiInput", wifi);
      setInput("billMaidInput", maid);

      const otherInput = document.getElementById("billOtherInput");
      if (otherInput) {
        otherInput.value = other > 0 ? other.toFixed(2) : "";
      }

      const otherNoteInput = document.getElementById("billOtherNoteInput");
      if (otherNoteInput) {
        otherNoteInput.value = otherNote;
      }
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

    const startInput = document.getElementById("financeStartDate");
    const endInput = document.getElementById("financeEndDate");
    const applyBtn = document.getElementById("financeCycleApplyBtn");

    if (startInput) {
      startInput.addEventListener("change", () => this.syncCycleAndRefresh());
    }
    if (endInput) {
      endInput.addEventListener("change", () => this.syncCycleAndRefresh());
    }
    if (applyBtn) {
      applyBtn.addEventListener("click", () => this.syncCycleAndRefresh());
    }

    const depositForm = document.getElementById("depositForm");
    if (depositForm) {
      depositForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const submitBtn = depositForm.querySelector('button[type="submit"]');
        const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");
        const memberSelect = document.getElementById("depositMemberSelect");
        const methodSelect = document.getElementById("depositMethodSelect");
        const user_id = Number(memberSelect?.value || currentUser.id);
        const payment_method = methodSelect?.value || "Cash";
        const amount = parseFloat(document.getElementById("depositAmount").value);
        const date = document.getElementById("depositDate").value || this.getTodayDate();

        if (submitBtn) submitBtn.disabled = true;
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
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }

    const expenseForm = document.getElementById("expenseForm");
    if (expenseForm) {
      expenseForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const submitBtn = expenseForm.querySelector('button[type="submit"]');
        const title = document.getElementById("expenseDesc").value.trim();
        const category = document.getElementById("expenseCategory")?.value || "bazar";
        const amount = parseFloat(document.getElementById("expenseAmount").value);
        const date = document.getElementById("expenseDate").value || this.getTodayDate();

        if (submitBtn) submitBtn.disabled = true;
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
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }

    const billsForm = document.getElementById("billsForm");
    if (billsForm) {
      billsForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const submitBtn = billsForm.querySelector('button[type="submit"]');
        const cycle = this.getBillingCycle();
        const rawOther = document.getElementById("billOtherInput")?.value?.trim() ?? "";
        const otherNote = document.getElementById("billOtherNoteInput")?.value?.trim() ?? "";

        const payload = {
          start_date: cycle.startDate || this.getDefaultCycleBounds().startDate,
          end_date: cycle.endDate || this.getDefaultCycleBounds().endDate,
          electricity_bill: parseFloat(document.getElementById("billElectricityInput").value || 0),
          gas_bill: parseFloat(document.getElementById("billGasInput").value || 0),
          wifi_bill: parseFloat(document.getElementById("billWifiInput").value || 0),
          maid_bill: parseFloat(document.getElementById("billMaidInput").value || 0),
          other_fixed: rawOther === "" ? null : parseFloat(rawOther),
          other_note: otherNote || null
        };

        if (submitBtn) submitBtn.disabled = true;
        try {
          await API_CONFIG.request("/bills", "PUT", payload);
          await this.refreshAll();
          this.notify(`Utility bills updated for ${cycle.cycleLabel}!`, "success");
        } catch (err) {
          console.error("Utility Bills Error:", err?.data || err);
          this.notify(this.extractError(err, "Failed to update utility bills. Manager clearance required."), "error");
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }

    const seatRentForm = document.getElementById("seatRentForm");
    if (seatRentForm) {
      seatRentForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        const submitBtn = seatRentForm.querySelector('button[type="submit"]');
        const inputs = Array.from(document.querySelectorAll(".seat-rent-input"));
        if (inputs.length === 0) {
          this.notify("No active members loaded for seat rent update.", "warning");
          return;
        }

        const rents = inputs.map(input => ({
          user_id: Number(input.getAttribute("data-user-id")),
          seat_rent: parseFloat(input.value || 0)
        }));

        if (submitBtn) submitBtn.disabled = true;
        try {
          const res = await API_CONFIG.request("/finance/seat-rents", "PUT", { rents });
          await this.refreshAll();
          this.notify(res?.message || "Member seat rents updated successfully!", "success");
        } catch (err) {
          console.error("Seat Rent Error:", err?.data || err);
          this.notify(this.extractError(err, "Failed to update seat rents. Manager clearance required."), "error");
        } finally {
          if (submitBtn) submitBtn.disabled = false;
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
