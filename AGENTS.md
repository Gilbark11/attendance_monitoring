# AGENTS.md - Development Guidelines for OJT Attendance Monitoring System

This file provides guidance for AI agents and developers working on this codebase.

## Project Overview

**OJT Attendance Monitoring System** - A PHP/MySQL web application for tracking student attendance with random QR-code time-in/time-out flows, leave management, holidays/scheduling, in-app notifications, reports, and optional email reminders.

- **Stack**: PHP 8+, MySQL 5.7+/MariaDB, Bootstrap 5.3, HTML5-QRCode, Chart.js, Inter, vanilla JavaScript
- **Architecture**: Page-based modular PHP application with separate admin, student, and API areas under `modules/`
- **Database**: 9 tables (`users`, `qr_codes`, `attendance`, `system_settings`, `activity_logs`, `leave_requests`, `holidays`, `announcements`, `notifications`)
- **Attendance statuses**: `present`, `absent`, `incomplete`, `late`, `early_leave`, `excused`
- **Location**: GPS/geofencing has been removed. Do not reintroduce GPS, Leaflet geofence configuration, or location requirements without an explicit product decision.

## Code Style & Conventions

### PHP

- Follow the style of the neighboring file. Existing files generally do **not** declare `strict_types=1`; do not mass-migrate typing in unrelated changes.
- Use PSR-12-inspired formatting, clear naming, and small helper functions in `config/app.php` where appropriate.
- Use **prepared statements for ALL database queries** through the PDO singleton.
- Wrap fallible operations in try/catch where the surrounding pattern does so; log technical details with `error_log()` and show user-safe messages.
- **Security first**: sanitize input, escape output, validate CSRF tokens on forms, and enforce role checks on every protected page/API.

### Database

- Use **snake_case** for table and column names.
- Use foreign keys with `ON DELETE CASCADE` or `SET NULL` as appropriate.
- Add indexes for frequently queried/filtered columns (for example student, date, status, role, notification user/read state).
- `sql/schema.sql` is the tracked fresh-install schema. `config/database.php` is local configuration and is gitignored; start from `config/database.example.php`.
- For existing installations, provide and apply an incremental migration separately. Do not assume rerunning the full fresh-install schema is a safe upgrade path.

### Frontend

- Prefer Bootstrap 5.3 utility classes and existing Slate Indigo design tokens over page-specific CSS.
- Define theme values with CSS custom properties in `:root` and `[data-theme="..."]` blocks in `assets/css/style.css`.
- Use vanilla JavaScript where practical; no jQuery. Login-only animation assets may follow the existing `login.php` pattern.
- Use event delegation for dynamic controls such as theme options, dropdowns, and notification actions.
- Keep the design mobile-first and responsive.

### File Organization

```text
index.php, login.php, logout.php, change_password.php
notifications.php                  # Full notifications page
setup_db.php                       # CLI-only database setup
mark_absent.php                    # CLI-only nightly auto-absent job
check_missed_attendance.php        # CLI-only missed-attendance email job
fix_passwords.php                  # CLI-only password utility
admin/index.php, student/index.php # Clean role entry points

config/
├── app.php                        # Constants, helpers, RBAC, settings, notifications
├── database.php                   # Local PDO singleton (gitignored)
├── database.example.php           # Tracked database configuration template
└── email.php                      # Email/SMTP settings and templates

includes/
├── navbar.php                     # Sidebar/topbar, badges, notification bell, theme switcher
├── footer.php                     # Footer and global JS/theme bootstrap
├── mailer.php                     # Mail helpers
└── notifications.php              # Notification helpers

modules/
├── admin/        # Admin-only pages (RBAC enforced)
├── student/      # Student-only pages (RBAC enforced)
└── api/          # JSON/AJAX endpoints

assets/
├── css/style.css # Slate Indigo design system
└── js/           # login.js, password.js

sql/schema.sql    # Fresh-install schema and seed data
uploads/leaves/   # Protected leave proof uploads (uploaded files are gitignored)
```

