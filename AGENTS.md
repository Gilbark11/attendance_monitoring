# AGENTS.md - Development Guidelines for OJT Attendance Monitoring System

This file provides guidance for AI agents and developers working on this codebase.

## Project Overview

**OJT Attendance Monitoring System** - A PHP/MySQL web application for tracking student attendance via QR codes with GPS geofencing.

- **Stack**: PHP 8+, MySQL 5.7+, Bootstrap 5.3, HTML5-QRCode, Leaflet.js
- **Architecture**: Modular MVC-like structure with separate admin/student modules
- **Database**: 6 tables with foreign keys and indexes

## Code Style & Conventions

### PHP
- Use **strict typing** where possible: `declare(strict_types=1);`
- **PSR-12** coding standard
- **Prepared statements** for ALL database queries (PDO)
- **Error handling**: Try-catch with logging, user-friendly messages
- **Security first**: Sanitize input, escape output, CSRF tokens on forms

### Database
- Use **snake_case** for table/column names
- Foreign keys with `ON DELETE CASCADE/SET NULL` as appropriate
- Indexes on frequently queried columns (student_id, date, status, role)
- Timestamps: `created_at`, `updated_at` on all tables

### Frontend
- **Bootstrap 5.3** utility classes preferred over custom CSS
- **CSS Custom Properties** for theming (defined in `:root` and `[data-theme]`)
- **Vanilla JS** for interactivity (no jQuery)
- **Event delegation** for dynamic elements (dropdowns, theme options)
- **Mobile-first** responsive design

### File Organization
```
modules/
├── admin/        # Admin-only pages (RBAC enforced)
├── student/      # Student-only pages (RBAC enforced)
├── api/          # AJAX endpoints (JSON)
└── includes/     # Shared: navbar.php, footer.php
config/
├── app.php       # Core functions, constants, RBAC middleware
└── database.php  # PDO singleton
assets/
├── css/style.css # All styling with CSS variables
└── js/           # Minimal vanilla JS
```

## Key Patterns

### Authentication & Authorization
```php
// In config/app.php
requireRole('admin');  // Throws 403 if not admin
requireRole('student'); // Throws 403 if not student
hasRole('admin');       // Boolean check
```

### Database Access
```php
// Singleton pattern
$db = getDB();
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
```

### CSRF Protection
```php
// In forms
<input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= generateCSRFToken() ?>">

// Validation
if (!validateCSRFToken($_POST[CSRF_TOKEN_NAME] ?? '')) {
    $error = 'Invalid request.';
}
```

### Theme System
- CSS variables in `:root` and `[data-theme="name"]`
- `localStorage.setItem('theme', 'blue')` for persistence
- Applied via `document.documentElement.setAttribute('data-theme', theme)`
- Works on login page without auth

### QR Code Scanning
- Uses `Html5QrcodeScanner` library
- Fallback to manual entry
- GPS required via `navigator.geolocation.getCurrentPosition()`
- Validates via `/modules/api/attendance.php` endpoint

### Geofencing
- Haversine formula in `calculateDistance()` (config/app.php)
- `isWithinGeofence($lat, $lon)` returns `{allowed, distance, radius, message}`
- Leaflet map for admin configuration

## Security Checklist for Changes

- [ ] All SQL uses prepared statements
- [ ] User input sanitized with `sanitize()` or `htmlspecialchars()`
- [ ] CSRF token on every form
- [ ] Role checks on every page (`requireRole()`)
- [ ] Passwords hashed with `password_hash()` (bcrypt, cost 10)
- [ ] Session timeout configurable
- [ ] Activity logged for sensitive actions
- [ ] File uploads validated (if added)
- [ ] Error messages don't leak system info

## Testing Before Commit

```bash
# Syntax check all PHP
find . -name "*.php" -exec php -l {} \;

# Test key pages manually:
# 1. Login as admin (ADMIN001/admin123)
# 2. Login as student (2023-0001/student123)
# 3. Theme switching (all 9 + dark)
# 4. QR scan flow (camera + manual)
# 5. Reports CSV export
# 6. Responsive on mobile viewport
```

## Common Tasks

### Add New Admin Page
1. Create `modules/admin/new_page.php`
2. Start with `require_once __DIR__ . '/../../config/app.php'; requireRole('admin');`
3. Add navbar link in `includes/navbar.php`
4. Follow existing CRUD patterns

### Add New Student Page
1. Create `modules/student/new_page.php`
2. Start with `require_once __DIR__ . '/../../config/app.php'; requireRole('student');`
3. Add navbar link in `includes/navbar.php`

### Add API Endpoint
1. Create `modules/api/endpoint.php`
2. `header('Content-Type: application/json');`
3. Validate input, return JSON
4. Call via `fetch()` from frontend

### Add Database Migration
1. Update `sql/schema.sql`
2. Document in `CHANGELOG.md`
3. Consider backward compatibility

### Add New Theme
1. Add `[data-theme="name"]` block in `assets/css/style.css`
2. Include `--primary-rgb` for button shadows
3. Add option in `includes/navbar.php` dropdown
4. Test all components (navbar, cards, buttons, tables, forms, modals, login)

## File Headers

All PHP files should start with:
```php
<?php
/**
 * Page Description
 * OJT Attendance Monitoring System
 */
require_once __DIR__ . '/../../config/app.php';
// requireRole() if needed
```

## Git Workflow

```bash
# Feature branch
git checkout -b feature/description

# Commit with clear message
git commit -m "Add feature: brief description"

# Push and PR
git push origin feature/description
```

## Performance Considerations

- Use `LIMIT` with pagination
- Index foreign keys and filter columns
- Avoid N+1 queries (use JOINs)
- Cache static assets (CSS/JS)
- Minimize session data size

## Debugging

- Check `logs/` for PHP errors
- Browser DevTools for JS errors
- MySQL slow query log for DB issues
- `var_dump()` / `error_log()` for server-side debugging

---

**Repository**: https://github.com/Gilbark11/attendance_monitoring
**Main Branch**: `main`
**License**: Educational use