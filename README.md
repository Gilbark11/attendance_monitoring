# OJT Attendance Monitoring System

A PHP/MySQL web application for monitoring On-the-Job Training (OJT) attendance with QR-code time-in/time-out, role-based admin and student portals, leave management, notifications, scheduled auto-absent marking, reports, and a responsive Slate Indigo interface.

## Features

### Admin portal

- **Dashboard** — Student, attendance, completion, and rendered-hours statistics; Chart.js attendance trend/status charts; hours leaderboard.
- **Student management** — Add, edit, view, activate/deactivate, reset passwords, and delete students when deletion is permitted.
- **Bulk import** — Import students from CSV with a downloadable sample file and per-row validation results.
- **QR codes** — Generate time-in and time-out codes, configure expiry, activate/deactivate codes, and view, print, or download them.
- **Attendance monitoring** — Search/filter attendance records by student, date range, and status; pagination and CSV export.
- **Leave review** — Review pending leave/excuse requests, inspect uploaded proof files through the protected download controller, and approve or reject requests.
- **Holidays & schedule** — Maintain holidays/suspensions, configurable OJT weekdays, and the nightly auto-absent setting.
- **Announcements** — Broadcast announcements to active students as in-app notifications.
- **Activity logs** — Search, filter, paginate, and export the audit trail.
- **Reports** — Summary, daily, hours, and individual-student reports with CSV export.
- **Settings** — Attendance windows, default required hours, QR expiry, session timeout, admin password, and optional email/SMTP configuration with a test-email action.

### Student portal

- **Dashboard** — Required/completed/remaining hours, progress, today's status, elapsed time for an open session, recent sessions, and available QR codes.
- **QR scanner** — Camera scanning with HTML5-QRCode or manual code entry. No GPS or location permission is required.
- **Calendar** — Monthly attendance view for present, absent, incomplete, late, early-leave, excused, and holiday states.
- **Hours** — Completed-session totals, monthly breakdown, session history, and remaining-hours calculation. An open session's elapsed time is displayed for convenience, but official progress counts completed sessions only.
- **Leave requests** — Submit dated leave/excuse requests with an optional supporting proof file and track review status.
- **Notifications** — Notification bell, dropdown, and full notifications page for announcements, leave decisions, and auto-absent notices.

### Attendance rules

- Admins post separate time-in and time-out QR codes.
- A QR code must match the expected action, be active, and be unexpired; duplicate time-in/time-out actions are rejected.
- Camera access requires a secure context: `localhost` or HTTPS.
- Configurable time windows classify sessions as `late` or `early_leave`; they do not block time-in or time-out.
- Official rendered hours are counted only when both `time_in` and `time_out` are present.
- Attendance statuses are `present`, `absent`, `incomplete`, `late`, `early_leave`, and `excused`.

### Leave workflow

1. A student submits a leave range, reason/category, and—when proof is available—a JPG, JPEG, PNG, or PDF file up to 2 MB.
2. Overlapping pending or approved requests for the same student are blocked.
3. An admin approves or rejects the request.
4. Approval creates `excused` attendance rows only for dates without recorded time-in/time-out, preserving days the student actually attended.
5. Proof files are stored under `uploads/leaves/` and are served only through `modules/admin/download_proof.php`; they are not directly web-accessible.

### Scheduling and auto-absent marking

- Scheduled OJT weekdays use ISO day numbers (`1` = Monday through `7` = Sunday) and default to Monday-Friday.
- Dates listed as holidays are excluded from the OJT schedule.
- The CLI job `mark_absent.php` marks the previous day by default. It accepts an optional `YYYY-MM-DD` argument, skips disabled/non-scheduled/holiday dates, creates an `absent` or approved-leave `excused` row, and sends an `absent_marked` notification when it creates an absence.
- `check_missed_attendance.php` is a CLI job for email reminders when email delivery is enabled.

## Requirements

- PHP 8.0+
- MySQL 5.7+ or MariaDB 10.3+
- Apache with `mod_rewrite` (XAMPP is suitable for local development)
- PHP extensions: PDO, PDO_MySQL, mbstring, json, fileinfo
- A modern browser with JavaScript, localStorage, and camera support for QR scanning