## Key Patterns

### Authentication & Authorization

Include the application bootstrap and enforce the role at the top of protected pages:

```php
require_once __DIR__ . '/../../config/app.php';
requireRole('admin');   // or requireRole('student')
```

In `config/app.php`:

- `requireLogin()` redirects unauthenticated users to login.
- `requireRole($role)` logs unauthorized attempts and redirects to `unauthorized.php` when the role does not match.
- `hasRole($role)` returns a boolean for conditional UI/logic.
- `getCurrentUser()` returns the active current user.

Passwords use `password_hash()` with bcrypt cost 10. Students with `password_changed = 0` are forced through the password-change flow.

### Database Access

```php
$db = getDB();
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
```

Never interpolate user input into SQL. Use joins to avoid N+1 queries and add `LIMIT` clauses for paginated lists.

### CSRF Protection

```php
<input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= generateCSRFToken() ?>">

if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
    $error = 'Invalid request.';
}
```

### Settings

Use the helpers in `config/app.php`:

```php
$value = getSetting('ojt_weekdays', '1,2,3,4,5');
setSetting('auto_absent_enabled', '1', 'Enable nightly auto-absent marking (0/1)', $userId);
```

Important keys include attendance windows, `qr_code_expiry_hours`, `session_timeout`, `default_required_hours`, `ojt_weekdays`, `auto_absent_enabled`, and the `email_*` settings. Email is disabled by default (`email_enabled = 0`).

### QR Attendance

- Admins generate separate time-in and time-out QR codes.
- Students use camera scanning (`Html5QrcodeScanner`) or manual entry on `modules/student/attendance.php`.
- Submissions go to `/modules/api/attendance.php`.
- Validate QR type, active state, expiry, ownership/session, and duplicate time-in/time-out state server-side.
- Time windows are **classification only**: outside-window actions are not blocked; they produce `late` or `early_leave` status as applicable.
- Official rendered hours count only completed sessions where both `time_in` and `time_out` are recorded. Open-session elapsed time may be displayed as in-progress time, but must not be added to official totals.
- Camera use requires a secure context (`localhost` or HTTPS).

### Scheduling, Holidays, and Auto-Absent Marking

- `getScheduledWeekdays()` reads the `ojt_weekdays` setting (ISO numbers: 1 = Monday through 7 = Sunday).
- `isScheduledDay($date)` checks a date against that setting.
- The `holidays` table records dates excluded from the OJT schedule.
- `mark_absent.php` is CLI-only. With no argument it processes yesterday; an optional `YYYY-MM-DD` argument selects another date.
- Auto-absent marking must remain idempotent, skip disabled/non-scheduled/holiday dates, create `excused` instead of `absent` for approved leave, and avoid overwriting attended time-in/time-out rows.
- Keep browser access to CLI jobs blocked in `.htaccess` and by the PHP SAPI guard.

### Leave and Proof Uploads

- Students submit requests through `modules/student/leave.php`; admins review them in `modules/admin/leave_requests.php`.
- Prevent overlapping pending/approved requests for the same student.
- Validate proof uploads (currently JPG/JPEG/PNG/PDF, max 2 MB) using extension and MIME checks (`finfo`), store them under randomized names in `uploads/leaves/`, and never expose them as direct public files.
- Serve proofs only through `modules/admin/download_proof.php` after admin authorization and path-containment checks (`basename()` / `realpath()`).
- On approval, create or update attendance rows to `excused` only when the day has no recorded time-in/time-out. Preserve attended days.

### Notifications and Announcements

- Use `createNotification($userId, $type, $title, $message, $link = null)` from `config/app.php`; it logs failures and does not throw.
- Store notification links as application-relative paths such as `modules/student/leave.php`; frontend code prepends `BASE_URL`.
- Validate notification redirects against a strict relative-module pattern before redirecting.
- Announcement broadcasts create one notification per eligible active student.
- The JSON API is `modules/api/notifications.php`; the full page is root-level `notifications.php`. Keep navbar bell/dropdown behavior consistent with the `.notif-*` styles.

