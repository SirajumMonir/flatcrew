const API_CONFIG = {
  BASE_URL: "http://127.0.0.1:8000/api",
  
  getHeaders(isMultipart = false) {
    const headers = {
      "Accept": "application/json"
    };
    if (!isMultipart) {
      headers["Content-Type"] = "application/json";
    }
    const token = localStorage.getItem("flatcrew_token");
    if (token) {
      headers["Authorization"] = `Bearer ${token}`;
    }
    return headers;
  },

  async request(endpoint, method = "GET", data = null, isMultipart = false) {
    const options = {
      method,
      headers: this.getHeaders(isMultipart)
    };

    if (data) {
      options.body = isMultipart ? data : JSON.stringify(data);
    }

    try {
      const response = await fetch(`${this.BASE_URL}${endpoint}`, options);
      const result = await response.json();
      
      if (!response.ok) {
        throw { status: response.status, data: result };
      }
      return result;
    } catch (error) {
      console.error("API Error:", error);
      throw error;
    }
  }
};