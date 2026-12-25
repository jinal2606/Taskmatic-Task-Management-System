
# Taskmatic — Task Management System

Taskmatic is a modern PHP 8+ and MySQL task management system with role-separated **Admin** and **Employee** workspaces. It is built for clean local deployment on XAMPP and includes task tracking, attendance management, reporting, in-app notifications, SMTP email notifications, and OTP-based password recovery.

---

## Features

- **Role-Based Workspaces:** Separate Admin and Employee portals with strict session and ownership enforcement.
- **Secure Authentication:** `password_hash()` / `password_verify()` with automatic rehashing, session ID regeneration, HttpOnly/SameSite cookies, POST-only logout, and session-bound CSRF protection on every state-changing form.
- **One-Time Admin Setup:** Locked `setup_admin.php` flow (guarded by a MySQL named lock) that becomes unavailable once the first Admin account exists.
- **Employee & Credential Management:**
  - Create, search, edit, and delete employee records.
  - Generates unique 14-character cryptographically random starter passwords (`must_change_password = 1`).
  - Stores only password hashes in MySQL.
  - Admin-only credential display and downloadable CSV export (`admin/download-credentials.php`) backed by `.htaccess`-protected `storage/` with CSV formula-injection neutralization and `no-store` headers.
- **Task Management:** Create, assign, reassign, filter, search, and paginate tasks with priorities (`Low`, `Medium`, `High`, `Urgent`), statuses (`Pending`, `In Progress`, `Completed`), progress tracking (`0–100%`), deadlines, remarks, and full activity logs.
- **Dynamic Dashboards:** Real-time database-calculated KPIs — Employees, All Tasks, Pending, In Progress, Completed, Overall Task Completion bar, Recent Tasks, and Recent Activity.
- **Attendance Tracking:** Daily Employee check-in/check-out with duplicate prevention (DB unique constraint), automatic late detection (after `09:30`), working-time calculation, personal history, and Admin management with filter preservation.
- **Reports (Printable):**
  - Employee-wise Task Summary
  - Completed Tasks Report
  - Pending & Open Tasks Report
  - Attendance Report (`Present`, `Late`, `Half Day`, working hours)
  - Quick month selector **and** custom `from` / `to` date-range filtering
- **Notifications:** In-app notifications for task assignments, updates, progress/completions, deadline reminders (48-hour window with dedupe keys), and account security events.
- **Email & OTP Password Recovery:** Bundled PHPMailer (`7.0.2`) for SMTP task notices and 6-digit email OTP password reset (hashed OTPs, expiry, cooldown, IP/account rate limiting, attempt cap, and single-use reset tokens). Delivery failures are reported honestly rather than faked.
- **Responsive UI:** Bootstrap 5.3, Bootstrap Icons, DM Sans & Manrope fonts, mobile sidebar drawer, and print-friendly reports.

> **Note:** Bootstrap, Bootstrap Icons, jQuery, and Google Fonts load from public CDNs and require internet access unless replaced with local assets.

---

## Technologies Used

- **Backend:** PHP 8.0+ (`pdo_mysql`, `openssl`, `mbstring`)
- **Database:** MySQL / MariaDB (InnoDB, `utf8mb4`, PDO with `EMULATE_PREPARES = false`)
- **Frontend:** HTML5, CSS3, Bootstrap 5.3, JavaScript, jQuery 3.7
- **Email:** Bundled PHPMailer (`mail/PHPMailer/`) over SMTP

---

## Folder Structure

```text
taskmatic_new1/
├── admin/                      # Admin dashboard, employees, CSV download, tasks, attendance, reports, admins, profile
├── employee/                   # Employee dashboard, assigned tasks, attendance, notifications, profile, password change
├── assets/
│   ├── css/app.css             # Shared responsive & print stylesheet
│   └── js/app.js               # Confirmation prompts, progress slider output, print & mobile drawer
├── classes/
│   ├── TaskmaticService.php    # Core business logic (auth, employees, tasks, attendance, notifications, logs)
│   └── TaskmaticMailer.php     # PHPMailer SMTP wrapper
├── config/
│   └── config.php              # Loads .env and exposes application constants
├── database/
│   ├── .htaccess               # Blocks web access to CLI scripts
│   └── seed_demo.php           # Optional idempotent CLI-only demo data seeder
├── includes/                   # Bootstrap, layout, and shared page handlers
├── mail/PHPMailer/             # Bundled PHPMailer 7.0.2
├── storage/
│   ├── .htaccess               # Blocks public web access to generated credential CSVs
│   └── .gitkeep
├── tests/
│   └── smoke.php               # Database-backed integration smoke test
├── .env.example                # Safe environment variable template (no real secrets)
├── .gitignore                  # Excludes .env, local configs, CSVs, uploads, logs, and storage artifacts
├── .htaccess                   # Blocks direct web access to secrets, SQL, CSV, logs, and internal folders
├── index.php                   # Sign-in page
├── setup_admin.php             # One-time initial Admin setup page
├── logout.php                  # POST-only CSRF-protected logout
├── forgot-password.php         # OTP request
├── verify-otp.php              # OTP verification
├── reset-password.php          # Single-use password reset
├── taskmatic_database.sql      # Fresh schema-only SQL for taskmatic_rebuilt
└── README.md
```