### Theme System

Supported themes are exactly:

- `indigo` — default Slate Indigo (`--primary-color: #4f46e5`)
- `emerald` — light emerald accent (`#059669`)
- `dark` — token-based dark mode

Rules:

- Allowlist these three values in both `includes/footer.php` and the login-page bootstrap. Unknown/legacy stored values fall back to `indigo`.
- Persist the authenticated-app choice with `localStorage.setItem('theme', ...)`, apply it with `document.documentElement.setAttribute('data-theme', theme)`, and ensure login works before authentication.
- Include `--primary-rgb` with every primary-color token set because shadows/translucent states depend on it.
- Layout: at `min-width: 992px`, a fixed `--sidebar-width: 260px` sidebar is shown and `.main-content`/`.footer` are offset. Below that breakpoint, use the top bar and off-canvas navigation.
- Test navbar/sidebar, cards, buttons, tables, forms, modals, calendar states, notifications, and login in all three themes.

### API Endpoints

1. Create the endpoint under `modules/api/`.
2. Send `header('Content-Type: application/json');` for JSON responses.
3. Enforce authentication/role and ownership rules server-side. In particular, students must not be able to query another student's attendance status by supplying a different `student_id`.
4. Validate and sanitize all input; use prepared statements; return consistent JSON errors.
5. Call the endpoint with `fetch()` and handle loading/error states in the UI.

### Email

- Email helpers live in `config/email.php`, with higher-level mail integration under `includes/`.
- Settings are stored under `email_enabled`, sender fields, and `email_smtp_*` keys.
- Keep email disabled unless the deployment has real SMTP credentials configured.
- Use `modules/api/email_test.php` / the settings-page test action to verify delivery instead of assuming credentials work.

## Security Checklist for Changes

- [ ] All SQL uses prepared statements
- [ ] User input is sanitized/validated and output escaped
- [ ] CSRF token present and validated on every form/action
- [ ] Role and ownership checks on every page and API endpoint
- [ ] Passwords hashed with `password_hash()` (bcrypt, cost 10)
- [ ] Session timeout and secure cookie settings reviewed for the deployment environment
- [ ] Sensitive actions logged with `logActivity()`
- [ ] File uploads validated by size, extension, and MIME; stored safely; downloads authorized
- [ ] CLI-only scripts remain inaccessible from the browser
- [ ] Error messages do not leak credentials, paths, SQL, or system details
- [ ] No local secrets committed (`config/database.php`, SMTP passwords, uploaded proofs)

## Testing Before Commit

Run syntax checks on changed PHP files (and a full pass before a release):

```bash
php -l config/app.php
php -l modules/admin/dashboard.php
# Full check on Unix-like shells:
find . -name "*.php" -exec php -l {} \;
```

On Windows PowerShell, check changed files individually or loop over `Get-ChildItem -Recurse -Filter *.php`.

Manual verification:

1. Login/logout as admin (`ADMIN001`) and student (`2023-0001`) using a test database/environment.
2. Confirm forced password change for a newly seeded student.
3. Switch among **Indigo, Emerald, and Dark**; refresh and confirm persistence.
4. Generate QR codes and complete camera/manual time-in/time-out flows.
5. Verify duplicate actions are rejected and late/early classifications are correct.
6. Verify calendar, hours, reports, and CSV exports.
7. Submit/review a leave request, including proof upload/download and excused-day handling.
8. Exercise holidays/schedule settings and auto-absent marking against disposable test dates/data.
9. Verify announcements and notification list/read/mark-all flows.
10. Check responsive layouts on mobile and desktop widths.

> Do not run `setup_db.php`, password-reset utilities, or attendance-mutating CLI jobs against a real database without explicit authorization. Prefer disposable seed data and clean up test records afterward.

