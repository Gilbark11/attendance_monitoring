# Changelog

All notable changes to the OJT Attendance Monitoring System will be documented in this file.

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

## [Unreleased]

### Planned
- Email notifications for attendance alerts
- REST API with token authentication
- Multi-language support
- Attendance analytics charts
- Bulk student import (CSV)
- Offline PWA support
- Biometric attendance option