> For camera scanning outside `localhost`, serve the application over HTTPS.

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/Gilbark11/attendance_monitoring.git
cd attendance_monitoring
```

### 2. Configure the database connection

Copy the example configuration and edit the credentials for your environment:

```bash
cp config/database.example.php config/database.php
```

On Windows PowerShell:

```powershell
Copy-Item config/database.example.php config/database.php
```

`config/database.php` is intentionally ignored by Git. Do not commit real credentials.

### 3. Create and populate the database

**Option A — CLI setup script**

The setup script reads `sql/schema.sql` and must be run from the command line; browser access is intentionally denied:

```bash
php setup_db.php
```

> The script currently uses `localhost`, user `root`, and an empty password. Edit those values in `setup_db.php` first if your MySQL account differs.

**Option B — Import the schema**

Import `sql/schema.sql` with phpMyAdmin, or from a shell when you know your MySQL credentials:

```bash
mysql -u root -p < sql/schema.sql
```

The schema creates database `ojt_attendance` if needed, installs nine tables, inserts the default settings, and seeds one admin plus five sample students.

### 4. Configure the web server

For XAMPP/Apache:

- Start Apache and MySQL.
- Enable `mod_rewrite` in `httpd.conf`.
- Set `AllowOverride All` for the project directory.
- Point the virtual host/document root to the project, or serve it from `htdocs`.

The included `.htaccess` provides routing and denies direct web access to CLI-only/maintenance scripts.

For Linux deployments, ensure the web-server user can write to:

- `logs/`
- `uploads/leaves/`

Proof files themselves should not be directly downloadable from the web root.

### 5. Access the application

```text
http://localhost/attendance_monitoring/
```

Adjust the path to match your local virtual host.

## Default credentials

| Role | Username | Password |
|------|----------|----------|
| Admin | `ADMIN001` | `admin123` |
| Student | `2023-0001` | `student123` |
| Student | `2023-0002` | `student123` |
| Student | `2023-0003` | `student123` |
| Student | `2023-0004` | `student123` |
| Student | `2023-0005` | `student123` |

Change all default passwords immediately after installation. Students are forced to change their initial password at first login.

## Key URLs

| Page | URL |
|------|-----|
| Login | `/login.php` |
| Logout | `/logout.php` |
| Notifications | `/notifications.php` |
| Admin dashboard | `/modules/admin/dashboard.php` |
| Admin students | `/modules/admin/students.php` |
| Admin CSV import | `/modules/admin/import_students.php` |
| Admin attendance | `/modules/admin/attendance.php` |
| Admin QR codes | `/modules/admin/qr_codes.php` |
| Admin leave requests | `/modules/admin/leave_requests.php` |
| Admin holidays & schedule | `/modules/admin/holidays.php` |
| Admin announcements | `/modules/admin/announcements.php` |
| Admin activity logs | `/modules/admin/activity_logs.php` |
| Admin reports | `/modules/admin/reports.php` |
| Admin settings | `/modules/admin/settings.php` |
| Student dashboard | `/modules/student/dashboard.php` |
| Student scanner | `/modules/student/attendance.php` |
| Student calendar | `/modules/student/calendar.php` |
| Student hours | `/modules/student/hours.php` |
| Student leave | `/modules/student/leave.php` |

Clean entry points are also available at `/admin/` and `/student/`.

## QR workflow

1. An admin generates time-in and time-out QR codes and displays them at the relevant locations.
2. A student opens **Scan QR Code**, allows camera access, and scans the posted code—or enters the code manually.
3. The application validates the QR type, active state, expiry, and duplicate-action rules.
4. Time windows determine whether the completed status is `late`, `early_leave`, or `present`.
5. The student can review the result in the calendar and hours pages.

## Scheduled jobs

Run the nightly auto-absent job from the server shell or scheduler:

```bash
php mark_absent.php
php mark_absent.php 2026-12-15
```

Example Linux cron entry for 23:30:

```cron
30 23 * * * php /path/to/attendance_monitoring/mark_absent.php
```

Example Windows Task Scheduler program:

```text
C:\xampp\php\php.exe
C:\xampp\htdocs\attendance_monitoring\mark_absent.php
```

These scripts are CLI-only and are blocked for direct browser access.

## Reports

| Report | Description | Export |
|--------|-------------|--------|
| Summary | Per-student attendance and progress totals | CSV |
| Daily | Daily counts by attendance status | CSV |
| Hours | Rendered, required, remaining hours, and progress | CSV |
| Individual | Detailed history for one student | CSV |

Excused and holiday states are included in the relevant calendar, attendance, and reporting views.

## Database schema

The system uses nine tables:

| Table | Purpose |
|-------|---------|
| `users` | Administrators and students, roles, status, required hours, password-change state |
| `qr_codes` | Time-in/time-out codes, active state, and expiry |
| `attendance` | One record per student/date with time-in/out, QR references, rendered hours, and status |
| `system_settings` | Configurable application values |
| `activity_logs` | Audit trail for user activity |
| `leave_requests` | Student leave/excuse requests and review state |
| `holidays` | Holiday/suspension dates excluded from the OJT schedule |
| `announcements` | Admin announcements broadcast as notifications |
| `notifications` | Per-user in-app notifications and read state |

## Configuration

Main settings are stored in `system_settings` and managed in the admin UI where applicable:

| Key | Description | Default |
|-----|-------------|---------|
| `default_required_hours` | Default OJT hours for new students | `300` |
| `time_in_start` | Earliest expected time-in | `07:00:00` |
| `time_in_end` | Late threshold for time-in | `09:00:00` |
| `time_out_start` | Early-leave threshold for time-out | `16:00:00` |
| `time_out_end` | Latest expected time-out | `18:00:00` |
| `qr_code_expiry_hours` | QR validity period in hours | `24` |
| `session_timeout` | Session lifetime in seconds | `3600` |
| `ojt_weekdays` | Scheduled weekdays, ISO `1`–`7`, comma-separated | `1,2,3,4,5` |
| `auto_absent_enabled` | Enable nightly auto-absent marking | `1` |
| `email_enabled` | Enable email delivery | `0` |

Email is disabled by default. If needed, configure the SMTP sender/host/port/username/password/encryption in **System Settings** and use **Test Email** before relying on reminders.

## Theme system

The Slate Indigo design system provides three supported choices:

| Theme | Primary color | Notes |
|-------|---------------|-------|
| Indigo | `#4f46e5` | Default flagship theme |
| Emerald | `#059669` | Light emerald accent |
| Dark | `#818cf8` | Token-based dark mode |

