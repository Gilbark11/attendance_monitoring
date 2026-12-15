# OJT Attendance Monitoring System

A complete, production-ready web-based attendance monitoring system for On-the-Job Training (OJT) students featuring QR code scanning, GPS geofencing, role-based access control, theme customization, and comprehensive reporting.

## 🚀 Features Overview

### 👨‍💼 Admin Features
| Module | Description |
|--------|-------------|
| **Dashboard** | Real-time statistics: total students, active students, present today, completed sessions, total rendered hours, incomplete students, completion rate |
| **Student Management** | Full CRUD: add, edit, view, deactivate/activate, reset passwords, delete (if no attendance) |
| **Attendance Monitoring** | View all records with search, date range, status, student filters; pagination; CSV export |
| **QR Code Management** | Generate time-in/time-out QR codes (1-50 at once), configurable expiry, view/print/download QR codes, activate/deactivate |
| **Geofence Configuration** | Interactive Leaflet map to set coordinates, radius (10-5000m), multiple geofences, activate/deactivate, location testing |
| **Reports** | 4 report types: Summary, Daily, Hours, Individual Student; all with CSV export |
| **System Settings** | Attendance time windows, default required hours, QR expiry, session timeout, admin password change |
| **Theme Customization** | 9 color themes + Dark Mode, persists across sessions, applies to entire system |

### 🎓 Student Features
| Module | Description |
|--------|-------------|
| **Dashboard** | Progress cards (required/completed/remaining hours), progress bar, today's attendance status, quick actions, recent sessions, available QR codes |
| **QR Code Scanner** | Camera-based scanning (HTML5-QRCode), manual entry fallback, GPS verification, real-time feedback, time window validation |
| **Attendance Calendar** | Monthly calendar view with color-coded status badges (present/incomplete/absent/late/early leave), tooltips with time details |
| **Hours Tracking** | Overall progress, monthly breakdown, session history, average hours/session, remaining hours calculator |
| **Password Management** | Forced change on first login, secure password update with strength meter |

### 🔒 Security Features
- **Role-Based Access Control (RBAC)** - Admin/Student separation with middleware
- **Password Hashing** - bcrypt with cost 10
- **CSRF Protection** - Token validation on all forms
- **SQL Injection Prevention** - PDO prepared statements throughout
- **Session Management** - Configurable timeout, secure cookies, regeneration on login
- **Input Validation & Sanitization** - Server-side and client-side
- **Geofencing** - Haversine formula GPS verification
- **QR Code Validation** - Type checking, expiry, active status, duplicate prevention
- **Activity Logging** - Audit trail for all actions
- **XSS Protection** - Output escaping, CSP-ready

### 🎨 Theme System
- **9 Color Themes**: Blue (default), Green, Purple, Red, Orange, Teal, Indigo, Pink
- **Dark Mode** - Full dark theme support
- **Persistent** - Saved to localStorage, survives refresh/logout
- **System-wide** - Applies to navbar, cards, buttons, tables, forms, modals, login page
- **Accessible** - Color contrast maintained

## 📋 Requirements
- **PHP** 8.0+
- **MySQL** 5.7+ / MariaDB 10.3+
- **Web Server** Apache/Nginx with mod_rewrite
- **SSL Certificate** (required for production GPS)
- **Extensions** PDO, PDO_MySQL, mbstring, json

## 📦 Installation

### 1. Clone Repository
```bash
git clone https://github.com/Gilbark11/attendance_monitoring.git
cd attendance_monitoring
```

### 2. Database Setup
```bash
# Option A: Run setup script (creates DB, tables, sample data)
# Visit in browser: http://localhost/attendance_monitoring/setup_db.php

# Option B: Manual import via phpMyAdmin/CLI
mysql -u root -p < sql/schema.sql
```

### 3. Configure Database
Edit `config/database.php`:
```php
$host = 'localhost';
$dbname = 'ojt_attendance';
$username = 'root';
$password = '';  // Set your password
```

### 4. Web Server Configuration
**Apache** (XAMPP/WAMP):
- Enable `mod_rewrite` in `httpd.conf`
- Set `AllowOverride All` for project directory
- DocumentRoot points to project folder

