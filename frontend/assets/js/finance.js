/* Finance API Integration Module */
const FinanceManager = {
  async init() {
    await this.fetchFinanceSummary();
  },

  async fetchFinanceSummary() {
    try {
      // Corrected endpoint from /finances to /finance/summary based on backend routes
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
        
        if (data.my_balance < 0) {
          balanceEl.className = "metric-value highlight-crimson"; // Due
        } else {
          balanceEl.className = "metric-value highlight-cyan"; // Advance/Balance
        }
      }
    } catch (err) {
      console.error("Failed to fetch finance summary:", err);
    }
  }
};

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    FinanceManager.init();
  }
});