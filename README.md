# Gym Membership and Slot Registration System

A **core PHP + MySQL (PDO)** backend API for managing gym members, membership plans, subscriptions, workout slots, slot bookings, payments, and basic reports.

> **Scope:** Database and Backend API only (no frontend HTML/CSS/JS UI).

---

## Project Folder Structure

```text
Gym-Membership-and-Slot-Registration/
│
├── config/
│   └── database.php          # PDO MySQL database connection settings
│
├── database/
│   └── schema.sql            # Complete MySQL database & tables schema
│
├── includes/
│   ├── auth.php              # PHP session-based admin authentication
│   ├── helpers.php           # JSON response & input validation helpers
│   └── handlers/
│       ├── admin.php         # Admin login, status, logout
│       ├── members.php       # Member registration, view, list, update
│       ├── memberships.php   # Plans, assign memberships, status checks
│       ├── slots.php         # Workout slots & capacity management
│       ├── bookings.php      # Transactional slot booking & cancellation
│       ├── payments.php      # Payment recording, listing, status updates
│       └── reports.php       # Membership, booking, and payment reports
│
├── scripts/
│   └── create_admin.php      # CLI script to create an admin account
│
├── api.php                   # Main API entry point & router
└── README.md                 # Setup & API testing guide
```

---

## 1. How to Install and Start XAMPP

