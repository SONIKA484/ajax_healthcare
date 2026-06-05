# 🏥 Ajax Healthcare Clinic Admin Dashboard

A secure, lightweight, and modern Ajax-driven Clinic Appointment Management System built using **HTML5, CSS3, JavaScript (Vanilla ES6), PHP, and MySQL**.

## ✨ Features
- **Dynamic Live Counters:** Real-time updates for Total, Pending, Confirmed, and Cancelled appointments.
- **Side-by-Side Modern Action Layout:** Clean inline flex-grid alignment for Edit and Delete features.
- **Robust Security Matrix:** Multi-layered CSRF token verification framework mapping secure headers across asynchronous requests.
- **Smart Booking Validation:** Automations to prevent double-booking, time-slot validations (09:00 AM - 05:00 PM), and a maximum cap of 10 appointments per day.
- **Client-side Validations:** Restricts past dates and validates mobile number parameters (10-15 digits).
- **Asynchronous Data Sync:** Seamless CRUD operations via Fetch API without full page reloads.

## 🚀 Setup Instructions
1. Clone this repository onto your local server stack (XAMPP / WAMP / Laragon).
2. Import the database schema into your MySQL instance.
3. Duplicate `config.example.php`, rename the copy to `config.php`, and update your local database credentials.
4. Open the project URL in your browser (e.g., `http://localhost/ajax_healthcare/`).
