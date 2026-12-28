# Gate 2 — Architecture & Interface Design

**Project:** Gym Membership and Slot Registration System  
**Theme 1:** Rule-Checked Records Register  
**Repositories:**
- Backend & Database: `https://github.com/angadisneha2006-eng/Gym-Membership-Slot-Registration`
- Frontend UI: `https://github.com/angadisneha2006-eng/gym-frontend`

---

## A1. System Architecture — Three Engines with Boundaries and Responsibilities

The system is separated into three clear engines so presentation, business rules, and data storage remain independent:

```mermaid
flowchart LR
    E1["Engine 1: Presentation / UI Engine\n(index.html, assets/style.css, assets/app.js)\n- Admin Login & Dashboard Tabs\n- Form Input & Table Rendering\n- Sends JSON via fetch()"]
    E2["Engine 2: Logic & Rule Engine\n(api.php, includes/auth.php, includes/helpers.php, includes/handlers/*.php)\n- Session Auth & Method Routing\n- Input Validation & Error Codes\n- Membership, Capacity & Duplicate Rules\n- Database Transactions (PDO)"]
    E3["Engine 3: Data & Persistence Engine\n(config/database.php, database/schema.sql - MySQL)\n- 7 InnoDB Tables\n- Primary Keys, Foreign Keys, UNIQUE\n- Row Locking (FOR UPDATE)"]

    E1 -->|"HTTP + JSON + PHPSESSID Cookie"| E2
    E2 -->|"JSON Response (200/201/4xx/5xx)"| E1
    E2 -->|"PDO Prepared Statements"| E3
    E3 -->|"Result Rows / Constraints"| E2
```

| Engine | Files | Boundaries & Responsibilities |
| :--- | :--- | :--- |
| **Engine 1: Presentation / UI** | `index.html`, `assets/style.css`, `assets/app.js` | Renders forms and tables; performs basic HTML5 input checks (`required`, `type="email"`, `min`); never touches MySQL directly. |
| **Engine 2: Logic & Rule Engine** | `api.php`, `includes/auth.php`, `includes/helpers.php`, `includes/handlers/*.php` | Authenticates admin sessions; validates formats; enforces business rules (active membership, slot capacity, no duplicates); wraps bookings in transactions. |
| **Engine 3: Data & Persistence** | `config/database.php`, `database/schema.sql` | Stores all records in `gym_membership` (MySQL InnoDB); enforces structural integrity (`PRIMARY KEY`, `FOREIGN KEY`, `UNIQUE`, `ENUM`). |

---

## A2. Data Model / ER Diagram with Keys, Relationships & Constraints

```mermaid
erDiagram
    ADMIN_USERS {
        int id PK
        varchar username UK
        varchar email UK
        varchar password_hash
        varchar full_name
    }
    MEMBERS {
        int id PK
        varchar full_name
        varchar email UK
        varchar phone UK
        text address
    }
    MEMBERSHIP_PLANS {
        int id PK
        varchar plan_name UK
        text description
        int duration_days
        decimal price
        tinyint is_active
    }
    MEMBERSHIPS {
        int id PK
        int member_id FK
        int plan_id FK
        date start_date
        date expiry_date
        enum status
    }
    WORKOUT_SLOTS {
        int id PK
        varchar slot_name
        time start_time
        time end_time
        int max_capacity
        tinyint is_active
    }
    BOOKINGS {
        int id PK
        int member_id FK
        int slot_id FK
        date booking_date
        enum status
    }
    PAYMENTS {
        int id PK
        int member_id FK
        int membership_id FK
        decimal amount
        enum payment_method
        enum payment_status
        varchar transaction_reference
        datetime payment_date
    }

    MEMBERS ||--o{ MEMBERSHIPS : "has (CASCADE)"
    MEMBERSHIP_PLANS ||--o{ MEMBERSHIPS : "defines (RESTRICT)"
    MEMBERS ||--o{ BOOKINGS : "books (CASCADE)"
    WORKOUT_SLOTS ||--o{ BOOKINGS : "schedules (RESTRICT)"
    MEMBERS ||--o{ PAYMENTS : "pays (CASCADE)"
    MEMBERSHIPS ||--o{ PAYMENTS : "linked_to (SET NULL)"
```