1. Download **XAMPP** for Windows from [https://www.apachefriends.org/](https://www.apachefriends.org/).
2. Run the installer and install to the default directory (`C:\xampp`).
3. Open **XAMPP Control Panel** from the Start Menu.

## 2. How to Start Apache and MySQL

1. In **XAMPP Control Panel**, click **Start** next to **Apache**.
2. Click **Start** next to **MySQL**.
3. Wait until both modules show a green status and display their port numbers (typically `80, 443` for Apache and `3306` for MySQL).

## 3. How to Create / Import the Database Using phpMyAdmin

1. Open your browser and go to: `http://localhost/phpmyadmin`
2. Click the **Import** tab in the top navigation bar.
3. Click **Choose File** and select `database/schema.sql` from this project folder.
4. Scroll down and click **Import** (or **Go**).
5. Verify that the `gym_membership` database appears in the left sidebar with all 7 tables:
   - `admin_users`
   - `members`
   - `membership_plans`
   - `memberships`
   - `workout_slots`
   - `bookings`
   - `payments`

## 4. How to Configure the Database Connection

Open `config/database.php` in Visual Studio Code and verify the database constants match your XAMPP MySQL setup:

```php
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'gym_membership');
define('DB_USER', 'root');
define('DB_PASS', ''); // Default XAMPP MySQL password is empty
define('DB_CHARSET', 'utf8mb4');
```

## 5. How to Create the Admin Account

Open a terminal in Visual Studio Code inside the project folder and run:

```powershell
C:\xampp\php\php.exe scripts/create_admin.php
```

Or pass arguments directly:

```powershell
C:\xampp\php\php.exe scripts/create_admin.php admin admin@gym.com Admin@123 "Gym Administrator"
```

This securely hashes the password using `password_hash()` and inserts the admin into `admin_users`.

## 6. How to Run the PHP Backend

You can run the backend in **either** of two ways:

### Option A: Using XAMPP Apache (Recommended)
1. Copy or place the `Gym-Membership-and-Slot-Registration` folder inside `C:\xampp\htdocs\`.
2. Your base API URL will be:
   `http://localhost/Gym-Membership-and-Slot-Registration/api.php`

### Option B: Using PHP Built-in Server (From Any Folder)
Run this in the VS Code terminal inside the project directory:

```powershell
C:\xampp\php\php.exe -S localhost:8000
```

Your base API URL will be:
`http://localhost:8000/api.php`

---

## 7. How to Test Each API Using Postman or Thunder Client

1. Open **Postman** or the **Thunder Client** extension in Visual Studio Code.
2. **Important (Sessions / Cookies):**
   - All endpoints except `admin_login` (and the root `api.php` health check) require an authenticated admin session.
   - First send a `POST` request to `admin_login`.
   - Postman and Thunder Client automatically store the `PHPSESSID` cookie returned by the login response and send it with subsequent requests.
3. For `POST` and `PUT` requests, set the **Body** type to **raw -> JSON** (or `Content-Type: application/json`).

---

## 8. Expected API URLs, Requests, and Responses

> Base URL below uses `http://localhost:8000/api.php` (replace with `http://localhost/Gym-Membership-and-Slot-Registration/api.php` if using XAMPP `htdocs`).

### A. Admin Management

#### 1. Admin Login
- **URL:** `POST http://localhost:8000/api.php?action=admin_login`
- **Request Body:**
```json
{
  "username": "admin",
  "password": "Admin@123"
}
```
- **Response (`200 OK`):**
```json
{
  "success": true,
  "message": "Admin logged in successfully.",
  "data": {
    "admin": {
      "id": 1,
      "username": "admin",
      "email": "admin@gym.com",
      "full_name": "Gym Administrator"
    }
  }
}
```

#### 2. Check Admin Authentication Status
- **URL:** `GET http://localhost:8000/api.php?action=admin_status`
- **Response (`200 OK`):**
```json
{
  "success": true,
  "message": "Admin is authenticated.",
  "data": {
    "admin": {
      "id": 1,
      "username": "admin",
      "email": "admin@gym.com",
      "full_name": "Gym Administrator",
      "logged_in_at": "2026-12-10 16:50:00"
    }
  }
}
```

#### 3. Admin Logout
- **URL:** `POST http://localhost:8000/api.php?action=admin_logout`
- **Response (`200 OK`):**
```json
{
  "success": true,
  "message": "Admin logged out successfully."
}
```

---

### B. Member Management

#### 1. Register New Member
- **URL:** `POST http://localhost:8000/api.php?action=register_member`
- **Request Body:**
```json
{
  "full_name": "Rahul Sharma",
  "email": "rahul@example.com",
  "phone": "+91-9876543210",
  "address": "123 MG Road, Bengaluru"
}
```
- **Response (`201 Created`):**
```json
{
  "success": true,
  "message": "Member registered successfully.",
  "data": {
    "id": 1,
    "full_name": "Rahul Sharma",
    "email": "rahul@example.com",
    "phone": "+91-9876543210",
    "address": "123 MG Road, Bengaluru"
  }
}
```

#### 2. Retrieve All Member Records (Optional Search)
- **URL:** `GET http://localhost:8000/api.php?action=list_members`
- **Optional Filter:** `GET http://localhost:8000/api.php?action=list_members&search=rahul`

#### 3. View Single Member Details
- **URL:** `GET http://localhost:8000/api.php?action=get_member&id=1`

#### 4. Update Member Details
- **URL:** `PUT http://localhost:8000/api.php?action=update_member&id=1`
- **Request Body:**
```json
{
  "full_name": "Rahul K. Sharma",
  "phone": "+91-9876543210",
  "address": "456 Residency Road, Bengaluru"
}
```

---

### C. Membership Management

#### 1. Create Membership Plan
- **URL:** `POST http://localhost:8000/api.php?action=create_plan`
- **Request Body:**
```json
{
  "plan_name": "Monthly Standard",
  "description": "Full gym access for 30 days",
  "duration_days": 30,
  "price": 1500.00
}
```

#### 2. View Membership Plans
- **URL:** `GET http://localhost:8000/api.php?action=list_plans`

#### 3. Assign Membership Plan to Member
- **URL:** `POST http://localhost:8000/api.php?action=assign_membership`
- **Request Body:**
```json
{
  "member_id": 1,
  "plan_id": 1,
  "start_date": "2026-12-10"
}
```
- **Response (`201 Created`):**
```json
{
  "success": true,
  "message": "Membership assigned successfully.",
  "data": {
    "id": 1,
    "member_id": 1,
    "plan_id": 1,
    "start_date": "2026-12-10",
    "expiry_date": "2027-01-08",
    "status": "active",
    "member_name": "Rahul K. Sharma",
    "plan_name": "Monthly Standard"
  }
}
```

#### 4. View Memberships (Start & Expiry Dates)
- **URL:** `GET http://localhost:8000/api.php?action=list_memberships`

#### 5. Check Member's Membership Status
- **URL:** `GET http://localhost:8000/api.php?action=check_membership_status&member_id=1`

---

### D. Workout Slot Management

#### 1. Create Workout Slot
- **URL:** `POST http://localhost:8000/api.php?action=create_slot`
- **Request Body:**
```json
{
  "slot_name": "Morning Strength",
  "description": "Morning weight training session",
  "start_time": "06:00",
  "end_time": "07:00",
  "max_capacity": 15
}
```

#### 2. View Available Workout Slots (With Capacity)
- **URL:** `GET http://localhost:8000/api.php?action=list_slots&date=2026-12-11`

#### 3. Update Maximum Slot Capacity
- **URL:** `PUT http://localhost:8000/api.php?action=update_slot_capacity`
- **Request Body:**
```json
{
  "slot_id": 1,
  "max_capacity": 20
}
```

---

### E. Slot Booking Management

#### 1. Book Workout Slot
> Checks active membership, prevents duplicate bookings, and prevents booking when slot is full inside a database transaction.
- **URL:** `POST http://localhost:8000/api.php?action=book_slot`
- **Request Body:**
```json
{
  "member_id": 1,
  "slot_id": 1,
  "booking_date": "2026-12-11"
}
```

#### 2. View Bookings
- **URL:** `GET http://localhost:8000/api.php?action=list_bookings`
- **Optional Filters:** `&member_id=1`, `&slot_id=1`, `&booking_date=2026-12-11`, `&status=confirmed`

#### 3. Cancel Booking
- **URL:** `POST http://localhost:8000/api.php?action=cancel_booking`
- **Request Body:**
```json
{
  "booking_id": 1
}
```

---

### F. Payment Management

#### 1. Record Payment
- **URL:** `POST http://localhost:8000/api.php?action=record_payment`
- **Request Body:**
```json
{
  "member_id": 1,
  "membership_id": 1,
  "amount": 1500.00,
  "payment_method": "upi",
  "payment_status": "completed",
  "transaction_reference": "UPI-99887766",
  "notes": "Paid for Monthly Standard plan"
}
```

#### 2. View Payment Records
- **URL:** `GET http://localhost:8000/api.php?action=list_payments`

#### 3. Update Payment Status
- **URL:** `PUT http://localhost:8000/api.php?action=update_payment_status`
- **Request Body:**
```json
{
  "payment_id": 1,
  "payment_status": "refunded"
}
```

---

### G. Reports

- **Membership Report:** `GET http://localhost:8000/api.php?action=report_memberships`
- **Booking Report:** `GET http://localhost:8000/api.php?action=report_bookings`
- **Payment Report:** `GET http://localhost:8000/api.php?action=report_payments`
