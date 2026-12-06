-- Create Database
CREATE DATABASE IF NOT EXISTS flatcrew_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE flatcrew_db;

-- 1. Mess / Flat Settings Table (Supports Normal/Ramadan mode & Self/Maid cooking)
CREATE TABLE IF NOT EXISTS mess_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    flat_name VARCHAR(100) DEFAULT 'FlatCrew',
    mess_mode ENUM('normal', 'ramadan') DEFAULT 'normal',
    cooking_type ENUM('maid', 'self') DEFAULT 'maid',
    has_breakfast TINYINT(1) DEFAULT 1,
    breakfast_weight DECIMAL(3,2) DEFAULT 1.00,
    min_monthly_meals INT DEFAULT 0,
    meal_cutoff_time TIME DEFAULT '21:00:00',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default settings
INSERT INTO mess_settings (flat_name, mess_mode, cooking_type, has_breakfast) VALUES ('FlatCrew Alpha', 'normal', 'maid', 1);

-- 2. Users Table (Members & Manager/Admin)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('manager', 'member') DEFAULT 'member',
    room_no VARCHAR(20) DEFAULT NULL,
    seat_rent DECIMAL(10,2) DEFAULT 0.00,
    phone VARCHAR(20) DEFAULT NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Meals Table (Real-time Calendar & Flexible Daily Meals)
CREATE TABLE IF NOT EXISTS meals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    date DATE NOT NULL,
    morning_meal TINYINT(1) DEFAULT 1, -- Breakfast or Sehri
    noon_meal TINYINT(1) DEFAULT 1,    -- Lunch (Hidden in Ramadan if needed)
    night_meal TINYINT(1) DEFAULT 1,   -- Dinner or Iftar+Dinner
    is_locked TINYINT(1) DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY user_date_unique (user_id, date)
);

-- 4. Deposits Table (Fund management)
CREATE TABLE IF NOT EXISTS deposits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(50) DEFAULT 'Cash',
    date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 5. Bazar Expenses Table (Variable costs for meal rate calculation)
CREATE TABLE IF NOT EXISTS bazar_expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL, -- Who bought the bazar
    title VARCHAR(150) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    category ENUM('bazar', 'utility_market', 'others') DEFAULT 'bazar',
    receipt_image VARCHAR(255) DEFAULT NULL,
    date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 6. Monthly Bills Table (Fixed costs: Electricity, Gas, WiFi, Maid, etc.)
CREATE TABLE IF NOT EXISTS monthly_bills (
    id INT AUTO_INCREMENT PRIMARY KEY,
    month_year VARCHAR(20) NOT NULL, -- e.g., '2026-11'
    electricity_bill DECIMAL(10,2) DEFAULT 0.00,
    gas_bill DECIMAL(10,2) DEFAULT 0.00,
    wifi_bill DECIMAL(10,2) DEFAULT 0.00,
    maid_bill DECIMAL(10,2) DEFAULT 0.00,
    other_fixed DECIMAL(10,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 7. Community Chat Table (Gen-Z Vibe: Text, Images, GIFs, Reels sharing)
CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    message_text TEXT DEFAULT NULL,
    media_url VARCHAR(255) DEFAULT NULL,
    media_type ENUM('text', 'image', 'gif', 'video') DEFAULT 'text',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);