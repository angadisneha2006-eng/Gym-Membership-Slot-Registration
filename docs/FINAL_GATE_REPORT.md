# Final Gate Evidence & RCA Report

**Project:** Gym Membership and Slot Registration System  
**Theme 1:** Rule-Checked Records Register  
**Repositories:**
- Backend & Database: `https://github.com/angadisneha2006-eng/Gym-Membership-Slot-Registration`
- Frontend UI: `https://github.com/angadisneha2006-eng/gym-frontend`

---

## A1. RCA (Root Cause Analysis) Report for Major Defects

| Defect ID | Symptom | Investigation | Root Cause | Fix & Verification |
| :--- | :--- | :--- | :--- | :--- |
| **DEF-01** | XAMPP MySQL failed to start (`Error: MySQL shutdown unexpectedly`) and `mysql.exe` returned `ERROR 2002`. | Checked `C:\xampp\mysql\data\mysql_error.log`; found `InnoDB: Page [...] log sequence number 401042 is in the future! Current system log sequence number 394585.` | Abrupt MySQL shutdown left `ibdata1` and InnoDB redo log files out of sync. | Backed up `mysql\data` to `data_old`, restored clean data directory from `mysql\backup`, restarted MySQL, and re-imported `database/schema.sql` (`9 queries executed`). |
| **DEF-02** | Browser showed `ERR_CONNECTION_REFUSED` on `http://localhost:8000` and `404` on `/`. | Checked PHP server binding and project root; Windows resolved `localhost` to IPv6 `::1` while PHP listened on IPv4 `127.0.0.1`, and no `index.html` existed initially. | IPv4/IPv6 loopback mismatch on Windows + hitting `/` instead of `/api.php`. | Started PHP server explicitly on `127.0.0.1:8000` (`php -S 127.0.0.1:8000`), verified `127.0.0.1:8000/api.php` (`200 OK`), and added `index.html` for `/`. |
| **DEF-03** | Calling `api.php?action=admin_login` in Chrome returned `405 Method not allowed. Expected: POST.` | Inspected `api.php` (`requireMethod($method, ['POST'])`); Chrome address bar always sends `GET`. | `GET` request sent to a `POST`-only endpoint without a JSON payload. | Sent `POST` with JSON body via Thunder Client (`200 OK`, `PHPSESSID` cookie set) and wired `fetch()` `POST` in `assets/app.js`. |
| **DEF-04** | Login screen displayed `Invalid username/email or password.` when entering `angadisneha2006@gmail.com`. | Queried `admin_users` table in `gym_membership`; only `id=1, username='admin', email='admin@gym.com'` existed. | Attempted login with an email not provisioned in `admin_users`. | Logged in with the provisioned admin account (`admin` / `Admin@123`) created via `scripts/create_admin.php` (`200 OK`). |

---

## A2. Regression Test Results After Fixes

- **PHP Syntax Verification (`php -l`):** All 12 `.php` files (`api.php`, `config/database.php`, `includes/auth.php`, `includes/helpers.php`, `includes/handlers/*.php`, `scripts/create_admin.php`) passed with `No syntax errors detected`.
- **Database & Schema Verification:** Confirmed `gym_membership` exists in MySQL with all 7 InnoDB tables (`admin_users`, `members`, `membership_plans`, `memberships`, `workout_slots`, `bookings`, `payments`).
- **API & UI Endpoint Verification:** Confirmed `http://127.0.0.1:8000/` (`200 OK`), `http://127.0.0.1:8000/api.php` (`200 OK`), and `admin_login` in Thunder Client (`200 OK` with `PHPSESSID` cookie).
- **Test Case Suite:** Documented 100 test cases (`TC_001` – `TC_100`) in [TEST_CASES.md](TEST_CASES.md) and [Gym_Membership_Test_Cases.xlsx](../Gym_Membership_Test_Cases.xlsx).

---

## A3. Integrated End-to-End Workflow Validated Across All Three Engines

1. **Engine 1 (UI — `index.html` / `assets/app.js`)** -> Admin logs in -> registers member -> creates plan -> assigns membership -> creates workout slot -> books slot -> records payment -> views reports.
2. **Engine 2 (Logic — `api.php` / `includes/handlers/*.php`)** -> Validates session (`requireAdminAuth()`), validates inputs, runs `book_slot` inside a PDO transaction with `FOR UPDATE` row locking.
3. **Engine 3 (Database — MySQL `gym_membership`)** -> Persists records across all 7 tables and enforces `PRIMARY KEY`, `FOREIGN KEY`, `UNIQUE`, and `ENUM` constraints.

---

## A4. Final KPI Results Compared Against Targets

| KPI | Target | Final Result | Status |
| :--- | :--- | :--- | :--- |
| **Database Tables & Relations** | 7 normalized InnoDB tables with FKs | 7 tables created & verified in `gym_membership` | Achieved |
| **Backend API Coverage** | Full CRUD + Reports for all 7 modules | 33 actions routed in `api.php` (`php -l` 0 errors) | Achieved |
| **Security & Password Hashing** | No plain-text passwords; prepared statements | `password_hash()` / `password_verify()`, PHP sessions, PDO `ATTR_EMULATE_PREPARES => false` | Achieved |
| **Overbooking & Duplicate Prevention** | 0 overbooked slots / 0 duplicate bookings | Transaction + `SELECT ... FOR UPDATE` + duplicate check in `bookings.php` | Achieved |

---

## A5. Technical Report & Final Integration Map

- **Architecture & Integration Map v2:** [GATE_2_ARCHITECTURE.md](GATE_2_ARCHITECTURE.md)
- **Setup & API Documentation:** [README.md](../README.md)
- **Frontend Repository:** `https://github.com/angadisneha2006-eng/gym-frontend`
- **Backend & Database Repository:** `https://github.com/angadisneha2006-eng/Gym-Membership-Slot-Registration`

---

## B1. Rule-Change Test (Parameter Edited in Data, Zero Code Change)

- **Parameter Tested:** `workout_slots.max_capacity` (stored as data in MySQL `workout_slots` table, not hardcoded in PHP).
- **Test Action:** Changed `max_capacity` for a workout slot from `15` to `1` via `update_slot` / `update_slot_capacity` (no PHP code modified).
- **Observed Behavior:**
  - Booking #1 for that slot and date succeeded (`201 Created`, `1 / 1`, `0 left`).
  - Booking #2 for a different active member on the same slot and date was immediately blocked (`409 Conflict`: `"This workout slot is full for <date> (capacity: 1)."`).
  - Updating `max_capacity` to `2` in data immediately allowed Booking #2 to succeed without touching any PHP file.
