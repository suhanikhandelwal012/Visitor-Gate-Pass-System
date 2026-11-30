# Visitor Gate Pass System (VGPS)

A complete, database-driven web application built for a **B.Tech Internet and Web Technology (IWT)** mini project using **HTML5, CSS3, JavaScript, PHP, and MySQL (XAMPP)**.

The Visitor Gate Pass System digitizes institutional visitor registration, host approval workflows, printable digital gate pass generation, and main-gate security check-in/check-out logging.

---

## Technology Stack

- **Frontend:** HTML5, Custom CSS3 (responsive layout + print stylesheet), Vanilla JavaScript (DOM events & client-side validation)
- **Backend:** PHP 8.x (`mysqli` with prepared statements, `password_hash()` / `password_verify()`, sessions, CSRF tokens, secure Remember Me cookies)
- **Database:** MySQL / MariaDB (`visitor_gate_pass_db`)
- **Local Server:** XAMPP (Apache + MySQL + phpMyAdmin)

---

## Project Folder Structure

```text
Visitor_Gate_Pass_System/
├── index.php                  # Public landing page
├── login.php                  # Role-based login with Remember Me cookie
├── register.php               # Employee self-registration (Employee role)
├── about.php                  # About the system & workflow
├── contact.php                # Contact Us form (stored in MySQL)
├── visitor_entry.php          # Visitor Entry Request form & status tracker
├── approvals.php              # Approval Management (Admin & Employee)
├── generate_pass.php          # Digital Gate Pass viewer & print sheet
├── visitor_log.php            # Security Visitor Entry/Exit Log
├── profile.php                # Profile & password update page
├── logout.php                 # Session & Remember Me cookie cleanup
├── install.php                # Automated database setup & seeder
├── admin/
│   ├── dashboard.php          # Administrator overview dashboard
│   ├── manage_users.php       # Full CRUD for system users
│   └── reports.php            # Filterable reports, CSV export & inquiries
├── employee/
│   └── dashboard.php          # Employee host dashboard
├── security/
│   └── dashboard.php          # Security gate verification & active visitors
├── config/
│   └── database.php           # MySQL connection & dynamic BASE_URL helper
├── includes/
│   ├── auth.php               # Sessions, RBAC, Remember Me authentication
│   ├── functions.php          # Validation, CSRF, escaping, formatting helpers
│   ├── header.php             # Shared HTML header (public & dashboard modes)
│   ├── footer.php             # Shared HTML footer
│   ├── navbar.php             # Public top navigation bar
│   └── sidebar.php            # Role-based dashboard sidebar
├── assets/
│   ├── css/style.css          # Institutional navy/teal theme & print styles
│   ├── js/script.js           # Client-side validation, modals, print trigger
│   └── images/
└── database/
    └── visitor_gate_pass_db.sql
```

---

## Database Schema (`visitor_gate_pass_db`)

1. **`users`** — Stores Administrators, Employees, and Security Personnel (`user_id`, `full_name`, `username`, `email`, `phone`, `password`, `department`, `role`, `is_active`, `must_change_password`, `created_at`).
2. **`visitors`** — Stores deduplicated visitor profiles (`visitor_id`, `full_name`, `phone`, `email`, `organization`, `identification_details`, `created_at`).
3. **`visit_requests`** — Stores visit requests linked to `visitors` and `users` (`request_id`, `reference_code`, `visitor_id`, `host_id`, `department`, `purpose`, `visit_date`, `expected_entry_time`, `expected_exit_time`, `number_of_visitors`, `status`, `created_at`).
4. **`approvals`** — Tracks approval/rejection decisions, approver identity, remarks, and timestamp (`approval_id`, `request_id`, `approver_id`, `decision`, `remarks`, `approved_at`).
5. **`visitor_logs`** — Maintains actual security check-in/check-out timestamps and visitor status (`log_id`, `request_id`, `security_id`, `actual_entry_time`, `actual_exit_time`, `visitor_status`, `created_at`).
6. **`gate_passes`** — Stores unique pass numbers (`VGP-...`) and statuses (`Approved`, `Used`, `Expired`, `Rejected`) for approved requests.
7. **`contact_messages`** — Stores Contact Us form submissions.
8. **`remember_tokens`** — Stores hashed selector/validator tokens for secure "Remember Me" functionality (no plaintext passwords in cookies).

---

## Setup & Installation Instructions (XAMPP)

1. **Place the Project in XAMPP `htdocs`:**
   Copy (or move) the `Visitor_Gate_Pass_System` folder into:
   ```text
   C:\xampp\htdocs\Visitor_Gate_Pass_System
   ```

2. **Start Apache and MySQL:**
   Open the **XAMPP Control Panel** and click **Start** for both **Apache** and **MySQL**.

3. **Create & Populate the Database (Choose Either Method):**
   - **Option A — Automated Installer (Recommended):**
     Open your browser and visit:
     `http://localhost/Visitor_Gate_Pass_System/install.php`
     Click **Run Database Setup**.
   - **Option B — phpMyAdmin Import:**
     1. Open `http://localhost/phpmyadmin/`
     2. Click **Import** in the top navigation bar.
     3. Choose `database/visitor_gate_pass_db.sql` and click **Import** (or **Go**).

4. **Launch the Application:**
   Open your browser and visit:
   `http://localhost/Visitor_Gate_Pass_System/`

---

## Sample Login Credentials

| Role | Email | Username | Default Password |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin@vgps.edu` | `admin` | `Admin@123` |
| **Employee** | `employee@vgps.edu` | `employee` | `Employee@123` |
| **Employee 2** | `priya@vgps.edu` | `priya` | `Employee@123` |
| **Security Personnel** | `security@vgps.edu` | `security` | `Security@123` |

> **Security Note:** Default Administrator and Security accounts have `must_change_password = 1` enabled and will display a prompt on first login to change their default password via **My Profile & Password** (`profile.php`).

---

## Key Functionalities Implemented

- **Common Pages:** Home (`index.php`), Login (`login.php`), Employee Registration (`register.php`), About Us (`about.php`), Contact Us (`contact.php`), Logout (`logout.php`).
- **Visitor Entry (`visitor_entry.php`):** Validated visitor request submission, unique `REQ-...` reference code generation, visitor profile deduplication, and reference status tracker.
- **Approvals (`approvals.php`):** Role-scoped pending/approved/rejected tabs, full visitor inspection modal, remarks, automatic gate pass creation on approval, and strict prevention of passes for unapproved requests.
- **Digital Gate Pass (`generate_pass.php`):** Printable gate pass displaying organization name, unique `VGP-...` pass number, visitor & host details, schedule, pass status (`Approved`, `Used`, `Expired`, `Rejected`), and `window.print()` integration.
- **Visitor Log (`visitor_log.php`):** Security check-in/check-out with duplicate prevention, live occupancy metrics, and SQL search/filter by name, pass number, date, and status.
- **CRUD & Security:** Prepared MySQLi statements across all queries, `password_hash()`/`password_verify()`, CSRF tokens on POST forms, XSS escaping, HTTP 403 role enforcement, and secure selector/validator Remember Me cookies.