## Common Tasks

### Add New Admin Page

1. Create `modules/admin/new_page.php`.
2. Start with the app bootstrap and `requireRole('admin')`.
3. Add the link in `includes/navbar.php` (and mobile/off-canvas navigation where applicable).
4. Follow existing CRUD, CSRF, pagination, and prepared-statement patterns.

### Add New Student Page

1. Create `modules/student/new_page.php`.
2. Start with the app bootstrap and `requireRole('student')`.
3. Add the link in `includes/navbar.php`.
4. Scope all queries to the current student unless the user is an admin.

### Add API Endpoint

See **API Endpoints** above. Always enforce server-side authorization; frontend hiding is not security.

### Add or Change a Database Setting

1. Use `getSetting()` / `setSetting()` rather than ad-hoc queries in pages.
2. Add the seed/default to `sql/schema.sql` for fresh installs.
3. Apply an incremental migration to existing databases.
4. Document the key in `README.md` and `CHANGELOG.md` when behavior changes.

### Add a Database Migration

1. Update `sql/schema.sql` for fresh installs.
2. Write/apply a separate incremental SQL migration for existing installations.
3. Document the change in `CHANGELOG.md`.
4. Consider backward compatibility and test rollback where practical.

### Modify an Existing Theme

1. Update the relevant tokens in `assets/css/style.css`.
2. Keep `--primary-rgb` synchronized with `--primary-color`.
3. Verify dark-mode overrides for components you touch.

### Add a New Theme (only with explicit product approval)

1. Add a `[data-theme="name"]` block in `assets/css/style.css` with `--primary-rgb`.
2. Add the option in `includes/navbar.php`.
3. Add the value to the allowlist in **both** `includes/footer.php` and `login.php`.
4. Test all components (sidebar/topbar, cards, buttons, tables, forms, modals, calendar, notifications, login) in the new theme and confirm the other themes still work.

## File Headers

Match the neighboring file style. Most app pages follow this pattern:

```php
<?php
/**
 * Page Description
 * OJT Attendance Monitoring System
 */
require_once __DIR__ . '/../../config/app.php';
requireRole('admin'); // or requireRole('student'), when applicable
```

CLI-only scripts must retain their `php_sapi_name() !== 'cli'` guard and should not be linked from web pages.

## Git Workflow

```bash
# Feature branch (or the repository's current integration branch)
git checkout -b feature/description

# Commit with a clear message
git commit -m "Add feature: brief description"

# Push and open a PR
git push origin feature/description
```

- Inspect `git status` and `git diff` before committing.
- Stage only intended files; never commit `config/database.php`, uploaded proof files, logs, or real credentials.
- Keep documentation (`README.md`, `CHANGELOG.md`, this file) aligned with behavior changes.

## Performance Considerations

- Use `LIMIT` with pagination.
- Index foreign keys and frequently filtered columns.
- Avoid N+1 queries (use JOINs or aggregate queries).
- Keep dashboard queries aggregated in SQL where practical.
- Cache static assets (CSS/JS) appropriately.
- Minimize session data size.

## Debugging

- Check `logs/error.log` for PHP errors.
- Check browser console/network tab for JS/API errors.
- Check MySQL slow-query/error logs for database issues.
- Use `error_log()` for server-side diagnostics; avoid leaving `var_dump()` output in committed code.

## Deployment/configuration notes

- `BASE_URL` and session-cookie settings are defined in `config/app.php` and must be adjusted for the real scheme/host/path in production.
- Serve the app over HTTPS anywhere camera scanning is needed by real devices (or use `localhost` for local testing).
- Schedule `mark_absent.php` nightly (for example around 23:30) and `check_missed_attendance.php` according to the email-reminder policy.
- Back up the database and `uploads/leaves/` together.

---

**Repository**: https://github.com/Gilbark11/attendance_monitoring
**Main Branch**: `main`
**License**: Educational use