- The choice persists in `localStorage` and works before login.
- Invalid or legacy stored values fall back to Indigo.
- At `992px` and above, navigation uses a fixed `260px` sidebar and the content is offset accordingly.
- On smaller screens, navigation uses a top bar and off-canvas menu.
- Inter is loaded for the interface typography.

## Security features

- Admin/student role separation with `requireRole()`
- bcrypt password hashing
- CSRF tokens on forms
- PDO prepared statements for database queries
- Session timeout and regeneration
- Output escaping and server-side validation
- Student-scoped attendance-status API checks to prevent students from querying other students' records
- Leave-proof MIME/size validation, randomized stored filenames, and protected downloads
- Activity logging
- CLI-only maintenance/job scripts and `.htaccess` protections

## Project structure

```text
attendance_monitoring/
├── admin/index.php               # Admin entry point
├── student/index.php             # Student entry point
├── index.php                     # Main entry point
├── login.php                     # Login page
├── logout.php                    # Session logout
├── change_password.php           # Forced/first-login password change
├── notifications.php             # Full notifications page
├── unauthorized.php              # 403 page
├── setup_db.php                  # CLI-only database setup
├── mark_absent.php               # CLI-only nightly auto-absent job
├── check_missed_attendance.php   # CLI-only missed-attendance email job
├── fix_passwords.php             # CLI-only password-hash utility
├── .htaccess                     # Routing and access protections
├── config/
│   ├── app.php                   # Core helpers, RBAC, settings, notifications
│   ├── database.example.php      # Database configuration template
│   ├── database.php              # Local PDO configuration (not tracked)
│   └── email.php                 # Email/SMTP helpers
├── includes/
│   ├── navbar.php                # Sidebar/topbar, badges, notification bell, themes
│   ├── footer.php                # Footer and global JavaScript
│   ├── mailer.php                # Mail delivery helpers
│   └── notifications.php         # Notification helpers
├── assets/
│   ├── css/style.css             # Slate Indigo design system
│   └── js/                       # Login and password utilities
├── modules/
│   ├── admin/
│   │   ├── dashboard.php         # Stats, charts, leaderboard
│   │   ├── students.php          # Student CRUD
│   │   ├── import_students.php   # CSV student import
│   │   ├── attendance.php        # Attendance monitoring/export
│   │   ├── qr_codes.php          # QR generation and management
│   │   ├── leave_requests.php    # Leave review
│   │   ├── download_proof.php    # Protected proof downloads
│   │   ├── holidays.php          # Holidays and OJT schedule
│   │   ├── announcements.php     # Broadcast announcements
│   │   ├── activity_logs.php     # Audit-log viewer/export
│   │   ├── reports.php           # Reports and CSV export
│   │   └── settings.php          # System/email configuration
│   ├── student/
│   │   ├── dashboard.php         # Progress and today's status
│   │   ├── attendance.php        # Camera/manual QR scanner
│   │   ├── calendar.php          # Monthly attendance calendar
│   │   ├── hours.php             # Hours and session history
│   │   └── leave.php             # Leave submission/status
│   └── api/
│       ├── attendance.php        # QR attendance endpoint
│       ├── check_attendance_status.php
│       ├── get_stats.php         # Dashboard statistics endpoint
│       ├── notifications.php     # Notification actions/list
│       └── email_test.php        # Settings test-email endpoint
├── sql/
│   └── schema.sql                # Complete schema and seed data
└── uploads/
    └── leaves/                   # Protected leave proof uploads (files not tracked)
```

## Testing checklist

- [ ] Admin login/logout and forced student password change
- [ ] Admin student CRUD and CSV import
- [ ] QR generation, camera scan, and manual code entry
- [ ] Time-in/time-out sequence and duplicate rejection
- [ ] Late/early-leave classification without blocking attendance
- [ ] Calendar and hours calculations, including an open session
- [ ] Leave submission, proof upload, approval, rejection, and excused-day creation
- [ ] Holiday/schedule settings and CLI auto-absent marking
- [ ] Announcements and notification read/mark-all flows
- [ ] Reports and CSV exports
- PHP syntax check for changed files, for example:

```bash
php -l config/app.php
php -l modules/admin/dashboard.php
```

## Browser support

Use a current Chromium-based browser, Firefox, Safari, or Edge with JavaScript enabled. Camera-based scanning requires browser camera permission and a secure context (`localhost` or HTTPS).

## License

Educational use. Free to use, modify, and distribute for educational purposes.

## Support

Open an issue at https://github.com/Gilbark11/attendance_monitoring/issues.