**Nginx**:
```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

### 5. Permissions
```bash
chmod 755 logs/
chmod 644 config/database.php
```

### 6. Access
```
http://localhost/attendance_monitoring/
```

## 🔐 Default Credentials
| Role | Username | Password |
|------|----------|----------|
| Admin | `ADMIN001` | `admin123` |
| Student | `2023-0001` | `student123` |
| Student | `2023-0002` | `student123` |
| Student | `2023-0003` | `student123` |
| Student | `2023-0004` | `student123` |
| Student | `2023-0005` | `student123` |

> ⚠️ **Change all default passwords immediately after first login!**

## 🌐 Key URLs
| Page | URL |
|------|-----|
| Login | `/login.php` |
| Logout | `/logout.php` |
| Admin Dashboard | `/modules/admin/dashboard.php` |
| Student Dashboard | `/modules/student/dashboard.php` |
| Admin Students | `/modules/admin/students.php` |
| Admin Attendance | `/modules/admin/attendance.php` |
| Admin QR Codes | `/modules/admin/qr_codes.php` |
| Admin Geofence | `/modules/admin/geofence.php` |
| Admin Reports | `/modules/admin/reports.php` |
| Admin Settings | `/modules/admin/settings.php` |
| Student Scanner | `/modules/student/attendance.php` |
| Student Calendar | `/modules/student/calendar.php` |
| Student Hours | `/modules/student/hours.php` |

## 📱 QR Code Workflow

### Admin Setup
1. Login as Admin → **QR Codes** → Generate Time In + Time Out codes
2. Click **"View Full QR"** → Print/Download
3. Display at entrance (Time In) and exit (Time Out)

### Student Usage
1. Login → **Scan QR Code** page
2. Click **"Start Scanner"** → Allow Camera + Location
3. Scan Time In QR → Success toast
4. Later: Scan Time Out QR
5. View records in **Calendar** or **Hours**

### System Validation
- QR type matches (time_in/time_out)
- QR not expired, active
- GPS within geofence radius
- Within allowed time windows
- No duplicate time_in/time_out

## 🗺️ Geofence Setup
1. Admin → **Geofence** page
2. Click map or **"My Location"** for coordinates
3. Set radius (10-5000 meters)
4. Click **"Activate"**
5. Test with **"Test Location"** button

## ⏰ Time Windows (Configurable)
| Action | Default | Setting Key |
|--------|---------|-------------|
| Earliest Time In | 07:00 AM | `time_in_start` |
| Latest Time In (Late) | 09:00 AM | `time_in_end` |
| Earliest Time Out | 04:00 PM | `time_out_start` |
| Latest Time Out | 06:00 PM | `time_out_end` |

## 📊 Reports & Export
| Report | Description | Export |
|--------|-------------|--------|
| **Summary** | Per-student stats (days, hours, progress) | ✅ CSV |
| **Daily** | Daily attendance counts by status | ✅ CSV |
| **Hours** | Hours rendered, remaining, progress % | ✅ CSV |
| **Individual** | Detailed single student history | ✅ CSV |

## 🗂️ Project Structure
```
attendance_monitoring/
├── admin/index.php              # Admin entry → dashboard
├── student/index.php            # Student entry → dashboard
├── index.php                    # Main entry → login
├── login.php                    # Login page
├── logout.php                   # Session destroy
├── change_password.php          # First-login password change
├── unauthorized.php             # 403 page
├── setup_db.php                 # One-time DB setup
├── fix_passwords.php            # Password hash fix utility
├── .htaccess                    # Security, routing
├── .gitignore                   # Git exclusions
├── config/
│   ├── app.php                  # Core config, helpers, RBAC
│   └── database.php             # PDO singleton
├── includes/
│   ├── navbar.php               # Role-based nav + theme dropdown
│   └── footer.php               # Footer + global JS (theme, dropdowns)
├── assets/
│   ├── css/style.css            # Complete theming system
│   └── js/                      # login.js, password.js
├── modules/
│   ├── admin/
│   │   ├── dashboard.php        # Stats, recent activity, quick actions
│   │   ├── students.php         # Student CRUD with modals
│   │   ├── attendance.php       # Filtered records, pagination
│   │   ├── qr_codes.php         # Generate/manage/print QR codes
│   │   ├── geofence.php         # Leaflet map, location test
│   │   ├── reports.php          # 4 report types + CSV
│   │   └── settings.php         # System config + admin password
│   ├── student/
│   │   ├── dashboard.php        # Progress, today status, QR list
│   │   ├── attendance.php       # Camera scanner + manual entry
│   │   ├── calendar.php         # Monthly calendar with badges
│   │   └── hours.php            # Hours breakdown + history
│   └── api/
│       ├── attendance.php       # POST: record attendance (QR+GPS)
│       ├── geofence.php         # POST: verify location
│       ├── check_attendance_status.php # POST: today's status
│       └── get_stats.php        # GET: dashboard stats
├── sql/
│   └── schema.sql               # Complete schema + sample data
└── logs/                        # Error logs
```

## 🗄️ Database Schema
| Table | Purpose |
|-------|---------|
| `users` | Admin + Students (role, status, required_hours, password_changed) |
| `attendance` | Daily records (time_in, time_out, GPS, rendered_hours, status) |
| `qr_codes` | Time In/Out codes with expiry |
| `geofence_settings` | Location config (lat, lng, radius, active) |
| `system_settings` | Configurable system values |
| `activity_logs` | Audit trail |

## 🔧 Configuration (System Settings)
| Key | Description | Default |
|-----|-------------|---------|
| `default_required_hours` | Default OJT hours for new students | 300 |
| `time_in_start` | Earliest allowed time-in | 07:00:00 |
| `time_in_end` | Latest time-in (late threshold) | 09:00:00 |
| `time_out_start` | Earliest time-out | 16:00:00 |
| `time_out_end` | Latest time-out | 18:00:00 |
| `qr_code_expiry_hours` | QR code validity | 24 |
| `session_timeout` | Session lifetime (seconds) | 3600 |

## 🌈 Theme System
**Available Themes:**
| Theme | Primary Color | Use Case |
|-------|--------------|----------|
| Blue | `#2563eb` | Default/Professional |
| Green | `#059669` | Nature/Health |
| Purple | `#7c3aed` | Creative/Education |
| Red | `#dc2626` | Alerts/Emergency |
| Orange | `#ea580c` | Energy/Construction |
| Teal | `#0d9488` | Medical/Tech |
| Indigo | `#4f46e5` | Corporate |
| Pink | `#db2777` | Design/Beauty |
| **Dark** | `#3b82f6` | Low-light/Accessibility |