**Key Constraints (`database/schema.sql`):**
- **Unique Keys:** `admin_users(username, email)`, `members(email, phone)`, `membership_plans(plan_name)`, `workout_slots(slot_name, start_time, end_time)`.
- **Foreign Key Actions:** `ON DELETE CASCADE` on member-owned records (`memberships`, `bookings`, `payments`); `ON DELETE RESTRICT` on `membership_plans` and `workout_slots` to protect historical records; `ON DELETE SET NULL` on `payments.membership_id`.
- **Enum Constraints:** `memberships.status` (`active`, `expired`, `cancelled`), `bookings.status` (`confirmed`, `cancelled`), `payments.payment_method` (`cash`, `card`, `upi`, `bank_transfer`), `payments.payment_status` (`pending`, `completed`, `failed`, `refunded`).

---

## A3. Interface Contract Between Engines

All communication between Engine 1 (Frontend) and Engine 2 (Backend) goes through `api.php?action=<name>` using JSON payloads and `PHPSESSID` session cookies.

| Action (`?action=`) | Method | Inputs (JSON / Query) | Success Output (`200`/`201`) | Error Cases |
| :--- | :--- | :--- | :--- | :--- |
| `admin_login` | `POST` | `{ username, password }` | `200` + `admin` object + `PHPSESSID` | `401` invalid credentials, `422` missing fields, `405` wrong method |
| `register_member` | `POST` | `{ full_name, email, phone, address }` | `201` + created `member` | `401` unauthenticated, `409` duplicate email/phone, `422` invalid email/phone |
| `assign_membership` | `POST` | `{ member_id, plan_id, start_date?, replace_active? }` | `201` + membership with `expiry_date` | `404` member/plan missing, `400` inactive plan, `409` active membership exists |
| `create_slot` | `POST` | `{ slot_name, start_time, end_time, max_capacity }` | `201` + created `slot` | `409` duplicate slot, `422` `end_time <= start_time` or `max_capacity <= 0` |
| `book_slot` | `POST` | `{ member_id, slot_id, booking_date }` | `201` + confirmed `booking` | `403` no active membership, `404` missing member/slot, `409` duplicate or slot full |
| `record_payment` | `POST` | `{ member_id, amount, membership_id?, payment_method?, payment_status? }` | `201` + payment record | `404` member/membership mismatch, `422` `amount <= 0` or invalid enum |
| `report_memberships` / `report_bookings` / `report_payments` | `GET` | Session cookie only | `200` + aggregated totals & breakdowns | `401` unauthenticated, `405` wrong method |

---

## A4. Algorithm / Workflow Design with Complexity Note

### Transactional Slot Booking Algorithm (`handleBookSlot` in `includes/handlers/bookings.php`)

```mermaid
flowchart TD
    A["Start: POST book_slot (member_id, slot_id, booking_date)"] --> B["Validate inputs & requireAdminAuth()"]
    B --> C["BEGIN TRANSACTION"]
    C --> D{"Member exists?"}
    D -- No --> R1["ROLLBACK -> 404"]
    D -- Yes --> E["Sync past-due memberships to 'expired'"]
    E --> F{"Active membership covers booking_date?"}
    F -- No --> R2["ROLLBACK -> 403"]
    F -- Yes --> G["SELECT slot ... FOR UPDATE (row lock)"]
    G --> H{"Slot exists & is_active = 1?"}
    H -- No --> R3["ROLLBACK -> 400/404"]
    H -- Yes --> I{"Duplicate confirmed booking exists?"}
    I -- Yes --> R4["ROLLBACK -> 409"]
    I -- No --> J{"COUNT(confirmed) < max_capacity?"}
    J -- No --> R5["ROLLBACK -> 409 Slot Full"]
    J -- Yes --> K["INSERT booking (status='confirmed') -> COMMIT -> 201"]
```

**Complexity Note:**
- **Time Complexity:** **$O(1)$** per booking check using primary-key lookups (`members.id`, `workout_slots.id`) and indexed range/count queries (`idx_memberships_status_expiry`, `idx_bookings_slot_date_status`).
- **Space Complexity:** **$O(1)$** memory per request (only single-row fetches and one integer count).
- **Concurrency Safety:** `SELECT ... FOR UPDATE` locks the target `workout_slots` row inside the transaction so simultaneous requests cannot exceed `max_capacity`.

---

## A5. Integration Map v2 (Real Files & Diagram Elements)

