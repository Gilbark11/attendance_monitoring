# Changelog

All notable changes to the OJT Attendance Monitoring System will be documented in this file.

## [Unreleased]

### Planned
- REST API with token authentication
- Multi-language support
- Offline PWA support
- Biometric attendance option
- Additional Tier 2/Tier 3 automation and analytics

## [1.1.1] - 2026-12-16

### Added
- **Admin Settings page** with four tabs: Attendance (windows, QR expiry, weekdays, auto-absent, timezone), Email (SMTP config, test email, missed attendance reminders), Security (password policy, login attempts, lockout), Maintenance (manual auto-absent run, database stats)
- **PDF export for reports** — printable HTML output for Summary, Daily, and Hours reports with "Print / Save as PDF" button
- **Collapsible sidebar** with toggle button, localStorage persistence (72px collapsed / 260px expanded)
- **Auto-generate Student ID** — sequential format (e.g., 2023-0001, 2023-0002) based on latest existing ID for current year
- **Student list sorting** — newest Student ID first (descending)
- **Leave rejection modal** — required rejection note in a popup modal instead of inline input
- **AES-256 encryption** for stored SMTP passwords using `ENCRYPTION_KEY` and `ENCRYPTION_IV` constants

### Changed
- Students list now orders by `student_id DESC` so newest accounts appear at top
- Leave request overlap check now includes `rejected` status to prevent resubmission loops
- Reject button in leave requests opens a modal with required note field
- Updated encryption constants in config/app.php

### Fixed
- Email settings now use correct database keys matching config/email.php
- Settings page encrypts SMTP password before storage, decrypts for masked display

## [1.1.0] - 2026-12-16

### Added

- **Leave/excuse management** with student submissions, optional JPG/JPEG/PNG/PDF proof uploads (2 MB limit), protected admin proof downloads, approval/rejection review, and automatic creation of `excused` attendance days for approved ranges.
- **Holidays and OJT schedule settings**, including configurable scheduled weekdays and exclusion of holidays from scheduling and auto-absent marking.
- **Nightly auto-absent marking** through the CLI-only `mark_absent.php` job. It defaults to yesterday, supports an optional date argument, is idempotent, respects approved leave, and creates notifications for newly marked absences.
- **In-app notification system** with a notification bell/dropdown, full notifications page, read/mark-all actions, announcement broadcasts, and leave-decision notifications.
- **Admin announcements** for broadcasting messages to active students.
- **Dashboard analytics** with Chart.js attendance trend/status charts and an hours leaderboard.
- **Admin activity-log viewer** with search, filters, pagination, and CSV export.
- **Bulk student CSV import** with a downloadable sample template and per-row error/skip reporting.
- **Optional email notifications** with SMTP settings, a settings-page test email, and the CLI-only missed-attendance reminder job. Email remains disabled by default.
- **In-progress elapsed-hours display** for a student's currently open time-in session on the dashboard and hours pages.

### Changed

- Removed GPS geofencing and Leaflet-based location configuration in favor of the random QR-code attendance workflow.
- Made attendance time windows flexible: students can record time-in/time-out outside expected windows, while the resulting status records `late` or `early_leave` when applicable.
- Official progress and rendered-hours calculations now consistently count completed sessions (`present`, `late`, and `early_leave` with both times recorded); incomplete open sessions are shown separately as in-progress elapsed time.
- Redesigned the interface around the Slate Indigo theme system, with Indigo as the default, Emerald as an alternate light theme, token-based Dark mode, Inter typography, a fixed desktop sidebar, and a mobile top bar/off-canvas navigation.
- Enhanced the login page with a split hero/panel layout, feature and workflow highlights, live-count presentation, loading state, responsive mobile banner, and cache-busted CSS/JS assets.
- Kept retired legacy theme values harmless by falling back to Indigo when an unsupported theme is stored.

### Fixed

- Fixed an IDOR vulnerability in the attendance-status API by forcing students to query only their own records; only admins may request another student's status.
- Fixed eight broken internal links missing the `modules/` path prefix.
- Fixed report SQL aliases and report-tab rendering so daily/summary data and expected column names display correctly.
- Fixed administrator statistics so qualifying late and early-leave completed sessions are included correctly.
- Hardened direct web access to CLI/setup/maintenance scripts and related `.htaccess` protections.

### Database

- Added `leave_requests`, `holidays`, `announcements`, and `notifications` tables.
- Added `excused` to the attendance status enum.
- Added `ojt_weekdays` and `auto_absent_enabled` system settings.
- The current schema contains nine tables: `users`, `qr_codes`, `attendance`, `system_settings`, `activity_logs`, `leave_requests`, `holidays`, `announcements`, and `notifications`.

### Security

- Leave proof uploads use extension/MIME/size validation and randomized stored filenames.
- Proof files are stored outside direct URL access and served only to authorized admins through `download_proof.php` with path-containment checks.
- CLI-only database setup and scheduled jobs are blocked from browser access.

## [1.0.0] - 2024-12-15

### Added

- **Complete OJT Attendance Monitoring System** with admin and student portals
- **Role-Based Access Control (RBAC)** - Admin and Student roles with strict separation
- **QR Code Attendance System** - Camera-based scanning with HTML5-QRCode library
- **Geofencing** - GPS location verification using Haversine formula with interactive Leaflet map
- **Theme System** - 9 color themes + Dark Mode with full system coverage and localStorage persistence
- **Student Management** - Full CRUD with modals (add, edit, view, deactivate, reset password, delete)
- **Attendance Monitoring** - Real-time tracking with time_in/time_out, status calculation, GPS coords
- **Reports Module** - 4 report types (Summary, Daily, Hours, Individual) with CSV export
- **System Settings** - Configurable time windows, QR expiry, session timeout, default hours
- **Calendar View** - Monthly attendance calendar with color-coded status badges
- **Hours Tracking** - Progress bars, monthly breakdown, session history, remaining hours calculator
- **Password Management** - bcrypt hashing, forced first-login change, strength meter
- **Activity Logging** - Audit trail for all user actions
- **CSRF Protection** - Token validation on all forms
- **Responsive Design** - Bootstrap 5, works on mobile/tablet/desktop

### Admin Features

- Dashboard with real-time statistics cards
- Student CRUD with search, filter, pagination
- Attendance records with advanced filtering
- QR code generation (1-50 at once), preview, print
- Interactive geofence map with location testing
- 4 report types with CSV export
- System configuration panel

### Student Features

- Personal dashboard with progress tracking
- Camera-based QR scanner with manual fallback
- GPS-verified attendance recording
- Monthly calendar with status indicators
- Hours progress and session history

### Security

- Password hashing with bcrypt (cost 10)
- Prepared statements throughout
- CSRF tokens on all forms
- Session timeout and regeneration
- Input sanitization and validation
- Role-based middleware protection

### Technical

- PHP 8+ with PDO MySQL
- Bootstrap 5.3 for UI
- Chart.js ready for future charts
- HTML5-QRCode for camera scanning
- Leaflet.js for geofence mapping
- CSS custom properties for theming
- Modular architecture with clean separation

### Database

- 6 tables: users, attendance, qr_codes, geofence_settings, system_settings, activity_logs
- Foreign key constraints and indexes
- Sample data included (1 admin, 5 students)

### Default Credentials

- Admin: ADMIN001 / admin123
- Students: 2023-0001 to 2023-0005 / student123