**Features:**
- Navbar, cards, buttons, tables, forms, modals, login page - all themed
- Persists via localStorage
- Works on login page without authentication

## 🔒 Production Security Checklist
- [ ] Enable HTTPS (required for GPS)
- [ ] Change all default passwords
- [ ] Set strong database password in `config/database.php`
- [ ] Set `session.cookie_secure = 1` in PHP
- [ ] Configure `session.cookie_httponly = 1`
- [ ] Set up automated database backups
- [ ] Configure error logging (`logs/`)
- [ ] Set up firewall (restrict DB port)
- [ ] Keep PHP/MySQL updated
- [ ] Review `.htaccess` rules
- [ ] Set proper file permissions (644/755)
- [ ] Disable `display_errors` in production
- [ ] Use environment variables for secrets

## 🌍 Browser Support
| Browser | Minimum Version |
|---------|----------------|
| Chrome | 80+ |
| Firefox | 75+ |
| Safari | 13+ |
| Edge | 80+ |
| Mobile Chrome | 80+ |
| Mobile Safari | 13+ |

**Requires:** Camera API, Geolocation API, localStorage, ES6+

## 🧪 Testing Checklist
- [ ] Admin login/logout
- [ ] Student login (forced password change)
- [ ] Admin: Add/edit/deactivate student
- [ ] Admin: Generate QR codes
- [ ] Admin: Configure geofence
- [ ] Admin: Generate all 4 reports + CSV
- [ ] Student: Camera QR scan (Time In/Out)
- [ ] Student: Manual QR entry
- [ ] Student: Calendar view
- [ ] Student: Hours tracking
- [ ] Theme switching (all 9 + dark)
- [ ] Theme persistence (refresh, logout/login)
- [ ] Responsive design (mobile/tablet/desktop)

## 📝 License
This project is for educational purposes. Free to use, modify, and distribute.

## 🤝 Contributing
1. Fork the repository
2. Create feature branch (`git checkout -b feature/amazing-feature`)
3. Commit changes (`git commit -m 'Add amazing feature'`)
4. Push to branch (`git push origin feature/amazing-feature`)
5. Open Pull Request

## 📞 Support
For issues, questions, or feature requests, please open a GitHub Issue at:
https://github.com/Gilbark11/attendance_monitoring/issues

---

**Repository:** https://github.com/Gilbark11/attendance_monitoring