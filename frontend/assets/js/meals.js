/* Meals API Integration Module */
const MealManager = {
  today: new Date().toISOString().split("T")[0],
  state: {
    breakfast: false,
    lunch: false,
    dinner: false
  },

  async init() {
    await this.fetchTodayMeals();
    this.bindEvents();
  },

  async fetchTodayMeals() {
    try {
      const res = await API_CONFIG.request(`/meals?date=${this.today}`, "GET");
      const currentUser = JSON.parse(localStorage.getItem("flatcrew_user") || "{}");

      const mealsList = res.meals || res.data || [];
      const myMeal = Array.isArray(mealsList)
        ? mealsList.find(m => m.user_id === currentUser.id && m.date === this.today)
        : null;

      if (myMeal) {
        // Mapping backend columns (morning_meal, noon_meal, night_meal) to frontend states
        this.state.breakfast = Boolean(myMeal.morning_meal ?? myMeal.breakfast);
        this.state.lunch = Boolean(myMeal.noon_meal ?? myMeal.lunch);
        this.state.dinner = Boolean(myMeal.night_meal ?? myMeal.dinner);
      }

      this.renderUI();
    } catch (err) {
      console.error("Failed to fetch today's meals:", err);
    }
  },

  async toggleMeal(mealType, btnElement) {
    const previousState = this.state[mealType];
    this.state[mealType] = !previousState;
    this.renderUI();

    try {
      // Backend expects morning_meal, noon_meal, night_meal
      const payload = {
        date: this.today,
        morning_meal: this.state.breakfast ? 1 : 0,
        noon_meal: this.state.lunch ? 1 : 0,
        night_meal: this.state.dinner ? 1 : 0
      };

      const res = await API_CONFIG.request("/meals", "POST", payload);
      
      if (res.meal) {
        this.state.breakfast = Boolean(res.meal.morning_meal ?? res.meal.breakfast);
        this.state.lunch = Boolean(res.meal.noon_meal ?? res.meal.lunch);
        this.state.dinner = Boolean(res.meal.night_meal ?? res.meal.dinner);
        this.renderUI();
      }
    } catch (err) {
      this.state[mealType] = previousState;
      this.renderUI();
      console.error("Validation Error Details:", err.data);
      alert(err.data?.message || "Failed to update meal status. Check cutoff time restrictions.");
    }
  },

  renderUI() {
    const meals = ["breakfast", "lunch", "dinner"];
    meals.forEach(type => {
      const btn = document.getElementById(`btn-${type}`);
      if (!btn) return;

      const isActive = this.state[type];
      btn.textContent = `${type.toUpperCase()}: ${isActive ? "ON ⚡" : "OFF"}`;
      
      if (isActive) {
        btn.style.background = "#00f0ff";
        btn.style.color = "#030407";
        btn.style.boxShadow = "0 0 20px rgba(0, 240, 255, 0.5)";
      } else {
        btn.style.background = "rgba(255, 0, 85, 0.15)";
        btn.style.color = "#ff0055";
        btn.style.border = "1px solid #ff0055";
        btn.style.boxShadow = "none";
      }
    });
  },

  bindEvents() {
    ["breakfast", "lunch", "dinner"].forEach(type => {
      const btn = document.getElementById(`btn-${type}`);
      if (btn) {
        btn.addEventListener("click", () => this.toggleMeal(type, btn));
      }
    });
  }
};

document.addEventListener("DOMContentLoaded", () => {
  if (localStorage.getItem("flatcrew_token")) {
    MealManager.init();
  }
});