# OJT Attendance Monitoring System

A complete web-based attendance monitoring system for On-the-Job Training (OJT) students with QR code scanning, geofencing, and role-based access control.

## Features

### Admin Features
- **Dashboard** - Real-time statistics and overview
- **Student Management** - Add, edit, deactivate, reset passwords
- **Attendance Monitoring** - View all attendance records with filters
- **QR Code Management** - Generate time-in/time-out QR codes
- **Geofence Configuration** - Set authorized location with radius
- **Reports** - Summary, daily, hours, and individual student reports
- **System Settings** - Configure attendance windows, QR expiry, session timeout

### Student Features
- **Dashboard** - Personal progress and today's attendance status
- **QR Code Scanner** - Camera-based QR scanning with location verification
- **Attendance Calendar** - Visual calendar with attendance history
- **Hours Tracking** - Detailed hours progress and session history
- **Password Change** - Secure password update on first login

### Security Features
- Role-Based Access Control (RBAC)
- Password hashing with bcrypt
- CSRF protection
- SQL injection prevention (prepared statements)
- Session management with timeout
- Input validation and sanitization
- Geofencing for location verification
- QR code validation and expiry

## Requirements

- PHP 8.0+
- MySQL 5.7+ / MariaDB 10.3+
- Apache/Nginx with mod_rewrite
- SSL certificate (for production geolocation)

## Installation

1. **Clone/Extract** the project to your web server directory:
   ```bash
   # Example for XAMPP
   C:\xampp\htdocs\attendance_monitoring\
   ```

2. **Create Database** and import schema:
   ```sql
   -- In phpMyAdmin or MySQL CLI
   SOURCE sql/schema.sql;
   ```

3. **Configure Database** in `config/database.php`:
   ```php
   $host = 'localhost';
   $dbname = 'ojt_attendance';
   $username = 'root';
   $password = '';
   ```

4. **Set Permissions**:
   ```bash
   # Linux/Mac
   chmod 755 logs/
   chmod 644 config/*.php
   ```

5. **Configure Apache** (if needed):
   - Enable mod_rewrite
   - Set DocumentRoot to project directory
   - Allow .htaccess overrides

6. **Access the System**:
   - Open `http://localhost/attendance_monitoring/`
   - Default admin: `ADMIN001` / `admin123`
   - Default students: `2023-0001` to `2023-0005` / `student123`

## Default Credentials

| Role | Username | Password |
|------|----------|----------|
| Admin | ADMIN001 | admin123 |
| Student | 2023-0001 | student123 |
| Student | 2023-0002 | student123 |
| Student | 2023-0003 | student123 |
| Student | 2023-0004 | student123 |
| Student | 2023-0005 | student123 |

**Important**: Change default passwords immediately after first login!

## Project Structure

```
attendance_monitoring/
├── admin/                 # Admin entry point
├── student/               # Student entry point
├── assets/
│   ├── css/              # Stylesheets
│   ├── js/               # JavaScript files
│   ├── images/           # Images
│   └── libs/             # Third-party libraries
├── config/
│   ├── app.php           # Main configuration
│   └── database.php      # Database connection
├── includes/
│   ├── navbar.php        # Navigation bar
│   └── footer.php        # Footer with scripts
├── modules/
│   ├── admin/            # Admin modules
│   ├── student/          # Student modules
│   ├── auth/             # Authentication
│   ├── attendance/       # Attendance processing
│   └── api/              # API endpoints
├── sql/
│   └── schema.sql        # Database schema
├── logs/                 # Error logs
├── .htaccess             # Security configuration
├── index.php             # Main entry point
├── login.php             # Login page
├── logout.php            # Logout handler
├── change_password.php   # Password change
└── unauthorized.php      # Access denied page
```

## QR Code Scanning

1. Admin generates QR codes via **QR Codes** page
2. Print and display QR codes at entrance/exit
3. Students scan using **Scan QR Code** page
4. System verifies:
   - Valid QR code (not expired, correct type)
   - Student location within geofence
   - No duplicate time-in/out
   - Within allowed time windows

## Geofence Configuration

1. Go to **Geofence** page as admin
2. Click on map or use "My Location" to set coordinates
3. Set radius (10-5000 meters)
4. Activate geofence
5. Students must be within radius to record attendance

## Time Windows (Configurable in Settings)

| Action | Default Window |
|--------|---------------|
| Time In (earliest) | 07:00 AM |
| Time In (latest/late) | 09:00 AM |
| Time Out (earliest) | 04:00 PM |
| Time Out (latest) | 06:00 PM |

## Reports

- **Summary Report** - Per-student attendance summary
- **Daily Report** - Daily attendance statistics
- **Hours Report** - Hours rendered per student
- **Individual Report** - Detailed student attendance
- **Export** - All reports exportable to CSV

## Security Checklist for Production

- [ ] Use HTTPS (required for geolocation)
- [ ] Change default passwords
- [ ] Set strong database password
- [ ] Configure `session.cookie_secure = 1` in PHP
- [ ] Set up regular database backups
- [ ] Configure error logging
- [ ] Set up firewall rules
- [ ] Keep PHP and MySQL updated
- [ ] Review and customize `.htaccess`
- [ ] Set proper file permissions

## Browser Support

- Chrome 80+
- Firefox 75+
- Safari 13+
- Edge 80+
- Mobile browsers with camera/geolocation support

## License

This project is for educational purposes.

## Support

For issues or questions, please refer to the documentation or contact the system administrator.