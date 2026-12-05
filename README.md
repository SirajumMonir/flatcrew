# FlatCrew — Smart Mess & Flat Management System

FlatCrew is an enterprise-grade, decoupled web engineering capstone project designed to streamline mess and flat management. It features a robust RESTful API backend built with **Laravel 13** and a modern, minimalist dark-theme frontend built with **Vanilla HTML/CSS/JavaScript**.

---

## 🚀 Architectural Overview

* **Backend:** Laravel 13 (REST API, Laravel Sanctum Authentication, Eloquent ORM, Database Migrations).
* **Frontend:** Vanilla HTML5, CSS3, Modern JavaScript (Modular Component-based UI).
* **Database:** MySQL (`flatcrew_db`) managed via XAMPP local server.
* **Architecture Style:** Headless / Decoupled Architecture separating business logic and UI presentation.

---

## 📂 Database Schema (7 Core Tables)

1. **`users`**: Manages user roles (`manager`, `member`), room assignments, seat rents, and account statuses.
2. **`mess_settings`**: Global configurations (Flat name, Normal/Ramadan mode, Bua/Self cooking toggle, meal cutoff times).
3. **`meals`**: Daily meal tracking (Morning, Noon, Night) with locking mechanisms.
4. **`deposits`**: Financial transaction logs for member payments.
5. **`bazar_expenses`**: Daily market and utility expense tracking with receipt upload support.
6. **`monthly_bills`**: Fixed utility calculations (Electricity, Gas, Wi-Fi, Bua bill).
7. **`messages`**: Real-time community chat logs with media support (Images, GIFs, Videos).

---

## 🛠️ Setup & Installation Guide

Follow these steps to set up the project locally on your development machine.

### Prerequisites
* PHP 8.3+ (configured with XAMPP)
* Composer
* MySQL Server (via XAMPP)
* Node.js / Git

### 1. Clone the Repository
```bash
git clone [https://github.com/SirajumMonir/flatcrew.git](https://github.com/SirajumMonir/flatcrew.git)
cd flatcrew

###2. Backend Setup (Laravel API)

cd backend
composer install
cp .env.example .env
php artisan key:generate

###3. Run Migrations

php artisan migrate:fresh

###4. Run the Backend API Server

php artisan serve

🐛 Troubleshooting & Bug Fixes Log (Development Journey)
During the development and initial environment setup, several critical technical hurdles were successfully resolved:

PHP CLI OpenSSL Warning & Configuration:

Issue: Composer setup failed due to duplicate openssl module declarations in php.ini and mismatched timezone settings.

Resolution: Cleaned up duplicate extension entries and set date.timezone = Asia/Dhaka using automated PowerShell script execution.

Migration Sequencing & Foreign Key Constraints (errno: 150):

Issue: The meals table migration threw a foreign key constraint error because it attempted to reference the users table before it was created.

Resolution: Standardized migration file timestamp prefixes (e.g., 2026_12_03_130000 for users, followed sequentially by dependent tables) to ensure precise execution order during php artisan migrate:fresh.

Duplicate Migration Conflicts:

Issue: Conflicting migration files created during early scaffolding caused table duplication errors.

Resolution: Cleaned the migration directory to retain only active chronological schema definitions and successfully executed fresh database migration.

👨‍💻 Author
Developed with ❤️ by Md Sirajum Monir Emon (Nir) as an advanced Web Engineering Capstone Project.


## 📚 Engineering Case Studies & Dev Logs
- [Case Study 02: Authentication API & Session Driver Resolution](./docs/02-auth-api-and-troubleshooting.md)
- [Case Study 03: Mess Settings & Daily Meal Management API](./docs/03-mess-settings-and-meals-api.md)
- [Case Study 04: Finance, Bazar Expenses & Automated Meal Rate Engine](./docs/04-finance-api.md)
- [Case Study 05: Community Chat & Notice Board API](./docs/05-chat-api.md)
- [Case Study 06: Sakuga VFX Frontend Architecture & Dashboard Core](./docs/06-frontend-hud.md)
<<<<<<< HEAD
- [Case Study 07: Daily Meal Toggle & Real-Time State Integration](./docs/07-frontend-meals.md)
<<<<<<< HEAD
=======
- [Case Study 07: Daily Meal Toggle & Real-Time State Integration](./docs/07-frontend-meals.md)
- [Case Study 08: Dynamic Finance Metrics & Summary API Integration](./docs/08-frontend-finance.md)
>>>>>>> dev
=======
- [Case Study 08: Dynamic Finance Metrics & Summary API Integration](./docs/08-frontend-finance.md)
- [Case Study 09: Interactive Sidebar, Deposit Records & Bazar Expense Ledger](./docs/09-frontend-finance-ledger.md)
>>>>>>> dev