---

## Installation (XAMPP)

1. Place this project folder inside `C:\xampp\htdocs\taskmatic_new1` (or your preferred `htdocs` folder name).
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Copy `.env.example` to `.env` in the project root:
   ```powershell
   Copy-Item .env.example .env
   ```
4. Edit `.env` if your local MySQL host, port, username, or password differs from the default (`127.0.0.1:3306`, `root`, empty password).

---

## Database Setup

1. Open phpMyAdmin at `http://localhost/phpmyadmin`.
2. Go to **Import**, select `taskmatic_database.sql`, and import it.
   - This creates the `taskmatic_rebuilt` database and all 8 InnoDB tables with foreign keys (`users`, `admins`, `employees`, `tasks`, `attendance`, `notifications`, `task_activity_logs`, `password_reset_otps`).
   - It contains **schema only** — no default passwords, users, or sample data.
3. Confirm `.env` has `DB_NAME=taskmatic_rebuilt`.

---

## Creating the Initial Admin Account

1. After importing the schema, open:
   ```text
   http://localhost/taskmatic_new1/setup_admin.php
   ```
2. Create the initial Administrator (minimum 12-character password).
3. Once created, `setup_admin.php` automatically redirects to the sign-in page (`index.php`), and the sign-in page does not display a setup link.

---

## Safe Demo Data Setup (Optional)

To populate the database with realistic sample data (without modifying existing Admin accounts or sending real emails), run the **CLI-only** seeder from PowerShell:

```powershell
C:\xampp\php\php.exe database\seed_demo.php
```

This idempotently creates:
- **8 demo employees** across IT, HR, Marketing, Finance, Development, QA, Design, and Operations (using RFC 2606 `@taskmatic-demo.example` addresses).
- Unique random temporary passwords stored **only as hashes** in MySQL with `must_change_password = 1`.
- **16 realistic tasks** spanning all priorities (`Low`, `Medium`, `High`, `Urgent`) and statuses (`Pending`, `In Progress`, `Completed`).
- **7 days of attendance records** (no duplicate employee/date rows).
- **Notifications** and **task activity logs** linked to real actor and task IDs.
- A protected credentials CSV at `storage/demo_employee_credentials.csv` (ignored by Git and blocked by `.htaccess`), downloadable **only by an authenticated Admin** from **Admin → Employees**.

> **Security tip:** Delete `storage/demo_employee_credentials.csv` via the **Delete CSV** button in **Admin → Employees** once you have saved the starter passwords. Never commit generated CSV files or `.env`.

To intentionally regenerate starter passwords for existing demo employees:
```powershell
C:\xampp\php\php.exe database\seed_demo.php --reset-demo-passwords
```

---

## SMTP Configuration (Email Alerts & OTP Recovery)

Set real SMTP credentials in your local `.env` file (never commit them):

```dotenv
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_SECURE=tls
SMTP_USER=your-address@gmail.com
SMTP_PASS=your-16-character-app-password
SMTP_FROM_EMAIL=your-address@gmail.com
SMTP_FROM_NAME=Taskmatic Notifications
```

- Use `SMTP_PORT=587` with `SMTP_SECURE=tls` (STARTTLS), or `SMTP_PORT=465` with `SMTP_SECURE=ssl` (implicit TLS).
- Leave SMTP values blank to keep external email disabled while using all in-app notifications.

---

## Verification & Testing

Run the integration smoke test (creates temporary `@example.test` records and cleans them up automatically):

```powershell
C:\xampp\php\php.exe tests\smoke.php
```

Lint all application PHP files:

```powershell
Get-ChildItem -Recurse -Filter *.php | Where-Object { $_.FullName -notmatch '\\mail\\PHPMailer\\' } | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
```

---

## Security Checklist

- `.env`, `config/local.php`, `*.csv`, `storage/*`, `uploads/*`, logs, and backups are excluded via `.gitignore`.
- No hardcoded database passwords, SMTP credentials, or real user emails are shipped in source code.
- `.htaccess` rules block web access to `.env`, `.env.example`, `.sql`, `.csv`, `.log`, `storage/`, `database/`, and `tests/`.
- For production deployment, enable HTTPS, use a dedicated least-privilege MySQL user, set `display_errors = Off`, configure a production SMTP provider, and remove any demo accounts/data.

---

## License

Provided for educational and internal project demonstration use. PHPMailer is bundled under its original license in `mail/PHPMailer/LICENSE`.

# Taskmatic-Task-Management-System
A web-based Task Management System built with PHP, MySQL, HTML, CSS, JavaScript, and Bootstrap. Features include Admin and Employee dashboards, task assignment, attendance tracking, employee management, role-based authentication, email OTP recovery, notifications, and reports.