| Architecture Element | Real Repository File(s) | Key Symbols / Tables |
| :--- | :--- | :--- |
| **UI Entry & Forms** | `index.html`, `assets/style.css` (`gym-frontend` repo) | `#login-form`, `#member-form`, `#plan-form`, `#assign-form`, `#slot-form`, `#booking-form`, `#payment-form` |
| **UI API Client** | `assets/app.js` (`gym-frontend` repo) | `apiRequest()`, `loadMembers()`, `loadPlans()`, `loadMemberships()`, `loadSlots()`, `loadBookings()`, `loadPayments()`, `loadReports()` |
| **API Router** | `api.php` | `switch ($action)`, `requireMethod()`, `PDOException` handler |
| **Auth & Validation** | `includes/auth.php`, `includes/helpers.php` | `authenticateAdmin()`, `requireAdminAuth()`, `validateRequiredFields()`, `isValidEmail()`, `isValidPhone()`, `isValidDate()` |
| **Business Handlers** | `includes/handlers/*.php` (`admin.php`, `members.php`, `memberships.php`, `slots.php`, `bookings.php`, `payments.php`, `reports.php`) | `handleRegisterMember()`, `handleAssignMembership()`, `handleBookSlot()`, `handleRecordPayment()`, `handleMembershipReport()` |
| **DB Connection** | `config/database.php` | `getDatabaseConnection()` (`new PDO(...)`) |
| **DB Schema** | `database/schema.sql` | `admin_users`, `members`, `membership_plans`, `memberships`, `workout_slots`, `bookings`, `payments` |
| **Admin CLI Setup** | `scripts/create_admin.php` | `password_hash(..., PASSWORD_DEFAULT)` |

---

## B1. Rule Parameters Designed as Data in Tables (With Validity Period)

Instead of hardcoding gym rules as constants in PHP code, rule parameters and validity windows are stored as **data in MySQL tables** (`database/schema.sql`):

1. **`membership_plans` table (Plan Rule Parameters):**
   - Stores `duration_days`, `price`, and `is_active` as editable rows. Admins can create or update plan durations and prices via `create_plan` / `update_plan` without changing PHP code.
2. **`memberships` table (Validity Period):**
   - Stores `start_date`, `expiry_date`, and `status` (`active`, `expired`, `cancelled`) per member. Booking eligibility is checked dynamically against `[start_date, expiry_date]` and `CURDATE()`.
3. **`workout_slots` table (Slot Capacity & Time Window Parameters):**
   - Stores `start_time`, `end_time`, `max_capacity`, and `is_active` as database columns, updatable via `update_slot` / `update_slot_capacity`.

---

## B2. Rule Enforcement Matrix (Form, Logic Layer, Database)

| Rule | Form Layer (`index.html` / `app.js`) | Logic Layer (`includes/*.php`) | Database Layer (`database/schema.sql`) |
| :--- | :--- | :--- | :--- |
| **Admin Authentication Required** | Login screen blocks dashboard until `admin_status` passes | `requireAdminAuth()` in `includes/auth.php` checks `$_SESSION['admin_id']` (`401`) | `admin_users` stores `password_hash` (`NOT NULL`) |
| **Unique Member Email & Phone** | `type="email"` & `required` attributes | `handleRegisterMember()` & `handleUpdateMember()` check existing email/phone (`409`) | `UNIQUE KEY uq_member_email`, `UNIQUE KEY uq_member_phone` |
| **Valid Plan Duration & Price** | `min="1"` on days, `min="0"` on price | `handleCreatePlan()` / `handleUpdatePlan()` validate positive int & non-negative float (`422`) | `INT UNSIGNED` for `duration_days`, `DECIMAL(10,2)` for `price` |
| **Active Membership Required to Book** | Member selector in booking form | `handleBookSlot()` syncs expired plans and checks `status='active'` & `start_date <= booking_date <= expiry_date` (`403`) | `memberships` (`start_date`, `expiry_date`, `status` ENUM) + `idx_memberships_status_expiry` |
| **No Duplicate Slot Booking** | Toast displays conflict error | `handleBookSlot()` checks existing `status='confirmed'` for `(member_id, slot_id, booking_date)` (`409`) | `idx_bookings_slot_date_status` index on `(slot_id, booking_date, status)` |
| **Slot Capacity Limit (`max_capacity`)** | Shows remaining seats (`remaining_capacity`) | `handleBookSlot()` locks slot row (`FOR UPDATE`) in a transaction and checks `bookedCount < max_capacity` (`409`) | `workout_slots.max_capacity` (`INT UNSIGNED`) + InnoDB row locking |
| **Valid Payment Amount, Method & Status** | `min="1"` & `<select>` options | `handleRecordPayment()` / `handleUpdatePayment()` validate `amount > 0` and allowed `ENUM` arrays (`422`) | `DECIMAL(10,2)` + `ENUM` constraints on `payment_method` & `payment_status` |
